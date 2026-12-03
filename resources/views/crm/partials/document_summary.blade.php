{{--
    The band every document opens with: who it is for on the left, and on the
    right the one figure the reader came for and where it stands. Read this and
    nothing else, and you still know what the paper is, whose it is and how much.

    Expects: $eyebrow (the party's role, e.g. "Prepared for"), $partyName,
    $partyLines (plain strings), $amountLabel, $amount, $chip (?string).
--}}
@use('App\Support\DocumentFormat', 'Fmt')
<div class="hero">
    <table>
        <tr>
            <td style="width: 56%;">
                <div class="eyebrow">{{ $eyebrow }}</div>
                <div class="party">{!! Fmt::text($partyName) !!}</div>
                @foreach($partyLines as $partyLine)
                    <div class="party-line">{!! Fmt::text($partyLine) !!}</div>
                @endforeach
            </td>
            <td class="r" style="width: 44%;">
                <div class="eyebrow">{{ $amountLabel }}</div>
                <div class="amount">{!! Fmt::inr($amount) !!}</div>
                @if(!empty($chip))
                    <div><span class="chip">{!! Fmt::text($chip) !!}</span></div>
                @endif
            </td>
        </tr>
    </table>
</div>
