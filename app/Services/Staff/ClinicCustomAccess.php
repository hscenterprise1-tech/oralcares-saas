<?php

namespace App\Services\Staff;

use App\ClinicPermission;
use App\ClinicRole;
use App\Models\Clinic;
use App\Models\ClinicCustomRole;
use App\Models\ClinicCustomRolePermission;
use App\Models\ClinicMemberPermissionOverride;
use App\Models\ClinicMembership;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Access the owner shapes beyond the four standard roles, for their own clinic.
 *
 * - Custom roles: made from a template (or empty), with their own permissions.
 * - Several roles for one login: standard roles and custom roles add up.
 * - A choice for one login: allow or deny a single permission over its roles.
 *
 * `apply()` is the one place a permission check meets all of it, asked by
 * `User::hasClinicPermission()`. The owner's own permissions are never touched,
 * and the permissions in `ClinicRolePermissions::LOCKED` can never be given or
 * taken here. Every change is audited.
 */
class ClinicCustomAccess
{
    /**
     * Starting points for a new role. A template only copies its permissions; the owner may change them after.
     *
     * @var array<string, array{description: string, permissions: list<string>}>
     */
    public const TEMPLATES = [
        'Dental Assistant' => [
            'description' => 'Helps the dentist at the chair: patients, appointments, notes and stock used.',
            'permissions' => ['patient.view', 'patient.search', 'appointment.view', 'queue.manage', 'visit.view', 'clinical.view', 'treatment.execute', 'inventory.view', 'inventory.use', 'leave.request'],
        ],
        'Nurse' => [
            'description' => 'Cares for patients before and after the doctor: vitals, queue, notes and stock used.',
            'permissions' => ['patient.view', 'patient.search', 'patient.edit', 'appointment.view', 'queue.manage', 'visit.view', 'visit.create', 'clinical.view', 'clinical.edit', 'treatment.execute', 'inventory.view', 'inventory.use', 'leave.request'],
        ],
        'Accountant' => [
            'description' => 'Bills, payments, expenses and reports. No patient notes.',
            'permissions' => ['patient.view', 'patient.search', 'billing.view', 'billing.create', 'payment.collect', 'collections.view', 'reports.view', 'reports.financial', 'day_closing.view', 'expense.manage', 'expense.view', 'profit.view', 'payroll.view', 'leave.request'],
        ],
        'Manager' => [
            'description' => 'Runs the day: staff, front desk, stock, leave and reports. No refunds or payroll.',
            'permissions' => ['patient.view', 'patient.search', 'patient.create', 'patient.edit', 'appointment.view', 'appointment.create', 'appointment.manage', 'queue.manage', 'front_office.operate', 'visit.view', 'visit.create', 'staff.manage', 'leave.approve', 'inventory.view', 'inventory.use', 'inventory.manage', 'reports.view', 'reports.financial', 'billing.view', 'collections.view', 'leave.request'],
        ],
        'Lab / Technician' => [
            'description' => 'Sees what is asked of the lab and records stock used. No billing.',
            'permissions' => ['patient.view', 'patient.search', 'visit.view', 'clinical.view', 'inventory.view', 'inventory.use', 'leave.request'],
        ],
        'X-Ray Operator' => [
            'description' => 'Takes and files X-rays and photos asked for. No patient records, no billing.',
            'permissions' => ['patient.search', 'documents.manage', 'imaging.manage', 'leave.request'],
        ],
        'Inventory Manager' => [
            'description' => 'Stock, suppliers and purchase orders. No patient records, no billing.',
            'permissions' => ['inventory.view', 'inventory.use', 'inventory.manage', 'leave.request'],
        ],
        'HR & Payroll' => [
            'description' => 'Staff leave, documents and salaries. No patient records, no billing.',
            'permissions' => ['payroll.view', 'payroll.manage', 'leave.approve', 'leave.request', 'staff.documents.verify'],
        ],
    ];

    /** @var array<int, array{override: array<string, bool>, granted: array<string, true>}> membership id => what applies */
    private array $loaded = [];

