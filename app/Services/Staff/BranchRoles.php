<?php

namespace App\Services\Staff;

use App\ClinicMembershipStatus;
use App\ClinicRole;
use App\EmploymentStatus;
use App\Exceptions\ResourceLimitExceededException;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\User;
use App\Services\ClinicRoleAssignmentService;
use App\Services\ResourceLimitService;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * The roles one person holds at each branch they work at.
 *
 * Roles are stored per branch, so someone can be a Receptionist at Main and
 * Billing Staff at East. The staff form sets one list for all of a person's
 * branches; this sets them branch by branch.
 *
 * What a manager may change is bounded the same way everything else is: only
 * people they can see, only at branches they reach, never the clinic's owner
 * or themself, and only roles the clinic can give. A change that moves the
 * login into or out of a doctor role is checked against the plan's seats
 * under the clinic's lock, so it can never create a seat that is not there.
 */
class BranchRoles
{
    public function __construct(
        protected StaffDirectory $directory,
        protected ClinicRoleAssignmentService $assignments,
        protected ResourceLimitService $limits,
    ) {}

    /**
     * What the person holds at each branch they are placed at.
     *
     * @return array{branches: list<array{id: int, name: string, roles: list<string>, editable: bool}>, roles: list<string>, blocked: string|null}
     */
    public function forEmployee(ClinicEmployee $employee, Clinic $clinic, ?ClinicMembership $viewer): array
    {
        $blocked = $this->blockedReason($employee, $clinic, $viewer);
        $reachable = $this->directory->branches($clinic, $viewer)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $held = $employee->user_id ? $this->heldByBranch($employee->user_id, $employee->branches()->pluck('branches.id')->all()) : [];

        return [
            'branches' => $employee->branches()->orderBy('branches.name')->get(['branches.id', 'branches.name'])->map(fn (Branch $branch) => [
                'id' => (int) $branch->id,
                'name' => $branch->name,
                'roles' => $held[$branch->id] ?? [],
                'editable' => $blocked === null && in_array((int) $branch->id, $reachable, true),
            ])->values()->all(),
            'roles' => ClinicRole::values(),
            'blocked' => $blocked,
        ];
    }

    /**
     * Every branch the viewer reaches, and who works there with which roles;
     * the clinic's owner, who holds every role everywhere, is listed once, apart.
     *
     * @return array{branches: list<array<string, mixed>>, clinic_wide: list<array<string, mixed>>, unplaced: list<array<string, mixed>>}
     */
    public function matrix(Clinic $clinic, ?ClinicMembership $viewer): array
    {
        $employees = $this->directory->visible($clinic, $viewer)->with(['branches:id,name'])->orderBy('clinic_employees.name')->limit(500)->get();
        $reachable = $this->directory->branches($clinic, $viewer);
        $userIds = $employees->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->all();

        $memberships = $userIds === [] ? collect() : ClinicMembership::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->whereIn('user_id', $userIds)->get()->keyBy('user_id');

        $held = [];
        if ($userIds !== []) {
            $branchIds = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->pluck('id')->all();
            foreach (DB::table(config('permission.table_names.model_has_roles').' as assignments')
                ->join(config('permission.table_names.roles').' as roles', 'roles.id', '=', 'assignments.role_id')
                ->where('assignments.model_type', (new User)->getMorphClass())
                ->whereIn('assignments.model_id', $userIds)->whereIn('assignments.branch_id', $branchIds)
                ->select('assignments.model_id', 'assignments.branch_id', 'roles.name')->get() as $row) {
                $held[(int) $row->model_id][(int) $row->branch_id][] = $row->name;
            }
        }

        $person = function (ClinicEmployee $employee, ?int $branchId) use ($memberships, $held): array {
            $membership = $employee->user_id ? $memberships->get($employee->user_id) : null;
            $byBranch = $employee->user_id ? ($held[$employee->user_id] ?? []) : [];

            return [
                'id' => $employee->id,
                'name' => $employee->name,
                'staff_type_label' => StaffDirectory::typeLabel($employee->staff_type),
                'status' => $employee->status?->value,
                'has_login' => $employee->user_id !== null,
                'is_owner' => (bool) $membership?->is_primary_owner,
                'roles' => $branchId === null ? collect($byBranch)->flatten()->unique()->sort()->values()->all() : collect($byBranch[$branchId] ?? [])->sort()->values()->all(),
            ];
        };

        $isWide = fn (ClinicEmployee $employee) => (bool) ($employee->user_id && $memberships->get($employee->user_id)?->is_primary_owner);

        return [
            'branches' => $reachable->map(fn ($branch) => [
                'id' => (int) $branch->id,
                'name' => $branch->name,
                'people' => $employees->filter(fn (ClinicEmployee $e) => ! $isWide($e) && $e->branches->contains('id', $branch->id))->map(fn (ClinicEmployee $e) => $person($e, (int) $branch->id))->values()->all(),
            ])->values()->all(),
            'clinic_wide' => $employees->filter($isWide)->map(fn (ClinicEmployee $e) => $person($e, null))->values()->all(),
            'unplaced' => $employees->filter(fn (ClinicEmployee $e) => ! $isWide($e) && $e->branches->isEmpty())->map(fn (ClinicEmployee $e) => $person($e, null))->values()->all(),
        ];
    }

