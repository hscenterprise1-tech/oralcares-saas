<?php

namespace App\Services;

use App\ClinicRole;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use App\Support\Company\CompanyRoleCatalogue;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * The company's own roles: which exist, who holds them, and how one is given.
 *
 * Spatie runs in teams mode. A clinic role is held per branch; everything a
 * member of the company's staff is given lives in one team of its own,
 * `TEAM`. Every company request, sign-in and role write works in that team, so
 * a role given is a role that applies.
 */
class CompanyRoleService
{
    /** The permission team the company itself works in. */
    public const TEAM = 0;

    /**
     * Read this person's permissions in the company's own team from here on.
     */
    public function useCompanyScope(User $user): void
    {
        setPermissionsTeamId(self::TEAM);
        $user->unsetRelation('roles')->unsetRelation('permissions');
    }

    /**
     * Roles that belong to a customer clinic, not to this company.
     *
     * They live in the same table, so the list used to show a clinic's doctors
     * and receptionists beside the sales and finance roles, and let this page
     * hand one of them to a member of staff.
     *
     * @return list<string>
     */
    public function clinicRoleNames(): array
    {
        return [...array_map(fn (ClinicRole $role) => $role->value, ClinicRole::cases()), 'Organization Admin'];
    }

    /**
     * Every role a member of staff can be given, with how much each one grants.
     * Retired duplicates stay on whoever holds them and are not offered again.
     *
     * @return Collection<int, Role>
     */
    public function assignable(): Collection
    {
        return Role::query()
            ->whereNotIn('name', [...$this->clinicRoleNames(), ...CompanyRoleCatalogue::RETIRED])
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', self::TEAM))
            ->withCount('permissions')
            ->orderBy('name')
            ->get();
    }

    /**
     * A clinic's role by name, or one tied to a single branch: neither can be
     * given to a member of staff.
     */
    public function isClinicRole(Role $role): bool
    {
        return in_array($role->name, $this->clinicRoleNames(), true)
            || ($role->branch_id !== null && (int) $role->branch_id !== self::TEAM);
    }

    /**
     * The company roles a person holds, in the team where they apply.
     *
     * Read from the assignment table: the relation on the user only answers for
     * whichever team scope happens to be current.
     *
     * @return Collection<int, Role>
     */
    public function heldBy(User $user): Collection
    {
        return Role::query()
            ->whereIn('id', $this->assignments()
                ->where('model_id', $user->id)
                ->pluck('role_id'))
            ->whereNotIn('name', $this->clinicRoleNames())
            ->orderBy('name')
            ->get();
    }

    /**
     * Everybody who holds this role as a member of staff.
     *
     * @return Collection<int, int>
     */
    public function holderIds(Role $role): Collection
    {
        return $this->assignments()->where('role_id', $role->id)->pluck('model_id');
    }

    /** Roles only a master admin may give or take away. */
    public const PROTECTED = ['Super Admin', 'CEO'];

    /**
     * Whether this person may give or take this role.
     *
     * A master admin may. Anybody else holding `roles.manage` may not touch a
     * protected role, and may not give themselves any role at all. `$target` is
     * null for an account that does not exist yet.
     */
    public function mayChange(User $actor, ?User $target, Role $role, bool $removing = false): bool
    {
        if ($actor->isMasterAdmin()) {
            return true;
        }

        if (in_array($role->name, self::PROTECTED, true)) {
            return false;
        }

        return $removing || $target === null || ! $target->is($actor);
    }

    /** Stop a role change this person may not make, and put the attempt on the record. */
    public function authorizeChange(User $actor, ?User $target, Role $role, bool $removing = false): void
    {
        if ($this->mayChange($actor, $target, $role, $removing)) {
            return;
        }

        app(SecurityAudit::class)->record('company.role_change_refused', $target ?? $actor, [
            'role' => $role->name,
            'change' => $removing ? 'remove' : 'assign',
        ]);

        abort(403, in_array($role->name, self::PROTECTED, true)
            ? "Only a master admin can give or remove {$role->name}."
            : 'You cannot give yourself a role.');
    }

    public function assign(User $user, Role $role): void
    {
        $held = $this->holds($user, $role);

        $this->inCompanyScope($user, fn () => $user->assignRole($role));

        if (! $held) {
            app(SecurityAudit::class)->record('company.role_assigned', $user, ['role' => $role->name]);
        }
    }

    public function revoke(User $user, Role $role): void
    {
        $held = $this->holds($user, $role);

        $this->inCompanyScope($user, fn () => $user->removeRole($role));

        if ($held) {
            app(SecurityAudit::class)->record('company.role_removed', $user, ['role' => $role->name]);
        }
    }

    private function holds(User $user, Role $role): bool
    {
        return $this->assignments()->where('model_id', $user->id)->where('role_id', $role->id)->exists();
    }

    /** Role assignments to people, in the company's team. */
    protected function assignments(): Builder
    {
        return DB::table(config('permission.table_names.model_has_roles'))
            ->where('model_type', User::class)
            ->where(config('permission.column_names.team_foreign_key'), self::TEAM);
    }

    /**
     * Run a role write inside the company's team, and put the previous one back.
     *
     * The team id is global request state. Leaving it moved means every
     * permission check afterwards looks in the wrong team and silently finds
     * nothing — the failure `CustomerProvisioningEngine` documents at the other
     * place in this application that touches it.
     */
    protected function inCompanyScope(User $user, callable $callback): void
    {
        $previous = getPermissionsTeamId();

        try {
            $this->useCompanyScope($user);
            $callback();
        } finally {
            setPermissionsTeamId($previous);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
