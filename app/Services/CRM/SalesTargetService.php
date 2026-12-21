<?php

namespace App\Services\CRM;

use App\LeadStatus;
use App\Models\CompanyIncentive;
use App\Models\Lead;
use App\Models\SalesTarget;
use App\Models\User;
use App\PayrollPeriodStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Targets against what each rep has actually closed, with the weighted open
 * pipeline beside it so a rep can see whether the month is still reachable.
 *
 * "Closed" means a deal that moved to Won inside the month, valued at its
 * annual value — the same figure the pipeline and the deal page quote.
 */
class SalesTargetService
{
    public function monthStart(?string $month): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', ((string) $month).'-01')->startOfMonth();
        } catch (Throwable) {
            return CarbonImmutable::now()->startOfMonth();
        }
    }

    /**
     * One row per rep in the organisation who has a target or any deal activity.
     *
     * @param  list<int>|null  $onlyUserIds  Limit to these reps (a rep sees only themselves), null for everyone.
     * @param  list<int>  $alsoUserIds  Reps to list even with no target and no deals yet, so a new rep can be given a target.
     * @return Collection<int, array<string, mixed>>
     */
    /**
     * Who closed the most between two dates, on the same Booked ARR the targets use.
     *
     * The dashboard ranks people over whatever period it is showing; targets stay
     * monthly, so this is separate from {@see progress()}.
     *
     * @param  list<int>|null  $onlyUserIds
     * @return Collection<int, array{name: string, won: float}>
     */
    public function closedBetween(int $organizationId, CarbonImmutable $from, CarbonImmutable $to, ?array $onlyUserIds = null, int $limit = 3): Collection
    {
        $annual = Lead::annualValueExpression()->getValue(DB::connection()->getQueryGrammar());

        $won = Lead::query()
            ->where('organization_id', $organizationId)
            ->where('status', LeadStatus::Won)
            ->stageEnteredBetween($from, $to)
            ->whereNotNull('assigned_user_id')
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('assigned_user_id', $onlyUserIds))
            ->selectRaw('assigned_user_id, coalesce(sum('.$annual.'), 0) as revenue')
            ->groupBy('assigned_user_id')
            ->get()
            ->filter(fn ($row) => (float) $row->revenue > 0)
            ->sortByDesc('revenue')
            ->take($limit);

        $people = User::whereIn('id', $won->pluck('assigned_user_id'))->get(['id', 'name'])->keyBy('id');

        return $won->map(fn ($row) => [
            'name' => $people[$row->assigned_user_id]->name ?? 'Unknown',
            'won' => (float) $row->revenue,
        ])->values();
    }

    public function progress(int $organizationId, CarbonImmutable $month, ?array $onlyUserIds = null, array $alsoUserIds = []): Collection
    {
        $end = $month->endOfMonth();
        /* Targets and incentives are measured on Booked ARR: see RevenueMetrics. */
        $annual = Lead::annualValueExpression()->getValue(DB::connection()->getQueryGrammar());

        $targets = SalesTarget::query()
            ->where('organization_id', $organizationId)
            ->whereDate('period_month', $month->toDateString())
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('user_id', $onlyUserIds))
            ->get()
            ->keyBy('user_id');

        $won = Lead::query()
            ->where('organization_id', $organizationId)
            ->where('status', LeadStatus::Won)
            ->stageEnteredBetween($month, $end)
            ->whereNotNull('assigned_user_id')
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('assigned_user_id', $onlyUserIds))
            ->selectRaw('assigned_user_id, count(*) as deals, coalesce(sum('.$annual.'), 0) as revenue')
            ->groupBy('assigned_user_id')
            ->get()
            ->keyBy('assigned_user_id');

        $open = Lead::query()
            ->where('organization_id', $organizationId)
            ->whereNotIn('status', [LeadStatus::Won, LeadStatus::Lost])
            ->whereNotNull('assigned_user_id')
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('assigned_user_id', $onlyUserIds))
            ->selectRaw('assigned_user_id, coalesce(sum('.$annual.' * probability_to_close / 100), 0) as weighted')
            ->groupBy('assigned_user_id')
            ->get()
            ->keyBy('assigned_user_id');

        $userIds = $targets->keys()->merge($won->keys())->merge($open->keys())->merge($alsoUserIds)->unique()->values();
        $people = User::whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id');
        $awards = $this->awards($month, $userIds->all());

        return $userIds->map(function ($userId) use ($targets, $won, $open, $people, $awards) {
            $target = $targets->get($userId);
            $deals = (int) ($won->get($userId)->deals ?? 0);
            $revenue = (float) ($won->get($userId)->revenue ?? 0);
            $weighted = (float) ($open->get($userId)->weighted ?? 0);
            $targetRevenue = $target?->target_revenue !== null ? (float) $target->target_revenue : null;
            $targetDeals = $target?->target_deals;

            $incentive = $this->incentive($target, $revenue, $targetRevenue);

            if ($incentive !== null) {
                $incentive = $this->withSalaryStanding($incentive, $awards->get($userId));
            }

            return [
                'user_id' => (int) $userId,
                'name' => $people[$userId]->name ?? 'Unknown',
                /* Two people can share a name; the address is what tells the rows apart. */
                'email' => $people[$userId]->email ?? null,
                'target_deals' => $targetDeals,
                'target_revenue' => $targetRevenue,
                'won_deals' => $deals,
                'won_revenue' => $revenue,
                'weighted_pipeline' => round($weighted, 2),
                'revenue_percent' => $targetRevenue ? (int) round($revenue / $targetRevenue * 100) : null,
                'deals_percent' => $targetDeals ? (int) round($deals / $targetDeals * 100) : null,
                /* Won so far plus what the open pipeline is expected to add. */
                'forecast_revenue' => round($revenue + $weighted, 2),
                'on_track' => $targetRevenue ? ($revenue + $weighted) >= $targetRevenue : null,
                'incentive' => $incentive,
            ];
        })->sortBy('name')->values();
    }

    /** The name a month's earning is written to Incentives under, which is also how it is found again. */
    public static function awardName(CarbonImmutable $month): string
    {
        return 'Sales incentive, '.$month->format('M Y');
    }

    /**
     * The incentive records already raised from a month's targets, by rep.
     *
     * @param  list<int>  $userIds
     * @return Collection<int, CompanyIncentive>
     */
    public function awards(CarbonImmutable $month, array $userIds): Collection
    {
        return CompanyIncentive::query()
            ->where('description', self::awardName($month))
            ->whereHas('employee', fn ($q) => $q->whereIn('user_id', $userIds))
            ->with(['employee:id,user_id', 'payrollEntry.period'])
            ->get()
            ->keyBy(fn (CompanyIncentive $award) => $award->employee->user_id);
    }

    /**
     * Where the money has got to once it went to payroll. A paid salary run
     * settles the incentive here too, so nobody pays it a second time by hand.
     *
     * @param  array<string, mixed>  $incentive
     * @return array<string, mixed>
     */
    protected function withSalaryStanding(array $incentive, ?CompanyIncentive $award): array
    {
        $run = $award?->payrollEntry?->period;
        $paidWithSalary = $run?->status === PayrollPeriodStatus::Paid;

        if ($paidWithSalary) {
            $incentive['paid_at'] ??= $run->paid_at?->toIso8601String();
        }

        $incentive['on_payslip'] = $run !== null;
        $incentive['salary_label'] = match (true) {
            $paidWithSalary => "Paid with {$run->label}",
            $run !== null => "On {$run->label} payslip",
            $award !== null && ! $award->outside_payroll => 'Goes with next salary',
            default => null,
        };

        return $incentive;
    }

    /**
     * What a rep has earned so far, and what they would earn at the target.
     *
     * Commission is a share of everything closed; the bonus is paid once the
     * revenue target is reached; the accelerator is an extra share of whatever
     * was closed above the target.
     *
     * @return array<string, mixed>|null Null when no incentive is set for the rep this month.
     */
    public function incentive(?SalesTarget $target, float $revenue, ?float $targetRevenue): ?array
    {
        $bonus = $target?->incentive_bonus !== null ? (float) $target->incentive_bonus : null;
        $commission = $target?->incentive_commission_percent !== null ? (float) $target->incentive_commission_percent : null;
        $accelerator = $target?->incentive_accelerator_percent !== null ? (float) $target->incentive_accelerator_percent : null;

        if (! $bonus && ! $commission && ! $accelerator) {
            return null;
        }

        $reached = $targetRevenue !== null && $targetRevenue > 0 && $revenue >= $targetRevenue;
        $earn = fn (float $closed): float => round(
            $closed * ($commission ?? 0) / 100
            + (($targetRevenue !== null && $closed >= $targetRevenue) ? ($bonus ?? 0) : 0)
            + ($targetRevenue !== null ? max(0, $closed - $targetRevenue) * ($accelerator ?? 0) / 100 : 0),
            2,
        );

        return [
            'bonus' => $bonus,
            'commission_percent' => $commission,
            'accelerator_percent' => $accelerator,
            'earned' => $earn($revenue),
            'at_target' => $targetRevenue !== null ? $earn($targetRevenue) : null,
            'target_reached' => $reached,
            'paid_at' => $target?->incentive_paid_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{target_deals?: int|null, target_revenue?: float|null, incentive_bonus?: float|null, incentive_commission_percent?: float|null, incentive_accelerator_percent?: float|null}  $values
     */
    public function set(int $organizationId, int $userId, CarbonImmutable $month, array $values, ?User $actor): SalesTarget
    {
        $target = SalesTarget::query()->firstOrNew(
            ['organization_id' => $organizationId, 'user_id' => $userId, 'period_month' => $month->toDateString()],
        );

        $target->fill($values + ['target_deals' => null, 'target_revenue' => null, 'incentive_bonus' => null, 'incentive_commission_percent' => null, 'incentive_accelerator_percent' => null]);
        $target->set_by_user_id = $actor?->id;
        /* Changing the incentive reopens it: what was paid no longer matches. */
        if ($target->isDirty(['incentive_bonus', 'incentive_commission_percent', 'incentive_accelerator_percent', 'target_revenue'])) {
            $target->incentive_paid_at = null;
        }
        $target->save();

        return $target;
    }

    /**
     * Carry last month's targets and incentives forward for reps who have none yet this month.
     *
     * @param  list<int>|null  $onlyUserIds
     * @return int How many reps were given a target.
     */
    public function copyFromPrevious(int $organizationId, CarbonImmutable $month, ?array $onlyUserIds, ?User $actor): int
    {
        $previous = SalesTarget::query()
            ->where('organization_id', $organizationId)
            ->whereDate('period_month', $month->subMonth()->toDateString())
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('user_id', $onlyUserIds))
            ->get();

        $already = SalesTarget::query()
            ->where('organization_id', $organizationId)
            ->whereDate('period_month', $month->toDateString())
            ->pluck('user_id')
            ->all();

        $copied = 0;
        foreach ($previous->reject(fn ($t) => in_array($t->user_id, $already, true)) as $old) {
            $this->set($organizationId, $old->user_id, $month, [
                'target_deals' => $old->target_deals,
                'target_revenue' => $old->target_revenue !== null ? (float) $old->target_revenue : null,
                'incentive_bonus' => $old->incentive_bonus !== null ? (float) $old->incentive_bonus : null,
                'incentive_commission_percent' => $old->incentive_commission_percent !== null ? (float) $old->incentive_commission_percent : null,
                'incentive_accelerator_percent' => $old->incentive_accelerator_percent !== null ? (float) $old->incentive_accelerator_percent : null,
            ], $actor);
            $copied++;
        }

        return $copied;
    }
}
