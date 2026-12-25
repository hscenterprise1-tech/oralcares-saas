<?php

namespace App\Policies;

use App\ClinicPermission;
use App\Models\Patient;
use App\Models\User;
use App\PatientStatus;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientReach;
use App\UserType;

class PatientPolicy
{
    public function __construct(
        protected ClinicContext $clinicContext,
        protected PatientBranchAccess $branchAccess,
    ) {}

    /**
     * Only ClinicUsers (reception, doctor, billing, etc.) and MasterAdmin can access patients.
     * CompanyUsers are excluded from clinic patient data.
     */
    private function isClinicUser(User $user): bool
    {
        return $user->isMasterAdmin() || $user->user_type === UserType::ClinicUser;
    }

    /**
     * Determine whether the user can view any patients.
     */
    public function viewAny(User $user): bool
    {
        if (! $this->isClinicUser($user)) {
            return false;
        }

        return $user->hasClinicPermission(ClinicPermission::PatientView);
    }

    /**
     * Determine whether the user can view a specific patient.
     * Patient must belong to the same clinic as the active user.
     */
    public function view(User $user, Patient $patient): bool
    {
        // A deleted record is kept as history; no page, print, file or list of it opens until it is restored.
        return $patient->status !== PatientStatus::Deleted && $this->handleMoney($user, $patient);
    }

    /**
     * The same reach, deleted records included: money already taken (an
     * advance) can still be used or given back.
     */
    public function handleMoney(User $user, Patient $patient): bool
    {
        if (! $this->isClinicUser($user)) {
            return false;
        }

        if ($this->clinicContext->hasClinic()) {
            if ($patient->clinic_id !== $this->clinicContext->clinic()->id) {
                return false;
            }
        }

        // A branch-limited member opens only patients seen at one of their branches.
        return $user->hasClinicPermission(ClinicPermission::PatientView) && $this->branchAccess->allows($patient);
    }

    /**
     * Determine whether the user can register new patients.
     */
    public function create(User $user): bool
    {
        if (! $this->isClinicUser($user)) {
            return false;
        }

        return $user->hasClinicPermission(ClinicPermission::PatientCreate);
    }

    /**
     * Determine whether the user can update patient demographic data.
     */
    public function update(User $user, Patient $patient): bool
    {
        if (! $this->isClinicUser($user)) {
            return false;
        }

        if ($this->clinicContext->hasClinic()) {
            if ($patient->clinic_id !== $this->clinicContext->clinic()->id) {
                return false;
            }
        }

        // A merged record lives on in its survivor; it is never edited itself.
        if (! in_array($patient->status?->value ?? PatientStatus::Active->value, PatientStatus::working(), true)) {
            return false;
        }

        return $user->hasClinicPermission(ClinicPermission::PatientEdit) && $this->branchAccess->allows($patient);
    }

    /**
     * Determine whether the user can write clinical data (encounters, notes,
     * prescriptions) for this patient — the first ownership gate on the
     * `App\Http\Controllers\Clinical\*` module, which previously only
     * checked same-organization membership.
     *
     * `ClinicalEdit` alone (Practitioner and above) is the base gate; once a
     * patient has an assigned doctor (`current_practitioner_id`), only that
     * specific practitioner may write for them — except Owner/Admin, who
     * are detected by holding `PatientEdit` *and* `ClinicalEdit` together,
     * a combination `ClinicPermission::defaultRolePermissions()` never
     * grants to Reception (patient-only) or Practitioner (clinical-only),
     * so it doubles as this policy's admin-oversight bypass without a
     * dedicated permission of its own. An unassigned patient has no
     * exclusive owner yet, so anyone with `ClinicalEdit` may write for them.
     */
    public function writeClinicalData(User $user, Patient $patient): bool
    {
        if (! $this->isClinicUser($user)) {
            return false;
        }

        if ($this->clinicContext->hasClinic() && $patient->clinic_id !== $this->clinicContext->clinic()->id) {
            return false;
        }

        // A branch-limited member writes only for patients seen at one of their branches.
        if (! $this->branchAccess->allows($patient)) {
            return false;
        }

        if (! $user->hasClinicPermission(ClinicPermission::ClinicalEdit)) {
            return false;
        }

        if ($user->hasClinicPermission(ClinicPermission::PatientEdit)) {
            return true;
        }

        if ($patient->current_practitioner_id === null) {
            return true;
        }

        $employee = $this->clinicContext->currentEmployee();
        if ($employee !== null && $employee->id === $patient->current_practitioner_id) {
            return true;
        }
        // Or this doctor is covering them, for consultations or notes.
        $cover = app(PatientReach::class)->coverFor((int) $patient->id);

        return $cover !== null && ($cover->grants('consult') || $cover->grants('notes'));
    }

    /**
     * Determines whether the user can add a new visit (repeat case) for a patient.
     */
    public function addVisit(User $user, Patient $patient): bool
    {
        if (! $this->isClinicUser($user)) {
            return false;
        }

        return $user->hasPermission('patients.create');
    }

    /**
     * Deletion is restricted to clinic administrators only.
     */
    public function delete(User $user, Patient $patient): bool
    {
        return false; // Patients are never hard-deleted; they are deactivated.
    }

    public function restore(User $user, Patient $patient): bool
    {
        return false;
    }

    public function forceDelete(User $user, Patient $patient): bool
    {
        return false;
    }
}
