<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyExpense;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One month's tax figures as the GST report adds them up, for a card that must equal that report.
 *
 * Same sources and the same rules as `GstReportController`: tax charged on invoices that were billed (not draft,
 * cancelled or void) and issued in the month, credit notes issued in it, and tax recorded on committed expenses dated in
 * it. It adds up what was recorded; it does not file anything or decide what may be claimed.
 */
class GstFigures
{
    /** Invoice states that were never billed. */
    private const NOT_BILLED = ['draft', 'cancelled', 'void'];

    /**
     * @return array{month: string, invoices: int, taxable: float, tax: float, credit_notes: float, input_tax: float}
     */
    public function forMonth(?Carbon $month = null): array
    {
        $month = ($month ?? Carbon::createFromFormat('Y-m-d', now('Asia/Kolkata')->format('Y-m').'-01'))->copy()->startOfMonth()->startOfDay();
        $end = $month->copy()->endOfMonth();

        $invoices = CommercialInvoice::query()
            ->whereNotIn('status', self::NOT_BILLED)
            ->whereBetween('issued_at', [$month, $end]);

        return [
            'month' => $month->format('Y-m'),
            'invoices' => (clone $invoices)->count(),
            'taxable' => round((float) (clone $invoices)->sum(DB::raw('COALESCE(taxable_amount, final_amount)')), 2),
            'tax' => round((float) (clone $invoices)->sum('tax_amount'), 2),
            'credit_notes' => round((float) CommercialPayment::query()->where('payment_type', CommercialPayment::TYPE_CREDIT_NOTE)->whereBetween('paid_at', [$month, $end])->sum('amount'), 2),
            'input_tax' => round((float) CompanyExpense::query()->committed()
                ->whereDate('expense_date', '>=', $month->toDateString())
                ->whereDate('expense_date', '<=', $end->toDateString())
                ->sum('tax_amount'), 2),
        ];
    }
}
