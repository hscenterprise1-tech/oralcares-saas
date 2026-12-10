<?php

namespace App\Services\Reporting;

use App\ExpenseStatus;
use App\LeaveRequestStatus;
use App\Models\ClinicWhatsAppMessage;
use App\Models\CommercialPayment;
use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanySubscription;
use App\Models\CompanySubscriptionAddon;
use App\Models\CompanySupportTicket;
use App\Models\CustomerSuccessSnapshot;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\MarketingWhatsAppMessage;
use App\Models\Organization;
use App\Models\PayrollPeriod;
use App\Models\SecurityAuditLog;
use App\Models\SubscriptionEvent;
use App\Models\Trial;
use App\Models\User;
use App\PayrollPeriodStatus;
use App\Services\Finance\MrrService;
use App\Services\Finance\RevenueMetrics;
use App\SubscriptionStatus;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Company-wide reporting.
 *
 * This owns no figures. Every number is read from the module that is
 * authoritative for it — MRR from `MrrService`, which reads the value
 * snapshotted on each subscription; cash from the commercial ledger; spend from
 * the expense workflow — so a report can never disagree with the page it came
 * from.
 *
 * Two things it will not do. It does not compute an accounting metric this
 * system cannot support: there is no double-entry ledger, no tax treatment and
 * no cost-of-revenue anywhere, so there is no margin, no burn and no runway
 * here. And it does not fill a gap with a zero — a figure with no data behind
 * it comes back null and the surface says so.
 *
 * HQ-global by design, like Finance: this is the vendor's own book across every
 * customer, not a per-tenant view. Per-tenant belongs to Account 360.
 */
class CompanyReportService
{
    public function __construct(protected MrrService $mrr) {}

    /**
     * What opens each section: any one of its permissions. `view-reports` only
     * opens the page; each figure still needs the right to its own module.
     *
     * @var array<string, list<string>>
     */
    public const SECTIONS = [
        'revenue' => ['view-finance'],
        'pipeline' => ['view-crm'],
        'customers' => ['view-organizations', 'view-subscriptions'],
        'spend' => ['view-expenses'],
        'people' => ['view-employees'],
        'support' => ['view-support'],
        'renewals' => ['view-renewals', 'view-subscriptions'],
        'add_ons' => ['view-subscriptions'],
        'conversion' => ['view-crm'],
        'lead_sources' => ['view-crm'],
        'sales_team' => ['view-crm'],
        'utilization' => ['view-subscriptions'],
        'messaging' => ['view-marketing'],
        'audit' => ['view-audit-logs'],
    ];

    /**
     * Money inside a section that is not itself about money.
     *
     * @var array<string, string>
     */
    private const MONEY_METRICS = ['renewals' => 'mrr_due_60_days', 'add_ons' => 'active_value'];

    /**
     * One window, holding only what this reader may see. A section they may not
     * is not computed, so it is in neither the page nor the export.
     *
     * @return array<string, mixed>
     */
    public function buildFor(User $reader, Carbon $from, Carbon $to): array
    {
        $allowed = fn (array $abilities) => collect($abilities)->contains(fn (string $ability) => Gate::forUser($reader)->allows($ability));
        $report = $this->build($from, $to, array_keys(array_filter(self::SECTIONS, $allowed)));

        if (! $allowed(self::SECTIONS['revenue'])) {
            foreach (self::MONEY_METRICS as $section => $metric) {
                unset($report[$section][$metric]);
            }
        }

        /* Expenses are not payroll: what people are paid needs its own right. */
        if (isset($report['spend']) && ! $allowed(['view-payroll'])) {
            unset($report['spend']['payroll_paid']);
        }

        return $report;
    }

