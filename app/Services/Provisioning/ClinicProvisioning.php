<?php

namespace App\Services\Provisioning;

use App\Jobs\ProvisionClinicFromDeal;
use App\LeadStatus;
use App\Models\Clinic;
use App\Models\ClinicProvisioningRun;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\User;
use App\ProvisioningRunStatus;
use App\QuotationStatus;
use App\Services\CommercialLedgerService;
use App\Services\Security\SecurityAudit;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The single entry point for provisioning a clinic from CRM.
 *
 * A run is keyed by `lead:{id}`, so marking a deal Won twice, a double
 * click, or two workers never start a second provisioning for the same
 * deal. The work itself happens in a queued job.
 */
class ClinicProvisioning
{
    public function requestForWonDeal(Lead $lead, ?User $actor = null): ClinicProvisioningRun
    {
        $key = 'lead:'.$lead->id;

        try {
            $run = ClinicProvisioningRun::firstOrCreate(
                ['idempotency_key' => $key],
                [
                    // A deal for an account that already has a clinic (renewal,
                    // expansion, a converted trial) only updates the tenant.
                    'source' => $lead->customer_organization_id ? ClinicProvisioningRun::SOURCE_EXISTING_CUSTOMER : ClinicProvisioningRun::SOURCE_DEAL_WON,
                    'lead_id' => $lead->id,
                    'requested_by' => $actor?->id,
                    'status' => ProvisioningRunStatus::Queued,
                    'queued_at' => now(),
                    'completed_stages' => [],
                ],
            );
        } catch (UniqueConstraintViolationException) {
            $run = ClinicProvisioningRun::where('idempotency_key', $key)->firstOrFail();
        }

        if ($run->wasRecentlyCreated || $run->status === ProvisioningRunStatus::Failed) {
            $this->dispatch($run);
        }

        return $run->fresh();
    }

    /**
     * Retry a failed run from the stage it reached.
     */
    public function retry(ClinicProvisioningRun $run): ClinicProvisioningRun
    {
        if ($run->status !== ProvisioningRunStatus::Failed) {
            throw new DomainException('Only a failed provisioning run can be retried.');
        }

        $this->dispatch($run);

        return $run->fresh();
    }

    /**
     * Cancel a run that has not started. Repeating it on a cancelled run changes nothing.
     * A running, failed or succeeded run is refused: stopping one halfway would leave a
     * half-built clinic. The check and the change are one statement, so a worker that
     * picks the run up at the same moment either wins (the cancel is refused) or finds it cancelled.
     *
     * @throws DomainException
     */
    public function cancel(ClinicProvisioningRun $run): ClinicProvisioningRun
    {
        $changed = ClinicProvisioningRun::query()
            ->whereKey($run->id)
            ->where('status', ProvisioningRunStatus::Queued)
            ->update(['status' => ProvisioningRunStatus::Cancelled, 'finished_at' => now(), 'updated_at' => now()]);

        $run = $run->fresh();

        if ($changed === 0 && $run->status !== ProvisioningRunStatus::Cancelled) {
            throw new DomainException('Only a queued provisioning run can be cancelled. This one is '.$run->status->value.'.');
        }

        return $run;
    }

    /**
     * Whether this deal's own run built the clinic (as opposed to a renewal or a converted trial
     * touching a clinic that was already there). A run that reached the tenant stage has, and so
     * has one whose deal already carries a customer link, which the engine sets inside that stage
     * before the run records it.
     */
    public function builtTheClinic(ClinicProvisioningRun $run, Lead $lead): bool
    {
        return $run->source === ClinicProvisioningRun::SOURCE_DEAL_WON
            && ($run->clinic_id !== null || $lead->customer_organization_id !== null);
    }

    /**
     * What a void of this deal's payment means for provisioning. Called inside the void transaction.
     *
     * - A run that is Running blocks the void: stopping it halfway would leave a half-built clinic.
     * - A run that built the clinic blocks it: the clinic is live and is never torn down by a void.
     *   The money is handed back with a refund or credit note instead.
     * - A Queued or Failed run that built nothing is cancelled, atomically, and stays cancelled.
     * - A renewal's run that finished is left alone: the existing clinic and its entitlement stay.
     *
     * @return 'cancelled'|'none'
     *
     * @throws DomainException
     */
    public function settleForVoid(Lead $lead, ?User $actor = null): string
    {
        $outcome = 'none';

        foreach (ClinicProvisioningRun::query()->where('lead_id', $lead->id)->lockForUpdate()->get() as $run) {
            if ($run->status === ProvisioningRunStatus::Running) {
                throw new DomainException('This deal\'s clinic is being set up right now. Wait for it to finish or fail, then void the payment.');
            }

            if ($this->builtTheClinic($run, $lead)) {
                throw new DomainException('This deal\'s clinic has already been created, so the payment cannot be voided. Return the money with a refund or a credit note instead.');
            }

            if (! in_array($run->status, [ProvisioningRunStatus::Queued, ProvisioningRunStatus::Failed], true)) {
                continue;
            }

            $cancelled = ClinicProvisioningRun::query()
                ->whereKey($run->id)
                ->whereIn('status', [ProvisioningRunStatus::Queued, ProvisioningRunStatus::Failed])
                ->update(['status' => ProvisioningRunStatus::Cancelled, 'finished_at' => now(), 'updated_at' => now()]);

            if ($cancelled > 0) {
                $outcome = 'cancelled';
                app(SecurityAudit::class)->record('provisioning.cancelled_by_void', $run, ['lead_id' => $lead->id, 'was' => $run->status->value], ['actor_user_id' => $actor?->id]);
            }
        }

        return $outcome;
    }

