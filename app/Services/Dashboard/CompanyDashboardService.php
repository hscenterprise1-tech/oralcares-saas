<?php

namespace App\Services\Dashboard;

use App\ExpenseStatus;
use App\LeadStatus;
use App\LeaveRequestStatus;
use App\Models\CommercialPayment;
use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanySubscription;
use App\Models\CompanySupportTicket;
use App\Models\Lead;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\MarketingWhatsAppMessage;
use App\Models\Organization;
use App\Models\PayrollPeriod;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\PayrollPeriodStatus;
use App\Services\Calendar\CompanyCalendarService;
use App\Services\CRM\SalesTargetService;
use App\Services\CrmMetricsService;
use App\Services\CustomerSuccess\CustomerStateService;
use App\Services\Finance\CollectionsService;
use App\Services\Finance\MrrService;
use App\Services\Finance\RevenueMetrics;
use App\Support\CrmScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * The home page of the Company portal.
 *
 * It owns no numbers of its own. Every figure is read from the same place the
 * page it links to reads it — payments and invoices as the Reports page does,
 * pipeline and attention through CrmMetricsService, targets through
 * SalesTargetService, the day's agenda through the calendar — so a headline can
 * never disagree with the list under it. Each block is returned only to someone
 * who may open the page behind it, and a rep's pipeline is their own.
 */
class CompanyDashboardService
{
    public const PERIODS = [
        'month' => 'This month',
        'quarter' => 'This quarter',
        'year' => 'This year',
    ];

    /**
     * A range picked by date. Deliberately not one of PERIODS: those are the periods the Command Center warms and caches
     * ahead of time, and an arbitrary range cannot be.
     */
    public const CUSTOM = 'custom';

    /** The longest range the dashboard will total. */
    public const MAX_CUSTOM_DAYS = 366;

    public function __construct(
        protected CrmMetricsService $crm,
        protected CompanyCalendarService $calendar,
        protected SalesTargetService $targets,
        protected MrrService $mrr,
        protected CollectionsService $collections,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, string $period, ?string $customFrom = null, ?string $customTo = null): array
    {
        $custom = null;
        $notice = null;

        if ($period === self::CUSTOM) {
            [$custom, $notice] = $this->customRange($customFrom, $customTo);
        }

        $period = $custom !== null ? self::CUSTOM : (array_key_exists($period, self::PERIODS) ? $period : 'month');
        [$from, $to, $previousFrom, $previousTo] = $this->window($period, $custom);
        $can = fn (string $ability): bool => Gate::forUser($user)->allows($ability);

        $data = [
            'user' => ['name' => $user->name],
            'period' => [
                'key' => $period,
                'label' => $custom !== null ? $this->rangeLabel($from, $to) : self::PERIODS[$period],
                'options' => collect(self::PERIODS + [self::CUSTOM => 'Custom range'])->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'today' => CarbonImmutable::now()->toDateString(),
                /* Why a range that was asked for is not the one shown; null when nothing was wrong. */
                'notice' => $notice,
            ],
            'kpis' => $this->kpis($user, $from, $to, $previousFrom, $previousTo, $can),
            'queue' => $this->queue($user, $can),
            'agenda' => $this->agenda($user),
            'funnel' => $this->funnel($user),
            'finance' => $can('view-finance') ? $this->finance($from, $to) : null,
            'growth' => $can('view-subscriptions') ? $this->growth($from, $to) : null,
            'operations' => $this->operations($from, $to, $can),
            'targets' => $can('crm.targets.view') ? $this->targetsBlock($user, $from, $to) : null,
            'customers' => $can('view-subscriptions') ? $this->customers($user) : null,
            'collections' => $can('view-payments') ? $this->collections->due($user)['totals'] : null,
            'sales' => $this->sales($from, $to),
            'marketing' => $can('view-marketing') ? $this->marketing($from, $to) : null,
            'previous' => $this->previous($can, $previousFrom, $previousTo),
        ];

        $data['pulse'] = $this->pulse($data);

        return $data;
    }

