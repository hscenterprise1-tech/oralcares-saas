<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Give each CRM role the permissions that now carry its authority.
 *
 * Management used to be inferred from permissions belonging to other
 * departments — `view-operations`, `view-analytics`, `manage-employees` — so
 * anyone holding one of them (an HR manager, an analyst) read as a CRM
 * manager. The CRM now authorizes on dedicated permissions, and this grants
 * them to the roles that are meant to hold them.
 *
 * It only ever ADDS. Nothing is taken from any role, and no user is touched:
 * `manage-employees` stays with HR and `view-operations` with Operations; they
 * simply stop meaning anything to the CRM. Roles that do not appear below are
 * deliberately left without CRM management — which is the whole point.
 *
 * The sets are a snapshot of `CrmRolePermissionSeeder` as of this change, so
 * this migration keeps meaning what it meant when it ran.
 */
return new class extends Migration
{
    private const NEW_PERMISSIONS = [
        'view-all-leads', 'view-team-leads', 'view-unassigned-pool', 'assign-leads',
        'manage-sales-teams', 'view-sales-targets', 'manage-sales-targets',
        'approve-discounts', 'approve-trial-extensions', 'view-crm-analytics',
        'manage-crm-settings', 'manage-lead-imports', 'manage-packages',
    ];

    /** Executive-level additions: claim from the shared pool. */
    private const EXECUTIVE = ['view-unassigned-pool'];

    private const GRANTS = [
        'Sales Representative' => self::EXECUTIVE,
        'Sales Executive' => self::EXECUTIVE,
        'Team Leader' => ['view-unassigned-pool', 'view-team-leads', 'view-sales-targets'],
        'Sales Manager' => [
            'view-unassigned-pool', 'view-all-leads', 'assign-leads', 'manage-sales-teams',
            'view-sales-targets', 'manage-sales-targets', 'approve-discounts',
            'approve-trial-extensions', 'view-crm-analytics',
        ],
        /* Configuration, and sight of every lead to keep the data healthy — no selling authority. */
        'CRM Manager' => ['view-all-leads', 'manage-crm-settings', 'manage-lead-imports'],
        /* Everything, including the price list that no other role may change. */
        'Super Admin' => self::NEW_PERMISSIONS,
    ];

    /** The one role this creates; the rest already exist. */
    private const NEW_ROLES = ['Team Leader' => [
        'view-crm', 'view-leads', 'view-pipeline', 'view-demos', 'view-trials', 'view-quotations',
        'view-contacts', 'view-tasks', 'view-plans', 'create leads', 'edit own leads', 'convert leads',
    ]];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::NEW_PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (self::NEW_ROLES as $roleName => $base) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->givePermissionTo(Permission::whereIn('name', $base)->where('guard_name', 'web')->get());
        }

        foreach (self::GRANTS as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role) {
                $role->givePermissionTo($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::GRANTS as $roleName => $permissions) {
            Role::where('name', $roleName)->where('guard_name', 'web')->first()?->revokePermissionTo($permissions);
        }

        /* A role someone has already been given is not deleted out from under them. */
        $leader = Role::where('name', 'Team Leader')->where('guard_name', 'web')->first();
        if ($leader && ! $leader->users()->exists()) {
            $leader->delete();
        }

        Permission::whereIn('name', self::NEW_PERMISSIONS)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
