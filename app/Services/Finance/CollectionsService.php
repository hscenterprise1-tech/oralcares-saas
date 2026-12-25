<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyQuotation;
use App\Models\Payment;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\PaymentMethod;
use App\QuotationStatus;
use App\Services\CustomerSuccess\SubscriptionOrderService;
use App\SubscriptionOrderStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Money the company is owed: every agreed bill not yet paid in full, whether it
 * is a first sale, a renewal, an upgrade or an add-on — and the one way to
 * record that it came in.
 */
class CollectionsService
{
    public const PER_PAGE = 24;

    /** True while sharingSummary() is running, and the summary it built. */
    private static bool $sharing = false;

    /** @var array{count: int, amount: float, late: int, late_amount: float, raised: array{under_30: float, from_30_to_60: float, over_60: float}, due: array{current: float, 1_30: float, 31_60: float, 61_90: float, over_90: float, undated: float}}|null */
    private static ?array $shared = null;

    public function __construct(protected SubscriptionOrderService $orders) {}

    /**
     * @return array{rows: list<array<string, mixed>>, paginator: array<string, mixed>, totals: array{count: int, amount: float, late: int, late_amount: float}}
     */
    public function due(?User $user, ?string $search = null): array
    {
        $page = $this->owed()
            ->when($search, fn (Builder $query) => $query->whereHas('lead', fn (Builder $lead) => $lead->withoutGlobalScopes()->where('company_name', 'like', "%{$search}%")))
            ->with(['lead' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'company_name', 'customer_organization_id')])
            /* Longest waiting first: a bill past its date is the one to chase. */
            ->orderByRaw('valid_until IS NULL')
            ->orderBy('valid_until')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $ids = $page->getCollection()->pluck('id');
        $received = Payment::query()->whereIn('company_quotation_id', $ids)->where('status', 'successful')
            ->groupBy('company_quotation_id')->selectRaw('company_quotation_id, SUM(amount) AS received')->pluck('received', 'company_quotation_id');
        $orders = SubscriptionOrder::query()->whereIn('company_quotation_id', $ids)->open()->get();
        $titles = collect($this->orders->summaries($orders, $user))->keyBy('id');
        $byQuotation = $orders->keyBy('company_quotation_id');

        return [
            'rows' => $page->getCollection()->map(function (CompanyQuotation $quotation) use ($received, $byQuotation, $titles, $user) {
                $order = $byQuotation->get($quotation->id);
                $paid = (float) ($received[$quotation->id] ?? 0);

                return [
                    'id' => $quotation->id,
                    'number' => $quotation->quotation_number,
                    'customer' => $quotation->lead?->company_name ?? 'Not named',
                    'customer_id' => $quotation->lead?->customer_organization_id,
                    'lead_id' => $quotation->lead_id,
                    'what' => $order ? $titles[$order->id]['title'] : 'New sale',
                    'kind' => $order?->type->value ?? 'sale',
                    'total' => (float) $quotation->grand_total,
                    'received' => $paid,
                    'balance' => round((float) $quotation->grand_total - $paid, 2),
                    'due_on' => $quotation->valid_until?->format('d M Y'),
                    'is_late' => $quotation->valid_until !== null && $quotation->valid_until->endOfDay()->isPast(),
                    'can_pay' => (bool) $user?->can('recordPayment', $quotation),
                ];
            })->values()->all(),
            'paginator' => [
                'links' => $page->linkCollection(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
            ],
            'totals' => $this->totals(),
        ];
    }

