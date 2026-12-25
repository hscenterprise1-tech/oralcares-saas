<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use App\Models\ClinicProvisioningRun;
use App\Models\CompanySubscription;
use App\Models\Organization;
use App\Models\Trial;
use App\Models\User;
use App\ProvisioningRunStatus;
use App\Services\CustomerSuccess\CustomerStateService;
use App\SubscriptionStatus;
use App\TrialStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * How the SaaS itself is running: whether customers are healthy, whether their
 * contracts and trials are in order, whether provisioning is failing, and who
 * is suspended.
 *
 * Every list is a short worklist of real rows with the link that opens the row,
 * not a chart. Customer health is read from the Customer Success snapshot —
 * the one place health is computed — and the snapshot's own age is shown, so a
 * stale snapshot cannot pass as a current one.
 */
class SaasOperationsService
{
    /** How many rows each worklist shows; the count beside it is always the true total. */
    public const WORKLIST = 6;

    /** A contract or trial ending inside this many days is "ending soon". */
    public const ENDING_SOON_DAYS = 7;

    /**
     * @return array<string, mixed>
     */
    public function build(User $user): array
    {
        $sees = fn (string $block): bool => CommandCenterAccess::canSee($user, $block);

        return [
            'customer_health' => $sees('organizations') ? $this->customerHealth() : null,
            'contracts' => $sees('subscriptions') ? $this->contracts() : null,
            'entitlements' => $sees('usage') ? $this->entitlements() : null,
            'trials' => $sees('trials') ? $this->trials() : null,
            'provisioning' => $sees('provisioning') ? $this->provisioning() : null,
            'onboarding' => $sees('onboarding') ? $this->onboarding() : null,
            'suspended' => $sees('organizations') ? $this->suspended() : null,
        ];
    }

    /**
     * Churn risk across the customer book and the accounts in the worst shape.
     *
     * @return array<string, mixed>
     */
    public function customerHealth(): array
    {
        $customers = fn () => Organization::query()->customerAccounts()
            ->join('customer_success_snapshots as css', 'css.organization_id', '=', 'organizations.id')
            ->whereRaw(CustomerStateService::CUSTOMER_SQL);

        $row = $customers()->toBase()
            ->selectRaw('COUNT(*) AS accounts')
            ->selectRaw("SUM(CASE WHEN LOWER(COALESCE(css.churn_risk, '')) = 'high' THEN 1 ELSE 0 END) AS high")
            ->selectRaw("SUM(CASE WHEN LOWER(COALESCE(css.churn_risk, '')) = 'medium' THEN 1 ELSE 0 END) AS medium")
            ->selectRaw("SUM(CASE WHEN LOWER(COALESCE(css.churn_risk, '')) = 'low' THEN 1 ELSE 0 END) AS low")
            ->selectRaw('AVG(css.health_score) AS average_score')
            ->selectRaw('MAX(css.computed_at) AS latest')
            ->selectRaw('MIN(css.computed_at) AS oldest')
            ->first();

        $worst = $customers()->toBase()
            ->whereRaw("LOWER(COALESCE(css.churn_risk, '')) = 'high'")
            ->orderBy('css.health_score')
            ->limit(self::WORKLIST)
            ->get(['organizations.id', 'organizations.name', 'css.health_score', 'css.churn_risk', 'css.days_to_expiry'])
            ->map(fn ($org) => [
                'id' => (int) $org->id,
                'name' => (string) $org->name,
                'health_score' => $org->health_score !== null ? (int) $org->health_score : null,
                'days_to_expiry' => $org->days_to_expiry !== null ? (int) $org->days_to_expiry : null,
                'href' => route('company.customer-success.accounts.show', $org->id),
            ])->all();

        $latest = $row->latest ? CarbonImmutable::parse($row->latest) : null;

        return [
            'accounts' => (int) ($row->accounts ?? 0),
            'high_risk' => (int) ($row->high ?? 0),
            'medium_risk' => (int) ($row->medium ?? 0),
            'low_risk' => (int) ($row->low ?? 0),
            'average_score' => $row->average_score !== null ? (int) round((float) $row->average_score) : null,
            'snapshot_latest' => $latest?->toIso8601String(),
            'snapshot_oldest' => $row->oldest ? CarbonImmutable::parse($row->oldest)->toIso8601String() : null,
            /* A health picture older than a day is reported as old, not as current. */
            'snapshot_is_stale' => $latest === null || $latest->lt(now()->subDay()),
            'worklist' => $worst,
        ];
    }

