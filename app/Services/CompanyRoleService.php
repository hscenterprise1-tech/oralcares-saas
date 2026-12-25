<?php

namespace App\Services;

use App\ClinicRole;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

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
            /* Roles the company does not use yet are not offered; one made by hand is not in the catalogue and stays. */
            ->whereNotIn('name', array_diff(array_keys(CompanyRoleCatalogue::roles()), array_keys(CompanyRoleCatalogue::ACTIVE)))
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

    /** The table the roles are kept in. */
    public function table(): string
    {
        return (string) config('permission.table_names.roles');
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

        if (! $held) {
            $this->refuseUnassignable($user, $role);
        }

        $this->inCompanyScope($user, fn () => $user->assignRole($role));

        if (! $held) {
            app(SecurityAudit::class)->record('company.role_assigned', $user, ['role' => $role->name]);
        }
    }

    /**
     * Stop a role being newly given that company staff are not given.
     *
     * Clinic roles and branch-tied roles belong to customers (their permission names collide with Company ones, so a
     * company login holding one would open Company pages). Retired roles stay on whoever holds them and are not given
     * again. Only company staff and the master admin hold a company role at all. Taking a role away is never refused
     * here, so a role given before this rule can always be removed.
     */
    private function refuseUnassignable(User $user, Role $role): void
    {
        $reason = match (true) {
            $this->isClinicRole($role) => "{$role->name} belongs to a customer clinic and cannot be given to company staff.",
            in_array($role->name, CompanyRoleCatalogue::RETIRED, true) => "{$role->name} is retired and is not given any more. Give the role that replaced it.",
            ! in_array($user->user_type, [UserType::CompanyUser, UserType::MasterAdmin], true) => 'Only company staff can hold a company role.',
            default => null,
        };

        if ($reason === null) {
            return;
        }

        app(SecurityAudit::class)->record('company.role_assign_refused', $user, ['role' => $role->name]);

        abort(422, $reason);
    }

    /**
     * Roles whose permissions the CEO has changed on purpose and not put back. Read from the audit trail, which cannot be
     * edited, so no extra storage exists to get out of step. The catalogue seeder and the sync command leave these alone.
     *
     * @return list<string>
     */
    public function customisedRoleNames(): array
    {
        $latest = [];

        SecurityAuditLog::query()
            ->whereIn('event', ['company.role_permissions_changed', 'company.role_permissions_reset'])
            ->where('subject_type', 'Role')
            ->orderBy('id')
            ->get(['subject_id', 'event'])
            ->each(function (SecurityAuditLog $row) use (&$latest) {
                $latest[$row->subject_id] = $row->event;
            });

        $changed = array_keys(array_filter($latest, fn (string $event) => $event === 'company.role_permissions_changed'));

        return Role::query()->whereIn('id', $changed)->pluck('name')->all();
    }

    /**
     * Give a role exactly these permissions, and record what was added and what was taken away.
     *
     * @param  list<string>  $names
     * @return array{added: list<string>, removed: list<string>}
     */
    public function setPermissions(Role $role, array $names, string $event = 'company.role_permissions_changed'): array
    {
        setPermissionsTeamId(null);
        $before = $role->permissions()->pluck('name')->all();
        $added = array_values(array_diff($names, $before));
        $removed = array_values(array_diff($before, $names));

        if ($added === [] && $removed === []) {
            return ['added' => [], 'removed' => []];
        }

        DB::transaction(function () use ($role, $names, $added, $removed, $before, $event) {
            $role->syncPermissions($names);

            app(SecurityAudit::class)->record($event, $role, [
                'role' => $role->name,
                'added' => $added,
                'removed' => $removed,
                'permissions_before' => count($before),
                'permissions_after' => count($names),
            ]);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['added' => $added, 'removed' => $removed];
    }

    /**
     * Where the roles in this database differ from the approved catalogue: what a catalogue role lacks, and what it
     * holds that the catalogue does not list. Roles made by hand, retired roles and clinic roles are not compared.
     *
     * @return list<array{role: string, missing: list<string>, extra: list<string>}>
     */
    public function catalogueDrift(): array
    {
        $drift = [];

        $customised = $this->customisedRoleNames();

        foreach (CompanyRoleCatalogue::roles() as $name => $definition) {
            if (in_array($name, $customised, true)) {
                continue;
            }

            $role = Role::query()->where('name', $name)->where('guard_name', 'web')
                ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', self::TEAM))->first();
            $held = $role ? $role->permissions()->pluck('name')->all() : [];
            $missing = array_values(array_diff($definition['permissions'], $held));
            $extra = array_values(array_diff($held, $definition['permissions']));

            if ($role === null || $missing !== [] || $extra !== []) {
                $drift[] = ['role' => $name, 'missing' => $missing, 'extra' => $extra];
            }
        }

        return $drift;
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