    /**
     * Whether a replacement run may be started for this deal now, and if not, why.
     *
     * Every condition is one a person would otherwise have to check by hand: the deal is Won, it has
     * runs and every one was cancelled (so nothing is queued or running), no run ever built the clinic
     * and the customer has none, and the deal's approved bill is paid in full again (so an unpaid
     * customer can never be provisioned from here).
     *
     * @return array{eligible: bool, reason: string|null}
     */
    public function replacementStatus(Lead $lead): array
    {
        $runs = ClinicProvisioningRun::query()->where('lead_id', $lead->id)->get();

        $reason = match (true) {
            $runs->isEmpty() => 'This deal has never been set up, so there is nothing to replace.',
            $runs->contains(fn (ClinicProvisioningRun $run) => $run->status === ProvisioningRunStatus::Queued || $run->status === ProvisioningRunStatus::Running) => 'A setup is already queued or running for this deal.',
            $runs->contains(fn (ClinicProvisioningRun $run) => $run->status !== ProvisioningRunStatus::Cancelled) => 'A setup for this deal has not been cancelled, so use Retry on it instead.',
            $lead->status !== LeadStatus::Won => 'The deal is not Won, so there is nothing to provision.',
            $runs->contains(fn (ClinicProvisioningRun $run) => $run->clinic_id !== null) || ($lead->customer_organization_id !== null && Clinic::withoutGlobalScopes()->where('organization_id', $lead->customer_organization_id)->exists()) => 'A clinic already exists for this customer.',
            ! $this->paidInFull($lead) => 'The deal\'s approved bill is not paid in full, so the clinic cannot be set up yet.',
            default => null,
        };

        return ['eligible' => $reason === null, 'reason' => $reason];
    }

    /**
     * Start provisioning again for a deal whose run was cancelled, as a new run.
     *
     * Always explicit and always a new run with its own key: a cancelled run is never revived, by a
     * new payment or by moving the deal to Won again. The decision is taken under a lock on the deal,
     * so a double click or a repeated request finds the first replacement queued and is refused.
     * The actor, time and reason go to the audit log; the cancelled runs are left as they were.
     *
     * @throws DomainException
     */
    public function startReplacement(Lead $lead, User $actor, string $reason = 'Started again after the earlier setup was cancelled.'): ClinicProvisioningRun
    {
        $run = DB::transaction(function () use ($lead, $actor, $reason) {
            $locked = Lead::withoutGlobalScopes()->lockForUpdate()->findOrFail($lead->id);
            $runs = ClinicProvisioningRun::query()->where('lead_id', $locked->id)->lockForUpdate()->get();

            $status = $this->replacementStatus($locked);
            if (! $status['eligible']) {
                throw new DomainException($status['reason']);
            }

            $run = ClinicProvisioningRun::create([
                'idempotency_key' => 'lead:'.$locked->id.':replacement:'.($runs->count() + 1),
                'source' => $locked->customer_organization_id ? ClinicProvisioningRun::SOURCE_EXISTING_CUSTOMER : ClinicProvisioningRun::SOURCE_DEAL_WON,
                'lead_id' => $locked->id,
                'requested_by' => $actor->id,
                'status' => ProvisioningRunStatus::Queued,
                'queued_at' => now(),
                'completed_stages' => [],
            ]);

            app(SecurityAudit::class)->record('provisioning.replacement_started', $run, [
                'lead_id' => $locked->id,
                'previous_runs' => $runs->pluck('id')->all(),
                'reason' => $reason,
                'at' => now()->toIso8601String(),
            ], ['actor_user_id' => $actor->id]);

            return $run;
        });

        $this->dispatch($run);

        return $run->fresh();
    }

    /** The deal's approved bill, settled by successful payments less refunds. */
    private function paidInFull(Lead $lead): bool
    {
        $bills = CompanyQuotation::query()->withoutGlobalScopes()->where('lead_id', $lead->id)->where('status', QuotationStatus::Approved)->get();

        return $bills->contains(fn (CompanyQuotation $bill) => in_array(app(CommercialLedgerService::class)->reconcile($bill)['state'], [CommercialLedgerService::PAID, CommercialLedgerService::OVERPAID], true));
    }

    private function dispatch(ClinicProvisioningRun $run): void
    {
        $run->update(['status' => ProvisioningRunStatus::Queued, 'queued_at' => now(), 'finished_at' => null]);

        ProvisionClinicFromDeal::dispatch($run->id)->afterCommit();
    }
}
