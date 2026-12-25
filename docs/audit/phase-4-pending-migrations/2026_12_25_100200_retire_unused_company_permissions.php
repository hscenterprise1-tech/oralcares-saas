<?php

use App\Support\Company\CompanyRoleCatalogue;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/*
 * PREPARED, NOT RUN, NOT IN database/migrations (decision R4, docs/audit/PHASE-4-ROLE-EXPERIENCE-REPORT.md).
 *
 * Deletes the permissions that no role holds and no code enforces (CompanyRoleCatalogue::UNUSED). Nothing depends on
 * them. The permissions that are only superseded (CompanyRoleCatalogue::SUPERSEDED) are NOT touched here: they are
 * held by roles, and a test proves their holders also hold the successor, so they can go in a later migration once the
 * owner has seen that report. Rehearsed on a restored copy first.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (CompanyRoleCatalogue::UNUSED as $name) {
            $permission = Permission::query()->where('name', $name)->where('guard_name', 'web')->first();

            if ($permission && $permission->roles()->count() === 0 && $permission->users()->count() === 0) {
                $permission->delete();
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** A deleted permission with no holder is recreated by the catalogue seeder if it is ever needed again. */
    public function down(): void
    {
        foreach (CompanyRoleCatalogue::UNUSED as $name) {
            Permission::findOrCreate($name, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