    /**
     * Contract state counts and the contracts that have already run out.
     *
     * @return array<string, mixed>
     */
    public function contracts(): array
    {
        $byStatus = CompanySubscription::query()->heldByCustomers()->sold()
            ->toBase()
            ->selectRaw('company_subscriptions.status AS status, COUNT(*) AS n')
            ->groupBy('company_subscriptions.status')
            ->pluck('n', 'status');

        $pastEnd = CompanySubscription::query()->heldByCustomers()->sold()
            ->where('company_subscriptions.status', SubscriptionStatus::Active->value)
            ->whereNotNull('company_subscriptions.ends_at')
            ->where('company_subscriptions.ends_at', '<', now());

        return [
            'by_status' => collect(SubscriptionStatus::cases())
                ->mapWithKeys(fn (SubscriptionStatus $status) => [$status->value => (int) ($byStatus[$status->value] ?? 0)])
                ->all(),
            'active_past_end_date' => (clone $pastEnd)->count(),
            'worklist' => (clone $pastEnd)
                ->with('organization:id,name')
                ->orderBy('company_subscriptions.ends_at')
                ->limit(self::WORKLIST)
                ->get()
                ->map(fn (CompanySubscription $subscription) => [
                    'id' => $subscription->id,
                    'name' => $subscription->organization?->name ?? 'Organization',
                    'ended' => $subscription->ends_at?->format('d M Y'),
                    'href' => route('company.customer-success.subscriptions.show', $subscription),
                ])->all(),
        ];
    }

    /**
     * Customers over, or close to, what they bought.
     *
     * @return array<string, mixed>
     */
    public function entitlements(): array
    {
        $row = Organization::query()->customerAccounts()
            ->join('customer_success_snapshots as css', 'css.organization_id', '=', 'organizations.id')
            ->whereRaw(CustomerStateService::CUSTOMER_SQL)
            ->toBase()
            ->selectRaw('SUM(CASE WHEN css.seat_utilization_pct > 100 THEN 1 ELSE 0 END) AS seats_over')
            ->selectRaw('SUM(CASE WHEN css.seat_utilization_pct BETWEEN 90 AND 100 THEN 1 ELSE 0 END) AS seats_near')
            ->selectRaw('SUM(CASE WHEN css.branch_utilization_pct > 100 THEN 1 ELSE 0 END) AS branches_over')
            ->selectRaw('SUM(CASE WHEN css.branch_utilization_pct BETWEEN 90 AND 100 THEN 1 ELSE 0 END) AS branches_near')
            ->first();

        return [
            'seats_over' => (int) ($row->seats_over ?? 0),
            'seats_near' => (int) ($row->seats_near ?? 0),
            'branches_over' => (int) ($row->branches_over ?? 0),
            'branches_near' => (int) ($row->branches_near ?? 0),
        ];
    }

    /**
     * Trials still running, how many end this week and how many are in grace.
     *
     * @return array<string, mixed>
     */
    public function trials(): array
    {
        $running = [TrialStatus::Active->value, TrialStatus::EndingSoon->value, TrialStatus::Extended->value, TrialStatus::InGrace->value];
        $query = Trial::query()->whereIn('status', $running);
        $soon = (clone $query)->whereBetween('end_date', [now()->startOfDay(), now()->addDays(self::ENDING_SOON_DAYS)->endOfDay()]);

        return [
            'running' => (clone $query)->count(),
            'ending_soon' => (clone $soon)->count(),
            'in_grace' => (clone $query)->where('status', TrialStatus::InGrace->value)->count(),
            'worklist' => (clone $soon)->with('lead:id,company_name')->orderBy('end_date')->limit(self::WORKLIST)->get()
                ->map(fn (Trial $trial) => [
                    'id' => $trial->id,
                    'name' => $trial->lead?->company_name ?? 'Trial',
                    'ends' => $trial->end_date?->format('d M Y'),
                    'href' => route('company.crm.trials.show', $trial),
                ])->all(),
        ];
    }

