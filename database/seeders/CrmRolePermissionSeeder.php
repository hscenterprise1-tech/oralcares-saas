<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Canonical CRM role → permission mapping.
 *
 * This is the single authoritative statement of which company personas hold
 * CRM rights and which do not. CRM policies authorize on permissions rather
 * than on `user_type`, so an unmapped role has no CRM access at all.
 *
 * The rules this map exists to hold:
 *
 *  1. Management is granted by permissions that say so — `view-all-leads`,
 *     `approve-discounts`, `manage-sales-teams` and the rest below. It is never
 *     inferred from a permission that belongs to another department. The map
 *     used to treat `view-operations`, `view-analytics` and `manage-employees`
 *     as "manager" signals, which made every HR Manager a CRM manager.
 *
 *  2. Non-CRM personas (Finance, Support, HR, Operations) are listed with an
 *     EMPTY CRM set, so "this role intentionally has no CRM access" is explicit.
 *
 *  3. Only CRM permissions are rewritten here. A role keeps everything it holds
 *     that is not in CRM_PERMISSIONS — HR's `manage-employees` and Operations'
 *     `view-operations` stay with their own roles and simply stop meaning
 *     anything to the CRM.
 *
 * Master admins bypass all of this via the Gate::before hook in
 * AppServiceProvider and therefore need no role.
 *
 * This seeder only syncs ROLES. It never assigns roles to users — see
 * `php artisan crm:assign-role` for that, which is deliberately explicit.
 */
class CrmRolePermissionSeeder extends Seeder
{
    /**
     * Every permission the CRM authorizes against.
     *
     * @var list<string>
     */
    public const CRM_PERMISSIONS = [
        /* Reading */
        'view-crm',
        'view-leads',
        'view-pipeline',
        'view-demos',
        'view-trials',
        'view-quotations',
        'view-contacts',
        'view-tasks',
        'view-plans',

        /* Working a lead */
        'create leads',
        'edit own leads',
        'convert leads',

        /* Which leads a person may see beyond their own */
        'view-all-leads',
        'view-team-leads',
        'view-unassigned-pool',

        /* Management authorities, each its own permission */
        'assign-leads',
        'manage-sales-teams',
        'view-sales-targets',
        'manage-sales-targets',
        'approve-discounts',
        'approve-trial-extensions',
        'view-crm-analytics',
        'manage-crm-settings',
        'manage-lead-imports',

        /* The price list itself — what a package or an add-on costs. */
        'manage-packages',
        'manage-organizations',
    ];

    /**
     * Rep-level CRM access: work your own pipeline, claim from the shared
     * pool, no management surfaces.
     *
     * @var list<string>
     */
    public const SALES_REP_PERMISSIONS = [
        'view-crm',
        'view-leads',
        'view-pipeline',
        'view-demos',
        'view-trials',
        'view-quotations',
        'view-contacts',
        'view-tasks',
        'view-plans',
        'create leads',
        'edit own leads',
        'convert leads',
        'view-unassigned-pool',
    ];

    /**
     * A sales executive who also leads a team: their team's leads and targets,
     * and nothing company-wide.
     *
     * @var list<string>
     */
    public const TEAM_LEADER_PERMISSIONS = [
        ...self::SALES_REP_PERMISSIONS,
        'view-team-leads',
        'view-sales-targets',
    ];

    /**
     * The person who runs sales: every lead, assignment, teams, targets, and
     * the authority to approve discounts and trial extensions.
     *
     * @var list<string>
     */
    public const SALES_MANAGER_PERMISSIONS = [
        ...self::SALES_REP_PERMISSIONS,
        'view-all-leads',
        'assign-leads',
        'manage-sales-teams',
        'view-sales-targets',
        'manage-sales-targets',
        'approve-discounts',
        'approve-trial-extensions',
        'view-crm-analytics',
    ];

    /**
     * The person who configures the CRM: settings, lead sources, imports. They
     * can see every lead to keep the data healthy, but they own no pipeline and
     * approve nothing — selling authority is not a by-product of configuring.
     *
     * @var list<string>
     */
    public const CRM_MANAGER_PERMISSIONS = [
        'view-crm',
        'view-leads',
        'view-pipeline',
        'view-demos',
        'view-trials',
        'view-quotations',
        'view-contacts',
        'view-tasks',
        'view-plans',
        'view-all-leads',
        'manage-crm-settings',
        'manage-lead-imports',
        /* Customer-account administration the role has always carried; not a sales authority. */
        'manage-organizations',
    ];

    /**
     * Persona → CRM permission set.
     *
     * An empty array means "explicitly no CRM access".
     *
     * @var array<string, list<string>>
     */
    public const ROLE_MAP = [
        'Super Admin' => self::CRM_PERMISSIONS,
        'Sales Manager' => self::SALES_MANAGER_PERMISSIONS,
        'CRM Manager' => self::CRM_MANAGER_PERMISSIONS,
        'Team Leader' => self::TEAM_LEADER_PERMISSIONS,
        'Sales Representative' => self::SALES_REP_PERMISSIONS,
        'Sales Executive' => self::SALES_REP_PERMISSIONS,

        // Non-CRM personas — enumerated so the absence is intentional, not an
        // oversight. These roles keep whatever non-CRM permissions they already
        // hold; only their CRM permissions are stripped.
        'Finance Manager' => [],
        'Finance' => [],
        'Support Manager' => [],
        'Support Executive' => [],
        'Support' => [],
        'HR Manager' => [],
        'HR' => [],
        'Operations Manager' => [],
        'Operations' => [],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::CRM_PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (self::ROLE_MAP as $roleName => $crmPermissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            // Preserve the role's non-CRM permissions; only the CRM slice is
            // rewritten from this map. This keeps the seeder safe to re-run
            // against a live database.
            $retained = $role->permissions
                ->pluck('name')
                ->reject(fn ($name) => in_array($name, self::CRM_PERMISSIONS, true))
                ->all();

            $role->syncPermissions(array_values(array_unique([...$retained, ...$crmPermissions])));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
