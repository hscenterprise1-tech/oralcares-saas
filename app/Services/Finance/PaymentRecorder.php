<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\CompanyQuotation;
use App\Models\Payment;
use App\Models\User;
use App\Services\CommercialLedgerService;
use App\Services\Security\SecurityAudit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The one way a person writes a payment against a bill.
 *
 * A bill is locked while it is paid, so two people (or one double click) cannot
 * both fill the same balance. A correction never deletes: see
 * {@see CommercialReversalService::void()}.
 */
class PaymentRecorder
{
    public function __construct(
        protected CommercialLedgerService $ledger,
        protected SecurityAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  The payment's own columns.
     */
    public function record(CompanyQuotation $quotation, array $attributes, ?User $actor, ?string $idempotencyKey = null): Payment
    {
        $amount = round((float) $attributes['amount'], 2);
        $settled = ($attributes['status'] ?? 'successful') === 'successful';
        $reference = trim((string) ($attributes['transaction_id'] ?? '')) ?: null;

        if ($amount <= 0) {
            throw new InvalidArgumentException('The amount has to be more than zero.');
        }

        try {
            return DB::transaction(function () use ($quotation, $attributes, $actor, $idempotencyKey, $amount, $settled, $reference) {
                CompanyQuotation::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($quotation->id);

                if ($repeat = $this->alreadyRecorded($quotation, $idempotencyKey)) {
                    return $repeat;
                }

                if ($settled) {
                    $this->assertNewReference($reference);
                    $this->assertWithinBalance($quotation, $amount);
                }

                $payment = Payment::create([
                    ...$attributes,
                    'lead_id' => $quotation->lead_id,
                    'company_quotation_id' => $quotation->id,
                    'amount' => $amount,
                    'currency' => 'INR',
                    'transaction_id' => $reference,
                    'status' => $attributes['status'] ?? 'successful',
                    'recorded_by' => $actor?->id,
                    'reference_key' => $settled && $reference !== null ? mb_strtolower($reference) : null,
                    'idempotency_key' => $idempotencyKey,
                ]);

                $this->audit->record('finance.payment_recorded', $payment, [
                    'quotation' => $quotation->quotation_number,
                    'amount' => $amount,
                    'status' => $payment->status,
                    'reference' => $reference,
                ]);

                return $payment;
            });
        } catch (UniqueConstraintViolationException $e) {
            /* Lost a race: the other request's row is the answer, or its reference is taken. */
            if ($repeat = $this->alreadyRecorded($quotation, $idempotencyKey)) {
                return $repeat;
            }

            if (str_contains($e->getMessage(), 'reference_key')) {
                throw new InvalidArgumentException('That payment reference has already been recorded.');
            }

            throw $e;
        }
    }

    /**
     * The payment an earlier send of this same form already recorded, if any.
     */
    public function alreadyRecorded(CompanyQuotation $quotation, ?string $idempotencyKey): ?Payment
    {
        if ($idempotencyKey === null) {
            return null;
        }

        $payment = Payment::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($payment && (int) $payment->company_quotation_id !== (int) $quotation->id) {
            throw new InvalidArgumentException('This form was already used for another bill. Reload the page and try again.');
        }

        return $payment;
    }

    /** Rows recorded before `reference_key` existed are matched on the reference itself. */
    private function assertNewReference(?string $reference): void
    {
        if ($reference === null) {
            return;
        }

        $taken = Payment::query()
            ->where('status', 'successful')
            ->whereRaw('LOWER(TRIM(transaction_id)) = ?', [mb_strtolower($reference)])
            ->exists();

        if ($taken) {
            throw new InvalidArgumentException('That payment reference has already been recorded.');
        }
    }

    private function assertWithinBalance(CompanyQuotation $quotation, float $amount): void
    {
        $balance = max(0.0, $this->ledger->reconcile($quotation->fresh())['balance']);

        if ($amount > $balance + CommercialLedgerService::TOLERANCE) {
            throw new InvalidArgumentException($balance > 0
                ? 'Only ₹'.number_format($balance, 2).' is still owed on this bill.'
                : 'Nothing is owed on this bill.');
        }
    }
}
