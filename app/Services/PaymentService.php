<?php

namespace App\Services;

use App\BillingStatus;
use App\ClinicDocument;
use App\ClinicPermission;
use App\Events\BillCompleted;
use App\Events\PaymentRecorded;
use App\Events\RefundInitiated;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\Models\PatientBillingAdjustment;
use App\Models\PatientBillingPayment;
use App\Models\PatientBillingRefund;
use App\Models\PatientTimelineEvent;
use App\Models\User;
use App\PaymentMethod;
use App\Services\Billing\BranchPayments;
use App\Services\Billing\PatientAdvances;
use App\Services\Numbering\ClinicDocumentNumbers;
use App\Services\Security\SecurityAudit;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The one writer of payments and refunds on clinic bills.
 *
 * Each runs on the bill row locked, so two cashiers can never both settle
 * the same balance: a payment never exceeds what is outstanding, a refund
 * never exceeds what was collected. Receipts and refunds are numbered from
 * the bill's branch series.
 */
class PaymentService
{
    public function __construct(protected ClinicDocumentNumbers $numbers) {}

    /**
     * The methods a payment may be recorded by at this clinic: those it
     * accepts (every method when it has not narrowed them). At the desk a
     * gateway or insurance settlement is never typed in by hand.
     *
     * @return list<PaymentMethod>
     */
    public function acceptedMethods(Clinic $clinic, bool $atDesk = false, ?int $branchId = null): array
    {
        // A branch may carry its own list; otherwise the clinic's.
        $accepted = app(BranchPayments::class)->methodKeys($clinic, $branchId);

        return array_values(array_filter(PaymentMethod::cases(), fn (PaymentMethod $method) => $method !== PaymentMethod::Advance
            && ($accepted === [] || in_array($method->value, $accepted, true))
            && ! ($atDesk && in_array($method, [PaymentMethod::Gateway, PaymentMethod::Insurance], true))));
    }

    /**
     * Whether this member works the desk at that branch rather than the ledger: someone who cannot read the billing ledger
     * (`billing.view`) is front-desk staff, and a gateway or insurance settlement is never typed in by them.
     */
    public function atDesk(User $user, ?int $branchId): bool
    {
        $branch = $branchId ? Branch::query()->withoutGlobalScopes()->find($branchId) : null;

        return $branch === null || ! $user->hasClinicPermissionAt(ClinicPermission::BillingView, $branch);
    }

    /** Whether this member may record a payment by that method on a bill of that branch (the server's answer, whatever the form showed). */
    public function mayRecord(Clinic $clinic, User $user, ?int $branchId, PaymentMethod $method): bool
    {
        return in_array($method, $this->acceptedMethods($clinic, $this->atDesk($user, $branchId), $branchId), true);
    }

    /**
     * `acceptedMethods` as options for a payment form.
     *
     * @return list<array{value: string, label: string}>
     */
    public function methodOptions(Clinic $clinic, bool $atDesk = false): array
    {
        return array_map(fn (PaymentMethod $method) => ['value' => $method->value, 'label' => $method->label()], $this->acceptedMethods($clinic, $atDesk));
    }

