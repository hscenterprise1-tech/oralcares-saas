<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report['label'] }}</title>
    <style>
        @page { margin: 28px 26px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #111827; }
        h1 { font-size: 16px; margin: 0; }
        .sub { color: #4b5563; margin-top: 3px; }
        .figures { margin: 12px 0; width: 100%; border-collapse: collapse; }
        .figures td { border: 1px solid #d1d5db; padding: 6px 8px; }
        .figures strong { display: block; font-size: 12px; margin-top: 2px; }
        table.rows { width: 100%; border-collapse: collapse; }
        table.rows th, table.rows td { border-bottom: 1px solid #e5e7eb; padding: 5px 6px; text-align: left; vertical-align: top; }
        table.rows th { background: #e6f4f3; }
        .num { text-align: right !important; white-space: nowrap; }
        .note { margin-top: 10px; color: #4b5563; }
    </style>
</head>
<body>
@php
    $show = function ($value, ?string $format) {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($format) {
            'money' => '₹'.number_format((float) $value, 2),
            'number' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.'),
            'date' => \Carbon\CarbonImmutable::parse($value)->format('d M Y'),
            default => $value,
        };
    };
    $numeric = ['money', 'number'];
@endphp
    <h1>{{ $report['label'] }}</h1>
    <div class="sub">
        {{ $clinic->name }}@if ($branch) · {{ $branch }}@endif
        @if (in_array('period', $report['filters'], true))
            · {{ $show($filters['from'], 'date') }} to {{ $show($filters['to'], 'date') }}
        @endif
        · Made on {{ \App\Support\ClinicClock::now()->format('d M Y, g:i A') }}
    </div>

    @if (count($result['summary']))
        <table class="figures">
            @foreach (array_chunk($result['summary'], 4) as $line)
                <tr>
                    @foreach ($line as $figure)
                        <td>{{ $figure['label'] }}<strong>{{ $show($figure['value'], $figure['format'] ?? null) }}</strong></td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @endif

    @if (count($result['rows']))
        <table class="rows">
            <thead>
                <tr>
                    @foreach ($result['columns'] as $column)
                        <th class="{{ in_array($column['format'] ?? null, $numeric, true) ? 'num' : '' }}">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($result['rows'] as $row)
                    <tr>
                        @foreach ($result['columns'] as $column)
                            <td class="{{ in_array($column['format'] ?? null, $numeric, true) ? 'num' : '' }}">{{ $show($row[$column['key']] ?? null, $column['format'] ?? null) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="note">Nothing to show for these dates.</p>
    @endif

    @if ($result['truncated'])
        <p class="note">Only the first {{ count($result['rows']) }} rows are printed here. Download the Excel file for the rest.</p>
    @endif
</body>
</html>
