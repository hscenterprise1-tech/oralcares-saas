<?php

declare(strict_types=1);

namespace App\Services\CustomerSuccess;

use App\BillingCycle;
use App\EmploymentStatus;
use App\Models\CompanyEmployee;
use App\Models\CompanyQuotation;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CompanyRoleService;
use App\Services\Finance\MrrService;
use App\SubscriptionStatus;
use App\UserType;
use Spatie\Permission\Models\Role;

/**
 * Fills what every customer needs and nobody should have to type: who looks
 * after them, and what their contract is worth a month.
 *
 * Only a gap is filled. An owner who still works here and a price already on
 * the contract are left exactly as they are.
 */
class CustomerRecordCompleter
{
    /** The company roles that look after customers. */
    private const CARE_ROLES = ['Customer Success Executive', 'Customer Success Manager'];

    public function __construct(
        protected MrrService $mrr,
        protected CompanyRoleService $roles,
        protected SubscriptionActionService $actions,
    ) {}

    /**
     * @return array{owner: ?string, values: list<string>} what was filled
     */
    public function complete(Organization $organization): array
    {
        $filled = ['owner' => null, 'values' => []];

        if ($organization->isProvider() || ! CompanySubscription::query()->where('organization_id', $organization->id)->exists()) {
            return $filled;
        }

        if (! $this->worksHere($organization->assignedUser)) {
            $owner = $this->pickOwner($organization);

            if ($owner) {
                $organization->forceFill(['assigned_user_id' => $owner->id])->save();
                $organization->setRelation('assignedUser', $owner);
                $filled['owner'] = $owner->name;
            }
        }

        CompanySubscription::query()
            ->with('plan')
            ->where('organization_id', $organization->id)
            ->where('status', SubscriptionStatus::Active)
            ->whereNull('trial_ends_at')
            ->whereNull('mrr')
            ->get()
            ->each(function (CompanySubscription $subscription) use ($organization, &$filled) {
                $fromPlan = $this->mrr->monthlyValueOf($subscription->plan);
                $value = $fromPlan ?? $this->quotedMonthly($organization);

                if ($value === null || $value <= 0) {
                    return;
                }

                $this->actions->recordValue($subscription, $value, null, $fromPlan !== null ? 'Filled from the plan price.' : 'Filled from the approved quotation.');
                $filled['values'][] = number_format($value, 2).($fromPlan !== null ? ' from the plan' : ' from the quotation');
            });

        return $filled;
    }

    /**
     * The person who sold to them, else whoever in customer care has the fewest
     * customers, else the owner of the company.
     */
    private function pickOwner(Organization $organization): ?User
    {
        $seller = Lead::query()
            ->with('assignedUser')
            ->where('customer_organization_id', $organization->id)
            ->whereNotNull('assigned_user_id')
            ->latest('id')
            ->first()
            ?->assignedUser;

        if ($this->worksHere($seller)) {
            return $seller;
        }

        $careIds = Role::query()
            ->whereIn('name', self::CARE_ROLES)
            ->get()
            ->flatMap(fn (Role $role) => $this->roles->holderIds($role))
            ->unique();

        $care = User::query()
            ->whereIn('id', $careIds)
            ->get()
            ->filter(fn (User $user) => $this->worksHere($user))
            ->sortBy([
                fn (User $a, User $b) => $this->customersOf($a) <=> $this->customersOf($b),
                fn (User $a, User $b) => $a->id <=> $b->id,
            ])
            ->first();

        return $care ?? User::query()->where('user_type', UserType::MasterAdmin)->orderBy('id')->first();
    }

    private function worksHere(?User $user): bool
    {
        if (! $user || ! in_array($user->user_type, [UserType::CompanyUser, UserType::MasterAdmin], true)) {
            return false;
        }

        return ! CompanyEmployee::query()
            ->where('user_id', $user->id)
            ->whereIn('employment_status', EmploymentStatus::accessEnding())
            ->exists();
    }

    private function customersOf(User $user): int
    {
        return Organization::query()->customerAccounts()->where('assigned_user_id', $user->id)->count();
    }

    private function quotedMonthly(Organization $organization): ?float
    {
        $quotation = CompanyQuotation::query()
            ->whereIn('lead_id', Lead::query()->where('customer_organization_id', $organization->id)->select('id'))
            ->where('status', QuotationStatus::Approved)
            ->latest('id')
            ->first();

        if (! $quotation) {
            return null;
        }

        $months = ($quotation->billing_cycle ?? BillingCycle::Monthly)->months();

        return round((float) ($quotation->taxable_amount ?? $quotation->grand_total) / $months, 2);
    }
}
