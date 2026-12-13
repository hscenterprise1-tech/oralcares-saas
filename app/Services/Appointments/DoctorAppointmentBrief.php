<?php

namespace App\Services\Appointments;

use App\Models\Appointment;
use App\Models\ClinicalEncounter;
use App\Models\ClinicEmployee;
use App\Models\PatientTreatment;
use App\Models\PatientTreatmentStage;
use App\Models\PatientVisit;
use App\QueueItemStatus;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientDirectory;
use Illuminate\Support\Str;

/**
 * What a doctor wants to know about one booking before the patient sits down:
 * what kind of appointment it is and what it is for, how the patient's last
 * visit went, and whether the consultation can be started from here.
 *
 * Read only and clinical, so it is sent only to members who may read clinical
 * records, and the previous visit only for a patient they may open.
 */
class DoctorAppointmentBrief
{
    public function __construct(protected PatientBranchAccess $branchAccess) {}

    /**
     * @return array{type: ?string, reason: ?string, previous_visit: ?array{date: string, doctor: ?string, complaint: ?string, diagnoses: list<string>, url: ?string}, consultation: array{state: string, label: string, hint: ?string, url: ?string}}
     */
    public function for(Appointment $appointment, ClinicEmployee $doctor, bool $mayOpenPatient): array
    {
        $appointment->loadMissing(['service:id,name', 'queueItem']);

        return [
            'type' => self::typeLabel($appointment->appointment_type),
            'reason' => $this->reason($appointment),
            'previous_visit' => $mayOpenPatient && $appointment->patient_id ? $this->previousVisit($appointment) : null,
            'consultation' => $this->consultation($appointment, $doctor),
        ];
    }

    /** The booking type as a person reads it ("follow_up" is "Follow-up"). */
    public static function typeLabel(?string $type): ?string
    {
        return match (true) {
            blank($type) => null,
            $type === 'follow_up' => 'Follow-up',
            default => Str::of($type)->replace('_', ' ')->ucfirst()->toString(),
        };
    }

    /**
     * What the visit is for: the treatment sitting it belongs to, else the
     * reason given at check-in, else the service booked.
     */
    private function reason(Appointment $appointment): ?string
    {
        if ($appointment->patient_treatment_id) {
            $treatment = PatientTreatment::query()->withoutGlobalScopes()->where('clinic_id', $appointment->clinic_id)->find($appointment->patient_treatment_id, ['id', 'title']);
            $stage = $appointment->patient_treatment_stage_id
                ? PatientTreatmentStage::query()->withoutGlobalScopes()->where('clinic_id', $appointment->clinic_id)->whereKey($appointment->patient_treatment_stage_id)->value('name')
                : null;
            if ($treatment?->title) {
                return $stage ? "{$treatment->title} · {$stage}" : $treatment->title;
            }
        }

        $visitId = $appointment->queueItem?->patient_visit_id;
        $checkedInReason = PatientVisit::query()->withoutGlobalScopes()->where('clinic_id', $appointment->clinic_id)
            ->where(fn ($q) => $visitId ? $q->whereKey($visitId) : $q->where('appointment_id', $appointment->id))
            ->value('visit_reason');

        return filled($checkedInReason) ? (string) $checkedInReason : $appointment->service?->name;
    }

    /**
     * The patient's latest attended visit before this booking's day, with what
     * the doctor wrote then (the complaint and diagnoses of a signed note).
     *
     * @return array{date: string, doctor: ?string, complaint: ?string, diagnoses: list<string>, url: ?string}|null
     */
    private function previousVisit(Appointment $appointment): ?array
    {
        $branchIds = $this->branchAccess->branchIds();
        $visit = PatientVisit::query()->withoutGlobalScopes()
            ->where('clinic_id', $appointment->clinic_id)->where('patient_id', $appointment->patient_id)
            ->whereIn('visit_status', PatientDirectory::ATTENDED)
            ->whereDate('visit_date', '<', $appointment->scheduled_at->toDateString())
            ->where(fn ($q) => $q->whereNull('appointment_id')->orWhere('appointment_id', '!=', $appointment->id))
            ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds ?: [0]))
            ->orderByDesc('visit_date')->orderByDesc('id')->first(['id', 'visit_date', 'doctor_id']);
        if (! $visit) {
            return null;
        }

        $encounter = ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $appointment->clinic_id)
            ->where('patient_visit_id', $visit->id)->whereNull('voided_at')->whereNotNull('finalized_at')->latest('finalized_at')->first(['id', 'chief_complaint']);
        $doctor = $visit->doctor_id ? ClinicEmployee::query()->withoutGlobalScopes()->where('clinic_id', $appointment->clinic_id)->whereKey($visit->doctor_id)->value('name') : null;

        return [
            'date' => $visit->visit_date->toDateString(),
            'doctor' => $doctor,
            'complaint' => filled($encounter?->chief_complaint) ? Str::limit(trim((string) $encounter->chief_complaint), 140) : null,
            'diagnoses' => $encounter ? $encounter->diagnoses()->withoutGlobalScopes()->orderByDesc('is_primary')->limit(3)->pluck('description')->filter()->values()->all() : [],
            'url' => $encounter ? route('clinic.consultations.show', $encounter->id) : null,
        ];
    }

    /**
     * Whether the doctor can start now: only once the front desk has checked
     * the patient in, and only on their own booking. A consultation under way
     * is continued, a finished one is read.
     *
     * @return array{state: string, label: string, hint: ?string, url: ?string}
     */
    private function consultation(Appointment $appointment, ClinicEmployee $doctor): array
    {
        $item = $appointment->queueItem;
        $mine = (int) $appointment->practitioner_id === (int) $doctor->id;
        $encounter = $item?->patient_visit_id
            ? ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $appointment->clinic_id)->where('patient_visit_id', $item->patient_visit_id)
                ->whereNull('voided_at')->latest('id')->first(['id', 'finalized_at'])
            : null;

        return match (true) {
            $item?->status === QueueItemStatus::Completed || $encounter?->finalized_at !== null => [
                'state' => 'done', 'label' => 'View consultation', 'hint' => null,
                'url' => $encounter ? route('clinic.consultations.show', $encounter->id) : null,
            ],
            $mine && $item?->status === QueueItemStatus::InConsultation && $encounter => [
                'state' => 'continue', 'label' => 'Continue consultation', 'hint' => null, 'url' => route('clinic.consultations.show', $encounter->id),
            ],
            $mine && $item && in_array($item->status, [QueueItemStatus::Waiting, QueueItemStatus::Called, QueueItemStatus::InConsultation], true) => [
                'state' => 'start', 'label' => 'Start consultation', 'hint' => null, 'url' => route('clinic.consultations.start-from-queue', $item->id),
            ],
            default => [
                'state' => 'wait', 'label' => 'Start consultation',
                'hint' => $mine ? 'Starts once the front desk checks the patient in.' : 'This booking is with another doctor.',
                'url' => null,
            ],
        };
    }
}
