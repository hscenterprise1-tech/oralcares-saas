<?php

namespace App\Services\Patient;

use App\BranchStatus;
use App\Models\Branch;
use App\Models\Patient;
use App\Scopes\OrganizationScope;
use App\Services\ClinicContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which patients a member reaches. The branch scope: The patient record is clinic-wide; a member
 * limited to some branches sees the patients who have activity at one of
 * them (`patient_branch_activity`), and nobody else's directory entry or
 * Patient 360.
 *
 * Identity lookups — the reception check-in search, duplicate detection —
 * deliberately stay clinic-wide: a returning patient from another branch
 * must be found, not registered twice. Checking them in here records
 * activity at this branch, which is what then opens their record.
 */
class PatientBranchAccess
{
    /** @var array<string, list<int>|null> */
    private array $memo = [];

    public function __construct(protected ClinicContext $clinicContext) {}

    /**
     * Branch ids the current member is limited to, or null when unlimited
     * (owner, all-branch access, no membership context such as a job).
     * Remembered per request: Laravel reuses the instances that hold this.
     *
     * @return list<int>|null
     */
    public function branchIds(): ?array
    {
        $membership = $this->clinicContext->membership();
        $key = spl_object_id(request()).':'.($membership?->id ?? 0);
        if (array_key_exists($key, $this->memo)) {
            return $this->memo[$key];
        }

        $ids = (! $membership || $membership->has_all_branches_access || $membership->is_primary_owner)
            ? null
            : $membership->accessibleActiveBranches()->pluck('branches.id')->map(fn ($id) => (int) $id)->values()->all();

        // Only this request's answer is kept, so the memo cannot grow.
        $this->memo = [$key => $ids];

        return $ids;
    }

    /**
     * The clinic's open branches where this patient has no record of care yet:
     * the ones a member who may open the patient can share the record with.
     *
     * @return Collection<int, array{id: int, name: string}>
     */
    public function branchesToShareWith(Patient $patient): Collection
    {
        return Branch::query()->withoutGlobalScope(OrganizationScope::class)
            ->where('branches.clinic_id', $patient->clinic_id)->where('branches.status', BranchStatus::Active)
            ->whereNotIn('branches.id', $patient->branchActivity()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->select('branch_id'))
            ->orderBy('branches.name')->limit(100)->get()
            ->map(fn (Branch $branch) => ['id' => $branch->id, 'name' => $branch->display_name ?: $branch->name])
            ->values();
    }

    /**
     * The branches where this patient's record is open, and whether each was
     * only shared with it (nothing recorded there), so the share can be withdrawn.
     *
     * @return Collection<int, array{id: int, name: string, source: string, since: ?string, last_seen: ?string, withdrawable: bool}>
     */
    public function openBranches(Patient $patient): Collection
    {
        $rows = $patient->branchActivity()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->orderBy('first_seen_at')->get();
        $names = Branch::query()->withoutGlobalScope(OrganizationScope::class)->where('branches.clinic_id', $patient->clinic_id)
            ->whereIn('branches.id', $rows->pluck('branch_id'))->get()->keyBy('id');

        return $rows->map(function ($row) use ($patient, $names) {
            $branch = $names->get($row->branch_id);

            return [
                'id' => (int) $row->branch_id,
                'name' => $branch ? ($branch->display_name ?: $branch->name) : 'Branch',
                'source' => (string) $row->first_source,
                'since' => $row->first_seen_at ? substr((string) $row->first_seen_at, 0, 10) : null,
                'last_seen' => $row->last_seen_at ? substr((string) $row->last_seen_at, 0, 10) : null,
                'withdrawable' => $row->first_source === 'shared' && ! $this->hasRecordsAt($patient, (int) $row->branch_id),
            ];
        })->values();
    }

    /** Anything recorded for the patient at a branch: then the branch keeps the record. */
    public function hasRecordsAt(Patient $patient, int $branchId): bool
    {
        foreach (['patient_visits', 'appointments', 'clinical_encounters', 'patient_billings'] as $table) {
            if (DB::table($table)->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)->where('branch_id', $branchId)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Limit a patient query to the current member's branches, and a doctor to their own patients (`PatientReach`). */
    public function restrict(Builder $patients): Builder
    {
        $reach = app(PatientReach::class);
        if ($reach->isNarrowed()) {
            $patients->whereIn($patients->getModel()->getTable().'.id', $reach->patientIds());
        }
        $ids = $this->branchIds();
        if ($ids === null) {
            return $patients;
        }

        $table = $patients->getModel()->getTable();

        return $patients->whereExists(fn (QueryBuilder $activity) => $activity->selectRaw('1')
            ->from('patient_branch_activity')
            ->whereColumn('patient_branch_activity.patient_id', "{$table}.id")
            ->whereColumn('patient_branch_activity.clinic_id', "{$table}.clinic_id")
            ->whereIn('patient_branch_activity.branch_id', $ids === [] ? [0] : $ids));
    }

    public function allows(Patient $patient): bool
    {
        if (! app(PatientReach::class)->allows($patient)) {
            return false;
        }
        $ids = $this->branchIds();
        if ($ids === null) {
            return true;
        }

        return $ids !== [] && $patient->branchActivity()->withoutGlobalScopes()
            ->where('clinic_id', $patient->clinic_id)->whereIn('branch_id', $ids)->exists();
    }
}
