@use('App\Support\DocumentFormat', 'Fmt')
@extends('crm.partials.document_layout', [
    'docKind' => 'proforma',
    'docType' => 'PROFORMA INVOICE',
    'docNumber' => $quotation->proforma_number,
    'docDate' => ['Issued', $quotation->proforma_issued_at],
    'pageTitle' => 'Proforma Invoice '.$quotation->proforma_number,
    'footerNote' => 'Proforma Invoice - not a Tax Invoice.',
    'pdfUrl' => ($forPdf ?? false) ? null : route('company.crm.quotations.proforma.pdf', $quotation),
])

@section('document')
    @include('crm.partials.document_summary', [
        'eyebrow' => 'Billed to',
        'partyName' => $quotation->lead->company_name ?? 'Client Organization',
        'partyLines' => $partyLines,
        'amountLabel' => 'Amount payable',
        'amount' => $balance,
        'chip' => 'Not a tax invoice',
    ])

    @include('crm.partials.document_facts', ['facts' => [
        ['Against quotation', $quotation->quotation_number.' (v'.$quotation->version.')'],
        ['Package', $quotation->companyPlan?->name],
        ['Billing', $quotation->billing_cycle?->label()],
        ['Prepared by', $quotation->preparedBy?->user?->name ?? 'OralCares Sales Team'],
    ]])

    {{-- A proforma is a request to pay, so it says what to do and what follows. --}}
    <table class="position steps">
        <tr>
            <td class="hi">
                <div class="k">Step 1</div>
                <div class="pv">{!! $balance > 0 ? 'Pay '.Fmt::inr($balance) : 'Payment received' !!}</div>
            </td>
            <td>
                <div class="k">Step 2</div>
                <div class="pv">We activate your account</div>
            </td>
            <td>
                <div class="k">Step 3</div>
                <div class="pv">Tax invoice and receipt follow</div>
            </td>
        </tr>
    </table>

    <div class="note">{{ config('commercial.proforma_note') }}</div>

    @include('crm.partials.document_items', ['items' => $quotation->items])

    <table class="split">
        <tr>
            <td class="left">
                @include('crm.partials.document_words', ['words' => $balance, 'wordsLabel' => 'Amount payable in words'])
                @include('crm.partials.document_payment', ['seller' => $seller])
            </td>
            <td class="right">
                @include('crm.partials.document_totals', [
                    'subtotal' => (float) $quotation->subtotal,
                    'discount' => (float) $quotation->discount,
                    'hasGst' => $quotation->hasGstBreakdown(),
                    'gstType' => $quotation->tax_type,
                    'gstRate' => (float) $quotation->gst_rate,
                    'cgst' => (float) $quotation->cgst_amount,
                    'sgst' => (float) $quotation->sgst_amount,
                    'igst' => (float) $quotation->igst_amount,
                    'taxableAmount' => (float) $quotation->taxable_amount,
                    'flatTax' => (float) $quotation->tax,
                    'inclusive' => (bool) $quotation->prices_include_gst,
                    'grandTotal' => (float) $quotation->grand_total,
                    'grandTotalLabel' => $received > 0 ? 'Proforma total' : 'Amount payable',
                    'after' => $received > 0 ? [['Received so far', $received, null], ['Balance due', $balance, 'due']] : [],
                ])
            </td>
        </tr>
    </table>

    @include('crm.partials.document_terms', ['quotation' => $quotation])
@endsection
