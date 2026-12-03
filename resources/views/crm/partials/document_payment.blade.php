{{--
    Where to send the money. Printed only when the company has actually set up a
    UPI id or a bank account, never as a placeholder.

    Expects: $seller (?Organization).
--}}
@use('App\Support\DocumentFormat', 'Fmt')
@if($seller && ($seller->upi_id || $seller->bank_account_number))
    <div class="pay">
        <div class="eyebrow" style="margin-bottom: 4pt;">Payment Instructions</div>
        <table>
            @if($seller->upi_id)
                <tr><td class="pl">UPI ID</td><td class="pv">{!! Fmt::text($seller->upi_id) !!}</td></tr>
            @endif
            @if($seller->bank_account_number)
                <tr><td class="pl">Account name</td><td class="pv">{!! Fmt::text($seller->bank_account_name ?? $seller->legal_name ?? $seller->name) !!}</td></tr>
                <tr><td class="pl">Account number</td><td class="pv">{!! Fmt::text($seller->bank_account_number) !!}</td></tr>
                @if($seller->bank_ifsc)
                    <tr><td class="pl">IFSC</td><td class="pv">{!! Fmt::text($seller->bank_ifsc) !!}</td></tr>
                @endif
                @if($seller->bank_name)
                    <tr><td class="pl">Bank</td><td class="pv">{!! Fmt::text($seller->bank_name) !!}</td></tr>
                @endif
            @endif
        </table>
    </div>
@endif
