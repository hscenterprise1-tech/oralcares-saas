<?php

use App\ClinicRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Closing the day gets its own permissions. Until now whoever took payments at
 * the front desk could close: the receptionist, and any clinic's own role or
 * clinic-level change that gave all three of those keeps it. Whoever read the
 * closings as part of the money reports (an accountant's own role, a Clinic
 * Admin the owner gave those reports) may still see them. Taking payments
 * alone gives nothing, so billing staff wait for the owner to say so. No
 * closing, bill or payment is touched. Safe to run again.
 */
return new class extends Migration
{
    private const NEW = ['day_closing.view', 'day_closing.perform', 'day_closing.approve'];

    /** What it took to close a day before. */
    private const BEFORE = ['payment.collect', 'front_office.operate', 'queue.manage'];

    /** What the desk gets. */
    private const DESK = ['day_closing.view', 'day_closing.perform'];

    /** What it took to read the closings in the reports. */
    private const READ_BEFORE = ['billing.view', 'collections.view', 'reports.financial'];

    public function up(): void
    {
        foreach (self::NEW as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $this->role(ClinicRole::Receptionist)?->givePermissionTo(self::DESK);

        $this->customRoles(self::BEFORE, self::DESK);
        $this->customRoles(self::READ_BEFORE, ['day_closing.view']);
        $this->clinicChanges();
        $this->adminsGivenTheReports();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['clinic_custom_role_permissions', 'clinic_member_permission_overrides', 'clinic_role_permission_overrides'] as $table) {
            DB::table($table)->whereIn('permission', self::NEW)->delete();
        }
        Permission::query()->whereIn('name', self::NEW)->where('guard_name', 'web')->get()->each->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * A clinic's own role that held all of `$held` gets `$given`.
     *
     * @param  list<string>  $held
     * @param  list<string>  $given
     */
    private function customRoles(array $held, array $given): void
    {
        $holders = DB::table('clinic_custom_role_permissions')->whereIn('permission', $held)
            ->groupBy('clinic_custom_role_id')->havingRaw('count(distinct permission) = ?', [count($held)])->pluck('clinic_custom_role_id');

        foreach ($holders as $role) {
            foreach ($given as $permission) {
                DB::table('clinic_custom_role_permissions')->insertOrIgnore(['clinic_custom_role_id' => $role, 'permission' => $permission]);
            }
        }
    }

    /**
     * Where a clinic changed what a standard role may do, the role keeps
     * exactly what it could do there: a desk that lost the payment permission
     * does not gain closing, and a role given the whole desk keeps it.
     */
    private function clinicChanges(): void
    {
        $changes = DB::table('clinic_role_permission_overrides')->whereIn('permission', self::BEFORE)->get()
            ->groupBy(fn (object $row) => $row->clinic_id.'|'.$row->role_name);

        foreach ($changes as $rows) {
            [$clinic, $name] = [$rows->first()->clinic_id, $rows->first()->role_name];
            $role = ClinicRole::tryFrom($name);
            $standard = $role ? $this->role($role)?->permissions()->pluck('name')->all() ?? [] : [];
            $choices = $rows->pluck('granted', 'permission');
            $could = collect(self::BEFORE)->every(fn (string $permission) => (bool) ($choices[$permission] ?? in_array($permission, $standard, true)));
            if ($could === ($role === ClinicRole::Receptionist)) {
                continue;
            }
            foreach (self::DESK as $permission) {
                DB::table('clinic_role_permission_overrides')->insertOrIgnore([
                    'clinic_id' => $clinic, 'role_name' => $name, 'permission' => $permission, 'granted' => $could, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /** A Clinic Admin holds no money until the owner gives it: one given the money reports keeps reading the closings. */
    private function adminsGivenTheReports(): void
    {
        $clinics = DB::table('clinic_role_permission_overrides')->where('role_name', ClinicRole::ClinicAdmin->value)->whereIn('permission', self::READ_BEFORE)->where('granted', true)
            ->groupBy('clinic_id')->havingRaw('count(distinct permission) = ?', [count(self::READ_BEFORE)])->pluck('clinic_id');

        foreach ($clinics as $clinic) {
            DB::table('clinic_role_permission_overrides')->insertOrIgnore([
                'clinic_id' => $clinic, 'role_name' => ClinicRole::ClinicAdmin->value, 'permission' => 'day_closing.view', 'granted' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function role(ClinicRole $role): ?Role
    {
        setPermissionsTeamId(null);

        return Role::query()->where('name', $role->value)->where('guard_name', 'web')->whereNull('branch_id')->first();
    }
};
