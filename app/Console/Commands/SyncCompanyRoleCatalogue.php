<?php

namespace App\Console\Commands;

use App\Services\CompanyRoleService;
use App\Services\Security\SecurityAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Shows where the company roles in this database differ from the approved catalogue and, only when asked, adds what is
 * missing.
 *
 * It is the narrow, additive counterpart of `CompanyRoleCatalogueSeeder`: it never removes a permission from a role,
 * never touches a role the catalogue does not list (hand-made, retired and clinic roles), and never creates a role. The
 * default is a report that changes nothing. Every role it changes is written to the security audit trail, in the same
 * transaction as the change, so a permission can never be added without a record of it.
 */
class SyncCompanyRoleCatalogue extends Command
{
    protected $signature = 'company:sync-role-catalogue {--apply : Add the permissions a catalogue role is missing}';

    protected $description = 'List where company roles differ from the approved catalogue; with --apply, add the missing permissions (never removes any)';

    public function handle(CompanyRoleService $roles): int
    {
        $drift = $roles->catalogueDrift();

        if ($drift === []) {
            $this->info('Every catalogue role matches this database.');

            return self::SUCCESS;
        }

        foreach ($drift as $row) {
            $this->line($row['role'].': '.($row['missing'] === [] ? 'nothing missing' : 'missing '.implode(', ', $row['missing'])).($row['extra'] === [] ? '' : ' · holds '.count($row['extra']).' the catalogue does not list: '.implode(', ', $row['extra'])));
        }

        if (! $this->option('apply')) {
            $this->warn('Nothing was changed. Run with --apply to add the missing permissions.');

            return self::SUCCESS;
        }

        setPermissionsTeamId(null);
        $added = 0;

        foreach ($drift as $row) {
            $role = Role::query()->where('name', $row['role'])->where('guard_name', 'web')->first();

            if ($role === null || $row['missing'] === []) {
                continue;
            }

            DB::transaction(function () use ($role, $row, &$added) {
                $before = $role->permissions()->count();

                foreach ($row['missing'] as $name) {
                    $role->givePermissionTo(Permission::findOrCreate($name, 'web'));
                    $added++;
                }

                app(SecurityAudit::class)->record('company.role_catalogue_synced', $role, [
                    'role' => $role->name,
                    'added' => $row['missing'],
                    'permissions_before' => $before,
                    'permissions_after' => $role->permissions()->count(),
                    'source' => 'company:sync-role-catalogue',
                ], ['actor_user_id' => null]);
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->info("Added {$added} permission(s). Nothing was removed. Roles absent from this database were not created.");

        return self::SUCCESS;
    }
}
