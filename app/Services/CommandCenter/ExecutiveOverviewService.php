<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use App\LeadStatus;
use App\Models\CommercialPayment;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Services\CustomerSuccess\CustomerStateService;
use App\Services\Dashboard\CompanyDashboardService;
use App\Services\Finance\CollectionsService;
use App\Services\Finance\MrrService;
use App\Services\Finance\RevenueMetrics;
use App\SubscriptionStatus;
use App\Support\CrmScope;
use App\Support\Finance\ContractValueAccess;
use App\Support\Specialty\SpecialtyRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The executive overview: how many customers there are, what state they are in,
 * what they pay, and whether the book is growing.
 *
 * It owns no formula of its own for any figure the ordinary Dashboard already
 * has. Recurring revenue, the customer ladder, the sales window, churn events
 * and the money figures are read from the same services the Dashboard and the
 * pages behind it read, so a number here can never disagree with its source
 * page. What this class adds is only counting that no other page does across the
 * whole book: customer organizations by the state of their latest contract,
 * clinics and branches by status, specialties, and renewals at 60 and 90 days.
 *
 * Every tenant-side figure is a count. Nothing here reads a patient, a case, an
 * invoice line or any clinical row.
 */
class ExecutiveOverviewService
{
    public function __construct(
        protected CompanyDashboardService $dashboard,
        protected MrrService $mrr,
        protected RevenueMetrics $revenue,
        protected CollectionsService $collections,
        protected SpecialtyRegistry $specialties,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, string $period): array
    {
        $period = array_key_exists($period, CompanyDashboardService::PERIODS) ? $period : 'month';
        [$from, $to] = $this->dashboard->window($period);
        $sees = fn (string $block): bool => CommandCenterAccess::canSee($user, $block);
        $sellsValue = ContractValueAccess::canSee($user);

        /* What is owed is asked for by two blocks below; one query serves both. */
        return $this->collections->sharingSummary(fn (): array => [
            'period' => [
                'key' => $period,
                'label' => CompanyDashboardService::PERIODS[$period],
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'options' => collect(CompanyDashboardService::PERIODS)->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])->values()->all(),
            ],
            'organizations' => $sees('organizations') ? $this->organizations($from, $to) : null,
            'footprint' => $sees('organizations') ? $this->footprint($sees('usage')) : null,
            'pipeline' => $sees('pipeline') ? $this->pipeline($from, $to) : null,
            'subscriptions' => $sees('subscriptions') ? $this->subscriptions($user, $from, $to, $sellsValue) : null,
            'revenue' => $sees('money') ? $this->revenueBlock($from, $to) : null,
            'receivables' => $sees('receivables') ? $this->receivables() : null,
            'products' => $sees('subscriptions') && $sellsValue ? $this->products() : null,
            'unavailable' => $this->unavailable(),
        ]);
    }

    /**
     * Customer organizations by the state of their latest contract.
     *
     * A customer organization has no status column of its own; its state is
     * what its latest contract says, so that is what is counted — one source,
     * one row per organization, in one grouped query.
     *
     * @return array<string, mixed>
     */
    public function organizations(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $total = Organization::query()->customerAccounts()->count();

        $latest = DB::table('company_subscriptions')
            ->selectRaw('MAX(id) AS id')
            ->whereIn('organization_id', Organization::query()->customerAccounts()->select('organizations.id'))
            ->groupBy('organization_id');

        $rows = DB::table('company_subscriptions as s')
            ->joinSub($latest, 'latest', 'latest.id', '=', 's.id')
            ->selectRaw('s.status AS status, (s.trial_ends_at IS NOT NULL) AS is_trial, COUNT(*) AS n')
            ->groupBy('s.status', DB::raw('(s.trial_ends_at IS NOT NULL)'))
            ->get();

        $states = ['active' => 0, 'trial' => 0, 'suspended' => 0, 'expired' => 0, 'cancelled' => 0, 'pending' => 0, 'other' => 0];

        foreach ($rows as $row) {
            $key = match (true) {
                $row->status === SubscriptionStatus::Active->value && (bool) $row->is_trial => 'trial',
                $row->status === SubscriptionStatus::Active->value => 'active',
                $row->status === SubscriptionStatus::Suspended->value => 'suspended',
                $row->status === SubscriptionStatus::Expired->value => 'expired',
                $row->status === SubscriptionStatus::Cancelled->value => 'cancelled',
                in_array($row->status, [SubscriptionStatus::Draft->value, SubscriptionStatus::Pending->value], true) => 'pending',
                default => 'other',
            };
            $states[$key] += (int) $row->n;
        }

        return [
            'total' => $total,
            'registered_in_period' => Organization::query()->customerAccounts()->whereBetween('organizations.created_at', [$from, $to])->count(),
            'states' => $states + ['none' => max($total - array_sum($states), 0)],
            /* Inactive is the two contract endings a customer can reach: it ran out, or it was cancelled. */
            'inactive' => $states['expired'] + $states['cancelled'],
        ];
    }

    /**
     * Clinics, branches, specialties and — where the viewer may read usage —
     * doctors and staff. Counts only.
     *
     * @return array<string, mixed>
     */
    public function footprint(bool $withPeople): array
    {
        $clinics = fn (): QueryBuilder => DB::table('clinics')->whereIn('organization_id', Organization::query()->customerAccounts()->select('organizations.id'));
        $clinicIds = fn (): QueryBuilder => $clinics()->select('clinics.id');

        $clinicStatus = $clinics()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $branchStatus = DB::table('branches')->whereIn('clinic_id', $clinicIds())->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        $bySpecialty = DB::table('clinic_specialties')
            ->where('status', 'active')
            ->whereIn('clinic_id', $clinicIds())
            ->selectRaw('specialty_key, COUNT(DISTINCT clinic_id) AS n')
            ->groupBy('specialty_key')
            ->orderByDesc('n')
            ->get()
            ->map(fn ($row) => [
                'key' => (string) $row->specialty_key,
                'label' => $this->specialties->get((string) $row->specialty_key)['label'] ?? Str::headline((string) $row->specialty_key),
                'clinics' => (int) $row->n,
            ])
            ->values()
            ->all();

        $block = [
            'clinics' => [
                'total' => (int) $clinicStatus->sum(),
                'active' => (int) ($clinicStatus['active'] ?? 0),
                'inactive' => (int) ($clinicStatus['inactive'] ?? 0),
                'suspended' => (int) ($clinicStatus['suspended'] ?? 0),
            ],
            'branches' => [
                'total' => (int) $branchStatus->sum(),
                'active' => (int) ($branchStatus['active'] ?? 0),
            ],
            'specialties' => $bySpecialty,
            'doctors' => null,
            'staff' => null,
        ];

        if ($withPeople) {
            $block['doctors'] = DB::table('doctor_profiles')->where('is_active', true)->whereIn('clinic_id', $clinicIds())->count();
            $block['staff'] = DB::table('clinic_employees')->where('status', 'active')->whereIn('clinic_id', $clinicIds())->count();
        }

        return $block;
    }

    /**
     * New leads, deals won and lost in the window.
     *
     * Won and new leads are the Dashboard's own numbers. The win rate is won
     * over won plus lost in the same window — deals that were decided — and is
     * withheld when nothing was decided, rather than shown as zero.
     *
     * @return array<string, mixed>
     */
    public function pipeline(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sales = $this->dashboard->sales($from, $to);
        $lost = Lead::query()->where('status', LeadStatus::Lost)->stageEnteredBetween($from, $to)->count();
        $decided = $sales['won'] + $lost;

        return [
            'new_leads' => $sales['new_leads'],
            'marketing_leads' => $sales['marketing_leads'],
            'won' => $sales['won'],
            'lost' => $lost,
            'win_rate' => $decided > 0 ? round($sales['won'] / $decided * 100, 1) : null,
        ];
    }

    /**
     * Active contracts, what is coming up for renewal, what has ended and how
     * the book moved in the window.
     *
     * @return array<string, mixed>
     */
    public function subscriptions(User $user, CarbonImmutable $from, CarbonImmutable $to, bool $withValue): array
    {
        $position = $this->mrr->currentPosition();
        $customers = $this->dashboard->customers($user);
        $growth = $this->dashboard->growth($from, $to);

        $renewals = CrmScope::customerAccounts($user)
            ->join('customer_success_snapshots as css', 'css.organization_id', '=', 'organizations.id')
            ->whereRaw(CustomerStateService::CUSTOMER_SQL)
            ->toBase()
            ->selectRaw('SUM(CASE WHEN css.days_to_expiry BETWEEN 0 AND 30 THEN 1 ELSE 0 END) AS due_30')
            ->selectRaw('SUM(CASE WHEN css.days_to_expiry BETWEEN 0 AND 60 THEN 1 ELSE 0 END) AS due_60')
            ->selectRaw('SUM(CASE WHEN css.days_to_expiry BETWEEN 0 AND 90 THEN 1 ELSE 0 END) AS due_90')
            ->first();

        $ended = CompanySubscription::query()->heldByCustomers()->sold()
            ->whereIn('company_subscriptions.status', [SubscriptionStatus::Expired->value, SubscriptionStatus::Cancelled->value])
            ->toBase()
            ->selectRaw('company_subscriptions.status AS status, COUNT(*) AS n')
            ->groupBy('company_subscriptions.status')
            ->pluck('n', 'status');

        $renewed = (int) $growth['renewed'];
        $left = (int) $growth['left'];

        return [
            'active' => $position['active_subscriptions'],
            'active_clinics' => $position['active_clinics'],
            'expired' => (int) ($ended[SubscriptionStatus::Expired->value] ?? 0),
            'cancelled' => (int) ($ended[SubscriptionStatus::Cancelled->value] ?? 0),
            'past_end_date' => $customers['renewals_overdue'],
            'renewals_due' => [
                'd30' => (int) ($renewals->due_30 ?? 0),
                'd60' => (int) ($renewals->due_60 ?? 0),
                'd90' => (int) ($renewals->due_90 ?? 0),
            ],
            'joined' => $growth['joined'],
            'renewed' => $renewed,
            'left' => $left,
            /* Of the contracts that reached a decision in the window, the share that renewed. Withheld when none did. */
            'renewal_rate' => ($renewed + $left) > 0 ? round($renewed / ($renewed + $left) * 100, 1) : null,
            'may_leave' => $customers['may_leave'],
            'in_onboarding' => $customers['in_onboarding'],
            'mrr' => $withValue ? $position['mrr'] : null,
            'arr' => $withValue ? $growth['arr'] : null,
            'arpu' => $withValue ? $position['arpu'] : null,
            'mrr_change' => $withValue ? $growth['mrr_change'] : null,
            'mrr_unrecorded' => $position['unrecorded'],
            'mrr_history' => $withValue ? $growth['history'] : null,
            'renewals_due_value' => $withValue ? $customers['renewals_due_value'] : null,
        ];
    }

    /**
     * What came in, what is still owed and what was handed back.
     *
     * @return array<string, mixed>
     */
    public function revenueBlock(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $finance = $this->dashboard->finance($from, $to);

        return [
            'collected' => $this->revenue->collected($from, $to),
            'months' => $finance['months'],
            'refunded' => (float) $finance['refunded'],
            'refund_count' => CommercialPayment::query()->where('payment_type', CommercialPayment::TYPE_REFUND)->whereBetween('paid_at', [$from, $to])->count(),
            'voided_count' => CommercialPayment::query()->where('payment_type', CommercialPayment::TYPE_VOID)->whereBetween('paid_at', [$from, $to])->count(),
        ];
    }

    /**
     * Money owed to the company today, and how much of it is past its date.
     *
     * @return array<string, mixed>
     */
    public function receivables(): array
    {
        $owed = $this->collections->summary();

        return [
            'outstanding' => $owed['amount'],
            'bills' => $owed['count'],
            'late' => $owed['late'],
            'late_amount' => $owed['late_amount'],
            'ageing' => [
                ['label' => 'Under 30 days', 'value' => $owed['raised']['under_30']],
                ['label' => '30 to 60 days', 'value' => $owed['raised']['from_30_to_60']],
                ['label' => 'Over 60 days', 'value' => $owed['raised']['over_60']],
            ],
        ];
    }

    /**
     * Recurring revenue by plan: what each product earns today.
     *
     * @return list<array{plan: string, subscriptions: int, mrr: float}>
     */
    public function products(): array
    {
        return CompanySubscription::query()->heldByCustomers()->sold()
            ->where('company_subscriptions.status', SubscriptionStatus::Active->value)
            ->leftJoin('company_plans', 'company_plans.id', '=', 'company_subscriptions.company_plan_id')
            ->toBase()
            ->selectRaw("COALESCE(company_plans.name, 'No plan recorded') AS plan")
            ->selectRaw('COUNT(*) AS subscriptions')
            ->selectRaw('COALESCE(SUM(company_subscriptions.mrr), 0) AS mrr')
            ->groupBy('company_plans.id', 'company_plans.name')
            ->orderByDesc('mrr')
            ->get()
            ->map(fn ($row) => [
                'plan' => (string) $row->plan,
                'subscriptions' => (int) $row->subscriptions,
                'mrr' => round((float) $row->mrr, 2),
            ])
            ->all();
    }

    /**
     * What this page cannot say, and why — so an absent figure reads as absent,
     * never as zero.
     *
     * @return list<array{key: string, label: string, reason: string}>
     */
    public function unavailable(): array
    {
        return [
            [
                'key' => 'failed_payments',
                'label' => 'Failed payments',
                'reason' => 'The company ledger records payments that succeeded and payments that were voided. A payment that failed is never written, so there is nothing to count. Money that is owed and late is shown under Receivables.',
            ],
            [
                'key' => 'churned_mrr',
                'label' => 'Churned recurring revenue',
                'reason' => 'Contract end events carry no recurring-revenue amount, so lost revenue cannot be summed. Contracts that left are counted instead.',
            ],
        ];
    }
}