    public function __construct(protected SecurityAudit $audit) {}

    public function forget(): void
    {
        $this->loaded = [];
    }

    /**
     * What a permission check ends in, given what the standard roles decided.
     * An explicit choice for this login wins; otherwise a custom role adds to the standard.
     */
    public function apply(?ClinicMembership $membership, string $permission, bool $base): bool
    {
        if ($membership === null || in_array($permission, ClinicRolePermissions::LOCKED, true)) {
            return $base;
        }
        $state = $this->stateFor($membership->id);

        return $state['override'][$permission] ?? ($base || isset($state['granted'][$permission]));
    }

    /**
     * @return array{override: array<string, bool>, granted: array<string, true>}
     */
    private function stateFor(int $membershipId): array
    {
        if (! isset($this->loaded[$membershipId])) {
            $override = ClinicMemberPermissionOverride::query()->where('clinic_membership_id', $membershipId)->pluck('granted', 'permission')->map(fn ($granted) => (bool) $granted)->all();
            $granted = DB::table('clinic_member_custom_roles')
                ->join('clinic_custom_role_permissions', 'clinic_custom_role_permissions.clinic_custom_role_id', '=', 'clinic_member_custom_roles.clinic_custom_role_id')
                ->where('clinic_member_custom_roles.clinic_membership_id', $membershipId)
                ->pluck('clinic_custom_role_permissions.permission')->mapWithKeys(fn ($name) => [$name => true])->all();
            $this->loaded[$membershipId] = ['override' => $override, 'granted' => $granted];
        }

        return $this->loaded[$membershipId];
    }

    /**
     * @return array{template: string, description: string, permissions: list<string>}[]
     */
    public function templates(): array
    {
        return collect(self::TEMPLATES)->map(fn (array $t, string $name) => ['template' => $name] + $t)->values()->all();
    }

