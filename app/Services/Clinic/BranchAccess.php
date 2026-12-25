<?php

namespace App\Services\Clinic;

use App\Models\Branch;
use App\Scopes\OrganizationScope;
use App\Services\ClinicContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which branches the signed-in member may manage. The primary owner and anyone
 * with all-branches access manage the whole clinic; everyone else manages only
 * the branches assigned to their membership. `branch.manage` says *what* a
 * person may do, this says *where*.
 */
class BranchAccess
{
    public function __construct(protected ClinicContext $context) {}

    public function clinicWide(): bool
    {
        $membership = $this->context->membership();

        return (bool) ($membership?->is_primary_owner || $membership?->has_all_branches_access);
    }

    /**
     * Every branch of this clinic the member may manage, active or not.
     *
     * @return Builder<Branch>
     */
    public function query(): Builder
    {
        $membership = $this->context->membership();
        abort_unless($membership, 403);

        return Branch::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('branches.clinic_id', $this->context->clinic()->id)
            ->when(! $this->clinicWide(), fn (Builder $query) => $query->whereIn(
                'branches.id',
                fn ($access) => $access->select('branch_id')->from('branch_clinic_membership')->where('clinic_membership_id', $membership->id),
            ));
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return $this->query()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The branch, when this member may manage it; refused otherwise. Looked up here rather than by route binding:
     * a login can belong to a clinic in another organisation, which the organisation scope would hide.
     */
    public function find(int $branchId): Branch
    {
        $branch = $this->query()->whereKey($branchId)->first();
        abort_unless($branch, 403, 'You do not have access to this branch.');

        return $branch;
    }

    /** For choices that reach past one branch: making branches, the main branch, clinic-wide switches. */
    public function authorizeClinicWide(): void
    {
        abort_unless($this->clinicWide(), 403, 'Only someone with access to every branch can change this.');
    }
}
