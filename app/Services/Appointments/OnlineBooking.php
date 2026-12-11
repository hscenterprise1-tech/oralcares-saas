<?php

namespace App\Services\Appointments;

use App\AppointmentSource;
use App\AppointmentStatus;
use App\BranchStatus;
use App\ClinicStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\User;
use App\Services\Patient\ClinicWorkAlerts;
use App\Services\Provisioning\EntitlementResolver;
use App\Shared\Notification\DTO\NotificationActionDTO;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Booking by a patient from the clinic's own public page (`/book/{clinic}`),
 * when the clinic has switched online booking on.
 *
 * A stranger sees the branches, the doctors' names and the free times, never
 * who else is booked. What they send is booked by the same writer as the
 * desk's (`AppointmentBookingService`) as a new case by name and mobile: it is
 * never matched to a patient record from what someone typed, and no message
 * goes to that number. The desk is told, and links the record on arrival.
 */
class OnlineBooking
{
    /** How many days, counting today, a stranger may book into. */
    public const DAYS_AHEAD = 14;

    /** Nobody can book a time that starts sooner than this. */
    public const LEAD_MINUTES = 60;

    /** Upcoming online bookings one mobile number may hold at a clinic. */
    public const PER_PHONE = 2;

    public function __construct(
        protected EntitlementResolver $entitlements,
        protected AppointmentSettingsService $settings,
        protected AppointmentAvailabilityService $availability,
        protected AppointmentBookingService $bookings,
        protected ClinicWorkAlerts $alerts,
    ) {}

    /** The clinic whose booking page this is, or null when it takes no online bookings. */
    public function clinic(string $slug): ?Clinic
    {
        $clinic = Clinic::query()->where('slug', $slug)->where('status', ClinicStatus::Active)->first();
        if (! $clinic || ! $this->settings->resolve($clinic)['online_booking_enabled']) {
            return null;
        }

        // The same rule the portal applies: a lapsed plan, or one without appointments, takes no bookings.
        $entitlement = $this->entitlements->forClinic($clinic);
        if ($entitlement['has_subscription'] && (! $entitlement['grants_access'] || ! in_array('appointments', $entitlement['modules'], true))) {
            return null;
        }

        return $clinic;
    }

    /**
     * @return Collection<int, Branch>
     */
    public function branches(Clinic $clinic): Collection
    {
        return Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', BranchStatus::Active)
            ->orderByDesc('is_main')->orderBy('name')->limit(30)->get();
    }

    /** The last date that may be booked. */
    public function lastDate(): CarbonImmutable
    {
        return ClinicClock::today()->addDays(self::DAYS_AHEAD - 1);
    }

    /**
     * The first date with a time still open, so the page opens on one.
     *
     * @param  list<int>  $providerIds
     */
    public function firstFreeDate(Clinic $clinic, Branch $branch, array $providerIds): ?string
    {
        $slot = collect($this->availability->freeSlots($clinic, $branch, $providerIds, ClinicClock::today(), self::DAYS_AHEAD, $this->minutes($clinic), 200))
            ->first(fn (array $slot) => $slot['start'] >= $this->earliest());

        return $slot ? substr($slot['start'], 0, 10) : null;
    }

    /**
     * The open times on one date, one entry per time, with a doctor who is free then.
     *
     * @param  list<int>  $providerIds
     * @return list<array{start: string, provider_id: int}>
     */
    public function slots(Clinic $clinic, Branch $branch, array $providerIds, CarbonImmutable $date): array
    {
        if ($date->lt(ClinicClock::today()) || $date->gt($this->lastDate())) {
            return [];
        }

        return collect($this->availability->freeSlots($clinic, $branch, $providerIds, $date, 1, $this->minutes($clinic), 500))
            ->filter(fn (array $slot) => $slot['start'] >= $this->earliest())
            ->unique('start')
            ->map(fn (array $slot) => ['start' => $slot['start'], 'provider_id' => $slot['provider_id']])
            ->values()->all();
    }

    /**
     * @param  array{doctor_id: int|null, start: CarbonImmutable, name: string, phone: string, reason: string|null}  $data
     */
    public function book(Clinic $clinic, Branch $branch, array $data): Appointment
    {
        $providers = $this->availability->providers($clinic, $branch)
            ->when($data['doctor_id'], fn (Collection $all, int $id) => $all->where('id', $id));
        $wanted = $data['start']->format('Y-m-d\TH:i:s');
        $slot = collect($this->slots($clinic, $branch, $providers->pluck('id')->all(), $data['start']->startOfDay()))->firstWhere('start', $wanted);
        if (! $slot) {
            throw ValidationException::withMessages(['start' => 'That time is no longer free. Please choose another.']);
        }

        $held = Appointment::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)
            ->where('source', AppointmentSource::Online)
            ->where('prospect_phone', $data['phone'])
            ->where('scheduled_at', '>', ClinicClock::now())
            ->whereNotIn('status', [AppointmentStatus::Cancelled, AppointmentStatus::NoShow])
            ->count();
        if ($held >= self::PER_PHONE) {
            throw ValidationException::withMessages(['phone' => 'This number already has '.self::PER_PHONE.' bookings with us. Please call the clinic to change them.']);
        }

        /** @var ClinicEmployee $provider */
        $provider = $providers->firstWhere('id', $slot['provider_id']);
        $appointment = $this->bookings->book($clinic, $branch, null, $provider, [
            'scheduled_at' => $data['start'],
            'duration_minutes' => $this->minutes($clinic),
            'source' => AppointmentSource::Online,
            'notes' => $data['reason'] ? "From the booking page: {$data['reason']}" : null,
            'prospect' => ['name' => $data['name'], 'phone' => $data['phone']],
        ], null);

        // A notice that fails never undoes the booking.
        rescue(fn () => $this->tellTheDesk($clinic, $branch, $appointment, $provider));

        return $appointment;
    }

    private function tellTheDesk(Clinic $clinic, Branch $branch, Appointment $appointment, ClinicEmployee $provider): void
    {
        $userIds = array_keys($this->alerts->bookingManagers($clinic, [$branch->id]));
        // A clinic with no desk login: the owner hears of it.
        if ($userIds === []) {
            $userIds = array_filter([$clinic->primaryOwnerMembership?->user_id]);
        }

        foreach (User::query()->whereKey($userIds)->get() as $user) {
            $this->alerts->notify($user, $clinic, "online_booking:{$appointment->id}", new SendNotificationDTO(
                title: "New online booking: {$appointment->prospect_name}",
                message: $appointment->scheduled_at->format('D j M, g:i A')." with {$provider->name}.",
                category: NotificationCategory::INFORMATION,
                priority: NotificationPriority::HIGH,
                clinicId: $clinic->id,
                actions: [new NotificationActionDTO('Open calendar', route('clinic.appointments.index', ['date' => $appointment->scheduled_at->toDateString()]))],
            ));
        }
    }

    private function minutes(Clinic $clinic): int
    {
        return $this->settings->resolve($clinic)['default_duration_minutes'];
    }

    /** The soonest start that may be offered, written as `freeSlots` writes times. */
    private function earliest(): string
    {
        return ClinicClock::now()->addMinutes(self::LEAD_MINUTES)->format('Y-m-d\TH:i:s');
    }
}
