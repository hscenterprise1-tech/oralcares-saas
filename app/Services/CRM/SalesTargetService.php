<?php

namespace App\Services\CRM;

use App\LeadStatus;
use App\Models\Lead;
use App\Models\SalesTarget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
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
     * @return Collection<int, array<string, mixed>>
     */
    public function progress(int $organizationId, CarbonImmutable $month, ?array $onlyUserIds = null): Collection
    {
        $end = $month->endOfMonth();

        $targets = SalesTarget::query()
            ->where('organization_id', $organizationId)
            ->whereDate('period_month', $month->toDateString())
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('user_id', $onlyUserIds))
            ->get()
            ->keyBy('user_id');

        $won = Lead::query()
            ->where('organization_id', $organizationId)
            ->where('status', LeadStatus::Won)
            ->whereBetween('stage_entered_at', [$month, $end])
            ->whereNotNull('assigned_user_id')
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('assigned_user_id', $onlyUserIds))
            ->selectRaw('assigned_user_id, count(*) as deals, coalesce(sum(expected_arr), 0) as revenue')
            ->groupBy('assigned_user_id')
            ->get()
            ->keyBy('assigned_user_id');

        $open = Lead::query()
            ->where('organization_id', $organizationId)
            ->whereNotIn('status', [LeadStatus::Won, LeadStatus::Lost])
            ->whereNotNull('assigned_user_id')
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('assigned_user_id', $onlyUserIds))
            ->selectRaw('assigned_user_id, coalesce(sum(expected_arr * probability_to_close / 100), 0) as weighted')
            ->groupBy('assigned_user_id')
            ->get()
            ->keyBy('assigned_user_id');

        $userIds = $targets->keys()->merge($won->keys())->merge($open->keys())->unique()->values();
        $people = User::whereIn('id', $userIds)->get(['id', 'name', 'email'])->keyBy('id');

        return $userIds->map(function ($userId) use ($targets, $won, $open, $people) {
            $target = $targets->get($userId);
            $deals = (int) ($won->get($userId)->deals ?? 0);
            $revenue = (float) ($won->get($userId)->revenue ?? 0);
            $weighted = (float) ($open->get($userId)->weighted ?? 0);
            $targetRevenue = $target?->target_revenue !== null ? (float) $target->target_revenue : null;
            $targetDeals = $target?->target_deals;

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
            ];
        })->sortBy('name')->values();
    }

    public function set(int $organizationId, int $userId, CarbonImmutable $month, ?int $deals, ?float $revenue, ?User $actor): SalesTarget
    {
        return SalesTarget::query()->updateOrCreate(
            ['organization_id' => $organizationId, 'user_id' => $userId, 'period_month' => $month->toDateString()],
            ['target_deals' => $deals, 'target_revenue' => $revenue, 'set_by_user_id' => $actor?->id],
        );
    }
}
