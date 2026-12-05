@use('App\Support\DocumentFormat', 'Fmt')
@extends('crm.partials.document_layout', [
    'docKind' => 'payslip',
    'docType' => 'PAYSLIP',
    'docNumber' => $number,
    'docDate' => ['Period ending', $period->period_end],
    'pageTitle' => 'Payslip '.$number,
    'footerNote' => $isFinal
        ? 'This is a computer-generated payslip.'
        : 'Provisional: this payroll run has not been approved, and the figures can still change.',
])

@section('document')
    @include('crm.partials.document_facts', ['facts' => [
        ['Employee', $entry->employee_name],
        ['Employee code', $entry->employee_code],
        ['Pay period', $period->label],
        ['Status', $isFinal ? $period->status->label() : 'Provisional'],
    ]])

    @foreach(['earning' => ['Earnings', 'Gross', $entry->gross_amount], 'deduction' => ['Deductions', 'Total deductions', $entry->deduction_amount]] as $type => [$title, $totalLabel, $total])
        @php($lines = $entry->lines->filter(fn ($line) => ($line->type->value ?? (string) $line->type) === $type))
        <table class="items" width="100%">
            <thead>
                <tr>
                    <th>{{ $title }}</th>
                    <th class="num">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($lines as $line)
                    <tr>
                        <td>{!! Fmt::text($line->component_name) !!}</td>
                        <td class="num">{!! Fmt::inr($line->amount) !!}</td>
                    </tr>
                @empty
                    <tr>
                        <td>None</td>
                        <td class="num">{!! Fmt::inr(0) !!}</td>
                    </tr>
                @endforelse
                <tr>
                    <td><b>{{ $totalLabel }}</b></td>
                    <td class="num"><b>{!! Fmt::inr($total) !!}</b></td>
                </tr>
            </tbody>
        </table>
    @endforeach

    <table class="position" width="100%">
        <tr>
            <td class="hi">
                <div class="k">Net pay</div>
                <div class="pv">{!! Fmt::inr($entry->net_amount) !!}</div>
            </td>
        </tr>
    </table>

    <div style="margin-top: 12pt;">
        @include('crm.partials.document_words', ['words' => $entry->net_amount, 'wordsLabel' => 'Net pay in words'])
    </div>
@endsection
