<?php

namespace App\Services\Patient\Patient360;

use App\Models\Appointment;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalOrder;
use App\Models\Patient;
use App\Models\PatientAdvance;
use App\Models\PatientBilling;
use App\Models\PatientTimelineEvent;
use App\Models\PatientVisit;
use App\Models\Prescription;
use App\Models\User;
use App\Services\Patient\CrossBranchClinicalAccess;
use App\Services\Patient\PatientBranchAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Keeps each timeline entry to the branch rule of the Patient 360 section that holds its record. Clinical notes and gum
 * charts follow the rule for opening the consultation (own branches, or all while the patient attends here today, audited);
 * prescriptions, investigations, appointments, visits, bills and advances stay with the member's own branches. Treatment,
 * plan, tooth chart, specialty, lab and physiotherapy entries are left patient-wide for continuity of care, and
 * administrative entries have no branch. Members who see every branch are not affected.
 */
class TimelineBranches
{
    private const NOTES = ['encounter_started', 'encounter_finalized', 'encounter_addendum', 'encounter_amendment', 'encounter_completed', 'encounter_voided', 'diagnosis_added', 'diagnosis_status_updated', 'note_signed', 'periodontal_exam_recorded'];

    private const PRESCRIPTIONS = ['prescription_issued', 'prescription_cancelled'];

    private const ORDERS = ['clinical_order_placed', 'investigation_resulted', 'investigation_reviewed', 'clinical_order_completed'];

    private const BOOKINGS = ['appointment_scheduled', 'appointment_confirmed', 'appointment_rescheduled', 'appointment_cancelled', 'appointment_checked_in', 'walk_in_registered', 'visit_started'];

    private const BILLS = ['bill_issued', 'bill_cancelled', 'payment_recorded', 'refund_recorded'];

    private const ADVANCES = ['advance_received', 'advance_returned'];

    public function __construct(protected CrossBranchClinicalAccess $crossBranch, protected PatientBranchAccess $branches) {}

    /**
     * @param  Builder<PatientTimelineEvent>  $events
     * @return Builder<PatientTimelineEvent>
     */
    public function limit(Builder $events, Patient $patient, User $user): Builder
    {
        $own = $this->branches->branchIds();
        if ($own === null) {
            return $events;
        }
        $of = fn (string $model) => $model::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id);
        $outside = fn (string $model, array $allowed) => $of($model)->where(fn (Builder $query) => $query->whereNull('branch_id')->orWhereNotIn('branch_id', $allowed ?: [0]));

        $notes = $this->crossBranch->encounterBranchIds($user, $patient);
        if ($notes !== null) {
            $hidden = $outside(ClinicalEncounter::class, $notes)->get(['id', 'encounter_number']);
            $this->hide($events, self::NOTES, 'encounter_id', $hidden->pluck('id'));
            $this->hide($events, self::NOTES, 'encounter_number', $hidden->pluck('encounter_number'));
        }
        $this->hide($events, self::PRESCRIPTIONS, 'prescription_id', $of(Prescription::class)->whereIn('encounter_id', $outside(ClinicalEncounter::class, $own)->select('id'))->pluck('id'));
        $this->hide($events, self::ORDERS, 'order_id', $outside(ClinicalOrder::class, $own)->pluck('id'));
        $this->hide($events, self::BOOKINGS, 'appointment_id', $outside(Appointment::class, $own)->pluck('id'));
        $this->hide($events, self::BOOKINGS, 'visit_id', $outside(PatientVisit::class, $own)->pluck('id'));
        $this->hide($events, self::BILLS, 'billing_id', $outside(PatientBilling::class, $own)->pluck('id'));
        $this->hide($events, self::ADVANCES, 'receipt_number', $outside(PatientAdvance::class, $own)->pluck('receipt_number'));

        return $events;
    }

    /**
     * Record each other-branch consultation whose notes the shown entries speak of.
     *
     * @param  Collection<int, PatientTimelineEvent>  $shown
     */
    public function audit(Collection $shown, Patient $patient, User $user): void
    {
        $notes = $shown->whereIn('event_type', self::NOTES);
        $ids = $notes->map(fn (PatientTimelineEvent $event) => $event->context['encounter_id'] ?? null)->filter()->unique();
        $numbers = $notes->map(fn (PatientTimelineEvent $event) => $event->context['encounter_number'] ?? null)->filter()->unique();
        if ($this->branches->branchIds() === null || ($ids->isEmpty() && $numbers->isEmpty())) {
            return;
        }

        ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->where(fn (Builder $query) => $query->whereIn('id', $ids->all())->orWhereIn('encounter_number', $numbers->all()))->get()
            ->each(fn (ClinicalEncounter $encounter) => $this->crossBranch->record($user, $encounter, 'encounter_summary'));
    }

    /**
     * @param  Builder<PatientTimelineEvent>  $events
     * @param  list<string>  $types
     * @param  Collection<int, mixed>  $records
     */
    private function hide(Builder $events, array $types, string $key, Collection $records): void
    {
        if ($records->isNotEmpty()) {
            $events->where(fn (Builder $query) => $query->whereNotIn('event_type', $types)->orWhereNull("context->{$key}")->orWhereNotIn("context->{$key}", $records->values()->all()));
        }
    }
}
