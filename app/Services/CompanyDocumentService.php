<?php

namespace App\Services;

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyQuotation;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\PayrollEntry;
use App\PaymentMethod;
use App\PayrollPeriodStatus;
use App\QuotationStatus;
use App\Support\DocumentFormat;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Illuminate\Http\Response;

/**
 * The paper the company puts in a customer's hands: quotation, proforma
 * invoice, tax invoice, payment receipt and credit note.
 *
 * Every document is one Blade template read two ways, as a page in the browser
 * and as a PDF, so the two can never disagree on a figure. This class is the
 * one place that prepares what a template shows and the one place that turns
 * it into a PDF, so the five documents are made the same way and read as one
 * family.
 */
class CompanyDocumentService
{
    /**
     * One colour per kind of document, so what a page is can be told before a
     * word of it is read. Everything else about the pages is shared.
     *
     * @var array<string, array{accent: string, tint: string, line: string}>
     */
    public const THEMES = [
        'quotation' => ['accent' => '#2F5FD0', 'tint' => '#EEF3FF', 'line' => '#CCDAFB'],
        'proforma' => ['accent' => '#6243C9', 'tint' => '#F3EFFF', 'line' => '#DACFFA'],
        'tax-invoice' => ['accent' => '#0A7181', 'tint' => '#E8F6F9', 'line' => '#BFE5EC'],
        'receipt' => ['accent' => '#0C7A42', 'tint' => '#EAF8F0', 'line' => '#BFE8D0'],
        'credit-note' => ['accent' => '#B23A1E', 'tint' => '#FDEFEB', 'line' => '#F5CDC2'],
        'payslip' => ['accent' => '#8A5A0B', 'tint' => '#FDF5E6', 'line' => '#F0DDB6'],
    ];

    /** The width of an A4 page in points, and the side margin every document keeps. */
    private const PAGE_SIDE = 44;

    public function __construct(private readonly CommercialLedgerService $ledger) {}

    /**
     * @return array<string, mixed>
     */
    public function quotation(CompanyQuotation $quotation): array
    {
        $quotation->loadMissing(['lead', 'preparedBy.user', 'items', 'companyPlan']);

        return [
            'quotation' => $quotation,
            'seller' => Organization::provider(),
            'partyLines' => $this->partyLines($quotation->lead),
            'chip' => $this->quotationChip($quotation),
        ];
    }

    /**
     * A proforma is the quotation's own figures asked for as money, less
     * anything already received against it.
     *
     * @return array<string, mixed>
     */
    public function proforma(CompanyQuotation $quotation): array
    {
        $position = $this->ledger->reconcile($quotation);

        return $this->quotation($quotation) + [
            'received' => max(0.0, (float) $position['settled']),
            'balance' => max(0.0, (float) $position['balance']),
        ];
    }

    /**
     * Every figure on a tax invoice is read from the invoice's own snapshot,
     * not the live quotation: it is a record of what was true the day it was
     * issued.
     *
     * @return array<string, mixed>
     */
    public function taxInvoice(CommercialInvoice $invoice): array
    {
        $invoice->loadMissing(['quotation.lead', 'quotation.items', 'quotation.preparedBy.user']);
        $quotation = $invoice->quotation;

        $received = $quotation
            ? Payment::query()
                ->where('company_quotation_id', $quotation->id)
                ->where('status', 'successful')
                ->with('ledgerEntry')
                ->orderBy('id')
                ->get()
                ->map(fn (Payment $payment) => [
                    'date' => $payment->ledgerEntry?->paid_at ?? $payment->created_at,
                    'receipt' => $payment->ledgerEntry?->receipt_number,
                    'method' => $this->methodLabel($payment->gateway),
                    'reference' => $payment->transaction_id,
                    'amount' => (float) $payment->amount,
                ])
                ->all()
            : [];

        $reversals = $invoice->payments()
            ->whereIn('payment_type', [CommercialPayment::TYPE_REFUND, CommercialPayment::TYPE_CREDIT_NOTE])
            ->orderBy('id')
            ->get()
            ->map(fn (CommercialPayment $row) => [
                'kind' => $row->payment_type === CommercialPayment::TYPE_CREDIT_NOTE ? 'Credit note' : 'Refund',
                'date' => $row->paid_at,
                'number' => $row->document_number,
                'reason' => $row->reason,
                'amount' => (float) $row->amount,
            ])
            ->all();

        return [
            'invoice' => $invoice,
            'quotation' => $quotation,
            'seller' => Organization::provider(),
            'partyLines' => $this->partyLines($quotation?->lead, $invoice->buyer_gstin, $invoice->buyer_state),
            'chip' => $this->invoiceChip($invoice),
            'received' => $received,
            'reversals' => $reversals,
            'isSettled' => in_array($invoice->status, ['paid', 'partially_refunded', 'refunded', 'credited'], true),
        ];
    }