    /**
     * Make a role at this clinic from a template, or empty.
     *
     * @throws DomainException
     */
    public function create(Clinic $clinic, string $name, ?string $template, User $by): ClinicCustomRole
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 60) {
            throw new DomainException('Give the role a name of up to 60 letters.');
        }
        if (in_array(mb_strtolower($name), array_map('mb_strtolower', ClinicRole::values()), true)) {
            throw new DomainException("{$name} is a standard role already. Choose another name.");
        }
        if (ClinicCustomRole::query()->where('clinic_id', $clinic->id)->where('name', $name)->exists()) {
            throw new DomainException("You already have a role called {$name}.");
        }
        if ($template !== null && ! isset(self::TEMPLATES[$template])) {
            throw new DomainException('That template does not exist.');
        }

        $role = DB::transaction(function () use ($clinic, $name, $template, $by) {
            $role = ClinicCustomRole::query()->create(['clinic_id' => $clinic->id, 'name' => $name, 'template' => $template, 'created_by' => $by->id]);
            foreach (self::TEMPLATES[$template]['permissions'] ?? [] as $permission) {
                ClinicCustomRolePermission::query()->create(['clinic_custom_role_id' => $role->id, 'permission' => $permission]);
            }

            return $role;
        });
        $this->forget();
        $this->audit->record('access.custom_role_created', null, ['role_id' => $role->id, 'name' => $name, 'template' => $template, 'by' => $by->id], ['clinic_id' => $clinic->id]);

        return $role;
    }

    /**
     * @throws DomainException
     */
    public function setPermission(ClinicCustomRole $role, ClinicPermission $permission, bool $granted, User $by): void
    {
        if (in_array($permission->value, ClinicRolePermissions::LOCKED, true)) {
            throw new DomainException('Only the owner can hold this permission. It cannot be given to a role.');
        }
        $query = ClinicCustomRolePermission::query()->where('clinic_custom_role_id', $role->id)->where('permission', $permission->value);
        $had = $query->exists();
        if ($granted && ! $had) {
            ClinicCustomRolePermission::query()->create(['clinic_custom_role_id' => $role->id, 'permission' => $permission->value]);
        } elseif (! $granted && $had) {
            $query->delete();
        }
        $this->forget();
        if ($had !== $granted) {
            $this->audit->record('access.custom_role_permission_changed', null, ['role_id' => $role->id, 'role' => $role->name, 'permission' => $permission->value, 'to' => $granted, 'by' => $by->id], ['clinic_id' => $role->clinic_id]);
        }
    }

    public function delete(ClinicCustomRole $role, User $by): void
    {
        $holders = DB::table('clinic_member_custom_roles')->where('clinic_custom_role_id', $role->id)->count();
        $role->delete();
        $this->forget();
        $this->audit->record('access.custom_role_deleted', null, ['role_id' => $role->id, 'name' => $role->name, 'holders' => $holders, 'by' => $by->id], ['clinic_id' => $role->clinic_id]);
    }

    /**
     * Set which custom roles one login holds at this clinic.
     *
     * @param  list<int>  $roleIds
     *
     * @throws DomainException
     */
    public function assign(ClinicMembership $membership, array $roleIds, User $by): void
    {
        $this->assertMember($membership);
        $roles = ClinicCustomRole::query()->where('clinic_id', $membership->clinic_id)->whereIn('id', $roleIds)->get();
        if ($roles->count() !== count(array_unique($roleIds))) {
            throw new DomainException('One of those roles is not a role of this clinic.');
        }
        $before = $membership->customRoles()->pluck('clinic_custom_roles.name')->sort()->values()->all();
        $membership->customRoles()->sync($roles->pluck('id')->all());
        $this->forget();
        $after = $roles->pluck('name')->sort()->values()->all();
        if ($before !== $after) {
            $this->audit->record('access.custom_roles_assigned', null, ['member_user_id' => $membership->user_id, 'from' => $before, 'to' => $after, 'by' => $by->id], ['clinic_id' => $membership->clinic_id]);
        }
    }

    /**
     * Allow or deny one permission for one login, over what its roles give; null follows the roles again.
     *
     * @throws DomainException
     */
    public function setOverride(ClinicMembership $membership, ClinicPermission $permission, ?bool $granted, User $by): void
    {
        $this->assertMember($membership);
        if (in_array($permission->value, ClinicRolePermissions::LOCKED, true)) {
            throw new DomainException('Only the owner can hold this permission. It cannot be given to a person.');
        }
        $before = ClinicMemberPermissionOverride::query()->where('clinic_membership_id', $membership->id)->where('permission', $permission->value)->value('granted');
        if ($granted === null) {
            ClinicMemberPermissionOverride::query()->where('clinic_membership_id', $membership->id)->where('permission', $permission->value)->delete();
        } else {
            ClinicMemberPermissionOverride::query()->updateOrCreate(
                ['clinic_membership_id' => $membership->id, 'permission' => $permission->value],
                ['granted' => $granted, 'set_by' => $by->id],
            );
        }
        $this->forget();
        $from = $before === null ? null : (bool) $before;
        if ($from !== $granted) {
            $this->audit->record('access.member_permission_changed', null, ['member_user_id' => $membership->user_id, 'permission' => $permission->value, 'from' => $from, 'to' => $granted, 'by' => $by->id], ['clinic_id' => $membership->clinic_id]);
        }
    }

    /**
     * @throws DomainException
     */
    private function assertMember(ClinicMembership $membership): void
    {
        if ($membership->is_primary_owner) {
            throw new DomainException('The owner already holds every permission.');
        }
    }

    /**
     * The roles screen's extra columns: this clinic's roles, each with the permissions it holds.
     *
     * @return list<array{id: int, name: string, template: ?string, holders: int, permissions: list<string>}>
     */
    public function rolesFor(Clinic $clinic): array
    {
        return ClinicCustomRole::query()->where('clinic_id', $clinic->id)->withCount('members')->with('permissions')->orderBy('name')->get()
            ->map(fn (ClinicCustomRole $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'template' => $role->template,
                'holders' => $role->members_count,
                'permissions' => $role->permissions->pluck('permission')->all(),
            ])->all();
    }
}
