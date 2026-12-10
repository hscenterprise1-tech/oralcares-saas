<?php

declare(strict_types=1);

namespace App\Services\CustomerSuccess;

use App\Models\CompanyPackageAddon;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\CompanySubscriptionAddon;
use App\Models\License;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\Services\CRM\GstCalculationService;
use App\Services\Provisioning\EntitlementResolver;
use App\Services\ResourceLimitService;
use App\SubscriptionStatus;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The four things Customer Success actually does to a contract.
 *
 * Until now it could do none of them. A customer wanting more seats, a cheaper
 * plan, another year or an exit had to be routed into the CRM as a *deal* —
 * the same pipeline used to win a stranger — or handled by somebody editing the
 * database. Renewing an existing customer onto the plan they already have is
 * not a sale, and treating it as one is why the renewals queue was a list you
 * could read and not act on.
 *
 * Every act here does the same four things, in one transaction:
 *
 *   1. changes the subscription,
 *   2. writes a `subscription_events` row saying what changed and who did it,
 *   3. leaves the recorded MRR alone unless the caller states a new one,
 *   4. hands the account to {@see AccountSnapshotService} so the lists agree.
 *
 * `subscription_events` already existed with `from_plan_id`, `to_plan_id`,
 * `changes`, `actor_id` and `reason` — the audit trail was built and nothing
 * was writing to it.
 *
 * Money is never inferred. A plan change does not silently adopt the new plan's
 * price: the caller passes the MRR that was agreed, or passes nothing and the
 * figure stays as it was and is reported as unchanged. Guessing revenue is how
 * a projection stops being trustworthy.
 */
class SubscriptionActionService
{
    public function __construct(protected AccountSnapshotService $snapshots) {}

    /**
     * Move a customer onto a different plan.
     *
     * Three separate acts, never inferred from one another:
     *
     * - By default only the plan reference moves. The subscription keeps the
     *   limits it has, which may be this customer's own negotiated ones.
     * - `adopt_plan_limits` copies the new plan's limits onto the subscription
     *   (users, doctors, staff, branches, storage; a plan with no staff cap
     *   clears the subscription's).
     * - A limit named explicitly (`max_users`, …) is that override, and wins
     *   over an adopted one.
     *
     * @param  array{mrr?: float|null, max_users?: int|null, max_branches?: int|null, max_doctors?: int|null, max_staff?: int|null, adopt_plan_limits?: bool, effective_at?: CarbonInterface|null, reason?: string|null}  $options
     */
    public function changePlan(
        CompanySubscription $subscription,
        CompanyPlan $plan,
        ?User $actor = null,
        array $options = [],
    ): CompanySubscription {
        $from = $subscription->company_plan_id;
        $adopt = (bool) ($options['adopt_plan_limits'] ?? false);

        if ($from === $plan->id && ! $adopt && ! $this->touchesLimits($options)) {
            throw new InvalidArgumentException('That account is already on this plan.');
        }

        // `false` is how `apply()` writes a null: no staff cap on the plan clears the subscription's.
        $adopted = $adopt ? [
            'max_users' => $plan->max_users,
            'max_doctors' => $plan->max_doctors,
            'max_staff' => $plan->max_staff ?? false,
            'max_branches' => $plan->max_branches,
            'storage_limit_gb' => $plan->storage_limit_gb,
        ] : [];

        $overrides = array_filter([
            'max_users' => $options['max_users'] ?? null,
            'max_branches' => $options['max_branches'] ?? null,
            'max_doctors' => $options['max_doctors'] ?? null,
            'max_staff' => $options['max_staff'] ?? null,
        ], fn ($value) => $value !== null);

        return $this->apply(
            $subscription,
            event: $from === $plan->id ? 'entitlements_changed' : 'plan_changed',
            actor: $actor,
            reason: $options['reason'] ?? null,
            fromPlanId: $from,
            toPlanId: $plan->id,
            attributes: array_filter([
                'company_plan_id' => $plan->id,
                'mrr' => $options['mrr'] ?? null,
                ...$adopted,
                ...$overrides,
                'starts_at' => $options['effective_at'] ?? null,
            ], fn ($value) => $value !== null),
            extraChanges: $adopt ? ['adopted_plan_limits' => true] : [],
        );
    }

