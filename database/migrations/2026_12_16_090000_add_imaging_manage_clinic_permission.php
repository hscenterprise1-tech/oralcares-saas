<?php

use App\ClinicPermission;
use App\ClinicRole;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The `imaging.manage` permission the X-ray dashboard asks for. The Clinic
     * Admin template gains it; no other role changes. Safe to run again.
     */
    public function up(): void
    {
        setPermissionsTeamId(null);
        $imaging = Permission::firstOrCreate(['name' => ClinicPermission::ImagingManage->value, 'guard_name' => 'web']);

        $admin = Role::query()->where('name', ClinicRole::ClinicAdmin->value)->where('guard_name', 'web')->whereNull('branch_id')->first();
        if ($admin && ! $admin->hasPermissionTo($imaging)) {
            $admin->givePermissionTo($imaging);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // A permission someone may already hold is left in place.
    }
};
