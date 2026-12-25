<?php

namespace App\Services\Billing;

use App\Models\Clinic;
use App\Models\DiscountRequest;
use App\Models\PatientBilling;
use App\Models\User;
use App\Services\Governance\OwnerSignOff;
use App\Services\PaymentService;
use App\Services\Security\SecurityAudit;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The most discount staff may give without asking, and what happens above it:
 * the bill stays at its full amount and the owner is asked. Their yes takes
 * the discount off what is still due, as a bill adjustment.
 */
class DiscountRequests
{
    public function __construct(
        protected OwnerSignOff $signOff,
        protected PaymentService $payments,
        protected BillInstalments $instalments,
        protected SecurityAudit $audit,
    ) {}

    /** The percentage of a bill staff may take off by themselves; null when the clinic sets no limit. */
    public function limit(Clinic $clinic): ?float
    {
        $limit = $clinic->billing_config['discount_limit_percent'] ?? null;

        return $limit === null ? null : (float) $limit;
    }

    public function needsOwner(Clinic $clinic, User $user, float $discount, float $billAmount): bool
    {
        $limit = $this->limit($clinic);

        return $limit !== null && $discount > 0
            && (int) round($discount * 100) > (int) round(max(0, $billAmount) * $limit)
            && ! $this->signOff->isOwner($clinic, $user);
    }

    /** @throws DomainException */
    public function ask(Clinic $clinic, PatientBilling $bill, float $amount, string $reason, User $by): DiscountRequest
    {
        if (DiscountRequest::query()->withoutGlobalScopes()->where('patient_billing_id', $bill->id)->where('status', DiscountRequest::PENDING)->exists()) {
            throw new DomainException('A discount on this bill is already waiting for the owner.');
        }
        if ((int) round($amount * 100) > (int) round((float) $bill->outstanding_balance * 100)) {
            throw new DomainException('The discount is more than the amount due.');
        }

        $request = DiscountRequest::query()->create([
            'clinic_id' => $clinic->id, 'branch_id' => $bill->branch_id, 'patient_billing_id' => $bill->id,
            'amount' => $amount, 'reason' => mb_substr(trim($reason), 0, 500), 'status' => DiscountRequest::PENDING, 'requested_by' => $by->id,
        ]);
        $this->audit->record('billing.discount_asked', $request, ['bill_id' => $bill->id, 'amount' => $amount], ['clinic_id' => $clinic->id, 'actor_user_id' => $by->id]);
        $this->signOff->ask($clinic, "discount_request:{$request->id}", "{$by->name} asks for a discount of ₹".number_format($amount, 0), "Bill {$bill->billing_number} is waiting for your yes.");

        return $request;
    }

    /** @throws DomainException */
    public function decide(Clinic $clinic, DiscountRequest $request, bool $approve, User $owner): void
    {
        if (! $this->signOff->isOwner($clinic, $owner)) {
            throw new DomainException('Only the clinic owner can decide a discount.');
        }

        DB::transaction(function () use ($clinic, $request, $approve, $owner) {
            $request = DiscountRequest::query()->withoutGlobalScopes()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== DiscountRequest::PENDING) {
                throw new DomainException('This discount was already decided.');
            }
            if ($approve) {
                $bill = PatientBilling::query()->withoutGlobalScopes()->findOrFail($request->patient_billing_id);
                if ((int) round((float) $request->amount * 100) > (int) round((float) $bill->outstanding_balance * 100)) {
                    throw new DomainException('Money has been taken on this bill since the discount was asked, and less is due than the discount. Refuse this request, then refund or adjust what is needed.');
                }
                $this->payments->recordAdjustment($bill, (float) $request->amount, 'Discount approved: '.$request->reason, $owner);
                $this->instalments->clear($bill);
            }
            $request->update(['status' => $approve ? DiscountRequest::APPROVED : DiscountRequest::REJECTED, 'decided_by' => $owner->id, 'decided_at' => now()]);
            $this->audit->record($approve ? 'billing.discount_approved' : 'billing.discount_rejected', $request, ['amount' => (float) $request->amount], ['clinic_id' => $clinic->id, 'actor_user_id' => $owner->id]);
        });
    }
}
