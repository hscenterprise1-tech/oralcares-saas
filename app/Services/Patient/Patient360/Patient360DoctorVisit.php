<?php

namespace App\Services\Patient\Patient360;

use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalOrderItem;
use App\Models\ClinicEmployee;
use App\Models\ClinicQueueItem;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\QueueItemStatus;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the dentist's Patient 360 header and "Today" card read: where the
 * patient is in today's queue at the working branch, and how often they have
 * come. All of it is the reception queue's own record; nothing is created or
 * changed here.
 */
class Patient360DoctorVisit
{
    public function __construct(
        protected Patient360Access $access,
        protected Patient360Summary $summary,
    ) {}

    /**
     * @return array{today: array<string, mixed>|null, visits: int, registration_type: ?string, pending_investigations: int}
     */
    public function build(Patient $patient, ?Branch $branch, ?ClinicEmployee $viewer): array
    {
        $visits = fn () => PatientVisit::query()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->tap(fn (Builder $query) => $this->summary->inBranches($query));

        return [
            'today' => $this->today($patient, $branch, $viewer),
            'visits' => $visits()->whereIn('visit_status', Patient360Sections::ATTENDED_VISIT)->count(),
            'registration_type' => $visits()->latest('visit_date')->latest('id')->first()?->registration_type?->value,
            'pending_investigations' => $this->summary->orderItems($patient)->whereIn('status', ClinicalOrderItem::OPEN)->count(),
        ];
    }

    /**
     * Today's queue entry of this patient at the working branch (any branch the
     * member may see when they look at all of them), if they were
     * checked in (cancelled and skipped entries are not a visit under way).
     *
     * @return array<string, mixed>|null
     */
    private function today(Patient $patient, ?Branch $branch, ?ClinicEmployee $viewer): ?array
    {
        $item = ClinicQueueItem::query()->withoutGlobalScopes()
            ->whereIn('status', [QueueItemStatus::Waiting, QueueItemStatus::Called, QueueItemStatus::InConsultation, QueueItemStatus::Completed])
            ->whereHas('queue', fn (Builder $queue) => $queue->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)
                ->when($branch, fn (Builder $query) => $query->where('branch_id', $branch->id))
                ->tap(fn (Builder $query) => $this->summary->inBranches($query))
                ->whereOnDate('queue_date', ClinicClock::now()->toDateString()))
            ->whereHas('patientVisit', fn (Builder $visit) => $visit->withoutGlobalScopes()->where('patient_id', $patient->id))
            ->with(['patientVisit' => fn ($query) => $query->withoutGlobalScopes(), 'doctor:id,name'])
            ->latest('id')->first();

        if ($item === null) {
            return null;
        }

        $waiting = in_array($item->status, [QueueItemStatus::Waiting, QueueItemStatus::Called], true);
        $encounter = $item->encounter_id ? ClinicalEncounter::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->find($item->encounter_id, ['id', 'finalized_at']) : null;

        return [
            'token' => (int) $item->position,
            'status' => $item->status->value,
            // Queue times are the clinic's wall clock (see ClinicClock).
            'checked_in_at' => $item->checked_in_at?->format('h:i A'),
            'wait_minutes' => $waiting && $item->checked_in_at ? max(0, (int) $item->checked_in_at->diffInMinutes(ClinicClock::now())) : null,
            'reason' => $item->patientVisit?->visit_reason,
            'doctor' => $item->doctor?->name,
            'for_another_doctor' => $item->doctor_id !== null && $viewer !== null && $item->doctor_id !== $viewer->id,
            'signed' => $encounter?->finalized_at !== null,
        ];
    }
}
