{{--
    The line-item table. Package, extra users, add-ons and custom lines all
    read the same way; `item_type` earns only a small label above the title, so
    a reader can see what generated the line and never a different row style.
    The discount column appears only when some line carries a discount.

    Expects: $items (objects or arrays carrying title, description, quantity,
    unit_price, discount, total and optionally item_type).
--}}
@use('App\Support\DocumentFormat', 'Fmt')
@php
    $kinds = [
        'package_base' => 'Package',
        'additional_users' => 'Additional users',
        'addon' => 'Add-on',
    ];

    $rows = collect($items)->map(fn ($item) => [
        'kind' => $kinds[data_get($item, 'item_type')] ?? null,
        'title' => data_get($item, 'title'),
        'description' => data_get($item, 'description'),
        'quantity' => data_get($item, 'quantity'),
        'unit_price' => (float) data_get($item, 'unit_price'),
        'discount' => (float) (data_get($item, 'discount') ?? 0),
        'total' => (float) data_get($item, 'total'),
    ]);

    $hasDiscount = $rows->contains(fn ($row) => $row['discount'] > 0);
    $columns = $hasDiscount ? 6 : 5;
@endphp
{{-- `stack` and the data-labels are for a phone screen only; the PDF engine ignores both. --}}
<table class="items stack">
    <thead>
        <tr>
            <th class="n">#</th>
            <th>Description</th>
            <th class="num">Qty</th>
            <th class="num">Rate (<span class="rs">₹</span>)</th>
            @if($hasDiscount)
                <th class="num">Discount (<span class="rs">₹</span>)</th>
            @endif
            <th class="num">Amount (<span class="rs">₹</span>)</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                <td class="n">{{ $loop->iteration }}</td>
                <td>
                    @if($row['kind'])
                        <div class="item-kind">{{ $row['kind'] }}</div>
                    @endif
                    <div class="item-title">{!! Fmt::text($row['title']) !!}</div>
                    @if($row['description'])
                        <div class="item-desc">{!! Fmt::text($row['description']) !!}</div>
                    @endif
                </td>
                <td class="num" data-label="Qty">{{ Fmt::plain($row['quantity']) }}</td>
                <td class="num" data-label="Rate (₹)">{{ Fmt::money($row['unit_price']) }}</td>
                @if($hasDiscount)
                    <td class="num" data-label="Discount (₹)">{{ $row['discount'] > 0 ? Fmt::money($row['discount']) : '-' }}</td>
                @endif
                <td class="num" data-label="Amount (₹)">{{ Fmt::money($row['total']) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ $columns }}" style="text-align: center; color: #8A93A6; padding: 18pt;">No line items are recorded on this document.</td>
            </tr>
        @endforelse
    </tbody>
</table>
