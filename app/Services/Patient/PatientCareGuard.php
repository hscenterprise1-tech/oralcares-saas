<?php

namespace App\Services\Patient;

use App\Models\ClinicalEncounter;
use App\Models\Patient;
use App\PatientStatus;
use Illuminate\Validation\ValidationException;

/**
 * The one rule for new care and new charges on a closed record: deleted
 * (`DeletePatient`) or merged into another (`PatientMergeService`).
 *
 * A closed record gets no new check-in or visit, booking, consultation,
 * prescription, clinical order, treatment, package, follow-up or bill.
 * Called inside each service that creates one, so every controller, job and
 * screen is covered. Existing records stay as they are, and existing bills
 * can still be paid and refunded. Messages are stopped separately
 * (`PatientMessageEligibility`).
 */
class PatientCareGuard
{
    /**
     * @throws ValidationException
     */
    public function assertCanReceiveCare(Patient $patient, string $field = 'patient_id'): void
    {
        if (in_array($patient->status, [PatientStatus::Deleted, PatientStatus::Merged], true)) {
            throw ValidationException::withMessages([$field => $this->message($patient)]);
        }
    }

    /**
     * For treatment work, whose own access rule (`TreatmentAccess`) already
     * refuses a merged record as read-only: only the deleted case is added.
     *
     * @throws ValidationException
     */
    public function assertNotDeleted(Patient $patient, string $field = 'patient_id'): void
    {
        if ($patient->status === PatientStatus::Deleted) {
            throw ValidationException::withMessages([$field => $this->message($patient)]);
        }
    }

    /**
     * The same rule for something new written into a consultation
     * (prescription, order, treatment plan): its patient must still be able
     * to receive care.
     *
     * @throws ValidationException
     */
    public function assertEncounterCanTakeNewCare(ClinicalEncounter $encounter): void
    {
        $patient = Patient::query()->withoutGlobalScopes()->where('clinic_id', $encounter->clinic_id)->find($encounter->patient_id);
        // A merge moves consultations to the record kept, so only a deleted one is left to refuse here.
        if ($patient) {
            $this->assertNotDeleted($patient);
        }
    }

    /**
     * A new bill on a closed record is refused.
     *
     * @throws ValidationException
     */
    public function assertCanBeCharged(Patient $patient, ?ClinicalEncounter $encounter): void
    {
        $this->assertCanReceiveCare($patient);
    }

    public function message(Patient $patient): string
    {
        $what = $patient->status === PatientStatus::Merged ? 'was merged into another patient' : 'was deleted';

        return "{$patient->full_name}'s record {$what}. New visits, bookings, consultations and charges are not allowed.";
    }
}