    /**
     * A receipt records one payment, and says where the account stood once it
     * was in: what had been received by then and what was still to come.
     *
     * @return array<string, mixed>
     */
    public function receipt(CompanyQuotation $quotation, Payment $payment): array
    {
        $payment->loadMissing('ledgerEntry.invoice');
        $quotation->loadMissing('lead');

        $receivedByThen = (float) Payment::query()
            ->where('company_quotation_id', $quotation->id)
            ->where('status', 'successful')
            ->where('id', '<=', $payment->id)
            ->sum('amount');

        return [
            'payment' => $payment,
            'ledgerEntry' => $payment->ledgerEntry,
            'quotation' => $quotation,
            'seller' => Organization::provider(),
            'partyLines' => $this->partyLines($quotation->lead),
            'methodLabel' => $this->methodLabel($payment->ledgerEntry?->payment_method ?? $payment->gateway),
            'receivedByThen' => $receivedByThen,
            'balanceAfter' => max(0.0, round((float) $quotation->grand_total - $receivedByThen, 2)),
        ];
    }

    /**
     * The credited amount is gross, so the tax inside it is worked out at the
     * rate on the invoice it corrects, not recomputed from today's settings.
     *
     * @return array<string, mixed>
     */
    public function creditNote(CommercialInvoice $invoice, CommercialPayment $note): array
    {
        $invoice->loadMissing('quotation.lead');

        $gross = (float) $note->amount;
        $rate = (float) $invoice->gst_rate;
        $taxable = $rate > 0 ? round($gross / (1 + $rate / 100), 2) : $gross;
        $tax = round($gross - $taxable, 2);
        $isIgst = $invoice->tax_type === 'igst';

        return [
            'invoice' => $invoice,
            'note' => $note,
            'quotation' => $invoice->quotation,
            'seller' => Organization::provider(),
            'partyLines' => $this->partyLines($invoice->quotation?->lead, $invoice->buyer_gstin, $invoice->buyer_state),
            'valueAfter' => max(0.0, round((float) $invoice->final_amount - (float) $invoice->payments()
                ->where('payment_type', CommercialPayment::TYPE_CREDIT_NOTE)
                ->where('id', '<=', $note->id ?? PHP_INT_MAX)
                ->sum('amount'), 2)),
            'taxable' => $taxable,
            'tax' => $tax,
            'igst' => $isIgst ? $tax : 0.0,
            'cgst' => $isIgst ? 0.0 : round($tax / 2, 2),
            'sgst' => $isIgst ? 0.0 : round($tax - round($tax / 2, 2), 2),
        ];
    }

    /**
     * A payslip is printed from what the run wrote down, never from the
     * employee's arrangement as it stands today.
     */
    public function payslipPdf(PayrollEntry $entry): Response
    {
        $entry->loadMissing(['lines', 'period']);
        $period = $entry->period;
        $number = $period->code.'-'.$entry->employee_code;

        return $this->pdf('crm.payslip_printable', [
            'entry' => $entry,
            'period' => $period,
            'number' => $number,
            'seller' => Organization::provider(),
            /* A run still being prepared can change, and the paper has to say so. */
            'isFinal' => in_array($period->status, [PayrollPeriodStatus::Approved, PayrollPeriodStatus::Locked, PayrollPeriodStatus::Paid], true),
        ], $this->filename($number, "payslip-{$entry->id}"), "Payslip {$number}", $number);
    }

    /**
     * The PDF of a document: A4, the document's number and the page count on
     * every page, and its own name in the file's properties.
     *
     * @param  array<string, mixed>  $data
     */
    public function pdf(string $view, array $data, string $filename, string $title, string $number): Response
    {
        $pdf = Pdf::loadView($view, $data + ['forPdf' => true])
            ->setPaper('a4')
            ->setOption(['enable_font_subsetting' => true]);

        $pdf->render();
        $this->finish($pdf->getDomPDF(), $title, $number, $data['seller'] ?? null);

        return $pdf->stream($filename);
    }