    /**
     * Change what a customer is entitled to without moving them off their plan.
     *
     * @param  array{max_users?: int|null, max_branches?: int|null, max_doctors?: int|null, max_staff?: int|null, mrr?: float|null, reason?: string|null}  $limits
     */
    public function adjustEntitlements(
        CompanySubscription $subscription,
        array $limits,
        ?User $actor = null,
    ): CompanySubscription {
        if (! $this->touchesLimits($limits)) {
            throw new InvalidArgumentException('Name at least one limit to change.');
        }

        return $this->apply(
            $subscription,
            event: 'entitlements_changed',
            actor: $actor,
            reason: $limits['reason'] ?? null,
            attributes: array_filter([
                'max_users' => $limits['max_users'] ?? null,
                'max_branches' => $limits['max_branches'] ?? null,
                'max_doctors' => $limits['max_doctors'] ?? null,
                'max_staff' => $limits['max_staff'] ?? null,
                'mrr' => $limits['mrr'] ?? null,
            ], fn ($value) => $value !== null),
        );
    }

    /**
     * Write down what a contract is worth a month.
     *
     * Contracts provisioned without a plan, or from before the value was kept,
     * carry none, and every revenue figure then has to leave them out. The
     * amount is what was agreed, typed by somebody who knows it.
     */
    public function recordValue(CompanySubscription $subscription, float $mrr, ?User $actor = null, ?string $reason = null): CompanySubscription
    {
        return $this->apply(
            $subscription,
            event: 'value_recorded',
            actor: $actor,
            reason: $reason,
            attributes: ['mrr' => round($mrr, 2)],
        );
    }

    /**
     * Renew a contract in place.
     *
     * The common case, and the one that had no home: same customer, same plan,
     * another term. The new term starts where the old one ended rather than
     * today, so a renewal processed three days late does not quietly give away
     * three days — and one processed early does not overlap.
     *
     * A lapsed contract renews from today instead, because there is no unbroken
     * term to extend.
     *
     * @param  array{plan?: CompanyPlan|null, mrr?: float|null, reason?: string|null}  $options
     */
    public function renew(
        CompanySubscription $subscription,
        int $months = 12,
        ?User $actor = null,
        array $options = [],
    ): CompanySubscription {
        if ($months < 1) {
            throw new InvalidArgumentException('A renewal has to add at least one month.');
        }

        $currentEnd = $subscription->ends_at;
        $from = $currentEnd && $currentEnd->isFuture() ? $currentEnd->copy() : now();

        $plan = $options['plan'] ?? null;

        return $this->apply(
            $subscription,
            event: 'renewed',
            actor: $actor,
            reason: $options['reason'] ?? null,
            fromPlanId: $plan ? $subscription->company_plan_id : null,
            toPlanId: $plan?->id,
            attributes: array_filter([
                'ends_at' => $from->copy()->addMonths($months),
                'status' => SubscriptionStatus::Active,
                /*
                 * A renewal clears the cancellation. A customer who cancelled
                 * and then renewed is not cancelled, and leaving the stamp in
                 * place would keep them out of every active count.
                 */
                'canceled_at' => false,
                /* A renewal is a paid term, so a contract still marked as a trial stops being one. */
                'trial_ends_at' => $subscription->trial_ends_at ? false : null,
                'grace_ends_at' => $subscription->grace_ends_at ? false : null,
                'company_plan_id' => $plan?->id,
                'mrr' => $options['mrr'] ?? null,
            ], fn ($value) => $value !== null),
            extraChanges: ['months_added' => $months],
        );
    }

    /**
     * End a contract, with the reason recorded.
     *
     * Cancelling is not deleting: the row stays, the term stays, and the
     * customer keeps their access until the date they paid through. What
     * changes is that nobody expects them to renew.
     */
    public function cancel(
        CompanySubscription $subscription,
        string $reason,
        ?User $actor = null,
        ?CarbonInterface $effectiveAt = null,
    ): CompanySubscription {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A cancellation has to say why.');
        }

        $effective = $effectiveAt ?? now();

