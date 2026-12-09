<?php

namespace App\Services\Finance;

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Services\CommercialLedgerService;
use App\Services\Numbering\CompanyInvoiceNumbers;
use App\Services\Provisioning\ClinicProvisioning;
use App\Services\Security\SecurityAudit;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Handing money back, and correcting an invoice.
 *
 * A refund and a credit note are different acts. A refund moves money out and is
 * limited by what the customer has actually paid on the invoice. A credit note
 * is a tax document that reduces what the invoice is worth, is limited by what
 * is left of its value, and moves nothing — whether a refund follows is a
 * separate decision. Neither can exceed its limit, both are serialised on the
 * invoice row so two people cannot both spend the same rupees, and both are
 * written to the audit trail with who and why.
 */
class CommercialReversalService
{
    public const TOLERANCE = 0.01;

    /** @var list<string> */
    public const REFUND_METHODS = ['bank_transfer', 'upi', 'cash', 'cheque', 'manually_recorded'];

    public function __construct(
        protected CompanyInvoiceNumbers $numbers,
        protected SecurityAudit $audit,
        protected CommercialLedgerService $ledger,
    ) {}

    /**
     * What the customer has paid on this invoice, less what has gone back.
     */
    public function netPaid(CommercialInvoice $invoice): float
    {
        return round((float) $invoice->payments()->sum(CommercialPayment::netExpression()), 2);
    }

    /**
     * What is left of the invoice's value after credit notes.
     */
    public function creditable(CommercialInvoice $invoice): float
    {
        $credited = (float) $invoice->payments()->where('payment_type', CommercialPayment::TYPE_CREDIT_NOTE)->sum('amount');

        return round(max(0.0, (float) $invoice->final_amount - $credited), 2);
    }

    public function refund(CommercialInvoice $invoice, float $amount, string $reason, string $method, ?string $reference, User $actor): CommercialPayment
    {
        $this->assertReason($reason);

        if (! in_array($method, self::REFUND_METHODS, true)) {
            throw new InvalidArgumentException('Choose how the money was returned.');
        }

        return DB::transaction(function () use ($invoice, $amount, $reason, $method, $reference, $actor) {
            $locked = CommercialInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $paid = $this->netPaid($locked);

            $this->assertAmount($amount, $paid, 'paid on this invoice and not yet returned');

            $refund = CommercialPayment::create([
                'clinic_id' => $locked->clinic_id,
                'commercial_invoice_id' => $locked->id,
                'amount' => $amount,
                'payment_method' => $method,
                'payment_type' => CommercialPayment::TYPE_REFUND,
                'transaction_reference' => $reference,
                'reason' => $reason,
                'recorded_by' => $actor->id,
                'paid_at' => now(),
            ]);

            $this->settleStatus($locked);

            $this->audit->record('finance.refund_recorded', $locked, [
                'amount' => $amount,
                'method' => $method,
                'reason' => $reason,
                'net_paid_after' => round($paid - $amount, 2),
            ]);

            return $refund;
        });
    }

    public function creditNote(CommercialInvoice $invoice, float $amount, string $reason, User $actor): CommercialPayment
    {
        $this->assertReason($reason);

        $provider = Organization::provider()
            ?? throw new InvalidArgumentException('There is no provider organisation to issue a credit note number for.');

        return DB::transaction(function () use ($invoice, $amount, $reason, $actor, $provider) {
            $locked = CommercialInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $creditable = $this->creditable($locked);

            $this->assertAmount($amount, $creditable, 'left on this invoice to credit');

            $note = CommercialPayment::create([
                'clinic_id' => $locked->clinic_id,
                'commercial_invoice_id' => $locked->id,
                'amount' => $amount,
                'payment_method' => CommercialPayment::TYPE_CREDIT_NOTE,
                'payment_type' => CommercialPayment::TYPE_CREDIT_NOTE,
                'reason' => $reason,
                'recorded_by' => $actor->id,
                'document_number' => $this->numbers->nextCreditNote($provider),
                'paid_at' => now(),
            ]);

            $this->settleStatus($locked);

            $this->audit->record('finance.credit_note_issued', $locked, [
                'amount' => $amount,
                'credit_note' => $note->document_number,
                'reason' => $reason,
                'creditable_after' => round($creditable - $amount, 2),
            ]);

            return $note;
        });
    }

