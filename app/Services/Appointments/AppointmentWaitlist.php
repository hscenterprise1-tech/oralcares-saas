<?php

namespace App\Services\Appointments;

use App\Models\Appointment;
use App\Models\AppointmentWaitlistEntry;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\User;
use App\Services\Patient\ClinicWorkAlerts;
use App\Services\Patient\PatientReach;
use App\Shared\Notification\DTO\NotificationActionDTO;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The branch's waiting list: people who want a time that is not free, or an
 * earlier one. When a booking is cancelled, the desk is told who the freed time
 * suits. Nothing is booked, and no message goes to anyone waiting, on its own.
 */
class AppointmentWaitlist
{
    public function __construct(protected ClinicWorkAlerts $alerts) {}

    /**
     * Everyone still waiting at the branch whom this member may see, longest wait first.
     *
     * @return Collection<int, AppointmentWaitlistEntry>
     */
    public function waiting(Clinic $clinic, Branch $branch): Collection
    {
        return $this->withinReach($this->query($clinic->id, $branch->id))->with('practitioner:id,name')->limit(100)->get();
    }

    /** Whether this member may see (and so take off) an entry. */
    public function visible(AppointmentWaitlistEntry $entry): bool
    {
        return $this->withinReach($this->query($entry->clinic_id, $entry->branch_id))->whereKey($entry->id)->exists();
    }

    /**
     * A doctor sees who waits for them, their own patients, and whom they added; the desk sees everyone.
     *
     * @param  Builder<AppointmentWaitlistEntry>  $query
     * @return Builder<AppointmentWaitlistEntry>
     */
    private function withinReach(Builder $query): Builder
    {
        $reach = app(PatientReach::class);

        return $query->when($reach->isNarrowed(), fn (Builder $q) => $q->where(fn (Builder $own) => $own
            ->where('practitioner_id', $reach->doctorId())
            ->orWhereIn('patient_id', $reach->patientIds())
            ->orWhere('created_by', auth()->id())));
    }

    /**
     * @param  array{patient_id: int|null, name: string, phone: string, practitioner_id: int|null, wanted_date: string|null, wanted_period: string|null, note: string|null}  $data
     */
    public function add(Clinic $clinic, Branch $branch, array $data, ?User $actor): AppointmentWaitlistEntry
    {
        // A family may share a number, so the name counts too.
        $already = $this->query($clinic->id, $branch->id)
            ->where('phone', $data['phone'])
            ->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])
            ->exists();
        if ($already) {
            throw ValidationException::withMessages(['name' => "{$data['name']} is already on the waiting list."]);
        }

        return AppointmentWaitlistEntry::create($data + [
            'clinic_id' => $clinic->id,
            'branch_id' => $branch->id,
            'created_by' => $actor?->id,
        ]);
    }

    public function close(AppointmentWaitlistEntry $entry, string $status, ?User $actor, ?Appointment $appointment = null): void
    {
        $entry->update([
            'status' => $status,
            'appointment_id' => $appointment?->id,
            'closed_by' => $actor?->id,
            'closed_at' => now(),
        ]);
    }

    /** Someone on the list was given a time: take them off it. An id from elsewhere changes nothing. */
    public function booked(Clinic $clinic, Branch $branch, int $entryId, Appointment $appointment, ?User $actor): void
    {
        $entry = $this->query($clinic->id, $branch->id)->find($entryId);
        if ($entry) {
            $this->close($entry, AppointmentWaitlistEntry::BOOKED, $actor, $appointment);
        }
    }

    /**
     * Who a freed time would suit: that doctor or any, that day or any, that
     * part of the day or any. Whoever gave the time up is left out.
     *
     * @param  bool  $forMember  Name only those the signed-in member may see; a notice to the desk names anyone.
     * @return Collection<int, AppointmentWaitlistEntry>
     */
    public function fitting(Appointment $freed, bool $forMember = false): Collection
    {
        if ($freed->scheduled_at->lte(ClinicClock::now())) {
            return collect();
        }
        $hour = (int) $freed->scheduled_at->format('G');
        $period = $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening');

        return $this->query($freed->clinic_id, $freed->branch_id)
            ->when($forMember, fn (Builder $q) => $this->withinReach($q))
            ->where(fn (Builder $q) => $q->whereNull('practitioner_id')->orWhere('practitioner_id', $freed->practitioner_id))
            ->where(fn (Builder $q) => $q->whereNull('wanted_date')->orWhere('wanted_date', $freed->scheduled_at->toDateString()))
            ->where(fn (Builder $q) => $q->whereNull('wanted_period')->orWhere('wanted_period', $period))
            ->when($freed->patient_id, fn (Builder $q, int $id) => $q->where(fn (Builder $other) => $other->whereNull('patient_id')->orWhere('patient_id', '!=', $id)))
            ->when($freed->prospect_phone, fn (Builder $q, string $phone) => $q->where('phone', '!=', $phone))
            ->limit(20)->get();
    }

    /** Tell those who book, other than whoever just cancelled, that someone is waiting for the freed time. */
    public function announce(Appointment $freed, ?User $actor): void
    {
        $fitting = $this->fitting($freed);
        if ($fitting->isEmpty()) {
            return;
        }

        $clinic = Clinic::query()->findOrFail($freed->clinic_id);
        $userIds = array_keys($this->alerts->bookingManagers($clinic, [$freed->branch_id]));
        // A clinic with no desk login: the owner hears of it.
        if ($userIds === []) {
            $userIds = array_filter([$clinic->primaryOwnerMembership?->user_id]);
        }

        $first = $fitting->first();
        $others = $fitting->count() - 1;

        foreach (User::query()->whereKey($userIds)->get() as $user) {
            if ($user->id === $actor?->id) {
                continue;
            }
            $this->alerts->notify($user, $clinic, "waitlist_free:{$freed->id}", new SendNotificationDTO(
                title: 'A time is free: '.$freed->scheduled_at->format('D j M, g:i A'),
                message: "{$first->name} ({$first->phone}) is waiting".($others > 0 ? ", and {$others} more." : '.'),
                category: NotificationCategory::INFORMATION,
                priority: NotificationPriority::HIGH,
                clinicId: $clinic->id,
                actions: [new NotificationActionDTO('Open waiting list', route('clinic.appointments.index', ['date' => $freed->scheduled_at->toDateString(), 'waitlist' => 1]))],
            ));
        }
    }

    /**
     * @return Builder<AppointmentWaitlistEntry>
     */
    private function query(int $clinicId, int $branchId): Builder
    {
        return AppointmentWaitlistEntry::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinicId)
            ->where('branch_id', $branchId)
            ->where('status', AppointmentWaitlistEntry::WAITING)
            ->oldest()->orderBy('id');
    }
}
