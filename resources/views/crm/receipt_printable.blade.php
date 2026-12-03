@use('App\Support\DocumentFormat', 'Fmt')
@extends('crm.partials.document_layout', [
    'docKind' => 'receipt',
    'docType' => 'PAYMENT RECEIPT',
    'docNumber' => $ledgerEntry->receipt_number,
    'docDate' => ['Received', $ledgerEntry->paid_at],
    'pageTitle' => 'Receipt '.$ledgerEntry->receipt_number,
    'footerNote' => 'This receipt confirms a successful payment only.',
    'pdfUrl' => ($forPdf ?? false) ? null : route('company.crm.quotations.payments.receipt.pdf', [$quotation, $payment]),
])

{{-- A receipt is one moment, so it is laid out as one: a tick, the amount, who paid, then the details on a ticket. --}}
@section('document')
    <div class="receipt-top">
        <div class="tick"><span class="uni">✓</span></div>
        <div class="receipt-title">Payment received</div>
        <div class="receipt-amount">{!! Fmt::inr($ledgerEntry->amount) !!}</div>
        <div class="receipt-from">from <b>{!! Fmt::text($quotation->lead->company_name ?? 'Client Organization') !!}</b></div>
        <div><span class="chip">{{ Fmt::date($ledgerEntry->paid_at) }}</span></div>
    </div>

    <div class="ticket">
        <table>
            @foreach([
                ['Paid by', $methodLabel],
                ['Reference', $ledgerEntry->transaction_reference],
                ['Against quotation', $quotation->quotation_number.' (v'.$quotation->version.')'],
                ['Tax invoice', $ledgerEntry->invoice?->invoice_number],
                ['Customer contact', $partyLines[0] ?? null],
            ] as [$label, $value])
                @if($value)
                    <tr>
                        <td class="tk">{{ $label }}</td>
                        <td class="tv">{!! Fmt::text($value) !!}</td>
                    </tr>
                @endif
            @endforeach
        </table>
    </div>

    <table class="position">
        <tr>
            <td>
                <div class="k">Quotation total</div>
                <div class="pv">{!! Fmt::inr($quotation->grand_total) !!}</div>
            </td>
            <td>
                <div class="k">Received to date</div>
                <div class="pv">{!! Fmt::inr($receivedByThen) !!}</div>
            </td>
            <td class="hi">
                <div class="k">{{ $balanceAfter > 0 ? 'Balance still to pay' : 'Balance' }}</div>
                <div class="pv">{!! Fmt::inr($balanceAfter) !!}</div>
            </td>
        </tr>
    </table>

    @include('crm.partials.document_words', ['words' => $ledgerEntry->amount, 'wordsLabel' => 'Amount received in words'])
@endsection