    /**
     * The asked-for domains, or every one. Anything shown to a person goes
     * through `buildFor()`.
     *
     * @param  list<string>|null  $sections
     * @return array<string, mixed>
     */
    public function build(Carbon $from, Carbon $to, ?array $sections = null): array
    {
        $builders = [
            'revenue' => fn () => $this->revenue($from, $to),
            'pipeline' => fn () => $this->pipeline($from, $to),
            'customers' => fn () => $this->customers($from, $to),
            'spend' => fn () => $this->spend($from, $to),
            'people' => fn () => $this->people($from, $to),
            'support' => fn () => $this->support($from, $to),
            'renewals' => fn () => $this->renewals($from, $to),
            'add_ons' => fn () => $this->addOns($from, $to),
            'conversion' => fn () => $this->conversion($from, $to),
            'lead_sources' => fn () => $this->leadSources($from, $to),
            'sales_team' => fn () => $this->salesTeam($from, $to),
            'utilization' => fn () => $this->utilization(),
            'messaging' => fn () => $this->messaging($from, $to),
            'audit' => fn () => $this->audit($from, $to),
        ];

        if ($sections !== null) {
            $builders = array_intersect_key($builders, array_flip($sections));
        }

        return [
            'window' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'label' => $from->format('j M Y').' – '.$to->format('j M Y'),
                'days' => (int) $from->diffInDays($to) + 1,
            ],
            ...array_map(fn (Closure $build) => $build(), $builders),
        ];
    }

    /**
     * What is coming up and what happened to the last term.
     *
     * @return array<string, int|float>
     */
    protected function renewals(Carbon $from, Carbon $to): array
    {
        $due = fn (int $days) => CompanySubscription::query()
            ->heldByCustomers()
            ->sold()
            ->where('status', SubscriptionStatus::Active->value)
            ->whereNull('canceled_at')
            ->whereBetween('ends_at', [now(), now()->addDays($days)]);

        $events = fn (string $event) => SubscriptionEvent::query()->where('event', $event)->whereBetween('created_at', [$from, $to])->count();

        return [
            'due_30_days' => (clone $due(30))->count(),
            'due_60_days' => (clone $due(60))->count(),
            'due_90_days' => (clone $due(90))->count(),
            'mrr_due_60_days' => round((float) (clone $due(60))->sum('mrr'), 2),
            'quotations_raised' => $events('renewal_quotation_raised'),
            'renewed_in_window' => $events('renewed'),
            'lapsed_in_window' => $events('expired'),
            'cancelled_in_window' => $events('canceled'),
        ];
    }

    /**
     * What is sold on top of plans.
     *
     * @return array<string, mixed>
     */
    protected function addOns(Carbon $from, Carbon $to): array
    {
        $active = CompanySubscriptionAddon::query()->where('is_active', true)->get();
        $events = fn (string $event) => SubscriptionEvent::query()->where('event', $event)->whereBetween('created_at', [$from, $to])->count();

        return [
            'active' => (int) $active->sum('quantity'),
            'active_value' => round((float) $active->sum(fn (CompanySubscriptionAddon $addon) => (float) $addon->price * (int) $addon->quantity), 2),
            'sold_in_window' => $events('addon_added'),
            'removed_in_window' => $events('addon_removed'),
            'by_type' => $active->groupBy(fn (CompanySubscriptionAddon $addon) => $addon->label())
                ->map(fn (Collection $group) => (int) $group->sum('quantity'))
                ->sortDesc()
                ->all(),
        ];
    }

    /**
     * How far demos and trials go. A rate with nothing to divide by is null,
     * never zero: "no demos" and "no demo converted" are different answers.
     *
     * @return array<string, int|float|null>
     */
    protected function conversion(Carbon $from, Carbon $to): array
    {
        $demos = Demo::query()->whereBetween('scheduled_at', [$from, $to]);
        $completed = (clone $demos)->where('status', 'completed')->count();

        $trials = Trial::query()->whereBetween('start_date', [$from->toDateString(), $to->toDateString()]);
        $started = (clone $trials)->count();
        $won = (clone $trials)->whereHas('lead', fn ($query) => $query->where('status', 'won'))->count();

        $rate = fn (int $part, int $whole) => $whole > 0 ? round($part / $whole * 100, 1) : null;

        /*
         * Counted in deals, not events: of those shown a demo, how many got a
         * trial. Trials over demos passed 100% whenever a trial had no demo.
         */
        $demoed = (clone $demos)->where('status', 'completed')->distinct()->pluck('lead_id');
        $demoedWithTrial = Trial::query()->whereIn('lead_id', $demoed)->distinct()->count('lead_id');

        return [
            'demos_scheduled' => (clone $demos)->count(),
            'demos_completed' => $completed,
            'demos_no_show' => (clone $demos)->where('status', 'no_show')->count(),
            'trials_started' => $started,
            'trials_won' => $won,
            'demo_to_trial_pct' => $rate($demoedWithTrial, $demoed->count()),
            'trial_to_won_pct' => $rate($won, $started),
        ];
    }

    /**
     * Where new leads came from, and how many of them were won.
     *
     * @return array<string, string>
     */
    protected function leadSources(Carbon $from, Carbon $to): array
    {
        return Lead::query()
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("coalesce(nullif(source, ''), 'Unknown') as source_name, count(*) as total, sum(case when status = 'won' then 1 else 0 end) as won")
            ->groupBy('source_name')
            ->orderByDesc('total')
            ->limit(12)
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->source_name => "{$row->total} lead".($row->total == 1 ? '' : 's').", {$row->won} won"])
            ->all();
    }

    /**
     * Each rep's deals in the window.
     *
     * @return array<string, string>
     */
    protected function salesTeam(Carbon $from, Carbon $to): array
    {
        return Lead::query()
            ->join('users', 'users.id', '=', 'leads.assigned_user_id')
            ->whereBetween('leads.created_at', [$from, $to])
            ->selectRaw("users.name as rep, count(*) as created, sum(case when leads.status = 'won' then 1 else 0 end) as won, sum(case when leads.status = 'lost' then 1 else 0 end) as lost")
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('won')
            ->orderByDesc('created')
            ->limit(15)
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->rep => "{$row->created} created · {$row->won} won · {$row->lost} lost"])
            ->all();
    }

    /**
     * How much of what customers bought they actually use, from the account
     * snapshots the Customer Success module already maintains.
     *
     * @return array<string, int|float|null>
     */
    protected function utilization(): array
    {
        $accounts = CustomerSuccessSnapshot::query()->where('has_subscription', true);

        return [
            'accounts' => (clone $accounts)->count(),
            'avg_seat_utilization_pct' => ($avg = (clone $accounts)->where('purchased_seats', '>', 0)->avg('seat_utilization_pct')) === null ? null : round((float) $avg, 1),
            'seats_over_capacity' => (clone $accounts)->where('purchased_seats', '>', 0)->whereColumn('used_seats', '>', 'purchased_seats')->count(),
            'seats_near_capacity' => (clone $accounts)->where('seat_utilization_pct', '>=', 80)->where('seat_utilization_pct', '<', 100)->count(),
            'branches_over_capacity' => (clone $accounts)->where('purchased_branches', '>', 0)->whereColumn('active_branches', '>', 'purchased_branches')->count(),
        ];
    }

    /**
     * WhatsApp volume. Counts only: what was said is never read here.
     *
     * @return array<string, int>
     */
    protected function messaging(Carbon $from, Carbon $to): array
    {
        $company = MarketingWhatsAppMessage::query()->whereBetween('created_at', [$from, $to]);
        $clinics = ClinicWhatsAppMessage::query()->withoutGlobalScopes()->whereBetween('created_at', [$from, $to]);

        return [
            'company_messages' => (clone $company)->count(),
            'company_failed' => (clone $company)->whereNotNull('failed_at')->count(),
            'clinic_messages' => (clone $clinics)->count(),
            'clinic_failed' => (clone $clinics)->whereNotNull('failed_at')->count(),
        ];
    }

    /**
     * What was done that the security audit recorded.
     *
     * @return array<string, mixed>
     */
    protected function audit(Carbon $from, Carbon $to): array
    {
        $entries = SecurityAuditLog::query()->whereBetween('occurred_at', [$from, $to]);

        return [
            'entries' => (clone $entries)->count(),
            'by_event' => (clone $entries)
                ->selectRaw('event, count(*) as total')
                ->groupBy('event')
                ->orderByDesc('total')
                ->limit(8)
                ->pluck('total', 'event')
                ->all(),
        ];
    }

    /** @return array<string, mixed> */
    protected function revenue(Carbon $from, Carbon $to): array
    {
        $position = $this->mrr->currentPosition();

        $metrics = app(RevenueMetrics::class);

        return [
            'booked_arr' => $metrics->bookedArr($from, $to),
            'invoiced' => $metrics->invoiced($from, $to),
            'collected' => $metrics->collected($from, $to),
            'payment_count' => CommercialPayment::inflows()->whereBetween('paid_at', [$from, $to])->count(),
            'refunded' => (float) CommercialPayment::where('payment_type', CommercialPayment::TYPE_REFUND)->whereBetween('paid_at', [$from, $to])->sum('amount'),
            'credit_notes' => (float) CommercialPayment::where('payment_type', CommercialPayment::TYPE_CREDIT_NOTE)->whereBetween('paid_at', [$from, $to])->sum('amount'),
            /* A position, like MRR: what is owed to us as of now, not within the window. */
            'outstanding' => $metrics->outstanding(),
            /*
             * MRR is a position, not a window figure — it is what the book is
             * worth now, and it comes from the values snapshotted on each
             * subscription rather than from today's price list.
             */
            'mrr_now' => $position['mrr'] > 0 ? $position['mrr'] : null,
            'arr_now' => $position['mrr'] > 0 ? round($position['mrr'] * 12, 2) : null,
            'mrr_unrecorded' => $position['unrecorded'],
            'growth_rate' => $this->mrr->growthRate(),
        ];
    }

    /** @return array<string, mixed> */
    protected function pipeline(Carbon $from, Carbon $to): array
    {
        $created = Lead::query()->whereBetween('created_at', [$from, $to]);

        return [
            'deals_created' => (clone $created)->count(),
            'deals_won' => Lead::query()->where('status', 'won')->stageEnteredBetween($from, $to)->count(),
            'deals_lost' => Lead::query()->where('status', 'lost')->stageEnteredBetween($from, $to)->count(),
            'open_deals' => Lead::query()->whereNotIn('status', ['won', 'lost'])->count(),
        ];
    }

    /** @return array<string, mixed> */
    protected function customers(Carbon $from, Carbon $to): array
    {
        $active = CompanySubscription::query()->heldByCustomers()->sold()->where('status', SubscriptionStatus::Active->value);

        return [
            'accounts' => Organization::customerAccounts()->count(),
            'active_subscriptions' => (clone $active)->count(),
            'new_subscriptions' => CompanySubscription::query()->heldByCustomers()->sold()->whereBetween('starts_at', [$from, $to])->count(),
            'expiring_soon' => (clone $active)
                ->whereBetween('ends_at', [now(), now()->addDays(60)])
                ->count(),
        ];
    }

    /** @return array<string, mixed> */
    protected function spend(Carbon $from, Carbon $to): array
    {
        return [
            'expenses_paid' => (float) CompanyExpense::query()
                ->where('status', ExpenseStatus::Paid->value)
                ->whereBetween('paid_at', [$from, $to])
                ->sum('amount'),
            /*
             * What the company paid its people. Finance counts a paid run as money out, so a report
             * that left it out said "Spent ₹0" in a month Finance showed lakhs leaving. Removed again
             * in `buildFor()` for anyone who may not see payroll.
             */
            'payroll_paid' => (float) PayrollPeriod::query()
                ->where('status', PayrollPeriodStatus::Paid->value)
                ->whereBetween('paid_at', [$from, $to])
                ->sum('total_net'),
            'expenses_committed' => (float) CompanyExpense::query()->committed()->sum('amount'),
            'awaiting_approval' => (float) CompanyExpense::query()->awaitingApproval()->sum('amount'),
            'by_category' => CompanyExpense::query()
                ->committed()
                ->selectRaw('category, SUM(amount) as total')
                ->groupBy('category')
                ->pluck('total', 'category')
                ->map(fn ($total) => (float) $total),
        ];
    }

    /** @return array<string, mixed> */
    protected function people(Carbon $from, Carbon $to): array
    {
        return [
            'headcount' => CompanyEmployee::query()->count(),
            'active' => CompanyEmployee::query()->where('employment_status', 'active')->count(),
            'leave_requests' => CompanyLeaveRequest::query()->whereBetween('start_date', [$from, $to])->count(),
            'leave_days_approved' => (float) CompanyLeaveRequest::query()
                ->where('status', LeaveRequestStatus::Approved->value)
                ->whereBetween('start_date', [$from, $to])
                ->sum('total_days'),
            'leave_pending' => CompanyLeaveRequest::query()->pending()->count(),
        ];
    }

    /** @return array<string, mixed> */
    protected function support(Carbon $from, Carbon $to): array
    {
        $opened = CompanySupportTicket::query()->whereBetween('created_at', [$from, $to]);

        $resolved = CompanySupportTicket::query()
            ->whereNotNull('resolved_at')
            ->whereBetween('resolved_at', [$from, $to])
            ->get(['created_at', 'resolved_at']);

        return [
            'opened' => (clone $opened)->count(),
            'resolved' => $resolved->count(),
            'open_now' => CompanySupportTicket::query()->open()->count(),
            /*
             * Null rather than zero when nothing has been resolved — an average
             * over no tickets is not "immediately".
             */
            'median_resolution_hours' => $resolved->isEmpty() ? null : $this->medianHours($resolved),
            /*
             * Breaches only count where a target exists. With no SLA configured
             * this is null, not "none" — nobody has said what late means.
             */
            'sla_breaches' => $this->slaBreaches(),
        ];
    }

    /** @param  Collection<int, CompanySupportTicket>  $tickets */
    protected function medianHours($tickets): float
    {
        $hours = $tickets
            ->map(fn (CompanySupportTicket $ticket) => $ticket->created_at->diffInMinutes($ticket->resolved_at) / 60)
            ->sort()
            ->values();

        $count = $hours->count();
        $middle = (int) floor($count / 2);

        return round($count % 2 === 1 ? $hours[$middle] : ($hours[$middle - 1] + $hours[$middle]) / 2, 1);
    }

    protected function slaBreaches(): ?int
    {
        $withTargets = CompanySupportTicket::query()->whereNotNull('resolution_due_at')->get();

        if ($withTargets->isEmpty()) {
            return null;
        }

        return $withTargets->filter(fn (CompanySupportTicket $ticket) => $ticket->breachedResolution() === true)->count();
    }

    /**
     * The same report, flattened for a spreadsheet.
     *
     * @return list<array{domain: string, metric: string, value: string}>
     */
    public function toRows(array $report): array
    {
        $rows = [];

        foreach (array_keys(self::SECTIONS) as $domain) {
            foreach ($report[$domain] ?? [] as $metric => $value) {
                if (is_iterable($value)) {
                    foreach ($value as $key => $inner) {
                        $rows[] = ['domain' => $domain, 'metric' => "{$metric}.{$key}", 'value' => (string) $inner];
                    }

                    continue;
                }

                /* Null stays "not available" rather than becoming a zero. */
                $rows[] = [
                    'domain' => $domain,
                    'metric' => $metric,
                    'value' => $value === null ? 'not available' : (string) $value,
                ];
            }
        }

        return $rows;
    }
}