    /**
     * Set the roles at the branches named; branches not named keep theirs.
     *
     * @param  array<int, list<string>>  $rolesByBranch  branch id => role names
     *
     * @throws DomainException
     */
    public function update(ClinicEmployee $employee, Clinic $clinic, ?ClinicMembership $viewer, array $rolesByBranch): void
    {
        if ($reason = $this->blockedReason($employee, $clinic, $viewer)) {
            throw new DomainException($reason);
        }

        $placed = $employee->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
        $reachable = $this->directory->branches($clinic, $viewer)->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach ($rolesByBranch as $branchId => $names) {
            if (! in_array((int) $branchId, $placed, true)) {
                throw new DomainException('They do not work at one of those branches.');
            }
            if (! in_array((int) $branchId, $reachable, true)) {
                throw new DomainException('You can set roles only at the branches you manage.');
            }
            if (array_diff($names, ClinicRole::values()) !== []) {
                throw new DomainException('One of those is not a role this clinic can give.');
            }
        }

        $user = User::query()->findOrFail($employee->user_id);

        DB::transaction(function () use ($employee, $clinic, $user, $placed, $rolesByBranch): void {
            $before = $this->heldByBranch($user->id, $placed);
            $after = $before;
            foreach ($rolesByBranch as $branchId => $names) {
                $after[(int) $branchId] = array_values(array_unique($names));
            }

            if (collect($after)->flatten()->isEmpty()) {
                throw new DomainException('Keep at least one role, or switch their access off instead.');
            }

            $this->guardSeat($employee, $clinic, $user, collect($after)->flatten()->all());

            $branches = Branch::query()->whereIn('id', array_keys($rolesByBranch))->where('clinic_id', $clinic->id)->get()->keyBy('id');
            foreach ($rolesByBranch as $branchId => $names) {
                $this->assignments->syncRoles($user, array_values(array_unique($names)), [$branches->get((int) $branchId)]);
            }
        });
    }

    /**
     * Why this person's roles cannot be set from here, or null when they can.
     */
    public function blockedReason(ClinicEmployee $employee, Clinic $clinic, ?ClinicMembership $viewer): ?string
    {
        if ($employee->user_id === null) {
            return 'They have no login yet. Choose their roles on the staff form; they are given when they accept the invitation.';
        }

        $membership = ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('user_id', $employee->user_id)->first();
        if ($membership?->is_primary_owner) {
            return 'The clinic owner holds every role. Their access is not set here.';
        }
        if ($viewer !== null && (int) $viewer->user_id === (int) $employee->user_id) {
            return 'You cannot change your own roles.';
        }

        return null;
    }

    /**
     * @param  list<int|string>  $branchIds
     * @return array<int, list<string>> branch id => role names
     */
    public function heldByBranch(int $userId, array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        return DB::table(config('permission.table_names.model_has_roles').' as assignments')
            ->join(config('permission.table_names.roles').' as roles', 'roles.id', '=', 'assignments.role_id')
            ->where('assignments.model_type', (new User)->getMorphClass())
            ->where('assignments.model_id', $userId)
            ->whereIn('assignments.branch_id', $branchIds)
            ->select('assignments.branch_id', 'roles.name')->get()
            ->groupBy('branch_id')
            ->map(fn ($rows) => $rows->pluck('name')->sort()->values()->all())
            ->mapWithKeys(fn ($names, $branchId) => [(int) $branchId => $names])
            ->all();
    }

    /**
     * A login that starts or stops holding a doctor role changes seats; the
     * plan must have room for the kind it becomes.
     *
     * @param  list<string>  $rolesAfter  every role the login will hold, at any branch
     *
     * @throws DomainException
     */
    private function guardSeat(ClinicEmployee $employee, Clinic $clinic, User $user, array $rolesAfter): void
    {
        if (in_array($employee->status?->value, EmploymentStatus::accessEnding(), true) || $this->limits->getActiveSubscription($clinic) === null) {
            return;
        }

        $signsIn = ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('user_id', $user->id)
            ->where('status', ClinicMembershipStatus::Active)->exists();
        if (! $signsIn) {
            return;
        }

        $asDoctor = ClinicRole::takesDoctorSeat($rolesAfter);
        if ($asDoctor === $this->limits->holdsDoctorRole($clinic, $user)) {
            return;
        }

        try {
            $this->limits->assertSeatAvailable($clinic, $asDoctor, $user);
        } catch (ResourceLimitExceededException $e) {
            throw new DomainException($e->getMessage());
        }
    }
}
