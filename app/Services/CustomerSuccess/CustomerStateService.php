<?php

declare(strict_types=1);

namespace App\Services\CustomerSuccess;

use App\Models\Organization;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * What state a customer is in, and the one thing to do next.
 *
 * One ladder, read by Today, the Customers list and the customer's own page, so
 * the three can never tell a rep different things about the same account. The
 * rungs are exclusive: an account that is both past its date and over its seats
 * is "past its date" until that is dealt with, and is counted once.
 *
 * The SQL here and the PHP below describe the same ladder. The SQL sorts a book
 * too large to load; the PHP words one account that is already loaded.
 */
class CustomerStateService
{
    /** Days before the end date from which a contract needs somebody. */
    public const RENEWAL_WINDOW_DAYS = 30;

    /**
     * The lanes of work, most urgent first.
     *
     * @var list<string>
     */
    public const LANES = ['renew', 'rescue', 'grow', 'setup'];

    /** An account that has been given a contract, paid or on trial. */
    public const SUBSCRIBED_SQL = "(css.has_subscription = 1 OR COALESCE(css.stage, 'not_provisioned') <> 'not_provisioned')";

    /** A contract still marked as a trial: converting it to a sale clears the date. */
    public const TRIAL_SQL = 'EXISTS (SELECT 1 FROM company_subscriptions trial WHERE trial.id = css.active_subscription_id AND trial.trial_ends_at IS NOT NULL)';

    /** An account that has bought something, whatever has happened since. A trial has not. */
    public const CUSTOMER_SQL = '('.self::SUBSCRIBED_SQL.' AND NOT '.self::TRIAL_SQL.')';