    /**
     * The whole company in one glance: each department with a standing (good,
     * watch or bad), the one figure that matters and why it stands there. A
     * department the reader may not open is left out, so the verdict is only
     * ever about what they can see.
     *
     * @param  array<string, mixed>  $d
     * @return array{verdict: string, tone: string, departments: list<array<string, mixed>>}
     */
    protected function pulse(array $d): array
    {
        /* The same shortening the page uses for every other figure, so one amount never reads two ways. */
        $trim = fn (float $figure, int $places): string => (string) preg_replace('/.?0+$/', '', number_format(round($figure, $places), $places, '.', ''));
        $money = function (float $v) use ($trim): string {
            $size = abs($v);
            $sign = $v < 0 ? '-' : '';

            return $sign.'₹'.match (true) {
                $size >= 10000000 => $trim($size / 10000000, 2).'Cr',
                $size >= 100000 => $trim($size / 100000, 1).'L',
                $size >= 10000 => $trim($size / 1000, 1).'K',
                $size >= 1000 => $trim($size / 1000, 2).'K',
                default => (string) round($size),
            };
        };
        $rows = [];

        if ($d['finance'] || $d['collections']) {
            $late = (int) ($d['collections']['late'] ?? 0);
            $net = (float) ($d['finance']['net'] ?? 0);
            $rows[] = ['key' => 'money', 'name' => 'Money', 'figure' => $money((float) ($d['finance']['collected'] ?? 0)), 'caption' => 'collected', 'tone' => $late > 0 || $net < 0 ? 'bad' : ((float) ($d['finance']['collected'] ?? 0) <= 0 ? 'watch' : 'good'), 'note' => $late > 0 ? $money((float) $d['collections']['late_amount']).' late on '.$late.($late === 1 ? ' bill' : ' bills') : ($net < 0 ? 'Spending more than coming in' : 'Nothing late'), 'href' => '/company/finance'];
        }

        $pipeline = collect($d['kpis'])->firstWhere('key', 'pipeline');
        $targets = $d['targets'] ?? null;
        $behind = $targets && $targets['has_targets'] && $targets['reps_on_track'] < $targets['reps_with_target'];
        $rows[] = ['key' => 'sales', 'name' => 'Sales', 'figure' => $money((float) ($pipeline['value'] ?? 0)), 'caption' => 'weighted pipeline', 'tone' => $behind ? 'bad' : ($d['sales']['won'] === 0 ? 'watch' : 'good'), 'note' => $behind ? $targets['reps_on_track'].' of '.$targets['reps_with_target'].' people on target' : $d['sales']['won'].' won, '.$d['sales']['new_leads'].' new leads', 'href' => '/company/crm/overview'];

        if ($d['customers']) {
            $c = $d['customers'];
            $rows[] = ['key' => 'customers', 'name' => 'Customers', 'figure' => (string) $c['accounts'], 'caption' => 'paying', 'tone' => $c['may_leave'] > 0 || $c['renewals_overdue'] > 0 ? 'bad' : ($c['renewals_due_30'] > 0 || $c['in_onboarding'] > 0 ? 'watch' : 'good'), 'note' => $c['may_leave'] > 0 ? $c['may_leave'].' may leave' : ($c['renewals_overdue'] > 0 ? $c['renewals_overdue'].' renewals overdue' : ($c['renewals_due_30'] > 0 ? $c['renewals_due_30'].' renew in 30 days' : ($c['in_onboarding'] > 0 ? $c['in_onboarding'].' still being set up' : 'All on track'))), 'href' => '/company/customer-success'];
        }

        if ($d['marketing']) {
            $m = $d['marketing'];
            $rows[] = ['key' => 'marketing', 'name' => 'Marketing', 'figure' => (string) $m['leads'], 'caption' => 'leads', 'tone' => $m['number_warnings'] !== [] ? 'bad' : ($m['waiting'] > 0 ? 'watch' : 'good'), 'note' => $m['number_warnings'] !== [] ? 'A WhatsApp number has a quality warning' : ($m['waiting'] > 0 ? $m['waiting'].' replies waiting' : 'Nothing waiting'), 'href' => $m['href']];
        }

        if (isset($d['operations']['support'])) {
            $open = $d['operations']['support']['open'];
            $rows[] = ['key' => 'support', 'name' => 'Support', 'figure' => (string) $open, 'caption' => 'open tickets', 'tone' => $open > 10 ? 'bad' : ($open > 0 ? 'watch' : 'good'), 'note' => $open === 0 ? 'No one is waiting' : $d['operations']['support']['opened'].' new this period', 'href' => $d['operations']['support']['href']];
        }

        if (isset($d['operations']['people'])) {
            $p = $d['operations']['people'];
            $pending = (int) ($p['leave_pending'] ?? 0);
            $rows[] = ['key' => 'people', 'name' => 'Team', 'figure' => (string) $p['active'], 'caption' => 'working', 'tone' => $pending > 0 ? 'watch' : 'good', 'note' => $pending > 0 ? $pending.' leave requests waiting' : $p['on_leave_today'].' on leave today', 'href' => $p['href']];
        }

        $bad = collect($rows)->where('tone', 'bad')->count();
        $watch = collect($rows)->where('tone', 'watch')->count();

        return [
            'verdict' => $bad > 0 ? ($bad === 1 ? 'One area needs action' : $bad.' areas need action') : ($watch > 0 ? 'Fine, with '.$watch.' to keep an eye on' : 'Everything is on track'),
            'tone' => $bad > 0 ? 'bad' : ($watch > 0 ? 'watch' : 'good'),
            'departments' => $rows,
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    public function window(string $period, ?array $custom = null): array
    {
        $now = CarbonImmutable::now();

        $from = match ($period) {
            'quarter' => $now->startOfQuarter(),
            'year' => $now->startOfYear(),
            self::CUSTOM => $custom['from'] ?? $now->startOfMonth(),
            default => $now->startOfMonth(),
        };

        /* A custom range ends at the end of its last day, or now when that day is today. */
        $to = $period === self::CUSTOM && $custom !== null ? min($custom['to']->endOfDay(), $now) : $now;

        $previousTo = $from->subSecond();

        /*
         * The same number of whole days straight before a custom range, so five days are compared with the five days
         * before them. The fixed periods keep their own rule: the part of this period gone so far against the same
         * length before it.
         */
        $previousFrom = $period === self::CUSTOM && $custom !== null
            ? $from->subDays($from->startOfDay()->diffInDays($to->startOfDay()) + 1)
            : $previousTo->subSeconds(max($from->diffInSeconds($to), 1));

        return [$from, $to, $previousFrom, $previousTo];
    }

    /**
     * A range the reader typed, or why it cannot be used.
     *
     * The dates are the page's own `YYYY-MM-DD`, read strictly: an impossible day, a range that ends after today or runs for
     * more than a year gives the usual month and a sentence saying so, rather than figures for a window nobody chose.
     *
     * @return array{0: array{from: CarbonImmutable, to: CarbonImmutable}|null, 1: string|null}
     */
    protected function customRange(?string $from, ?string $to): array
    {
        $read = function (?string $value): ?CarbonImmutable {
            if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                return null;
            }

            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

            return $date && $date->format('Y-m-d') === $value ? $date : null;
        };

        $start = $read($from);
        $end = $read($to);

        return match (true) {
            $start === null || $end === null => [null, 'Choose both dates.'],
            $start->greaterThan($end) => [null, 'The first date is after the last.'],
            $end->greaterThan(CarbonImmutable::now()->endOfDay()) => [null, 'A range cannot end after today.'],
            $start->diffInDays($end) >= self::MAX_CUSTOM_DAYS => [null, 'A range can be at most a year long.'],
            default => [['from' => $start, 'to' => $end], null],
        };
    }

    protected function rangeLabel(CarbonImmutable $from, CarbonImmutable $to): string
    {
        return $from->isSameDay($to)
            ? $from->format('j M Y')
            : ($from->year === $to->year ? $from->format('j M') : $from->format('j M Y')).' – '.$to->format('j M Y');
    }

    /**
     * The headline figures, each with the same window one step back.
     *
     * @return list<array<string, mixed>>
     */
    protected function kpis(User $user, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $previousFrom, CarbonImmutable $previousTo, callable $can): array
    {
        $crm = $this->crm->kpis($user, Carbon::instance($from), Carbon::instance($to));
        $previousCrm = $this->crm->kpis($user, Carbon::instance($previousFrom), Carbon::instance($previousTo));
        $items = [];

        if ($can('view-finance')) {
            $collected = $this->collected($from, $to);
            $items[] = $this->kpi('collected', 'Collected', $collected, $this->collected($previousFrom, $previousTo), 'money', route('company.finance.payments.index'));

            $position = $this->mrr->currentPosition();
            $items[] = ['key' => 'mrr', 'label' => 'Monthly recurring revenue', 'value' => $position['mrr'], 'format' => 'money', 'change' => null, 'caption' => $position['active_subscriptions'].' active subscriptions', 'href' => route('company.customer-success.subscriptions.index')];
        }

        $items[] = ['key' => 'pipeline', 'label' => 'Weighted pipeline', 'value' => (float) $crm['weighted_pipeline_value'], 'format' => 'money', 'change' => null, 'caption' => $crm['active_pipeline_count'].' open deals · weighted', 'href' => route('company.crm.deals.index')];
        $items[] = $this->kpi('won', 'Deals won', (float) $crm['won_this_period'], (float) $previousCrm['won_this_period'], 'number', route('company.crm.deals.index'));
        $items[] = ['key' => 'trials', 'label' => 'Active trials', 'value' => (float) $crm['active_trials'], 'format' => 'number', 'change' => null, 'caption' => $crm['open_quotations'].' quotations open', 'href' => route('company.crm.trials.index')];

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    protected function kpi(string $key, string $label, float $value, float $previous, string $format, string $href): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'format' => $format,
            'change' => $previous > 0 ? (int) round(($value - $previous) / $previous * 100) : null,
            'caption' => $previous > 0 ? 'against the period before' : 'nothing in the period before',
            'href' => $href,
        ];
    }

