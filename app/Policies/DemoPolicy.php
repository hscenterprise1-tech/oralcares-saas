<?php

namespace App\Policies;

use App\Models\Demo;
use App\Models\User;
use App\Policies\Concerns\ChecksCrmPermissions;
use App\Support\CrmScope;

class DemoPolicy
{
    use ChecksCrmPermissions;

    protected function checkTenant(User $user, ?Demo $demo = null): bool
    {
        // Requires an explicit CRM permission — being a CompanyUser is no
        // longer sufficient on its own.
        if (! $this->hasAnyCrmPermission($user, 'view-demos', 'view-crm', 'view-leads')) {
            return false;
        }

        /*
         * A demo belongs to its lead, so it is reachable exactly when the lead
         * is — same tenant, and the same ownership rule. A demo with no lead
         * is a fault and is refused rather than waved through.
         */
        if ($demo) {
            return $demo->lead !== null && CrmScope::canAccessLead($user, $demo->lead);
        }

        return true;
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $this->checkTenant($user);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Demo $demo): bool
    {
        return $this->checkTenant($user, $demo);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $this->checkTenant($user);
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Demo $demo): bool
    {
        return $this->checkTenant($user, $demo);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Demo $demo): bool
    {
        return $this->checkTenant($user, $demo);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Demo $demo): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Demo $demo): bool
    {
        return false;
    }
}
