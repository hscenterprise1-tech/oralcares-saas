<?php

namespace App\Services\Patient;

use App\BillingStatus;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\Models\PatientFollowUp;
use App\Models\PatientVisit;
use App\PatientStatus;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;

/**
 * The figures above the directory. Each counts only patients this member
 * reaches (`PatientBranchAccess`: branches, and a doctor's own patients), so
 * a figure never says more than the list could show. Loaded after the list
 * (a deferred prop); each is one clinic-leading count.
 */
class PatientDirectoryFigures
{
    public function __construct(protected PatientBranchAccess $branchAccess) {}

    /**
     * @return array{total: int, new_this_month: int, today: int, follow_ups_due: int, owing: ?int}
     */
    public function for(int $clinicId, bool $withBilling): array
    {
        $patients = fn (): Builder => $this->branchAccess->restrict(Patient::query()->withoutGlobalScopes()->where('patients.clinic_id', $clinicId))
            ->whereIn('patients.status', PatientStatus::working());
        $branchIds = $this->branchAccess->branchIds();
        $today = ClinicClock::today();

        return [
            'total' => $patients()->count(),
            'new_this_month' => $patients()->where('patients.created_at', '>=', $today->startOfMonth()->utc())->count(),
            'today' => PatientVisit::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)
                ->whereOnDate('visit_date', $today->toDateString())->whereIn('visit_status', PatientDirectory::ATTENDED)
                ->when($branchIds !== null, fn ($query) => $query->whereIn('branch_id', $branchIds ?: [0]))
                ->whereIn('patient_id', $patients()->select('patients.id'))->distinct()->count('patient_id'),
            'follow_ups_due' => PatientFollowUp::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)
                ->where('status', PatientFollowUp::DUE)->whereDate('due_on', '<=', $today->toDateString())
                ->whereIn('patient_id', $patients()->select('patients.id'))->distinct()->count('patient_id'),
            'owing' => $withBilling ? PatientBilling::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)
                ->whereIn('status', [BillingStatus::Pending->value, BillingStatus::PartiallyPaid->value])
                ->whereIn('patient_id', $patients()->select('patients.id'))->distinct()->count('patient_id') : null,
        ];
    }
}
