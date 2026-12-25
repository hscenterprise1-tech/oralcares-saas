<?php

namespace App\Services\Appointments;

use App\ActivityType;
use App\Models\Activity;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicEmployee;
use App\Models\ClinicRoom;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use Illuminate\Support\Facades\DB;

/**
 * What changed on a booking: the details before and after, why, who and when.
 *
 * Kept as `activities` rows on the appointment. The security audit gets the
 * same event with ids and field names only: that log is shipped off the server,
 * so no name, note or reason goes into it.
 */
class AppointmentHistory
{
    public const DESCRIPTION = 'appointment.history';

    public const RESCHEDULED = 'rescheduled';

    public const EDITED = 'edited';

    public const CANCELLED = 'cancelled';

    public function __construct(protected SecurityAudit $audit) {}

    /**
     * The details of a booking as they read now.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Appointment $appointment): array
    {
        return [
            'when' => $appointment->scheduled_at->format('Y-m-d H:i'),
            'duration' => (int) ($appointment->duration_minutes ?? 15),
            'doctor' => ClinicEmployee::withoutGlobalScopes()->whereKey($appointment->practitioner_id)->value('name'),
            'doctor_id' => (int) $appointment->practitioner_id,
            'branch' => Branch::withoutGlobalScopes()->whereKey($appointment->branch_id)->value('name'),
            'room' => $appointment->room_id ? ClinicRoom::query()->withoutGlobalScopes()->whereKey($appointment->room_id)->value('name') : null,
            'service' => $appointment->service_id ? DB::table('clinical_procedures')->where('id', $appointment->service_id)->value('name') : null,
            'notes' => $appointment->notes,
            'new_case' => $appointment->patient_id ? null : $appointment->prospect_name,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(Appointment $appointment, string $action, array $before, array $after, ?string $reason, ?User $actor): void
    {
        $changed = array_keys(array_filter($after, fn ($value, $key) => ($before[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));

        Activity::query()->create([
            'subject_type' => Appointment::class,
            'subject_id' => $appointment->id,
            'user_id' => $actor?->id,
            'type' => ActivityType::RecordUpdated,
            'description' => self::DESCRIPTION,
            'properties' => [
                'action' => $action,
                'before' => $before,
                'after' => $after,
                'reason' => $reason,
                // Both doctors, so a doctor-wise history finds a booking that moved away from them.
                'doctor_ids' => array_values(array_unique(array_filter([$before['doctor_id'] ?? null, $after['doctor_id'] ?? null]))),
            ],
        ]);

        $this->audit->record('appointment.'.$action, $appointment, [
            'changed' => $changed,
            'patient_id' => $appointment->patient_id,
        ], ['clinic_id' => $appointment->clinic_id, 'branch_id' => $appointment->branch_id, 'actor_user_id' => $actor?->id]);
    }
}
