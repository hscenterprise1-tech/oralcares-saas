<?php

use App\ClinicPermission;
use App\ClinicRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Money is seen permission by permission (owner's decision, 2026-12-16).
     *
     * Four view permissions are added: money received, expenses, profit and
     * money reports. The Clinic Admin template loses every money permission;
     * an owner gives back the ones they want on the Roles screen. Whoever
     * already saw something keeps seeing it: the desk, billing and each
     * clinic's own roles get the matching new permission. No bill, payment,
     * expense or salary is touched. Safe to run again.
     */
    private const NEW = [ClinicPermission::CollectionsView, ClinicPermission::ExpenseView, ClinicPermission::ProfitView, ClinicPermission::FinancialReports];

    public function up(): void
    {
        foreach (self::NEW as $permission) {
            $this->permission($permission);
        }

        $this->role(ClinicRole::Receptionist)?->givePermissionTo($this->permission(ClinicPermission::CollectionsView));
        $this->role(ClinicRole::BillingStaff)?->givePermissionTo($this->permission(ClinicPermission::CollectionsView), $this->permission(ClinicPermission::FinancialReports));

        $admin = $this->role(ClinicRole::ClinicAdmin);
        if ($admin) {
            foreach ($admin->permissions()->whereIn('name', ClinicPermission::money())->pluck('name') as $name) {
                $admin->revokePermissionTo($name);
            }
        }

        $this->carryOver('clinic_custom_role_permissions', ['clinic_custom_role_id'], []);
        $this->carryOver('clinic_member_permission_overrides', ['clinic_membership_id'], ['granted' => true]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $names = array_map(fn (ClinicPermission $permission) => $permission->value, self::NEW);
        foreach (['clinic_custom_role_permissions', 'clinic_member_permission_overrides', 'clinic_role_permission_overrides'] as $table) {
            DB::table($table)->whereIn('permission', $names)->delete();
        }
        Permission::query()->whereIn('name', $names)->where('guard_name', 'web')->get()->each->delete();

        $admin = $this->role(ClinicRole::ClinicAdmin);
        if ($admin) {
            foreach (['billing.view', 'billing.view_own_fees', 'billing.create', 'package.sell', 'payment.collect', 'discount.apply', 'price.override', 'refund.process', 'expense.manage', 'expense.approve', 'payroll.view', 'payroll.manage'] as $name) {
                $admin->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Each clinic's own grants: whoever was given the old permission gets the
     * view it used to include.
     *
     * @param  list<string>  $holder  the columns naming who holds a row
     * @param  array<string, mixed>  $only  what a row must say to count as a grant
     */
    private function carryOver(string $table, array $holder, array $only): void
    {
        $holders = DB::table($table)->where($only)->get()->groupBy(fn (object $row) => implode(':', array_map(fn (string $column) => $row->{$column}, $holder)));

        foreach ($holders as $rows) {
            $has = $rows->pluck('permission')->flip();
            $add = array_filter([
                $has->has('billing.view') ? ClinicPermission::CollectionsView->value : null,
                $has->has('expense.manage') ? ClinicPermission::ExpenseView->value : null,
                $has->has('billing.view') && $has->has('reports.view') ? ClinicPermission::FinancialReports->value : null,
                $has->has('billing.view') && $has->has('reports.view') && $has->has('payroll.view') && $has->has('expense.manage') ? ClinicPermission::ProfitView->value : null,
            ]);
            foreach (array_diff($add, $has->keys()->all()) as $permission) {
                $row = (array) $rows->first();
                unset($row['id']);
                DB::table($table)->insert(['permission' => $permission] + $row);
            }
        }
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