    public function recordPayment(
        PatientBilling $billing,
        PaymentMethod $method,
        float $amount,
        ?string $reference = null,
        ?ClinicEmployee $recorder = null,
        ?string $notes = null,
        bool $fromClaim = false,
    ): PatientBillingPayment {
        $paise = (int) round($amount * 100);
        if ($paise <= 0) {
            throw new InvalidArgumentException('A payment must be more than zero.');
        }

        return DB::transaction(function () use ($billing, $method, $paise, $reference, $recorder, $notes, $fromClaim) {
            [$bill, $clinic, $branch] = $this->lock($billing);

            if ($bill->isCancelled()) {
                throw new DomainException('This bill is cancelled.');
            }

            if ($method === PaymentMethod::Advance) {
                // The patient row is locked so two bills cannot spend the same advance at once.
                Patient::query()->withoutGlobalScopes()->whereKey($bill->patient_id)->lockForUpdate()->firstOrFail();
                if ($paise > app(PatientAdvances::class)->balancePaise($bill->clinic_id, $bill->patient_id)) {
                    throw new DomainException('That is more than the advance left.');
                }
            } elseif (! ($fromClaim && $method === PaymentMethod::Insurance) && ! in_array($method, $this->acceptedMethods($clinic, false, $bill->branch_id), true)) {
                // An insurer's own payment on a claim is taken whatever the desk accepts.
                throw new DomainException("{$method->label()} is not a payment method this clinic accepts.");
            }

            $outstanding = (int) round((float) $bill->outstanding_balance * 100);
            if ($paise > $outstanding) {
                throw new DomainException('The payment is more than the amount due.');
            }

            $payment = PatientBillingPayment::query()->create([
                'patient_billing_id' => $bill->id,
                'clinic_id' => $bill->clinic_id,
                'branch_id' => $bill->branch_id,
                'receipt_number' => $this->numbers->next(ClinicDocument::Receipt, $clinic, $branch),
                'payment_method' => $method,
                'amount' => $paise / 100,
                'transaction_reference' => $reference,
                'paid_at' => now(),
                'notes' => $notes,
                'recorded_by' => $recorder?->id,
            ]);

            $remaining = $outstanding - $paise;
            $bill->update([
                'paid_amount' => ((int) round((float) $bill->paid_amount * 100) + $paise) / 100,
                'outstanding_balance' => $remaining / 100,
                'status' => $remaining === 0 ? BillingStatus::Paid : BillingStatus::PartiallyPaid,
                'updated_by' => $recorder?->id,
            ]);

            $this->timeline($bill, $clinic, 'payment_recorded', ['receipt_number' => $payment->receipt_number, 'amount' => $payment->amount, 'method' => $method->value]);

            event(new PaymentRecorded($payment));

            if ($remaining === 0) {
                event(new BillCompleted($bill));
            }

            return $payment;
        });
    }

    public function recordRefund(
        PatientBilling $billing,
        float $amount,
        ?string $reason = null,
        ?ClinicEmployee $refunder = null,
        ?PatientBillingPayment $payment = null,
        ?PaymentMethod $method = null,
    ): PatientBillingRefund {
        $paise = (int) round($amount * 100);
        if ($paise <= 0) {
            throw new InvalidArgumentException('A refund must be more than zero.');
        }

        return DB::transaction(function () use ($billing, $paise, $reason, $refunder, $payment, $method) {
            [$bill, $clinic, $branch] = $this->lock($billing);

            if ($payment && $payment->patient_billing_id !== $bill->id) {
                throw new InvalidArgumentException('That payment belongs to a different bill.');
            }

            $paid = (int) round((float) $bill->paid_amount * 100);
            $refunded = (int) round((float) $bill->refunded_amount * 100);
            if ($paise > $paid - $refunded) {
                throw new DomainException('The refund is more than the amount collected on this bill.');
            }

            // Cash must be counted out by the method it really went back by: "as it was paid" is only an answer when there was one way it was paid.
            $returnedBy = $method ?? $payment?->payment_method ?? $this->soleMethodPaidBy($bill)
                ?? throw new DomainException('This bill was paid in more than one way. Choose how the money is returned.');

            $refund = PatientBillingRefund::query()->create([
                'patient_billing_id' => $bill->id,
                'patient_billing_payment_id' => $payment?->id,
                'clinic_id' => $bill->clinic_id,
                'branch_id' => $bill->branch_id,
                'refund_number' => $this->numbers->next(ClinicDocument::Refund, $clinic, $branch),
                'amount' => $paise / 100,
                'payment_method' => $returnedBy,
                'reason' => $reason,
                'refunded_by' => $refunder?->id,
            ]);

            $totalRefunded = $refunded + $paise;
            $bill->update([
                'refunded_amount' => $totalRefunded / 100,
                'status' => $totalRefunded === $paid ? BillingStatus::Refunded : $bill->status,
                'updated_by' => $refunder?->id,
            ]);

            $this->timeline($bill, $clinic, 'refund_recorded', ['refund_number' => $refund->refund_number, 'amount' => $refund->amount]);
            app(SecurityAudit::class)->record('billing.refunded', $bill, ['refund_number' => $refund->refund_number, 'amount' => (float) $refund->amount], ['clinic_id' => $bill->clinic_id, 'branch_id' => $bill->branch_id]);

            event(new RefundInitiated($refund));

            return $refund;
        });
    }

