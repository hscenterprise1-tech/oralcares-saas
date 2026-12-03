@use('App\Support\DocumentFormat', 'Fmt')
@extends('crm.partials.document_layout', [
    'docKind' => 'credit-note',
    'docType' => 'CREDIT NOTE',
    'docNumber' => $note->document_number,
    'docDate' => ['Issued', $note->paid_at],
    'pageTitle' => 'Credit Note '.$note->document_number,
    'footerNote' => 'Credit Note'.($invoice->seller_gstin ? ' - GSTIN '.$invoice->seller_gstin : ''),
    'pdfUrl' => ($forPdf ?? false) ? null : route('company.finance.invoices.credit-note.pdf', [$invoice, $note]),
])

{{--
    The credited amount is gross, so the tax inside it is worked out from the
    rate on the invoice it corrects, not recomputed from today's configuration.
--}}
@section('document')
    @include('crm.partials.document_summary', [
        'eyebrow' => 'Credited to',
        'partyName' => $quotation?->lead->company_name ?? 'Client Organization',
        'partyLines' => $partyLines,
        'amountLabel' => 'Amount credited',
        'amount' => $note->amount,
        'chip' => 'Against '.$invoice->invoice_number,
    ])

    @include('crm.partials.document_facts', ['facts' => [
        ['Against tax invoice', $invoice->invoice_number],
        ['Invoice date', $invoice->issued_at ? Fmt::date($invoice->issued_at) : null],
        ['Place of supply', $invoice->buyer_state],
    ]])

    {{-- A credit note is a correction, so it reads as one: what the invoice was, what is taken off, what it is worth now. --}}
    <table class="position">
        <tr>
            <td>
                <div class="k">Invoice was</div>
                <div class="pv">{!! Fmt::inr($invoice->final_amount) !!}</div>
            </td>
            <td class="hi">
                <div class="k">This credit takes off</div>
                <div class="pv">- {!! Fmt::inr($note->amount) !!}</div>
            </td>
            <td>
                <div class="k">Invoice is now worth</div>
                <div class="pv">{!! Fmt::inr($valueAfter) !!}</div>
            </td>
        </tr>
    </table>

    @if($note->reason)
        <div class="note"><b>Reason:</b> {!! Fmt::lines($note->reason) !!}</div>
    @endif

    <table class="split">
        <tr>
            <td class="left">
                @include('crm.partials.document_words', ['words' => $note->amount, 'wordsLabel' => 'Amount credited in words'])
            </td>
            <td class="right">
                @include('crm.partials.document_totals', [
                    'subtotal' => $taxable,
                    'subtotalLabel' => 'Value credited',
                    'discount' => 0.0,
                    'hasGst' => (bool) $invoice->tax_type,
                    'gstType' => $invoice->tax_type,
                    'gstRate' => (float) $invoice->gst_rate,
                    'cgst' => $cgst,
                    'sgst' => $sgst,
                    'igst' => $igst,
                    'taxableAmount' => $taxable,
                    'flatTax' => $tax,
                    'grandTotal' => (float) $note->amount,
                    'grandTotalLabel' => 'Total credited',
                ])
            </td>
        </tr>
    </table>

@endsection
