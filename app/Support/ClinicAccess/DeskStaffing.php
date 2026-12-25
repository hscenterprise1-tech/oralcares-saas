<?php

namespace App\Support\ClinicAccess;

use App\ClinicMembershipStatus;
use App\ClinicPermission;
use App\EmploymentStatus;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\User;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Staff\ClinicRolePermissions;
use Illuminate\Support\Facades\DB;

/**
 * Whether somebody else runs the front desk at a branch. Read from what each
 * login may do there, never from a role's name: a custom "assistant" who may
 * run the desk counts, a receptionist whose desk permission was taken away
 * does not. It decides only what a doctor-owner's Dashboard leads with, never
 * what anybody may do.
 */
class DeskStaffing
{
    public function __construct(
        protected ClinicRolePermissions $rolePermissions,
        protected ClinicCustomAccess $customAccess,
    ) {}

    public function coveredByOthers(Clinic $clinic, Branch $branch): bool
    {
        $gone = ClinicEmployee::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereIn('status', EmploymentStatus::accessEnding())->whereNotNull('user_id')->pluck('user_id')->all();

        return ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->where('status', ClinicMembershipStatus::Active)->where('is_primary_owner', false)->whereNotIn('user_id', $gone)->get()
            ->contains(fn (ClinicMembership $membership) => $membership->hasAccessToBranch($branch) && $this->runsTheDesk($membership, $clinic, $branch));
    }

    private function runsTheDesk(ClinicMembership $membership, Clinic $clinic, Branch $branch): bool
    {
        $tables = config('permission.table_names');
        $roles = DB::table($tables['model_has_roles'])
            ->join($tables['roles'], $tables['roles'].'.id', '=', $tables['model_has_roles'].'.role_id')
            ->where('model_type', User::class)->where('model_id', $membership->user_id)->where($tables['model_has_roles'].'.branch_id', $branch->id)
            ->get([$tables['roles'].'.id', $tables['roles'].'.name']);

        $permission = ClinicPermission::FrontOffice->value;
        $held = $this->rolePermissions->decide($clinic, $roles->pluck('name'), $permission)
            ?? DB::table($tables['role_has_permissions'])
                ->join($tables['permissions'], $tables['permissions'].'.id', '=', $tables['role_has_permissions'].'.permission_id')
                ->where($tables['permissions'].'.name', $permission)->whereIn('role_id', $roles->pluck('id'))->exists();

        return $this->customAccess->apply($membership, $permission, $held);
    }
}