    /**
     * Reduce what is still due on a bill — a concession or a write-off —
     * with its reason. The bill's lines are never edited; the adjustment is
     * its own record and the bill keeps their total in `adjusted_amount`.
     */
    public function recordAdjustment(PatientBilling $billing, float $amount, string $reason, ?User $by = null): PatientBillingAdjustment
    {
        $paise = (int) round($amount * 100);
        if ($paise <= 0) {
            throw new InvalidArgumentException('An adjustment must be more than zero.');
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Say why the balance is adjusted.');
        }

        return DB::transaction(function () use ($billing, $paise, $reason, $by) {
            [$bill, $clinic] = $this->lock($billing);
            if ($bill->isCancelled()) {
                throw new DomainException('This bill is cancelled.');
            }
            $outstanding = (int) round((float) $bill->outstanding_balance * 100);
            if ($paise > $outstanding) {
                throw new DomainException('The adjustment is more than the amount due.');
            }

            $adjustment = PatientBillingAdjustment::query()->withoutGlobalScopes()->create([
                'patient_billing_id' => $bill->id, 'clinic_id' => $bill->clinic_id, 'branch_id' => $bill->branch_id,
                'amount' => $paise / 100, 'reason' => mb_substr(trim($reason), 0, 500), 'adjusted_by' => $by?->id,
            ]);
            $remaining = $outstanding - $paise;
            $bill->update([
                'adjusted_amount' => ((int) round((float) $bill->adjusted_amount * 100) + $paise) / 100,
                'outstanding_balance' => $remaining / 100,
                'status' => $remaining === 0 ? BillingStatus::Paid : ((float) $bill->paid_amount > 0 ? BillingStatus::PartiallyPaid : $bill->status),
            ]);
            $this->timeline($bill, $clinic, 'bill_adjusted', ['amount' => $adjustment->amount, 'reason' => $adjustment->reason]);
            app(SecurityAudit::class)->record('billing.adjusted', $bill, ['amount' => (float) $adjustment->amount, 'reason' => $adjustment->reason], ['clinic_id' => $bill->clinic_id]);

            return $adjustment;
        });
    }

    /**
     * How the money on this bill was paid, when there was exactly one way; null when it was paid in several ways
     * (or not at all), where no refund method can be assumed.
     */
    private function soleMethodPaidBy(PatientBilling $bill): ?PaymentMethod
    {
        $methods = PatientBillingPayment::query()->withoutGlobalScopes()->where('patient_billing_id', $bill->id)->where('status', 'successful')->distinct()->pluck('payment_method');

        return $methods->count() === 1 ? $methods->first() : null;
    }

    /** Whether a refund on this bill must say how the money goes back: it was paid in more than one way. */
    public function refundMethodRequired(PatientBilling $bill): bool
    {
        return PatientBillingPayment::query()->withoutGlobalScopes()->where('patient_billing_id', $bill->id)->where('status', 'successful')->distinct()->count('payment_method') > 1;
    }

    /**
     * @return array{0: PatientBilling, 1: Clinic, 2: Branch}
     */
    private function lock(PatientBilling $billing): array
    {
        /** @var PatientBilling $bill */
        $bill = PatientBilling::query()->withoutGlobalScopes()->whereKey($billing->id)->lockForUpdate()->firstOrFail();
        $clinic = Clinic::query()->findOrFail($bill->clinic_id);
        $branch = Branch::query()->withoutGlobalScopes()->where('clinic_id', $bill->clinic_id)->findOrFail($bill->branch_id);

        return [$bill, $clinic, $branch];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function timeline(PatientBilling $bill, Clinic $clinic, string $event, array $context): void
    {
        PatientTimelineEvent::create([
            'organization_id' => $clinic->organization_id,
            'clinic_id' => $clinic->id,
            'patient_id' => $bill->patient_id,
            'actor_id' => auth()->id(),
            'event_type' => $event,
            'context' => ['billing_id' => $bill->id, 'billing_number' => $bill->billing_number, ...$context],
        ]);
    }
}