    protected function collected(CarbonImmutable $from, CarbonImmutable $to): float
    {
        return (float) CommercialPayment::whereBetween('paid_at', [$from, $to])->sum(CommercialPayment::netExpression());
    }

    /**
     * What needs a person today, most urgent first, each one a link to the list
     * that holds it.
     *
     * @return list<array<string, mixed>>
     */
    protected function queue(User $user, callable $can): array
    {
        $order = ['high' => 0, 'medium' => 1, 'low' => 2];
        $late = $can('view-payments') ? $this->collections->due($user)['totals'] : null;
        $book = $can('view-subscriptions') ? $this->customers($user) : null;

        /* Money and customers first: what only the person running the company can chase. */
        $business = collect([
            $late ? ['key' => 'bills_late', 'title' => 'Bills past their date', 'count' => $late['late'], 'value' => $late['late_amount'], 'severity' => 'high', 'description' => 'Money agreed and not yet received.', 'link' => route('company.finance.payments.index', ['view' => 'due'])] : null,
            $book ? ['key' => 'renewals_due', 'title' => 'Contracts ending in 30 days', 'count' => $book['renewals_due_30'], 'value' => $book['renewals_due_value'], 'severity' => 'high', 'description' => 'Confirm these renewals.', 'link' => route('company.customer-success.renewals.index', ['horizon' => '0-30'])] : null,
            $book ? ['key' => 'may_leave', 'title' => 'Customers who may leave', 'count' => $book['may_leave'], 'value' => 0, 'severity' => 'high', 'description' => 'Marked by the team to win back.', 'link' => route('company.customer-success.customers.index', ['view' => 'lane_rescue'])] : null,
        ])->filter();

        /*
         * Things only the person who can act on them is told about: expenses
         * waiting for a signature, leave waiting for an answer, customers
         * waiting on support. Each appears only if its list is theirs to open.
         */
        $approvals = collect([
            $can('approve-expenses') ? ['key' => 'expenses_waiting', 'title' => 'Expenses to approve', 'count' => CompanyExpense::query()->awaitingApproval()->count(), 'value' => (float) CompanyExpense::query()->awaitingApproval()->sum('amount'), 'severity' => 'medium', 'description' => 'Submitted and waiting for a signature.', 'link' => route('company.finance.expenses.index')] : null,
            $can('approve-leave') ? ['key' => 'leave_waiting', 'title' => 'Leave to decide', 'count' => CompanyLeaveRequest::query()->pending()->count(), 'value' => 0, 'severity' => 'medium', 'description' => 'Requests waiting for an answer.', 'link' => route('company.people.leave.index')] : null,
            $can('view-support') ? ['key' => 'tickets_open', 'title' => 'Open support tickets', 'count' => CompanySupportTicket::query()->open()->count(), 'value' => 0, 'severity' => 'medium', 'description' => 'Customers waiting on an answer.', 'link' => route('company.support.index')] : null,
        ])->filter();

        /* Of the sales team's list, only what a manager would raise; their daily tasks stay in CRM. */
        $sales = collect($this->crm->attention($user)['items'] ?? [])
            ->whereIn('key', ['overdue_followups', 'unassigned_leads', 'stale_leads', 'trials_expiring_48h']);

        return $business
            ->merge($sales)
            ->merge($approvals)
            ->filter(fn ($item) => ($item['count'] ?? 0) > 0)
            ->sortBy(fn ($item) => $order[$item['severity'] ?? 'low'] ?? 3)
            ->take(6)
            ->map(fn ($item) => [
                'key' => $item['key'],
                'title' => $item['title'],
                'count' => (int) $item['count'],
                'value' => (float) ($item['value'] ?? 0),
                'severity' => $item['severity'] ?? 'low',
                'description' => $item['description'] ?? '',
                'href' => $item['link'] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * Today's demos, follow-ups, trial endings and renewals.
     *
     * @return list<array<string, mixed>>
     */
    protected function agenda(User $user): array
    {
        $today = CarbonImmutable::now();

        return collect($this->calendar->events($user, $today->startOfDay(), $today->endOfDay())['events'])
            ->take(8)
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function funnel(User $user): array
    {
        return collect($this->crm->funnel($user))
            ->map(fn ($stage) => ['stage' => $stage['stage'], 'count' => (int) $stage['count']])
            ->values()
            ->all();
    }

    /**
     * Money in, money out, and what is still owed and for how long.
     *
     * "Spent" is expenses actually paid in the window, the same figure the
     * Reports page calls expenses paid, so the net here is the net there.
     *
     * @return array<string, mixed>
     */
    public function finance(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $months = collect(range(5, 0))->map(function (int $back) {
            $start = CarbonImmutable::now()->startOfMonth()->subMonths($back);

            return [
                'label' => $start->format('M'),
                'value' => $this->collected($start, $start->endOfMonth()),
            ];
        })->all();

        $collected = $this->collected($from, $to);
        $spent = $this->paidExpenses($from, $to);
        $lastThreeMonths = collect(range(1, 3))->map(function (int $back) {
            $start = CarbonImmutable::now()->startOfMonth()->subMonths($back);

            return $this->paidExpenses($start, $start->endOfMonth());
        });

        /* What is owed and for how long, added up by the database: nothing here needs the bills themselves. */
        $owed = $this->collections->summary();

        return [
            'months' => $months,
            'collected' => $collected,
            'spent' => $spent,
            'net' => round($collected - $spent, 2),
            /* What the company spends in an ordinary month: the average of the last three full months. */
            'burn' => round((float) $lastThreeMonths->avg(), 2),
            'outstanding' => $owed['amount'],
            /* How long what is owed has been owed: the part that is getting hard to collect is the last. */
            'ageing' => [
                ['label' => 'Under 30 days', 'value' => $owed['raised']['under_30']],
                ['label' => '30 to 60 days', 'value' => $owed['raised']['from_30_to_60']],
                ['label' => 'Over 60 days', 'value' => $owed['raised']['over_60']],
            ],
            'refunded' => (float) CommercialPayment::where('payment_type', CommercialPayment::TYPE_REFUND)->whereBetween('paid_at', [$from, $to])->sum('amount'),
        ];
    }

    /**
     * What left the company in the window: expenses paid, plus payroll runs marked paid.
     *
     * The same two lines Finance → Overview calls money out. Counting only expenses made the
     * Dashboard report a healthy profit in a month Finance showed the salaries going out.
     */
    protected function paidExpenses(CarbonImmutable $from, CarbonImmutable $to): float
    {
        $expenses = (float) CompanyExpense::query()->where('status', ExpenseStatus::Paid->value)->whereBetween('paid_at', [$from, $to])->sum('amount');
        $payroll = (float) PayrollPeriod::query()->where('status', PayrollPeriodStatus::Paid->value)->whereBetween('paid_at', [$from, $to])->sum('total_net');

        return round($expenses + $payroll, 2);
    }

    /**
     * The same headline figures for the window one step back, so the page can say up or down.
     *
     * @return array<string, float|int>
     */
    protected function previous(callable $can, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sales = $this->sales($from, $to);
        $block = ['new_leads' => $sales['new_leads'], 'won' => $sales['won'], 'won_value' => (float) $sales['won_value']];

        if ($can('view-finance')) {
            $collected = $this->collected($from, $to);
            $spent = $this->paidExpenses($from, $to);
            $block += ['collected' => $collected, 'spent' => $spent, 'net' => round($collected - $spent, 2)];
        }

        if ($can('view-subscriptions')) {
            $block['joined'] = CompanySubscription::query()->whereNull('trial_ends_at')->whereBetween('created_at', [$from, $to])->count();
        }

        return $block;
    }

    /**
     * Whether the book is growing: recurring revenue over time, and who joined
     * and who left in the window.
     *
     * @return array<string, mixed>
     */
    public function growth(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $position = $this->mrr->currentPosition();
        /* Paying customers only: a trial running out is not a customer leaving. */
        $events = fn (array $names) => SubscriptionEvent::query()
            ->whereIn('event', $names)
            ->whereBetween('created_at', [$from, $to])
            ->whereIn('company_subscription_id', CompanySubscription::query()->whereNull('trial_ends_at')->select('id'))
            ->count();

        $lastMonth = $this->mrr->history(6)->filter(fn ($snapshot) => $snapshot->period < CarbonImmutable::now()->format('Y-m'))->last();

        return [
            'mrr' => $position['mrr'],
            /* Recurring revenue now, less what it was at the end of last month. */
            'mrr_change' => $lastMonth ? round($position['mrr'] - (float) $lastMonth->mrr, 2) : null,
            'arr' => round($position['mrr'] * 12, 2),
            'arpu' => $position['arpu'],
            'growth_rate' => $this->mrr->growthRate(),
            'history' => $this->mrr->history(6)->map(fn ($snapshot) => ['label' => CarbonImmutable::createFromFormat('Y-m', $snapshot->period)->format('M'), 'value' => (float) $snapshot->mrr])->values()->all(),
            'joined' => CompanySubscription::query()->whereNull('trial_ends_at')->whereBetween('created_at', [$from, $to])->count(),
            'left' => $events(['expired', 'canceled']),
            'renewed' => $events(['renewed']),
            'unrecorded' => $position['unrecorded'],
        ];
    }

    /**
     * Support, people and what is waiting on a signature.
     *
     * @return array<string, mixed>|null
     */
    public function operations(CarbonImmutable $from, CarbonImmutable $to, callable $can): ?array
    {
        $block = [];

        if ($can('view-support')) {
            $resolved = CompanySupportTicket::query()->whereNotNull('resolved_at')->whereBetween('resolved_at', [$from, $to])->count();
            $block['support'] = [
                'open' => CompanySupportTicket::query()->open()->count(),
                'opened' => CompanySupportTicket::query()->whereBetween('created_at', [$from, $to])->count(),
                'resolved' => $resolved,
                'href' => route('company.support.index'),
            ];
        }

        if ($can('view-employees')) {
            $block['people'] = [
                'active' => CompanyEmployee::query()->where('employment_status', 'active')->count(),
                'on_leave_today' => CompanyLeaveRequest::query()->where('status', LeaveRequestStatus::Approved->value)
                    ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->count(),
                'leave_pending' => $can('view-leave') ? CompanyLeaveRequest::query()->pending()->count() : null,
                'href' => route('company.people.employees.index'),
            ];
        }

        return $block === [] ? null : $block;
    }

    /**
     * This month's targets against what has been closed, and who closed the most in the period shown.
     *
     * @return array<string, mixed>
     */
    protected function targetsBlock(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $organizationId = (int) ($user->organization_id ?? Organization::provider()?->id);
        $rows = $this->targets->progress($organizationId, CarbonImmutable::now()->startOfMonth(), CrmScope::visibleUserIds($user));
        $targeted = $rows->filter(fn ($row) => $row['target_revenue'] !== null);

        return [
            'month' => CarbonImmutable::now()->format('F Y'),
            'has_targets' => $targeted->isNotEmpty(),
            'target_revenue' => (float) $targeted->sum('target_revenue'),
            'won_revenue' => (float) $targeted->sum('won_revenue'),
            'forecast_revenue' => (float) $targeted->sum('forecast_revenue'),
            'reps_on_track' => $targeted->where('on_track', true)->count(),
            'reps_with_target' => $targeted->count(),
            /* Ranked over the period the page is showing, so it agrees with the Deals won tile beside it. */
            'top' => $this->targets->closedBetween($organizationId, $from, $to, CrmScope::visibleUserIds($user))->all(),
            'behind' => $targeted->where('on_track', false)->sortBy('revenue_percent')->take(3)->map(fn ($row) => [
                'name' => $row['name'],
                'percent' => $row['revenue_percent'],
            ])->values()->all(),
        ];
    }

    /**
     * The customer book: renewals coming up, accounts at risk, accounts still
     * being set up.
     *
     * @return array<string, mixed>
     */
    public function customers(User $user): array
    {
        /* Counted as the Customers pages count: paying customers, never trials. */
        $customer = CustomerStateService::CUSTOMER_SQL;

        $row = CrmScope::customerAccounts($user)
            ->join('customer_success_snapshots as css', 'css.organization_id', '=', 'organizations.id')
            ->whereRaw($customer)
            ->toBase()
            ->selectRaw('COUNT(*) AS accounts')
            ->selectRaw('SUM(CASE WHEN css.days_to_expiry BETWEEN 0 AND 30 THEN 1 ELSE 0 END) AS due_30')
            ->selectRaw('SUM(CASE WHEN css.days_to_expiry BETWEEN 0 AND 30 THEN COALESCE(css.mrr, 0) ELSE 0 END) AS due_value')
            ->selectRaw('SUM(CASE WHEN css.days_to_expiry < 0 THEN 1 ELSE 0 END) AS overdue')
            ->selectRaw("SUM(CASE WHEN LOWER(COALESCE(css.churn_risk, '')) IN ('high', 'critical') THEN 1 ELSE 0 END) AS may_leave")
            ->selectRaw("SUM(CASE WHEN COALESCE(css.onboarding_status, 'completed') <> 'completed' THEN 1 ELSE 0 END) AS setting_up")
            ->first();

        return [
            'accounts' => (int) ($row->accounts ?? 0),
            'renewals_due_30' => (int) ($row->due_30 ?? 0),
            'renewals_due_value' => round((float) ($row->due_value ?? 0), 2),
            'renewals_overdue' => (int) ($row->overdue ?? 0),
            'may_leave' => (int) ($row->may_leave ?? 0),
            'in_onboarding' => (int) ($row->setting_up ?? 0),
            'href' => route('company.customer-success.customers.index'),
        ];
    }

    /**
     * The pipeline and what closed in the window, for the sales card.
     *
     * @return array<string, mixed>
     */
    public function sales(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $won = Lead::query()->where('status', LeadStatus::Won)->stageEnteredBetween($from, $to);

        return [
            'new_leads' => Lead::query()->whereBetween('created_at', [$from, $to])->count(),
            'won' => (clone $won)->count(),
            'won_value' => app(RevenueMetrics::class)->bookedArr($from, $to),
            'marketing_leads' => Lead::query()->whereNotNull('marketing_contact_id')->whereBetween('created_at', [$from, $to])->count(),
        ];
    }

    /**
     * Marketing's last window: what went out, what came back, what became a deal.
     *
     * @return array<string, mixed>
     */
    protected function marketing(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $messages = fn (string $direction) => MarketingWhatsAppMessage::query()->where('direction', $direction)->whereBetween('created_at', [$from, $to])->count();

        return [
            'sent' => $messages('outbound'),
            'replies' => $messages('inbound'),
            'leads' => Lead::query()->whereNotNull('marketing_contact_id')->whereBetween('created_at', [$from, $to])->count(),
            'waiting' => MarketingWhatsAppConversation::query()->open()->needsReply()->count(),
            'number_warnings' => MarketingWhatsAppAccount::query()->where('status', 'connected')->get()
                ->filter(fn (MarketingWhatsAppAccount $account) => in_array($account->metadata['quality_rating'] ?? null, ['YELLOW', 'RED'], true))
                ->map(fn (MarketingWhatsAppAccount $account) => [
                    'name' => $account->display_name,
                    'rating' => $account->metadata['quality_rating'],
                ])->values()->all(),
            'href' => route('company.marketing.overview'),
        ];
    }
}
