<?php

namespace Database\Seeders;

use App\Services\CompanyRoleService;
use App\Support\Company\CompanyRoleCatalogue;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The final word on what each company role may do: runs after the older role
 * seeders and sets every role in the catalogue to exactly its list.
 *
 * Roles made by hand on the Roles page, and retired ones, are left alone.
 */
class CompanyRoleCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        /* Company roles are global; a team left set by an earlier seeder would tie them to one branch. */
        setPermissionsTeamId(null);

        /* A role the CEO has changed on purpose keeps those choices: the seeder never puts them back. */
        $customised = app(CompanyRoleService::class)->customisedRoleNames();

        foreach (CompanyRoleCatalogue::roles() as $name => $role) {
            foreach ($role['permissions'] as $permission) {
                Permission::findOrCreate($permission, 'web');
            }

            /* `DatabaseSeeder` mutes model events, so creating a permission does not drop the cache by itself. */
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            if (in_array($name, $customised, true)) {
                continue;
            }

            Role::findOrCreate($name, 'web')->syncPermissions($role['permissions']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
