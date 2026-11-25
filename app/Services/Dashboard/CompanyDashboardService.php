<?php

namespace App\Services\Dashboard;

use App\ExpenseStatus;
use App\LeaveRequestStatus;
use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanySubscription;
use App\Models\CompanySupportTicket;
use App\Models\CustomerSuccessSnapshot;
use App\Models\Lead;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppConversation;
use App\Models\MarketingWhatsAppMessage;
use App\Models\OnboardingProgress;
use App\Models\Organization;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\Services\Calendar\CompanyCalendarService;
use App\Services\CRM\SalesTargetService;
use App\Services\CrmMetricsService;
use App\Services\Finance\MrrService;
use App\SubscriptionStatus;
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
        'today' => 'Today',
        'week' => 'This week',
        'month' => 'This month',
        'quarter' => 'This quarter',
    ];

    public function __construct(
        protected CrmMetricsService $crm,
        protected CompanyCalendarService $calendar,
        protected SalesTargetService $targets,
        protected MrrService $mrr,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, string $period): array
    {
        $period = array_key_exists($period, self::PERIODS) ? $period : 'month';
        [$from, $to, $previousFrom, $previousTo] = $this->window($period);
        $can = fn (string $ability): bool => Gate::forUser($user)->allows($ability);

        return [
            'user' => ['name' => $user->name],
            'period' => [
                'key' => $period,
                'label' => self::PERIODS[$period],
                'options' => collect(self::PERIODS)->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'kpis' => $this->kpis($user, $from, $to, $previousFrom, $previousTo, $can),
            'queue' => $this->queue($user, $can),
            'agenda' => $this->agenda($user),
            'funnel' => $this->funnel($user),
            'finance' => $can('view-finance') ? $this->finance($from, $to) : null,
            'growth' => $can('view-subscriptions') ? $this->growth($from, $to) : null,
            'operations' => $this->operations($from, $to, $can),
            'targets' => $can('crm.targets.view') ? $this->targetsBlock($user) : null,
            'customers' => $can('view-subscriptions') ? $this->customers() : null,
            'marketing' => $can('view-marketing') ? $this->marketing($from, $to) : null,
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    protected function window(string $period): array
    {
        $now = CarbonImmutable::now();

        $from = match ($period) {
            'today' => $now->startOfDay(),
            'week' => $now->startOfWeek(),
            'quarter' => $now->startOfQuarter(),
            default => $now->startOfMonth(),
        };

        $seconds = max($from->diffInSeconds($now), 1);
        $previousTo = $from->subSecond();
        $previousFrom = $previousTo->subSeconds($seconds);

        return [$from, $now, $previousFrom, $previousTo];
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

        return collect($this->crm->attention($user)['items'] ?? [])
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
    protected function finance(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $months = collect(range(5, 0))->map(function (int $back) {
            $start = CarbonImmutable::now()->startOfMonth()->subMonths($back);

            return [
                'label' => $start->format('M'),
                'value' => $this->collected($start, $start->endOfMonth()),
            ];
        })->all();

        $collected = $this->collected($from, $to);
        $spent = (float) CompanyExpense::query()->where('status', ExpenseStatus::Paid->value)->whereBetween('paid_at', [$from, $to])->sum('amount');

        $receivable = fn () => CommercialInvoice::query()->whereNotIn('status', CommercialInvoice::NOT_RECEIVABLE)->where('status', '!=', 'draft');
        $now = CarbonImmutable::now();

        return [
            'months' => $months,
            'collected' => $collected,
            'spent' => $spent,
            'net' => round($collected - $spent, 2),
            'outstanding' => (float) $receivable()->sum('final_amount'),
            /* How long what is owed has been owed: the part that is getting hard to collect is the last. */
            'ageing' => [
                ['label' => 'Under 30 days', 'value' => (float) $receivable()->where('created_at', '>', $now->subDays(30))->sum('final_amount')],
                ['label' => '30 to 60 days', 'value' => (float) $receivable()->whereBetween('created_at', [$now->subDays(60), $now->subDays(30)])->sum('final_amount')],
                ['label' => 'Over 60 days', 'value' => (float) $receivable()->where('created_at', '<=', $now->subDays(60))->sum('final_amount')],
            ],
            'refunded' => (float) CommercialPayment::where('payment_type', CommercialPayment::TYPE_REFUND)->whereBetween('paid_at', [$from, $to])->sum('amount'),
        ];
    }

    /**
     * Whether the book is growing: recurring revenue over time, and who joined
     * and who left in the window.
     *
     * @return array<string, mixed>
     */
    protected function growth(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $position = $this->mrr->currentPosition();
        $events = fn (array $names) => SubscriptionEvent::query()->whereIn('event', $names)->whereBetween('created_at', [$from, $to])->count();

        return [
            'mrr' => $position['mrr'],
            'arr' => round($position['mrr'] * 12, 2),
            'arpu' => $position['arpu'],
            'growth_rate' => $this->mrr->growthRate(),
            'history' => $this->mrr->history(6)->map(fn ($snapshot) => ['label' => CarbonImmutable::createFromFormat('Y-m', $snapshot->period)->format('M'), 'value' => (float) $snapshot->mrr])->values()->all(),
            'joined' => CompanySubscription::query()->whereBetween('created_at', [$from, $to])->count(),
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
    protected function operations(CarbonImmutable $from, CarbonImmutable $to, callable $can): ?array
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
     * This month's targets against what has been closed.
     *
     * @return array<string, mixed>
     */
    protected function targetsBlock(User $user): array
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
    protected function customers(): array
    {
        $due = CompanySubscription::query()
            ->where('status', SubscriptionStatus::Active->value)
            ->whereNull('canceled_at')
            ->whereBetween('ends_at', [now(), now()->addDays(30)]);

        $overdue = CompanySubscription::query()
            ->where('status', SubscriptionStatus::Active->value)
            ->whereNull('canceled_at')
            ->where('ends_at', '<', now());

        return [
            'accounts' => Organization::customerAccounts()->count(),
            'renewals_due_30' => (clone $due)->count(),
            'renewals_due_value' => round((float) (clone $due)->sum('mrr'), 2),
            'renewals_overdue' => $overdue->count(),
            'at_risk' => CustomerSuccessSnapshot::query()->whereIn('churn_risk', ['high', 'critical'])->count(),
            'in_onboarding' => OnboardingProgress::query()->where('status', '!=', 'completed')->count(),
            'href' => route('company.customer-success.accounts.index'),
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
