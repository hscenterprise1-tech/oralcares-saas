{{--
    The sums: subtotal down to the total, with GST broken out wherever it can
    be and never made up where it cannot.

    Expects: $subtotal, $discount (0 if none), $hasGst, $gstType ('cgst_sgst' or
    'igst', read only when $hasGst), $gstRate, $cgst, $sgst, $igst,
    $taxableAmount, $flatTax (read only when !$hasGst), $grandTotal.
    Optional: $subtotalLabel, $discountLabel, $grandTotalLabel, and $after (a
    list of [label, amount, 'due'|null] printed under the total, e.g. what has
    been received and what is still owed).
--}}
@use('App\Support\DocumentFormat', 'Fmt')
@php
    $subtotalLabel = $subtotalLabel ?? 'Subtotal';
    $discountLabel = $discountLabel ?? 'Discount';
    $grandTotalLabel = $grandTotalLabel ?? 'Total';
    $after = $after ?? [];
@endphp
<table class="totals">
    <tr>
        <td>{{ $subtotalLabel }}</td>
        <td class="v">{!! Fmt::inr($subtotal) !!}</td>
    </tr>
    @if($discount > 0)
        <tr class="minus">
            <td>{{ $discountLabel }}</td>
            <td class="v">- {!! Fmt::inr($discount) !!}</td>
        </tr>
    @endif
    @if($hasGst)
        @if($discount > 0)
            <tr>
                <td>Taxable value</td>
                <td class="v">{!! Fmt::inr($taxableAmount) !!}</td>
            </tr>
        @endif
        @if($gstType === 'igst')
            <tr class="tax">
                <td>IGST @ {{ Fmt::plain($gstRate) }}%</td>
                <td class="v">{!! Fmt::inr($igst) !!}</td>
            </tr>
        @else
            <tr class="tax">
                <td>CGST @ {{ Fmt::plain($gstRate / 2) }}%</td>
                <td class="v">{!! Fmt::inr($cgst) !!}</td>
            </tr>
            <tr class="tax">
                <td>SGST @ {{ Fmt::plain($gstRate / 2) }}%</td>
                <td class="v">{!! Fmt::inr($sgst) !!}</td>
            </tr>
        @endif
    @else
        {{-- A quotation raised before GST was split out, or whose states could not be resolved: one honest figure, not an invented breakdown. --}}
        <tr class="tax">
            <td>Estimated Tax</td>
            <td class="v">{!! Fmt::inr($flatTax) !!}</td>
        </tr>
    @endif
</table>

<div class="grand">
    <table>
        <tr>
            <td class="gl">{{ $grandTotalLabel }}</td>
            <td class="gv">{!! Fmt::inr($grandTotal) !!}</td>
        </tr>
    </table>
</div>

@if(count($after) > 0)
    <table class="after" style="margin-top: 6pt;">
        @foreach($after as [$label, $amount, $tone])
            <tr class="{{ $tone }}">
                <td>{{ $label }}</td>
                <td class="v">{!! Fmt::inr($amount) !!}</td>
            </tr>
        @endforeach
    </table>
@endif