    /**
     * Money received against a bill. A renewal, upgrade or add-on starts by
     * itself once its bill is paid in full.
     */
    public function receive(CompanyQuotation $quotation, float $amount, string $method, ?string $reference, ?User $actor, ?string $idempotencyKey = null): Payment
    {
        $recorder = app(PaymentRecorder::class);

        if ($repeat = $recorder->alreadyRecorded($quotation, $idempotencyKey)) {
            return $repeat;
        }

        if (! $this->owed()->whereKey($quotation->id)->exists()) {
            throw new InvalidArgumentException('Nothing is owed on this bill.');
        }

        $order = SubscriptionOrder::query()->where('company_quotation_id', $quotation->id)->where('status', SubscriptionOrderStatus::AwaitingPayment)->first();

        if ($order) {
            return $this->orders->pay($order, $amount, $method, $reference, $actor, $idempotencyKey);
        }

        return $recorder->record($quotation, [
            'amount' => $amount,
            'gateway' => $method,
            'payment_method' => PaymentMethod::tryFrom($method),
            'transaction_id' => $reference,
            'payment_date' => now()->toDateString(),
        ], $actor, $idempotencyKey);
    }

    /**
     * Everything owed to the company, one entry per debt, for a page that lists them.
     *
     * Two kinds: an agreed bill not yet paid in full (less what has come in), and
     * an unpaid invoice that no such bill stands behind. This builds a row per debt
     * in memory, so a figure that only needs a sum, a count or a bucket reads
     * {@see summary()} instead: it answers from the same two definitions in one
     * query and never holds the bills.
     *
     * @return Collection<int, array{amount: float, due_on: ?CarbonInterface, raised_at: ?CarbonInterface}>
     */
    public function outstanding(): Collection
    {
        return $this->countOutstanding();
    }

    /**
     * What is owed, added up by the database: how many debts, how much, how much is past its date,
     * and how long it has been owed (counted from the day the bill or invoice was raised).
     *
     * The Dashboard, Finance, Reports and the Command Center read their money-owed figures here, so
     * they cannot differ. Each figure is the sum over the same debts {@see outstanding()} lists, and a
     * test holds the two together. Nothing is loaded into PHP: at 20,000 open bills the list took about
     * 160 MB, this takes a few kilobytes.
     *
     * @return array{count: int, amount: float, late: int, late_amount: float, raised: array{under_30: float, from_30_to_60: float, over_60: float}, due: array{current: float, 1_30: float, 31_60: float, 61_90: float, over_90: float, undated: float}}
     */
    public function summary(): array
    {
        if (self::$sharing && self::$shared !== null) {
            return self::$shared;
        }

        $summary = $this->countSummary();

        if (self::$sharing) {
            self::$shared = $summary;
        }

        return $summary;
    }