    /**
     * Narrow a query joined to `customer_success_snapshots as css` to one lane.
     *
     * Each lane leaves out the lanes above it, so the lanes add up to the
     * number of customers who need somebody.
     */
    public function whereLane(Builder $query, string $lane): Builder
    {
        $query->whereRaw(self::CUSTOMER_SQL);

        foreach (self::LANES as $candidate) {
            [$sql, $bindings] = $this->laneCondition($candidate);

            if ($candidate === $lane) {
                return $query->whereRaw("({$sql})", $bindings);
            }

            $query->whereRaw("NOT ({$sql})", $bindings);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * One lane's own test, before the lanes above it are taken out.
     *
     * Every column is coalesced: `NOT (NULL <= 30)` is unknown, and an unknown
     * row would drop out of every lane below this one.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    protected function laneCondition(string $lane): array
    {
        return match ($lane) {
            'renew' => ['COALESCE(css.days_to_expiry, 100000) <= '.self::RENEWAL_WINDOW_DAYS, []],
            'rescue' => ["LOWER(COALESCE(css.churn_risk, '')) IN ('high', 'critical')", []],
            'grow' => ['(COALESCE(css.purchased_seats, 0) > 0 AND COALESCE(css.used_seats, 0) > COALESCE(css.purchased_seats, 0))'
                .' OR (COALESCE(css.purchased_branches, 0) > 0 AND COALESCE(css.active_branches, 0) > COALESCE(css.purchased_branches, 0))', []],
            'setup' => ["COALESCE(css.onboarding_status, 'completed') <> 'completed'", []],
            default => ['1 = 0', []],
        };
    }

    /**
     * Where one account stands and what to do about it.
     *
     * @param  array{
     *     has_subscription?: bool|int|null, stage?: string|null, days_to_expiry?: int|null,
     *     churn_risk?: string|null, churn_reasons?: array<int, string>|null,
     *     purchased_seats?: int|null, used_seats?: int|null,
     *     purchased_branches?: int|null, active_branches?: int|null,
     *     onboarding_status?: string|null, onboarding_current_step?: string|null,
     *     owner_id?: int|null, is_trial?: bool|int|null,
     * }  $facts
     * @return array{key: string, label: string, tone: string, reason: string, action: string|null, tab: string}
     */
    public function describe(array $facts): array
    {
        $stage = $facts['stage'] ?? null;
        $isCustomer = (bool) ($facts['has_subscription'] ?? false) || ($stage !== null && $stage !== 'not_provisioned');

        if (! $isCustomer) {
            return $this->state('no_contract', 'No contract', 'neutral', 'Nothing has been sold to this account', null, 'overview');
        }

        $days = isset($facts['days_to_expiry']) ? (int) $facts['days_to_expiry'] : null;

        /* Trials are sold from CRM, so there is nothing for this team to renew. */
        if ($facts['is_trial'] ?? false) {
            return $days !== null && $days < 0
                ? $this->state('trial_ended', 'Trial ended', 'neutral', 'The trial ended '.$this->days(abs($days)).' ago', null, 'overview')
                : $this->state('trial', 'On trial', 'info', $days === null ? 'Trying it out' : 'The trial ends in '.$this->days($days), null, 'setup');
        }

        if ($days !== null && $days < 0) {
            return $this->state('overdue', 'Contract ended', 'bad', 'The contract ended '.$this->days(abs($days)).' ago', 'Renew', 'contract');
        }

        if ($days !== null && $days <= self::RENEWAL_WINDOW_DAYS) {
            return $this->state('renewing', 'Renews soon', 'warn', $days === 0 ? 'The contract ends today' : 'The contract ends in '.$this->days($days), 'Confirm renewal', 'contract');
        }

        if (in_array(strtolower((string) ($facts['churn_risk'] ?? '')), ['high', 'critical'], true)) {
            return $this->state('may_leave', 'May leave', 'bad', 'Your team marked that they may leave', 'Log a contact', 'overview');
        }

        $seatsOver = $this->over($facts['used_seats'] ?? null, $facts['purchased_seats'] ?? null);
        $branchesOver = $this->over($facts['active_branches'] ?? null, $facts['purchased_branches'] ?? null);

        if ($seatsOver > 0 || $branchesOver > 0) {
            $reason = $seatsOver > 0
                ? $seatsOver.($seatsOver === 1 ? ' user' : ' users').' more than their plan'
                : $branchesOver.($branchesOver === 1 ? ' branch' : ' branches').' more than their plan';

            return $this->state('over_limit', 'Needs a bigger plan', 'warn', $reason, 'Change the plan', 'contract');
        }

        if (($facts['onboarding_status'] ?? 'completed') !== 'completed') {
            $step = $facts['onboarding_current_step'] ?? null;

            return $this->state('setup', 'Setup not finished', 'info', $step ? 'Waiting on '.str_replace('_', ' ', (string) $step) : 'Setup has not started', 'Finish setup', 'setup');
        }

        if (array_key_exists('owner_id', $facts) && $facts['owner_id'] === null) {
            return $this->state('unowned', 'No owner', 'neutral', 'Nobody is looking after this customer', 'Choose an owner', 'overview');
        }

        return $this->state('good', 'All fine', 'good', 'Nothing needs doing', null, 'overview');
    }

    /**
     * The same answer for an account whose projection row is already loaded.
     *
     * @return array{key: string, label: string, tone: string, reason: string, action: string|null, tab: string}
     */
    public function forAccount(Organization $organization): array
    {
        $snapshot = $organization->snapshot;

        return $this->describe([
            'has_subscription' => (bool) $snapshot?->has_subscription,
            'stage' => $snapshot?->stage,
            'days_to_expiry' => $snapshot?->days_to_expiry,
            'churn_risk' => $snapshot?->churn_risk?->value,
            'churn_reasons' => $snapshot?->churn_reasons ?? [],
            'purchased_seats' => $snapshot?->purchased_seats,
            'used_seats' => $snapshot?->used_seats,
            'purchased_branches' => $snapshot?->purchased_branches,
            'active_branches' => $snapshot?->active_branches,
            'onboarding_status' => $snapshot?->onboarding_status,
            'onboarding_current_step' => $snapshot?->onboarding_current_step,
            'owner_id' => $organization->assigned_user_id,
            /* A list loads `snapshot.activeSubscription` for every row first. */
            'is_trial' => $snapshot?->activeSubscription?->trial_ends_at !== null,
        ]);
    }

    protected function over(mixed $used, mixed $bought): int
    {
        return (int) $bought > 0 ? max(0, (int) $used - (int) $bought) : 0;
    }

    protected function days(int $count): string
    {
        return $count.($count === 1 ? ' day' : ' days');
    }

    /**
     * @return array{key: string, label: string, tone: string, reason: string, action: string|null, tab: string}
     */
    protected function state(string $key, string $label, string $tone, string $reason, ?string $action, string $tab): array
    {
        return compact('key', 'label', 'tone', 'reason', 'action', 'tab');
    }
}
