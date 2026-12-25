<?php

namespace App\Services\Appointments;

use App\AppointmentStatus;
use App\Models\Activity;
use App\Models\Appointment;
use App\Models\User;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The history screen's rows, newest first. Only appointments the query given allows: the caller has already held it
 * to the clinic, the branch and the reader's reach.
 *
 * Bookings cancelled or moved before changes were kept in detail are listed from what the booking itself records,
 * and say that the earlier details are not known.
 */
class AppointmentHistoryReport
{
    /** The most events one reading gathers. */
    public const LIMIT = 500;

    private const LABELS = ['when' => 'Date and time', 'duration' => 'Length', 'doctor' => 'Doctor', 'branch' => 'Branch', 'room' => 'Chair or room', 'service' => 'Service', 'notes' => 'Notes', 'new_case' => 'Name'];

    /**
     * @param  Builder<Appointment>  $visible
     * @param  array{appointment: int|null, patient_id: int|null, practitioner_id: int|null, action: string|null, from: string, to: string}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(Builder $visible, array $filters): Collection
    {
        $scoped = (clone $visible)
            ->when($filters['appointment'], fn (Builder $q, int $id) => $q->whereKey($id))
            ->when($filters['patient_id'], fn (Builder $q, int $id) => $q->where('patient_id', $id));
        // The filter's days are the clinic's; rows are stored in the application's zone.
        $from = CarbonImmutable::parse($filters['from'], ClinicClock::today()->timezone)->startOfDay()->setTimezone(config('app.timezone'));
        $to = CarbonImmutable::parse($filters['to'], ClinicClock::today()->timezone)->endOfDay()->setTimezone(config('app.timezone'));
        $doctor = $filters['practitioner_id'];

        $events = Activity::query()
            ->where('subject_type', Appointment::class)->where('description', AppointmentHistory::DESCRIPTION)
            ->whereIn('subject_id', (clone $scoped)->select('appointments.id'))
            ->whereBetween('created_at', [$from, $to])
            ->when($filters['action'], fn ($q, string $action) => $q->where('properties->action', $action))
            ->when($doctor, fn ($q) => $q->whereJsonContains('properties->doctor_ids', $doctor))
            ->latest('created_at')->latest('id')->limit(self::LIMIT)->get();

        $detailed = Activity::query()->where('subject_type', Appointment::class)->where('description', AppointmentHistory::DESCRIPTION)
            ->whereIn('subject_id', (clone $scoped)->select('appointments.id'));

        $earlier = collect();
        if ($filters['action'] !== AppointmentHistory::EDITED) {
            $earlier = (clone $scoped)
                ->when($doctor, fn (Builder $q) => $q->where('practitioner_id', $doctor))
                ->whereNotIn('appointments.id', (clone $detailed)->select('subject_id'))
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $c) => $filters['action'] === AppointmentHistory::RESCHEDULED ? $c->whereRaw('1 = 0') : $c->where('status', AppointmentStatus::Cancelled)->whereBetween('cancelled_at', [$from, $to]))
                    ->orWhere(fn (Builder $r) => $filters['action'] === AppointmentHistory::CANCELLED ? $r->whereRaw('1 = 0') : $r->where('reschedule_count', '>', 0)->whereBetween('rescheduled_at', [$from, $to])))
                ->limit(self::LIMIT)->get();
        }

        $appointments = Appointment::withoutGlobalScopes()->with('patient:id,first_name,last_name,name')
            ->whereIn('id', $events->pluck('subject_id')->merge($earlier->pluck('id'))->unique())->get()->keyBy('id');
        $users = User::query()->whereKey($events->pluck('user_id')->merge($earlier->pluck('cancelled_by'))->merge($earlier->pluck('updated_by'))->filter()->unique())->pluck('name', 'id');

        $detailedRows = $events->map(function (Activity $event) use ($appointments, $users) {
            $properties = $event->properties;

            return $this->row($appointments->get($event->subject_id), "a{$event->id}", $properties['action'], CarbonImmutable::instance($event->created_at),
                $users->get($event->user_id) ?? 'The patient or the system', $properties['reason'] ?? null, $this->changes($properties['action'], $properties['before'], $properties['after']));
        });

        $earlierRows = $earlier->map(function (Appointment $appointment) use ($appointments, $users) {
            $cancelled = $appointment->status === AppointmentStatus::Cancelled;
            $when = $appointment->scheduled_at->format('D j M Y, g:i A');

            return $this->row($appointments->get($appointment->id), "e{$appointment->id}", $cancelled ? AppointmentHistory::CANCELLED : AppointmentHistory::RESCHEDULED,
                CarbonImmutable::instance($cancelled ? $appointment->cancelled_at : $appointment->rescheduled_at),
                $users->get($cancelled ? $appointment->cancelled_by : $appointment->updated_by) ?? 'Not recorded',
                $cancelled ? $appointment->cancellation_reason : null,
                [$this->line('Date and time', $cancelled ? $when : 'Not recorded', $cancelled ? 'Cancelled' : $when)]);
        });

        // Plain rows from here: an Eloquent collection's merge() would look for model keys.
        return $detailedRows->toBase()->merge($earlierRows->toBase())->sortByDesc('at')->take(self::LIMIT)->values();
    }

    /**
     * @param  list<array<string, string>>  $changes
     * @return array<string, mixed>
     */
    private function row(Appointment $appointment, string $key, string $action, CarbonImmutable $at, string $by, ?string $reason, array $changes): array
    {
        return [
            'key' => $key,
            'action' => $action,
            'at' => ClinicClock::fromUtc($at)->format('Y-m-d\TH:i:s'),
            'by' => $by,
            'reason' => $reason,
            'appointment_id' => $appointment->id,
            'reference' => AppointmentPresenter::reference($appointment->id),
            'patient' => $appointment->patient?->full_name ?? $appointment->prospect_name ?? 'New patient',
            'patient_id' => $appointment->patient_id,
            'scheduled_at' => $appointment->scheduled_at->format('Y-m-d\TH:i:s'),
            'changes' => $changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<array<string, string>>
     */
    private function changes(string $action, array $before, array $after): array
    {
        if ($action === AppointmentHistory::CANCELLED) {
            return [$this->line('Date and time', $this->shown('when', $before['when'] ?? null)." with {$this->shown('doctor', $before['doctor'] ?? null)}", 'Cancelled')];
        }

        $changes = [];
        foreach (self::LABELS as $key => $label) {
            if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
                $changes[] = $this->line($label, $this->shown($key, $before[$key] ?? null), $this->shown($key, $after[$key] ?? null));
            }
        }

        return $changes;
    }

    private function shown(string $key, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => 'None',
            $key === 'when' => CarbonImmutable::parse($value)->format('D j M Y, g:i A'),
            $key === 'duration' => "{$value} min",
            default => (string) $value,
        };
    }

    /** @return array<string, string> */
    private function line(string $label, string $before, string $after): array
    {
        return ['label' => $label, 'before' => $before, 'after' => $after, 'before_line' => "{$label}: {$before}", 'after_line' => "{$label}: {$after}"];
    }
}
