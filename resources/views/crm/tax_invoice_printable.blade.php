@use('App\Support\DocumentFormat', 'Fmt')
@extends('crm.partials.document_layout', [
    'docKind' => 'tax-invoice',
    'docType' => 'TAX INVOICE',
    'docNumber' => $invoice->invoice_number,
    'docDate' => ['Issued', $invoice->issued_at],
    'pageTitle' => 'Tax Invoice '.$invoice->invoice_number,
    'footerNote' => 'Tax Invoice'.($invoice->seller_gstin ? ' - GSTIN '.$invoice->seller_gstin : ''),
    'pdfUrl' => ($forPdf ?? false) || ! $quotation ? null : route('company.crm.quotations.tax-invoice.pdf', $quotation),
])

{{--
    Every figure below is read from the invoice's own snapshotted columns, not
    the live quotation: a tax invoice is a record of what was true the moment
    it was issued.
--}}
@section('document')
    @include('crm.partials.document_summary', [
        'eyebrow' => 'Billed to',
        'partyName' => $quotation?->lead->company_name ?? 'Client Organization',
        'partyLines' => $partyLines,
        'amountLabel' => 'Invoice total',
        'amount' => $invoice->final_amount,
        'chip' => $chip,
    ])

    @include('crm.partials.document_facts', ['facts' => [
        ['Against quotation', $quotation ? $quotation->quotation_number.' (v'.$quotation->version.')' : null],
        ['Place of supply', $invoice->buyer_state],
        ['Due date', $isSettled ? null : Fmt::date($invoice->due_date, '')],
        ['Prepared by', $quotation?->preparedBy?->user?->name],
    ]])

    {{-- An invoice is read for one thing: what was billed, what has come in, what is still owed. --}}
    @php
        $receivedTotal = (float) collect($received)->sum('amount');
        $stillDue = max(0.0, round((float) $invoice->final_amount - $receivedTotal, 2));
    @endphp
    <table class="position">
        <tr>
            <td>
                <div class="k">Billed</div>
                <div class="pv">{!! Fmt::inr($invoice->final_amount) !!}</div>
            </td>
            <td>
                <div class="k">Received</div>
                <div class="pv">{!! Fmt::inr($receivedTotal) !!}</div>
            </td>
            <td class="hi">
                <div class="k">{{ $stillDue > 0 ? 'Still to pay' : 'Settled' }}</div>
                <div class="pv">{!! $stillDue > 0 ? Fmt::inr($stillDue) : 'Paid in full' !!}</div>
            </td>
        </tr>
    </table>

    <div class="note">{{ config('commercial.tax_invoice_note') }}</div>

    @if($quotation)
        @include('crm.partials.document_items', ['items' => $quotation->items])
    @endif

    <table class="split">
        <tr>
            <td class="left">
                @include('crm.partials.document_words', ['words' => $invoice->final_amount])
                @unless($isSettled)
                    @include('crm.partials.document_payment', ['seller' => $seller])
                @endunless
            </td>
            <td class="right">
                @include('crm.partials.document_totals', [
                    'subtotal' => (float) $invoice->amount,
                    'discount' => (float) $invoice->discount_amount,
                    'hasGst' => (bool) $invoice->tax_type,
                    'gstType' => $invoice->tax_type,
                    'gstRate' => (float) $invoice->gst_rate,
                    'cgst' => (float) $invoice->cgst_amount,
                    'sgst' => (float) $invoice->sgst_amount,
                    'igst' => (float) $invoice->igst_amount,
                    'taxableAmount' => (float) $invoice->taxable_amount,
                    'flatTax' => (float) $invoice->tax_amount,
                    'inclusive' => (bool) $quotation?->prices_include_gst,
                    'grandTotal' => (float) $invoice->final_amount,
                    'grandTotalLabel' => 'Invoice total',
                ])
            </td>
        </tr>
    </table>

    @if(count($received) > 0)
        <div class="sec">Payments received</div>
        <table class="ledger stack">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Receipt</th>
                    <th>Method</th>
                    <th>Reference</th>
                    <th class="num">Amount (<span class="rs">₹</span>)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($received as $row)
                    <tr>
                        <td data-label="Date">{{ Fmt::date($row['date']) }}</td>
                        <td data-label="Receipt">{{ $row['receipt'] ?? '-' }}</td>
                        <td data-label="Method">{{ $row['method'] }}</td>
                        <td data-label="Reference">{!! Fmt::text($row['reference'] ?: '-') !!}</td>
                        <td class="num" data-label="Amount (₹)">{{ Fmt::money($row['amount']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if(count($reversals) > 0)
        <div class="sec">Refunds and credit notes</div>
        <table class="ledger stack">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Number</th>
                    <th>Reason</th>
                    <th class="num">Amount (<span class="rs">₹</span>)</th>
                </tr>
            </thead>
            <tbody>
                @foreach($reversals as $row)
                    <tr>
                        <td data-label="Date">{{ Fmt::date($row['date']) }}</td>
                        <td data-label="Type">{{ $row['kind'] }}</td>
                        <td data-label="Number">{{ $row['number'] ?? '-' }}</td>
                        <td data-label="Reason">{!! Fmt::text($row['reason'] ?: '-') !!}</td>
                        <td class="num" data-label="Amount (₹)">{{ Fmt::money($row['amount']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($quotation)
        @include('crm.partials.document_terms', ['quotation' => $quotation, 'showValidity' => false])
    @endif

@endsection
