<?php

namespace App\Console\Commands;

use App\Models\ClinicProvisioningRun;
use App\Models\Lead;
use App\Models\User;
use App\ProvisioningRunStatus;
use App\Services\Provisioning\ClinicProvisioning;
use App\UserType;
use DomainException;
use Illuminate\Console\Command;

/**
 * Shows clinic provisioning runs (newest first, failed ones on request),
 * retries a failed run from the stage it reached, and cancels a queued one.
 */
class ClinicProvisioningRuns extends Command
{
    protected $signature = 'clinic:provisioning-runs
        {--failed : Only failed runs}
        {--retry= : Retry the failed run with this id}
        {--cancel= : Cancel the queued run with this id}
        {--replace= : Start a new run for this lead id, whose every earlier run was cancelled}
        {--limit=25 : How many runs to list}';

    protected $description = 'List clinic provisioning runs and retry failed ones';

    public function handle(ClinicProvisioning $provisioning): int
    {
        if ($leadId = $this->option('replace')) {
            $lead = Lead::withoutGlobalScopes()->find($leadId);

            if (! $lead) {
                $this->error("No deal #{$leadId}.");

                return self::FAILURE;
            }

            try {
                $run = $provisioning->startReplacement($lead, User::query()->where('user_type', UserType::MasterAdmin)->oldest('id')->firstOrFail());
            } catch (DomainException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $this->info("New run #{$run->id} queued for deal #{$lead->id}. The cancelled run stays cancelled.");

            return self::SUCCESS;
        }

        if ($id = $this->option('cancel')) {
            $run = ClinicProvisioningRun::find($id);

            if (! $run) {
                $this->error("No provisioning run #{$id}.");

                return self::FAILURE;
            }

            try {
                $run = $provisioning->cancel($run);
            } catch (DomainException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $this->info("Run #{$run->id} is cancelled. A job still queued for it will do nothing.");

            return self::SUCCESS;
        }

        if ($id = $this->option('retry')) {
            $run = ClinicProvisioningRun::find($id);

            if (! $run) {
                $this->error("No provisioning run #{$id}.");

                return self::FAILURE;
            }

            try {
                $run = $provisioning->retry($run);
            } catch (DomainException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }

            $this->info("Run #{$run->id} queued again from stage ".($run->current_stage ?? 'start').'.');

            return self::SUCCESS;
        }

        $runs = ClinicProvisioningRun::query()
            ->when($this->option('failed'), fn ($query) => $query->where('status', ProvisioningRunStatus::Failed))
            ->latest('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $this->table(
            ['Run', 'Lead', 'Clinic', 'Status', 'Stage', 'Done', 'Attempts', 'Error', 'Queued'],
            $runs->map(fn (ClinicProvisioningRun $run) => [
                $run->id,
                $run->lead_id,
                $run->clinic_id ?? '—',
                $run->status->value,
                $run->current_stage ?? '—',
                count($run->completed_stages ?? []).'/'.count($run->stages()),
                $run->attempts,
                str($run->last_error ?? '')->limit(60),
                $run->queued_at?->diffForHumans() ?? '—',
            ])->all(),
        );

        return self::SUCCESS;
    }
}