    /**
     * Run a piece of work in which every call to summary() is answered by the first.
     *
     * One Command Center count asks for the figure from more than one block and nothing changes
     * between them, so one query serves all. Outside a callback every call reads the database afresh.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function sharingSummary(callable $callback): mixed
    {
        $outermost = ! self::$sharing;
        self::$sharing = true;

        try {
            return $callback();
        } finally {
            if ($outermost) {
                self::$sharing = false;
                self::$shared = null;
            }
        }
    }

    /**
     * @return array{count: int, amount: float, late: int, late_amount: float, raised: array{under_30: float, from_30_to_60: float, over_60: float}, due: array{current: float, 1_30: float, 31_60: float, 61_90: float, over_90: float, undated: float}}
     */
    protected function countSummary(): array
    {
        $today = now()->toDateString();
        $now = CarbonImmutable::now();
        $day30 = $now->subDays(30)->toDateTimeString();
        $day60 = $now->subDays(60)->toDateTimeString();
        /* Due dates compared as dates, against the day that many days back: a debt due exactly 30 days ago is 30 days late. */
        [$late30, $late60, $late90] = array_map(fn (int $days) => $now->startOfDay()->subDays($days)->toDateString(), [30, 60, 90]);

        $row = DB::query()->fromSub($this->debtsQuery(), 'debts')
            /* A literal, not a binding: SQLite compares a bound string to a number by type, not by value. */
            ->whereRaw('amount > 0.01')
            ->selectRaw('COUNT(*) AS n')
            ->selectRaw('COALESCE(SUM(amount), 0) AS amount')
            ->selectRaw('COALESCE(SUM(CASE WHEN due_on IS NOT NULL AND DATE(due_on) < ? THEN 1 ELSE 0 END), 0) AS late', [$today])
            ->selectRaw('COALESCE(SUM(CASE WHEN due_on IS NOT NULL AND DATE(due_on) < ? THEN amount ELSE 0 END), 0) AS late_amount', [$today])
            ->selectRaw('COALESCE(SUM(CASE WHEN raised_at > ? THEN amount ELSE 0 END), 0) AS under_30', [$day30])
            ->selectRaw('COALESCE(SUM(CASE WHEN raised_at > ? AND raised_at <= ? THEN amount ELSE 0 END), 0) AS from_30_to_60', [$day60, $day30])
            ->selectRaw('COALESCE(SUM(CASE WHEN raised_at <= ? THEN amount ELSE 0 END), 0) AS over_60', [$day60])
            ->selectRaw('COALESCE(SUM(CASE WHEN due_on IS NULL THEN amount ELSE 0 END), 0) AS undated')
            ->selectRaw('COALESCE(SUM(CASE WHEN due_on IS NOT NULL AND DATE(due_on) >= ? THEN amount ELSE 0 END), 0) AS due_current', [$today])
            ->selectRaw('COALESCE(SUM(CASE WHEN due_on IS NOT NULL AND DATE(due_on) < ? AND DATE(due_on) >= ? THEN amount ELSE 0 END), 0) AS late_1_30', [$today, $late30])
            ->selectRaw('COALESCE(SUM(CASE WHEN DATE(due_on) < ? AND DATE(due_on) >= ? THEN amount ELSE 0 END), 0) AS late_31_60', [$late30, $late60])
            ->selectRaw('COALESCE(SUM(CASE WHEN DATE(due_on) < ? AND DATE(due_on) >= ? THEN amount ELSE 0 END), 0) AS late_61_90', [$late60, $late90])
            ->selectRaw('COALESCE(SUM(CASE WHEN DATE(due_on) < ? THEN amount ELSE 0 END), 0) AS late_over_90', [$late90])
            ->first();

        return [
            'count' => (int) $row->n,
            'amount' => round((float) $row->amount, 2),
            'late' => (int) $row->late,
            'late_amount' => round((float) $row->late_amount, 2),
            'raised' => [
                'under_30' => round((float) $row->under_30, 2),
                'from_30_to_60' => round((float) $row->from_30_to_60, 2),
                'over_60' => round((float) $row->over_60, 2),
            ],
            'due' => [
                'current' => round((float) $row->due_current, 2),
                '1_30' => round((float) $row->late_1_30, 2),
                '31_60' => round((float) $row->late_31_60, 2),
                '61_90' => round((float) $row->late_61_90, 2),
                'over_90' => round((float) $row->late_over_90, 2),
                'undated' => round((float) $row->undated, 2),
            ],
        ];
    }

    /**
     * Every debt as (amount, due_on, raised_at), by the same two definitions as {@see countOutstanding()}.
     *
     * Amounts are rounded to the cent here, as the list rounds them, so a sum of them equals a sum of the list.
     */
    protected function debtsQuery(): QueryBuilder
    {
        $bills = $this->owed()->toBase()
            ->select([])
            ->selectRaw('ROUND(company_quotations.grand_total - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.company_quotation_id = company_quotations.id AND p.status = ? AND p.deleted_at IS NULL), 0), 2) AS amount', ['successful'])
            ->selectRaw('company_quotations.valid_until AS due_on')
            ->selectRaw('company_quotations.created_at AS raised_at');

        $invoices = CommercialInvoice::query()
            ->whereNotIn('status', [...CommercialInvoice::NOT_RECEIVABLE, 'draft'])
            ->where(fn (Builder $query) => $query->whereNull('company_quotation_id')
                ->orWhereNotIn('company_quotation_id', $this->owed()->select('company_quotations.id')))
            ->select('commercial_invoices.final_amount', 'commercial_invoices.due_date', 'commercial_invoices.created_at')
            ->withSum('payments as net_paid', CommercialPayment::netExpression())
            ->toBase();

        $invoiceDebts = DB::query()->fromSub($invoices, 'i')
            ->selectRaw('ROUND(i.final_amount - COALESCE(i.net_paid, 0), 2) AS amount')
            ->selectRaw('i.due_date AS due_on')
            ->selectRaw('i.created_at AS raised_at');

        return $bills->unionAll($invoiceDebts);
    }

