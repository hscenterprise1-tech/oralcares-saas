{{--
    What is being offered, as cards: a quotation is a proposal, so each line is
    something on offer rather than a row in a ledger. Same data as the item
    table.

    Expects: $items (objects or arrays with title, description, quantity,
    unit_price, discount, total, optionally item_type).
--}}
@use('App\Support\DocumentFormat', 'Fmt')
@php
    $kinds = ['package_base' => 'Package', 'additional_users' => 'Additional users', 'addon' => 'Add-on'];
@endphp
<div class="sec">What you get</div>
@forelse($items as $item)
    @php
        $quantity = (float) data_get($item, 'quantity');
        $discount = (float) (data_get($item, 'discount') ?? 0);
    @endphp
    <div class="offer">
        <table>
            <tr>
                <td>
                    @if($kind = $kinds[data_get($item, 'item_type')] ?? null)
                        <div class="item-kind">{{ $kind }}</div>
                    @endif
                    <div class="offer-title">{!! Fmt::text(data_get($item, 'title')) !!}</div>
                    @if(data_get($item, 'description'))
                        <div class="item-desc">{!! Fmt::text(data_get($item, 'description')) !!}</div>
                    @endif
                    @if($quantity != 1 || $discount > 0)
                        <div class="item-desc">{{ Fmt::plain($quantity) }} x {!! Fmt::inr(data_get($item, 'unit_price')) !!}@if($discount > 0), {!! Fmt::inr($discount) !!} off @endif</div>
                    @endif
                </td>
                <td class="r offer-amount">{!! Fmt::inr(data_get($item, 'total')) !!}</td>
            </tr>
        </table>
    </div>
@empty
    <div class="item-desc">No line items are recorded on this document.</div>
@endforelse