    /**
     * Provisioning runs over the last thirty days, and the failures still open.
     *
     * A failure is "open" when the run is still in the Failed state; a retry
     * that succeeds moves the same run on, so a recovered failure drops out of
     * the list by itself.
     *
     * @return array<string, mixed>
     */
    public function provisioning(): array
    {
        $recent = ClinicProvisioningRun::query()->where('created_at', '>=', now()->subDays(30));
        $byStatus = (clone $recent)->toBase()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        $failed = ClinicProvisioningRun::query()->where('status', ProvisioningRunStatus::Failed->value);

        return [
            'last_30_days' => collect(ProvisioningRunStatus::cases())
                ->mapWithKeys(fn (ProvisioningRunStatus $status) => [$status->value => (int) ($byStatus[$status->value] ?? 0)])
                ->all(),
            'failed_open' => (clone $failed)->count(),
            'worklist' => (clone $failed)->orderByDesc('finished_at')->orderByDesc('id')->limit(self::WORKLIST)->get()
                ->map(fn (ClinicProvisioningRun $run) => [
                    'id' => $run->id,
                    'organization_id' => $run->organization_id,
                    'organization' => $run->organization_id ? (string) DB::table('organizations')->where('id', $run->organization_id)->value('name') : null,
                    'stage' => $run->current_stage,
                    'attempts' => (int) $run->attempts,
                    'error' => $run->last_error ? Str::limit(trim(strtok($run->last_error, "\n") ?: ''), 160) : null,
                    'failed_at' => ($run->finished_at ?? $run->updated_at)?->toIso8601String(),
                    'href' => $run->organization_id ? route('company.customer-success.accounts.show', $run->organization_id) : route('company.customer-success.setup.index'),
                ])->all(),
        ];
    }

    /**
     * Customers that have not finished setting up.
     *
     * @return array<string, mixed>
     */
    public function onboarding(): array
    {
        $row = Organization::query()->customerAccounts()
            ->join('customer_success_snapshots as css', 'css.organization_id', '=', 'organizations.id')
            ->whereRaw(CustomerStateService::SUBSCRIBED_SQL)
            ->toBase()
            ->selectRaw('COUNT(*) AS subscribed')
            ->selectRaw("SUM(CASE WHEN COALESCE(css.onboarding_status, 'completed') = 'completed' THEN 1 ELSE 0 END) AS completed")
            ->first();

        $subscribed = (int) ($row->subscribed ?? 0);
        $completed = (int) ($row->completed ?? 0);

        return [
            'subscribed' => $subscribed,
            'completed' => $completed,
            'in_progress' => $subscribed - $completed,
            'completion_rate' => $subscribed > 0 ? round($completed / $subscribed * 100, 1) : null,
        ];
    }

    /**
     * Clinics and contracts that have been suspended.
     *
     * @return array<string, mixed>
     */
    public function suspended(): array
    {
        $clinics = DB::table('clinics')
            ->join('organizations', 'organizations.id', '=', 'clinics.organization_id')
            ->whereNull('organizations.deleted_at')
            ->where('organizations.role', 'customer')
            ->where('clinics.status', 'suspended');

        return [
            'clinics' => (clone $clinics)->count(),
            'contracts' => CompanySubscription::query()->heldByCustomers()->where('company_subscriptions.status', SubscriptionStatus::Suspended->value)->count(),
            'worklist' => (clone $clinics)->orderBy('clinics.name')->limit(self::WORKLIST)
                ->get(['organizations.id as organization_id', 'organizations.name as organization', 'clinics.name as clinic'])
                ->map(fn ($row) => [
                    'organization' => (string) $row->organization,
                    'clinic' => (string) $row->clinic,
                    'href' => route('company.customer-success.accounts.show', $row->organization_id),
                ])->all(),
        ];
    }
}