    /** @return Collection<int, array{amount: float, due_on: ?CarbonInterface, raised_at: ?CarbonInterface}> */
    protected function countOutstanding(): Collection
    {
        $bills = $this->owed()->get(['company_quotations.id', 'grand_total', 'valid_until', 'created_at']);

        $received = Payment::query()->whereIn('company_quotation_id', $bills->pluck('id'))->where('status', 'successful')
            ->groupBy('company_quotation_id')->selectRaw('company_quotation_id, SUM(amount) AS received')->pluck('received', 'company_quotation_id');

        $fromBills = $bills->toBase()->map(fn (CompanyQuotation $bill) => [
            'amount' => round((float) $bill->grand_total - (float) ($received[$bill->id] ?? 0), 2),
            'due_on' => $bill->valid_until,
            'raised_at' => $bill->created_at,
        ]);

        $fromInvoices = CommercialInvoice::query()
            ->whereNotIn('status', [...CommercialInvoice::NOT_RECEIVABLE, 'draft'])
            ->where(fn (Builder $query) => $query->whereNull('company_quotation_id')
                ->orWhereNotIn('company_quotation_id', $bills->pluck('id')))
            ->withSum('payments as net_paid', CommercialPayment::netExpression())
            ->get()
            ->toBase()
            ->map(fn (CommercialInvoice $invoice) => [
                'amount' => round((float) $invoice->final_amount - (float) $invoice->net_paid, 2),
                'due_on' => $invoice->due_date,
                'raised_at' => $invoice->created_at,
            ]);

        return $fromBills->concat($fromInvoices)->filter(fn (array $debt) => $debt['amount'] > 0.01)->values();
    }

    /**
     * Agreed bills with money still to come: no invoice yet (one is raised the
     * moment a bill is paid in full) or one reopened by a voided payment. A
     * renewal raised overnight is still a draft and is owed all the same.
     *
     * @return Builder<CompanyQuotation>
     */
    protected function owed(): Builder
    {
        $waiting = SubscriptionOrder::query()
            ->where('status', SubscriptionOrderStatus::AwaitingPayment)
            ->whereNotNull('company_quotation_id')
            ->select('company_quotation_id');

        return CompanyQuotation::query()
            ->where(fn (Builder $query) => $query->where('status', QuotationStatus::Approved)->orWhereIn('id', $waiting))
            ->whereNotIn('status', [QuotationStatus::Superseded, QuotationStatus::Rejected, QuotationStatus::Expired])
            ->whereDoesntHave('invoice', fn (Builder $invoice) => $invoice->whereIn('status', CommercialInvoice::NOT_RECEIVABLE))
            /* An overpaid bill owes nothing; it must not subtract from what others owe. */
            ->whereRaw('grand_total - (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.company_quotation_id = company_quotations.id AND p.status = ? AND p.deleted_at IS NULL) > 0.01', ['successful']);
    }

    /**
     * @return array{count: int, amount: float, late: int, late_amount: float}
     */
    public function totals(): array
    {
        $summary = $this->summary();

        return [
            'count' => $summary['count'],
            'amount' => $summary['amount'],
            'late' => $summary['late'],
            'late_amount' => $summary['late_amount'],
        ];
    }
}
