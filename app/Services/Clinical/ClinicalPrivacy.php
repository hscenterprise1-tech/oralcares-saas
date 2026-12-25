<?php

namespace App\Services\Clinical;

use App\ClinicPermission;
use App\Models\User;

/**
 * Who may see and change a patient's clinical information. The server reads
 * this before building any payload, so a role that may not see something is
 * never sent it.
 *
 * - The safety flags (allergies and alerts) go to clinical staff and to whoever
 *   receives patients: the front desk, the queue and registration. Someone who
 *   only bills or keeps the accounts gets none of them (`canViewSafety`).
 * - Recording conditions and allergies while registering a new patient goes
 *   with the right to register (`patient.create`).
 * - The full clinical history needs `clinical.view`; changing anything
 *   already recorded needs `clinical.edit`.
 */
class ClinicalPrivacy
{
    public function canViewDetail(?User $user): bool
    {
        return (bool) $user?->hasClinicPermission(ClinicPermission::ClinicalView);
    }

    /** Allergies and alerts: needed by whoever treats or receives the patient, never for money work alone. */
    public function canViewSafety(?User $user): bool
    {
        return $user !== null && ($this->canViewDetail($user)
            || $user->hasClinicPermission(ClinicPermission::FrontOffice)
            || $user->hasClinicPermission(ClinicPermission::QueueManage)
            || $user->hasClinicPermission(ClinicPermission::PatientCreate));
    }

    /**
     * Treatment records by name (what is being done and how far): clinical staff, the front desk, and whoever
     * sells what a treatment needs. The accounts work from the charges on the bills instead.
     */
    public function canViewTreatments(?User $user): bool
    {
        return $user !== null && ($this->canViewDetail($user)
            || $user->hasClinicPermission(ClinicPermission::FrontOffice)
            || $user->hasClinicPermission(ClinicPermission::PackageSell));
    }

    public function canEdit(?User $user): bool
    {
        return (bool) $user?->hasClinicPermission(ClinicPermission::ClinicalEdit);
    }

    public function canRecordAtRegistration(?User $user): bool
    {
        return (bool) $user?->hasClinicPermission(ClinicPermission::PatientCreate);
    }
}
