<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\LeadStatus;
use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\Lead;
use Carbon\CarbonInterface;

/**
 * The company's four money figures, each defined once. They are different
 * things and are never added to or substituted for one another.
 *
 * - Booked ARR: the yearly value written on deals that moved to Won in the
 *   window. What was agreed, not what was billed or received.
 * - Invoiced revenue: tax invoices issued in the window.
 * - Collected revenue: money received in the window, less refunds and voids.
 * - Outstanding receivables: what is still owed today. A position, not a window.
 *
 * Sales targets, incentives and sales goals are measured on Booked ARR.
 */
class RevenueMetrics
{
    public const TARGET_BASIS_LABEL = 'Booked ARR';

    public function __construct(protected CollectionsService $collections) {}

    public function bookedArr(CarbonInterface $from, CarbonInterface $to): float
    {
        return round((float) Lead::query()
            ->where('status', LeadStatus::Won->value)
            ->stageEnteredBetween($from, $to)
            ->sum(Lead::annualValueExpression()), 2);
    }

    public function invoiced(CarbonInterface $from, CarbonInterface $to): float
    {
        return round((float) CommercialInvoice::query()
            ->issued()
            ->whereRaw('COALESCE(issued_at, created_at) BETWEEN ? AND ?', [$from, $to])
            ->sum('final_amount'), 2);
    }

    public function collected(CarbonInterface $from, CarbonInterface $to): float
    {
        return round((float) CommercialPayment::query()
            ->whereBetween('paid_at', [$from, $to])
            ->sum(CommercialPayment::netExpression()), 2);
    }

    /**
     * Everything ever received, less refunds and voids: the all-time counterpart of collected().
     */
    public function collectedToDate(): float
    {
        return round((float) CommercialPayment::query()->sum(CommercialPayment::netExpression()), 2);
    }

    public function outstanding(): float
    {
        return round((float) $this->collections->outstanding()->sum('amount'), 2);
    }
}
