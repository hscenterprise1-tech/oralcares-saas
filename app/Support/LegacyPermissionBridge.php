<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Joins the two permission vocabularies the Company portal grew.
 *
 * `CompanyRBACSeeder` created roles — CEO, Finance Manager, Support Manager,
 * Operations Manager, HR Manager — from dotted keys (`finance.view`,
 * `support.view`, `dashboard.view`). The navigation and the routes behind it
 * ask for `view-*` names (`view-finance`, `view-support`,
 * `view executive dashboard`). Only the CRM had an alias map, so a role holding
 * the dotted key saw an empty menu and was refused by every route.
 *
 * The bridge is additive: a role that holds a legacy key is also granted the
 * read-only `view-*` names that key stood for. It never removes or widens
 * anything beyond what the legacy key already described — a `finance.view`
 * holder gets the finance *view* permissions, not any manage permission — and
 * it is safe to run any number of times.
 */
class LegacyPermissionBridge
{
    /**
     * Legacy key => the `view-*` permissions it implies.
     *
     * @var array<string, list<string>>
     */
    public const MAP = [
        'dashboard.view' => ['view executive dashboard'],
        'reports.view' => ['view-reports'],
        'analytics.view' => ['view-reports'],
        'finance.view' => ['view-finance', 'view-revenue', 'view-invoices', 'view-payments', 'view-expenses'],
        'subscriptions.view' => ['view-subscriptions', 'view-usage'],
        'renewals.manage' => ['view-renewals'],
        'support.view' => ['view-support'],
        'tasks.view' => ['view-tasks'],
        'employees.view' => ['view-employees'],
        'clinics.view' => ['view-organizations'],
        'clinics.manage' => ['view-provisioning'],
        'onboarding.manage' => ['view-provisioning'],
        'settings.manage' => ['view-integrations', 'view-audit-logs'],
    ];

    /**
     * Grant a role the `view-*` names its legacy keys imply.
     *
     * @return list<string> the permissions that were newly granted
     */
    public function apply(Role $role): array
    {
        $held = $role->permissions->pluck('name')->all();
        $granted = [];

        foreach (self::MAP as $legacy => $implied) {
            if (! in_array($legacy, $held, true)) {
                continue;
            }

            foreach ($implied as $name) {
                if (in_array($name, $held, true) || in_array($name, $granted, true)) {
                    continue;
                }

                Permission::findOrCreate($name, $role->guard_name);
                $role->givePermissionTo($name);
                $granted[] = $name;
            }
        }

        return $granted;
    }

    /**
     * Apply the bridge to every role.
     *
     * @return array<string, list<string>> role name => permissions newly granted
     */
    public function applyToAll(): array
    {
        $report = [];

        Role::query()->with('permissions')->get()->each(function (Role $role) use (&$report): void {
            $granted = $this->apply($role);

            if ($granted !== []) {
                $report[$role->name] = $granted;
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $report;
    }
}
