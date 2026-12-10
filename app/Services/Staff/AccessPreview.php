<?php

namespace App\Services\Staff;

use App\ClinicMembershipStatus;
use App\ClinicRole;
use App\Models\Clinic;
use App\Models\ClinicMemberPermissionOverride;
use App\Models\ClinicMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who would notice if a role's permission were switched on or off, before it is.
 *
 * Someone who holds the role is unaffected when the owner has made their own
 * choice for them, or when another of their roles gives the permission anyway.
 * The owner is never affected. Reads only; nothing is changed.
 */
class AccessPreview
{
    public function __construct(protected ClinicRolePermissions $rolePermissions) {}

    /**
     * @param  string|int  $role  a standard role's name, or a custom role's id
     * @return array{holders: int, affected: list<string>}
     */
    public function rolePermission(Clinic $clinic, string|int $role, string $permission, bool $granted): array
    {
        $members = ClinicMembership::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('status', ClinicMembershipStatus::Active)->where('is_primary_owner', false)
            ->with(['user:id,name', 'customRoles.permissions'])->get();

        $standard = DB::table(config('permission.table_names.model_has_roles').' as assignments')
            ->join(config('permission.table_names.roles').' as roles', 'roles.id', '=', 'assignments.role_id')
            ->where('assignments.model_type', User::class)->whereIn('assignments.model_id', $members->pluck('user_id'))
            ->whereIn('assignments.branch_id', DB::table('branches')->where('clinic_id', $clinic->id)->select('id'))
            ->whereIn('roles.name', ClinicRole::values())
            ->select('assignments.model_id', 'roles.name')->distinct()->get()->groupBy('model_id');
        $overridden = ClinicMemberPermissionOverride::query()->whereIn('clinic_membership_id', $members->pluck('id'))
            ->where('permission', $permission)->pluck('clinic_membership_id')->flip();

        $holders = 0;
        $affected = [];
        foreach ($members as $member) {
            $names = collect($standard->get($member->user_id, []))->pluck('name')->all();
            $holds = is_int($role) ? $member->customRoles->contains('id', $role) : in_array($role, $names, true);
            if (! $holds) {
                continue;
            }
            $holders++;
            if ($overridden->has($member->id)) {
                continue;
            }

            // What the person has with this role's permission on, or off.
            $with = function (bool $value) use ($clinic, $role, $permission, $names, $member): bool {
                foreach ($names as $name) {
                    if ($name === $role ? $value : $this->rolePermissions->effective($clinic, $name, $permission)) {
                        return true;
                    }
                }
                foreach ($member->customRoles as $custom) {
                    if ($custom->id === $role ? $value : $custom->permissions->contains('permission', $permission)) {
                        return true;
                    }
                }

                return false;
            };

            if ($with(! $granted) !== $with($granted)) {
                $affected[] = $member->user?->name ?? 'Unnamed';
            }
        }
        sort($affected);

        return ['holders' => $holders, 'affected' => $affected];
    }
}
