{{--
    The commercial terms. Each line appears only when the quotation actually
    carries it; the wording comes from the quotation's own columns, filled at
    creation from `config('commercial.default_terms')`, never written here.

    Expects: $quotation (a CompanyQuotation exposing valid_until, payment_terms,
    implementation_terms, support_terms, cancellation_terms, terms). Optional:
    $showValidity (false on paper where the offer is no longer open, an invoice).
--}}
@use('App\Support\DocumentFormat', 'Fmt')
@php
    $terms = array_filter([
        'Validity' => ($showValidity ?? true) && $quotation->valid_until ? Fmt::date($quotation->valid_until) : null,
        'Payment' => $quotation->payment_terms ?? null,
        'Implementation & setup' => $quotation->implementation_terms ?? null,
        'Support / AMC' => $quotation->support_terms ?? null,
        'Cancellation & refund' => $quotation->cancellation_terms ?? null,
        'Terms & conditions' => $quotation->terms ?? null,
    ]);
@endphp
@if(count($terms) > 0)
    <div class="sec">Commercial Terms</div>
    <table class="terms">
        @foreach($terms as $label => $value)
            <tr>
                <td class="tl">{{ $label }}</td>
                <td>{!! Fmt::points($value) !!}</td>
            </tr>
        @endforeach
    </table>
@endif
