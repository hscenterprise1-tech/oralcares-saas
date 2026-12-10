@use('App\Support\DocumentFormat', 'Fmt')
@extends('crm.partials.document_layout', [
    'docKind' => 'quotation',
    'docType' => 'QUOTATION',
    'docNumber' => $quotation->quotation_number,
    'docDate' => ['Date', $quotation->created_at],
    'pageTitle' => 'Quotation '.$quotation->quotation_number.' (v'.$quotation->version.')',
    'footerNote' => 'This quotation is confidential and intended solely for the named recipient.',
    'pdfUrl' => ($forPdf ?? false) ? null : route('company.crm.quotations.pdf', $quotation),
])

{{--
    Notes on a quotation are the rep's own ("Internal. Not shown to the
    customer", says the form that writes them), so they are never printed here.
--}}
@section('document')
    @include('crm.partials.document_summary', [
        'eyebrow' => 'Prepared for',
        'partyName' => $quotation->lead->company_name ?? 'Prospective Client',
        'partyLines' => $partyLines,
        'amountLabel' => 'Quoted total',
        'amount' => $quotation->grand_total,
        'chip' => $chip,
    ])

    @include('crm.partials.document_facts', ['facts' => [
        ['Valid until', $quotation->valid_until ? Fmt::date($quotation->valid_until) : 'Not specified'],
        ['Version', 'v'.$quotation->version],
        ['Package', $quotation->companyPlan?->name],
        ['Billing', $quotation->billing_cycle?->label()],
        ['Sent', $quotation->sent_at ? Fmt::date($quotation->sent_at) : null],
        ['Prepared by', $quotation->preparedBy?->user?->name ?? 'OralCares Sales Team'],
    ]])

    @include('crm.partials.document_cards', ['items' => $quotation->items])

    <table class="split">
        <tr>
            <td class="left">
                @include('crm.partials.document_words', ['words' => $quotation->grand_total])
                @include('crm.partials.document_payment', ['seller' => $seller])
            </td>
            <td class="right">
                @include('crm.partials.document_totals', [
                    'subtotal' => (float) $quotation->subtotal,
                    'discount' => (float) $quotation->discount,
                    'discountLabel' => 'Discount'.($quotation->discount_type === 'percentage' && $quotation->discount_value ? ' ('.Fmt::plain($quotation->discount_value).'%)' : ''),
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
                    'grandTotalLabel' => 'Grand total',
                ])
            </td>
        </tr>
    </table>

    @include('crm.partials.document_terms', ['quotation' => $quotation])
@endsection