    /**
     * Take back a payment that was recorded in error.
     *
     * Nothing is deleted or rewritten: the payment is marked void with who and
     * why, and the ledger gains a second row that cancels the first, dated the
     * day of the correction. Money that really moved is refunded, not voided.
     */
    public function void(Payment $payment, string $reason, User $actor): Payment
    {
        $this->assertReason($reason);

        return DB::transaction(function () use ($payment, $reason, $actor) {
            $quotation = $payment->company_quotation_id
                ? CompanyQuotation::query()->withoutGlobalScopes()->lockForUpdate()->find($payment->company_quotation_id)
                : null;

            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status !== 'successful') {
                throw new InvalidArgumentException('Only a settled payment that has not been voided can be voided.');
            }

            if (! empty($locked->metadata['gateway_payment_id'])) {
                throw new InvalidArgumentException('This money came through the payment gateway. Refund it instead.');
            }

            $invoice = $quotation ? CommercialInvoice::query()->lockForUpdate()->where('company_quotation_id', $quotation->id)->first() : null;

            if ($invoice && $invoice->payments()->whereIn('payment_type', [CommercialPayment::TYPE_REFUND, CommercialPayment::TYPE_CREDIT_NOTE])->exists()) {
                throw new InvalidArgumentException('This invoice already has a refund or credit note, so its payments can no longer be voided.');
            }

            /*
             * What the void means for the deal's clinic, decided in this same transaction. It may
             * refuse (a clinic being built, or already built by this deal) or cancel a run that
             * has built nothing. The deal itself stays Won and is never marked Lost.
             */
            $provisioning = 'none';

            if ($quotation?->lead_id && ($lead = Lead::withoutGlobalScopes()->find($quotation->lead_id))) {
                try {
                    $provisioning = app(ClinicProvisioning::class)->settleForVoid($lead, $actor);
                } catch (DomainException $e) {
                    throw new InvalidArgumentException($e->getMessage());
                }
            }

            $locked->forceFill([
                'status' => 'voided',
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
                'reference_key' => null,
            ])->save();

            if ($entry = CommercialPayment::query()->where('payment_id', $locked->id)->first()) {
                CommercialPayment::create([
                    'clinic_id' => $entry->clinic_id,
                    'commercial_invoice_id' => $entry->commercial_invoice_id,
                    'reverses_id' => $entry->id,
                    'amount' => $entry->amount,
                    'payment_method' => $entry->payment_method,
                    'payment_type' => CommercialPayment::TYPE_VOID,
                    'transaction_reference' => $entry->transaction_reference,
                    'reason' => $reason,
                    'recorded_by' => $actor->id,
                    'paid_at' => now(),
                ]);
            }

            if ($quotation) {
                $this->reopenOrRaiseInvoice($quotation, $invoice);
            }

            $this->audit->record('finance.payment_voided', $locked, [
                'amount' => (float) $locked->amount,
                'quotation' => $quotation?->quotation_number,
                'reference' => $locked->transaction_id,
                'reason' => $reason,
                'provisioning' => $provisioning,
            ]);

            return $locked;
        });
    }

    /**
     * After a void the bill is either short again, so its invoice is owed, or it
     * was paid twice and is now exactly paid, so it can be invoiced.
     */
    private function reopenOrRaiseInvoice(CompanyQuotation $quotation, ?CommercialInvoice $invoice): void
    {
        $state = $this->ledger->reconcile($quotation)['state'];

        if ($state === CommercialLedgerService::PAID) {
            $this->ledger->generateInvoice($quotation);

            return;
        }

        if ($state !== CommercialLedgerService::OVERPAID) {
            $invoice?->update(['status' => 'issued', 'paid_at' => null]);
        }
    }

    /**
     * Bring the invoice status in line with what has happened to it.
     *
     * Only a paid-up invoice moves: an unpaid one is still owed, and a credit
     * note against it does not turn it into anything else.
     */
    private function settleStatus(CommercialInvoice $invoice): void
    {
        if (! in_array($invoice->status, ['paid', 'partially_refunded', 'refunded', 'credited'], true)) {
            return;
        }

        $refunded = (float) $invoice->payments()->where('payment_type', CommercialPayment::TYPE_REFUND)->sum('amount');
        $creditable = $this->creditable($invoice);

        $status = match (true) {
            $creditable <= self::TOLERANCE => 'credited',
            $refunded <= self::TOLERANCE => 'paid',
            $this->netPaid($invoice) <= self::TOLERANCE => 'refunded',
            default => 'partially_refunded',
        };

        $invoice->update(['status' => $status]);
    }

    private function assertReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidArgumentException('Say why, in a few words. It is kept on the record.');
        }
    }

    private function assertAmount(float $amount, float $limit, string $what): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('The amount has to be more than zero.');
        }

        if ($amount > $limit + self::TOLERANCE) {
            throw new InvalidArgumentException('Only ₹'.number_format($limit, 2).' is '.$what.'.');
        }
    }
}
