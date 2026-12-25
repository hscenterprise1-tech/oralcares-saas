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
     * The `diagnostics.manage` and `dental_lab.manage` permissions the department work list asks for. The Clinic Admin template
     * gains them; no other role changes. Safe to run again.
     */
    public function up(): void
    {
        setPermissionsTeamId(null);
        $admin = Role::query()->where('name', ClinicRole::ClinicAdmin->value)->where('guard_name', 'web')->whereNull('branch_id')->first();

        foreach ([ClinicPermission::DiagnosticsManage, ClinicPermission::DentalLabManage] as $new) {
            $permission = Permission::firstOrCreate(['name' => $new->value, 'guard_name' => 'web']);
            if ($admin && ! $admin->hasPermissionTo($permission)) {
                $admin->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // A permission someone may already hold is left in place.
    }
};
