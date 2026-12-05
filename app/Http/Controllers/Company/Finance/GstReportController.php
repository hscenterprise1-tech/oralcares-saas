<?php

namespace App\Http\Controllers\Company\Finance;

use App\Http\Controllers\Controller;
use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyExpense;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One month's tax figures, for whoever files the return: tax charged on
 * invoices, credit notes issued, and tax recorded on expenses.
 *
 * It adds up what was recorded. It does not file anything or decide what may
 * be claimed.
 */
class GstReportController extends Controller
{
    private const NOT_BILLED = ['draft', 'cancelled', 'void'];

    public function index(Request $request): Response
    {
        $month = $this->month($request);
        $invoices = $this->invoices($month);

        $creditNotes = CommercialPayment::where('payment_type', CommercialPayment::TYPE_CREDIT_NOTE)
            ->whereBetween('paid_at', [$month, $month->copy()->endOfMonth()])
            ->sum('amount');

        $inputTax = CompanyExpense::query()->committed()
            ->whereDate('expense_date', '>=', $month->toDateString())
            ->whereDate('expense_date', '<=', $month->copy()->endOfMonth()->toDateString())
            ->sum('tax_amount');

        $sum = fn (string $key) => round((float) $invoices->sum($key), 2);

        return Inertia::render('Company/Finance/GstReport', [
            'month' => $month->format('Y-m'),
            'invoices' => $invoices->values()->all(),
            'totals' => [
                'taxable' => $sum('taxable'),
                'cgst' => $sum('cgst'),
                'sgst' => $sum('sgst'),
                'igst' => $sum('igst'),
                'tax' => $sum('tax'),
                'unsplit' => $sum('unsplit'),
                'total' => $sum('total'),
                'credit_notes' => round((float) $creditNotes, 2),
                'input_tax' => round((float) $inputTax, 2),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        $invoices = $this->invoices($month);

        return response()->streamDownload(function () use ($invoices): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Invoice', 'Date', 'Customer', 'Customer GSTIN', 'Place of supply', 'Rate %', 'Taxable', 'CGST', 'SGST', 'IGST', 'Total tax', 'Total']);

            /* A leading =, +, - or @ would run as a formula in a spreadsheet. */
            $text = fn (?string $value) => $value !== null && preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;

            foreach ($invoices as $row) {
                fputcsv($out, [$row['number'], $row['date'], $text($row['customer']), $text($row['gstin']), $text($row['state']), $row['rate'], $row['taxable'], $row['cgst'], $row['sgst'], $row['igst'], $row['tax'], $row['total']]);
            }

            fclose($out);
        }, 'gst-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function month(Request $request): Carbon
    {
        $validated = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return Carbon::createFromFormat('Y-m-d', ($validated['month'] ?? now('Asia/Kolkata')->format('Y-m')).'-01')->startOfDay();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function invoices(Carbon $month): Collection
    {
        return CommercialInvoice::with(['clinic:id,name', 'quotation.lead:id,company_name'])
            ->whereNotIn('status', self::NOT_BILLED)
            ->whereBetween('issued_at', [$month, $month->copy()->endOfMonth()])
            ->orderBy('issued_at')->orderBy('id')->get()
            ->map(fn (CommercialInvoice $invoice) => [
                'id' => $invoice->id,
                'number' => $invoice->invoice_number,
                'date' => $invoice->issued_at?->toDateString(),
                'customer' => $invoice->clinic?->name ?? $invoice->quotation?->lead?->company_name,
                'gstin' => $invoice->buyer_gstin,
                'state' => $invoice->buyer_state,
                'rate' => (float) $invoice->gst_rate,
                'taxable' => (float) ($invoice->taxable_amount ?? $invoice->final_amount),
                'cgst' => (float) $invoice->cgst_amount,
                'sgst' => (float) $invoice->sgst_amount,
                'igst' => (float) $invoice->igst_amount,
                'total' => (float) $invoice->final_amount,
                'tax' => (float) $invoice->tax_amount,
                /* Charged but never split into central, state or integrated tax. */
                'unsplit' => round(max(0, (float) $invoice->tax_amount - (float) $invoice->cgst_amount - (float) $invoice->sgst_amount - (float) $invoice->igst_amount), 2),
            ]);
    }
}
