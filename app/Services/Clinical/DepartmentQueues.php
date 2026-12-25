<?php

namespace App\Services\Clinical;

use App\Models\ClinicalOrderItem;
use App\Models\LabOrder;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientReach;
use App\Support\ClinicAccess\ClinicAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the clinic's own X-ray, diagnostic lab and dental lab have waiting, for the work list and the Dashboard alike: orders of
 * this clinic at the member's branches (and, for a doctor, their patients), never anything else.
 */
class DepartmentQueues
{
    /** The dental lab statuses that still need the lab. */
    public const DENTAL_OPEN = ['requested', 'accepted', 'design', 'in_production', 'quality_check', 'ready_for_delivery'];

    public function __construct(
        protected ClinicContext $clinicContext,
        protected Departments $departments,
        protected PatientBranchAccess $branchAccess,
    ) {}

    /**
     * The departments this member does the work of, whatever mode the clinic has set.
     *
     * @return list<string>
     */
    public function mine(User $user): array
    {
        // X-ray records are a plan capability: a clinic whose plan lacks it has no X-ray department to work.
        $xray = app(ClinicAccess::class)->allows(['capabilities' => ['xray']]);

        return array_keys(array_filter(Departments::ALL, fn (array $department, string $key) => $user->hasClinicPermission($department['permission']) && ($key !== Departments::IMAGING || $xray), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Those of them the clinic runs itself: the only ones with a work list.
     *
     * @return list<string>
     */
    public function internal(User $user): array
    {
        $clinic = $this->clinicContext->clinic();

        return array_values(array_filter($this->mine($user), fn (string $key) => $clinic !== null && $this->departments->mode($clinic, $key) === Departments::INTERNAL));
    }

    /** @return Builder<ClinicalOrderItem> */
    public function orderLines(): Builder
    {
        $clinic = $this->clinicContext->clinic();
        $branches = $this->branchAccess->branchIds();
        $reach = app(PatientReach::class);

        return ClinicalOrderItem::query()->withoutGlobalScopes()->where('clinical_order_items.clinic_id', $clinic->id)
            ->whereIn('clinical_order_id', DB::table('clinical_orders')->select('id')->where('clinic_id', $clinic->id)
                ->when($branches !== null, fn ($query) => $query->whereIn('branch_id', $branches ?: [0]))
                ->when($reach->isNarrowed(), fn ($query) => $query->whereIn('patient_id', $reach->patientIds())));
    }

    /** @return Builder<LabOrder> */
    public function dentalCases(): Builder
    {
        $branches = $this->branchAccess->branchIds();
        $reach = app(PatientReach::class);

        return LabOrder::query()->withoutGlobalScopes()->where('clinic_id', $this->clinicContext->clinic()->id)
            ->whereIn('status', self::DENTAL_OPEN)
            ->when($branches !== null, fn (Builder $query) => $query->whereIn('branch_id', $branches ?: [0]))
            ->when($reach->isNarrowed(), fn (Builder $query) => $query->whereIn('patient_id', $reach->patientIds()));
    }

    public function waiting(string $key): int
    {
        return $key === Departments::DENTAL_LAB
            ? $this->dentalCases()->count()
            : $this->orderLines()->where('category', $key)->whereIn('status', [ClinicalOrderItem::ORDERED, ClinicalOrderItem::COLLECTED])->count();
    }
}
