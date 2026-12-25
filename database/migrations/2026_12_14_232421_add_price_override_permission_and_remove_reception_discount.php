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
     * Changing a bill line's price is its own permission, `price.override`,
     * given to the Clinic Admin and Billing Staff role templates; the
     * Receptionist template loses `discount.apply` (owner's decision,
     * 2026-12-14), as `ClinicPermission::defaultRolePermissions` now holds
     * them. A clinic's own role choices are left alone. No bill, payment or
     * price is touched. Safe to run again.
     */
    public function up(): void
    {
        $override = $this->permission(ClinicPermission::PriceOverride);
        foreach ([ClinicRole::ClinicAdmin, ClinicRole::BillingStaff] as $name) {
            $this->role($name)?->givePermissionTo($override);
        }

        $discount = $this->permission(ClinicPermission::DiscountApply);
        $reception = $this->role(ClinicRole::Receptionist);
        if ($reception?->hasPermissionTo($discount)) {
            $reception->revokePermissionTo($discount);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $override = $this->permission(ClinicPermission::PriceOverride);
        foreach ([ClinicRole::ClinicAdmin, ClinicRole::BillingStaff] as $name) {
            $role = $this->role($name);
            if ($role?->hasPermissionTo($override)) {
                $role->revokePermissionTo($override);
            }
        }
        $this->role(ClinicRole::Receptionist)?->givePermissionTo($this->permission(ClinicPermission::DiscountApply));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function permission(ClinicPermission $permission): Permission
    {
        return Permission::firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
    }

    private function role(ClinicRole $role): ?Role
    {
        setPermissionsTeamId(null);

        return Role::query()->where('name', $role->value)->where('guard_name', 'web')->whereNull('branch_id')->first();
    }
};
