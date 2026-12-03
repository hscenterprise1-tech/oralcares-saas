{{--
    A strip of small facts under the summary (dates, references, who prepared
    it), laid out in rows of up to four. A fact with no value is left out, never
    printed as a dash.

    Expects: $facts (a list of [label, value] pairs, plain strings).
--}}
@use('App\Support\DocumentFormat', 'Fmt')
@php
    $facts = array_slice(array_values(array_filter($facts, fn ($fact) => isset($fact[1]) && $fact[1] !== '')), 0, 4);
    $count = count($facts);
    $rows = $count > 0 ? (int) ceil($count / 6) : 0;
    $perRow = $rows > 0 ? (int) ceil($count / $rows) : 0;
@endphp
@if($count > 0)
    <table class="facts">
        @foreach(array_chunk($facts, $perRow) as $row)
            <tr>
                @foreach($row as [$label, $value])
                    <td>
                        <div class="k">{{ $label }}</div>
                        <div class="v">{!! Fmt::text($value) !!}</div>
                    </td>
                @endforeach
                @for($filler = count($row); $filler < $perRow; $filler++)
                    <td></td>
                @endfor
            </tr>
        @endforeach
    </table>
@endif