        return $this->apply(
            $subscription,
            event: 'canceled',
            actor: $actor,
            reason: $reason,
            attributes: [
                'canceled_at' => $effective,
                'status' => SubscriptionStatus::Cancelled,
                /*
                 * The term is not cut short. They paid through `ends_at` and
                 * `EntitlementResolver` reads that date to decide access.
                 */
            ],
        );
    }

    /**
     * Attach a catalogue add-on to a contract.
     *
     * The price is copied from the catalogue at this moment, so a later price
     * change never rewrites what this customer agreed to. MRR changes only when
     * asked to: money on a subscription is stated, never inferred.
     */
    public function addAddon(
        CompanySubscription $subscription,
        CompanyPackageAddon $catalogue,
        int $quantity = 1,
        ?User $actor = null,
        bool $addToMrr = false,
        ?string $reason = null,
    ): CompanySubscriptionAddon {
        if (! $catalogue->is_active) {
            throw new InvalidArgumentException('That add-on is no longer for sale.');
        }

        if ($quantity < 1 || $quantity > 1000) {
            throw new InvalidArgumentException('Quantity has to be between 1 and 1000.');
        }

        $type = $catalogue->entitlement ?: "catalogue:{$catalogue->id}";
        $isModule = str_starts_with($type, 'module:');
        $quantity = ($isModule || str_starts_with($type, 'catalogue:')) ? 1 : $quantity;

        if ($isModule) {
            $key = substr($type, strlen('module:'));
            $modules = app(EntitlementResolver::class)->fromSubscription($subscription, $subscription->organization)['modules'];

            if (in_array($key, $modules, true)) {
                throw new InvalidArgumentException('That module is already part of this contract.');
            }
        }

        return DB::transaction(function () use ($subscription, $catalogue, $quantity, $type, $actor, $addToMrr, $reason) {
            $addon = $subscription->addons()->create([
                'addon_type' => $type,
                'quantity' => $quantity,
                'price' => $catalogue->price,
                'is_active' => true,
                'activated_at' => now(),
            ]);

            $this->apply(
                $subscription,
                event: 'addon_added',
                actor: $actor,
                reason: $reason,
                attributes: $addToMrr ? ['mrr' => round((float) $subscription->mrr + app(GstCalculationService::class)->netOfListPrice((float) $catalogue->price * $quantity), 2)] : [],
                extraChanges: ['addon' => $addon->label(), 'quantity' => $quantity, 'unit_price' => (float) $catalogue->price],
            );

            return $addon;
        });
    }

    /**
     * End an add-on. The row stays, switched off, so the history reads true.
     *
     * Refused when the contract would drop below what the clinic already uses:
     * taking back a branch or a login that is in use would leave them over
     * their limit with no way to act on it.
     */
    public function removeAddon(
        CompanySubscription $subscription,
        CompanySubscriptionAddon $addon,
        ?User $actor = null,
        bool $subtractFromMrr = false,
        ?string $reason = null,
    ): void {
        if ($addon->company_subscription_id !== $subscription->id || ! $addon->is_active) {
            throw new InvalidArgumentException('That add-on is not active on this contract.');
        }

        $this->assertNotInUse($subscription, $addon);

        DB::transaction(function () use ($subscription, $addon, $actor, $subtractFromMrr, $reason) {
            $addon->update(['is_active' => false]);

            $this->apply(
                $subscription,
                event: 'addon_removed',
                actor: $actor,
                reason: $reason,
                attributes: $subtractFromMrr ? ['mrr' => max(0, round((float) $subscription->mrr - app(GstCalculationService::class)->netOfListPrice((float) $addon->price * $addon->quantity), 2))] : [],
                extraChanges: ['addon' => $addon->label(), 'quantity' => (int) $addon->quantity],
            );
        });
    }

    private function assertNotInUse(CompanySubscription $subscription, CompanySubscriptionAddon $addon): void
    {
        $clinic = $subscription->clinic;

        if (! $clinic) {
            return;
        }

        $limits = app(ResourceLimitService::class);
        $quantity = (int) $addon->quantity;

        $checks = [
            'additional_doctors' => [$limits->getAllowedDoctors($subscription), $limits->getCurrentDoctorCount($clinic), 'doctor logins'],
            'additional_users' => [$limits->getAllowedUsers($subscription), $limits->getCurrentUserCount($clinic), 'logins'],
            'extra_branch' => [$limits->getAllowedBranches($subscription), $limits->getCurrentBranchCount($clinic), 'branches'],
        ];

        $staffAllowed = $limits->getAllowedStaff($subscription);

        if ($staffAllowed !== null) {
            $checks['additional_staff'] = [$staffAllowed, $limits->getCurrentStaffCount($clinic), 'staff logins'];
        }

        if (! isset($checks[$addon->addon_type])) {
            return;
        }

        [$allowed, $used, $noun] = $checks[$addon->addon_type];

        if ($allowed - $quantity < $used) {
            throw new InvalidArgumentException("The clinic uses {$used} {$noun} and would only be allowed ".($allowed - $quantity).' without this add-on. Reduce their use first.');
        }
    }

    /** Whether any entitlement limit is named in the options. */
    private function touchesLimits(array $options): bool
    {
        foreach (['max_users', 'max_branches', 'max_doctors', 'max_staff', 'mrr'] as $key) {
            if (($options[$key] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Change the subscription, record what changed, refresh the projection.
     *
     * `false` in `$attributes` means "set this column to null" — `array_filter`
     * upstream strips real nulls, so a deliberate clearing needs a value that
     * survives it.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $extraChanges
     */
    private function apply(
        CompanySubscription $subscription,
        string $event,
        ?User $actor,
        ?string $reason,
        array $attributes,
        ?int $fromPlanId = null,
        ?int $toPlanId = null,
        array $extraChanges = [],
    ): CompanySubscription {
        $attributes = array_map(fn ($value) => $value === false ? null : $value, $attributes);

        $before = $subscription->only(array_keys($attributes));

        DB::transaction(function () use ($subscription, $attributes, $before, $event, $actor, $reason, $fromPlanId, $toPlanId, $extraChanges) {
            $subscription->update($attributes);

            /* Only what actually moved, so the trail reads as a diff. */
            $changes = [];

            foreach ($attributes as $column => $value) {
                $was = $before[$column] ?? null;
                $wasScalar = $was instanceof \BackedEnum ? $was->value : ($was instanceof CarbonInterface ? $was->toDateString() : $was);
                $isScalar = $value instanceof \BackedEnum ? $value->value : ($value instanceof CarbonInterface ? $value->toDateString() : $value);

                if ((string) $wasScalar !== (string) $isScalar) {
                    $changes[$column] = ['from' => $wasScalar, 'to' => $isScalar];
                }
            }

            SubscriptionEvent::create([
                'company_subscription_id' => $subscription->id,
                'organization_id' => $subscription->organization_id,
                'event' => $event,
                'from_plan_id' => $fromPlanId,
                'to_plan_id' => $toPlanId,
                'changes' => $changes + $extraChanges,
                'actor_id' => $actor?->id,
                'reason' => $reason,
            ]);

            $this->mirrorOntoLicence($subscription);
        });

        /*
         * Outside the transaction: the projection is derived state, and holding
         * a write lock across recomputing an account's health is how a routine
         * plan change becomes a lock-wait timeout.
         */
        $this->snapshots->refreshForSubscription($subscription->fresh());

        return $subscription->refresh();
    }

    /**
     * The account's licence is a copy of its contract, so a renewal, a new plan
     * or an add-on shows there too instead of leaving the old dates, limits and
     * modules behind.
     */
    public function mirrorOntoLicence(CompanySubscription $subscription): void
    {
        $license = License::query()->where('organization_id', $subscription->organization_id)->latest('id')->first();

        if (! $license) {
            return;
        }

        $license->update(array_filter([
            'plan_name' => $subscription->plan()->value('name'),
            'max_users' => $subscription->max_users,
            'max_branches' => $subscription->max_branches,
            'expires_at' => $subscription->ends_at,
            'status' => $subscription->status === SubscriptionStatus::Active ? 'active' : null,
        ], fn ($value) => $value !== null));

        $modules = app(EntitlementResolver::class)->fromSubscription($subscription->fresh(), $subscription->organization)['modules'];

        $license->enabledModules()->whereNotIn('module_name', $modules)->update(['is_enabled' => false]);

        foreach ($modules as $module) {
            $license->enabledModules()->updateOrCreate(['module_name' => $module], ['is_enabled' => true]);
        }
    }
}
