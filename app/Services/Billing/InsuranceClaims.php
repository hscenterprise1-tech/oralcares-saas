<?php

namespace App\Services\Billing;

use App\Models\ClinicEmployee;
use App\Models\InsuranceClaim;
use App\Models\PatientBilling;
use App\Models\User;
use App\PaymentMethod;
use App\Services\PaymentService;
use App\Services\Security\SecurityAudit;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Following an insurance claim: sent → approved or rejected → paid. When the
 * insurer pays, the money goes on the bill as an insurance payment through
 * `PaymentService`, so it can never be more than the bill still owes.
 */
class InsuranceClaims
{
    public function __construct(protected PaymentService $payments, protected SecurityAudit $audit) {}

    /**
     * @param  array{insurer: string, policy_number?: string|null, claim_number?: string|null, claimed_amount: float|int|string, note?: string|null}  $data
     */
    public function send(PatientBilling $bill, array $data, User $by): InsuranceClaim
    {
        return DB::transaction(function () use ($bill, $data, $by) {
            $bill = PatientBilling::query()->withoutGlobalScopes()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($bill->isCancelled() || (float) $bill->outstanding_balance <= 0) {
                throw new DomainException('There is nothing left to pay on that bill.');
            }
            if ((float) $data['claimed_amount'] > (float) $bill->outstanding_balance) {
                throw new DomainException('The claim is more than the amount due on the bill.');
            }
            if (InsuranceClaim::query()->withoutGlobalScopes()->where('patient_billing_id', $bill->id)->whereIn('status', InsuranceClaim::OPEN)->exists()) {
                throw new DomainException('This bill already has a claim waiting.');
            }

            $claim = InsuranceClaim::create([
                'clinic_id' => $bill->clinic_id,
                'branch_id' => $bill->branch_id,
                'patient_id' => $bill->patient_id,
                'patient_billing_id' => $bill->id,
                'insurer' => $data['insurer'],
                'policy_number' => $data['policy_number'] ?? null,
                'claim_number' => $data['claim_number'] ?? null,
                'claimed_amount' => $data['claimed_amount'],
                'note' => $data['note'] ?? null,
                'status' => InsuranceClaim::SENT,
                'created_by' => $by->id,
            ]);
            $this->audit->record('billing.claim_sent', $claim, ['amount' => (float) $claim->claimed_amount], ['clinic_id' => $claim->clinic_id, 'branch_id' => $claim->branch_id]);

            return $claim;
        });
    }

    public function approve(InsuranceClaim $claim, float $amount): void
    {
        if ($amount <= 0 || $amount > (float) $claim->claimed_amount) {
            throw new DomainException('The approved amount must be above zero and no more than what was claimed.');
        }
        $this->move($claim, InsuranceClaim::SENT, ['status' => InsuranceClaim::APPROVED, 'approved_amount' => $amount, 'decided_at' => now()]);
    }

    public function reject(InsuranceClaim $claim, string $reason): void
    {
        $this->move($claim, InsuranceClaim::SENT, ['status' => InsuranceClaim::REJECTED, 'note' => $reason, 'decided_at' => now()]);
    }

    /** The insurer's money has arrived. */
    public function markPaid(InsuranceClaim $claim, ?string $reference, ?ClinicEmployee $by): void
    {
        DB::transaction(function () use ($claim, $reference, $by) {
            $this->move($claim, InsuranceClaim::APPROVED, ['status' => InsuranceClaim::PAID, 'paid_at' => now()]);
            $bill = PatientBilling::query()->withoutGlobalScopes()->findOrFail($claim->patient_billing_id);
            // The patient may have paid some of the bill meanwhile: take no more than is still due.
            $amount = min((float) $claim->approved_amount, (float) $bill->outstanding_balance);
            if ($amount <= 0) {
                throw new DomainException('This bill is already paid. Refund the patient first if the insurer has paid too.');
            }
            $this->payments->recordPayment($bill, PaymentMethod::Insurance, $amount, $reference, $by, "Claim from {$claim->insurer}", fromClaim: true);
        });
    }

    /** @param  array<string, mixed>  $changes */
    private function move(InsuranceClaim $claim, string $from, array $changes): void
    {
        DB::transaction(function () use ($claim, $from, $changes) {
            $locked = InsuranceClaim::query()->withoutGlobalScopes()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== $from) {
                throw new DomainException('This claim has already moved on. Refresh the page.');
            }
            $locked->update($changes);
            $this->audit->record("billing.claim_{$locked->status}", $locked, [], ['clinic_id' => $locked->clinic_id, 'branch_id' => $locked->branch_id]);
        });
    }
}