    /**
     * The file name a document is saved under: its number, with nothing a file
     * system dislikes, and an optional suffix such as the quotation's version.
     */
    public function filename(?string $number, string $fallback, string $suffix = ''): string
    {
        return (preg_replace('/[^A-Za-z0-9\-_]/', '', (string) $number) ?: $fallback).$suffix.'.pdf';
    }

    private function finish(Dompdf $dompdf, string $title, string $number, ?Organization $seller): void
    {
        $dompdf->add_info('Title', $title);
        $dompdf->add_info('Author', $seller?->legal_name ?: ($seller?->name ?: 'OralCares'));
        $dompdf->add_info('Creator', 'OralCares');

        $font = $dompdf->getFontMetrics()->getFont('Helvetica');

        $dompdf->getCanvas()->page_script(function (int $page, int $pages, Canvas $canvas, FontMetrics $metrics) use ($font, $number) {
            $label = "{$number}   ·   Page {$page} of {$pages}";
            $size = 7.5;
            $x = $canvas->get_width() - self::PAGE_SIDE - $metrics->getTextWidth($label, $font, $size);

            $canvas->text($x, $canvas->get_height() - 41, $label, $font, $size, [0.54, 0.58, 0.65]);
        });
    }

    /**
     * Who a document is for, a line each, as plain text for the template to set.
     *
     * @return list<string>
     */
    private function partyLines(?Lead $lead, ?string $gstin = null, ?string $state = null): array
    {
        $taxId = $gstin ?: $lead?->gstin;

        // Without a GSTIN the state stands alone, so it is left out when the address has already said it.
        $stateAlreadyShown = ! $taxId && $state && strcasecmp(trim($state), trim((string) $lead?->state)) === 0;

        $lines = [
            $lead?->contact_name,
            collect([$lead?->email, $lead?->phone])->filter()->implode('  ·  '),
            collect([$lead?->address, $lead?->city, $lead?->state, $lead?->postal_code])->filter()->implode(', '),
            collect([$taxId ? 'GSTIN '.$taxId : null, $stateAlreadyShown ? null : $state])->filter()->implode('  ·  '),
        ];

        return array_values(array_filter($lines, fn (?string $line) => $line !== null && $line !== ''));
    }

    /** A quotation's one-glance standing, written for the customer who reads it. */
    private function quotationChip(CompanyQuotation $quotation): string
    {
        $status = $quotation->status instanceof QuotationStatus ? $quotation->status : QuotationStatus::tryFrom((string) $quotation->status);
        $validUntil = $quotation->valid_until;
        $lapsed = $validUntil !== null && $validUntil->lt(today());

        return match (true) {
            $status === QuotationStatus::Draft => 'Draft - not sent yet',
            in_array($status, [QuotationStatus::Approved, QuotationStatus::Converted], true) => 'Accepted'.($quotation->approved_at ? ' '.DocumentFormat::date($quotation->approved_at) : ''),
            $status === QuotationStatus::Rejected => 'Declined',
            $status === QuotationStatus::Superseded => 'Replaced by a newer version',
            $status === QuotationStatus::Expired || $lapsed => 'Expired '.DocumentFormat::date($validUntil),
            $validUntil !== null => 'Valid till '.DocumentFormat::date($validUntil),
            default => 'Open for acceptance',
        };
    }

    private function invoiceChip(CommercialInvoice $invoice): string
    {
        return match ($invoice->status) {
            'paid' => 'Paid'.($invoice->paid_at ? ' '.DocumentFormat::date($invoice->paid_at) : ''),
            'partially_refunded' => 'Partly refunded',
            'refunded' => 'Refunded',
            'credited' => 'Credited',
            'cancelled', 'void' => 'Cancelled',
            'draft' => 'Draft',
            default => $invoice->due_date ? 'Due '.DocumentFormat::date($invoice->due_date) : 'Payment due',
        };
    }

    private function methodLabel(?string $method): string
    {
        if ($method === null || $method === '' || $method === 'unknown') {
            return 'Not recorded';
        }

        return PaymentMethod::tryFrom($method)?->label() ?? ucwords(str_replace('_', ' ', $method));
    }
}
