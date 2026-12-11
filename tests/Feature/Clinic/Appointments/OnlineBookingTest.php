<?php

use App\AppointmentSource;
use App\AppointmentStatus;
use App\ClinicRole;
use App\Models\Appointment;
use App\Models\CompanySubscription;
use App\Shared\Notification\Models\EnterpriseNotification;
use App\SubscriptionStatus;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * Booking from the clinic's public link: only when switched on, only times that
 * are really free, booked as a new case, and the desk is told.
 */
beforeEach(function () {
    // A Thursday, before the clinic opens.
    $this->travelTo(CarbonImmutable::parse('2026-10-22 08:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('online-booking');
    $this->f->clinic->update(['appointment_config' => ['online_booking_enabled' => true]]);
    [$this->desk] = $this->f->memberWithRole(ClinicRole::Receptionist);
    // As in a real request: with no clinic chosen, clinic data is invisible.
    app()->instance('enforce_tenant_scope_in_tests', true);

    $this->url = '/book/online-booking';
    $this->book = fn (array $changes = []) => $this->post($this->url, [
        'branch_id' => $this->f->branch->id, 'doctor_id' => $this->f->doctorA->id, 'start' => '2026-10-22T11:00:00',
        'name' => 'Sunita Verma', 'phone' => '+91 98765-43210', ...$changes,
    ]);
    $this->booked = fn () => Appointment::query()->withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->get();
    $this->times = fn (): array => collect($this->get($this->url.'?doctor='.$this->f->doctorA->id.'&date=2026-10-22')->viewData('page')['props']['slots'])
        ->map(fn (array $slot) => substr($slot['start'], 11, 5))->all();
});

test('the page shows the doctors and their free times, to someone with no login', function () {
    $this->get($this->url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/Book')
        ->where('doctors.0.name', 'Dr. Asha Mehta')
        ->where('date', '2026-10-22')
        ->where('slots.0.start', '2026-10-22T09:00:00')
        ->missing('clinic.id'));
});

test('there is no page unless the clinic switched online booking on and its plan is live', function (string $why) {
    if ($why === 'switched off') {
        $this->f->clinic->update(['appointment_config' => ['online_booking_enabled' => false]]);
    } else {
        CompanySubscription::create(['clinic_id' => $this->f->clinic->id, 'status' => SubscriptionStatus::Active, 'starts_at' => now()->subYear(), 'ends_at' => now()->subDay()]);
    }

    $this->get($this->url)->assertNotFound();
    ($this->book)()->assertNotFound();

    expect(($this->booked)())->toBeEmpty();
})->with(['switched off', 'plan ended']);

test('a visitor books a free time as a new case, and the desk is told', function () {
    ($this->book)(['reason' => 'Tooth pain'])->assertSessionHasNoErrors()->assertRedirect($this->url);

    $appointment = ($this->booked)()->sole();
    expect($appointment->patient_id)->toBeNull()
        ->and($appointment->prospect_name)->toBe('Sunita Verma')
        ->and($appointment->prospect_phone)->toBe('9876543210')
        ->and($appointment->practitioner_id)->toBe($this->f->doctorA->id)
        ->and($appointment->scheduled_at->format('Y-m-d H:i'))->toBe('2026-10-22 11:00')
        ->and($appointment->status)->toBe(AppointmentStatus::Scheduled)
        ->and($appointment->source)->toBe(AppointmentSource::Online)
        ->and($appointment->notes)->toBe('From the booking page: Tooth pain')
        ->and(EnterpriseNotification::query()->where('notifiable_id', $this->desk->id)->where('data->metadata->event_key', "online_booking:{$appointment->id}")->count())->toBe(1);

    // The visitor is shown what they booked.
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('booked.start', '2026-10-22T11:00:00')->where('booked.doctor', 'Dr. Asha Mehta'));
});

test('a time already taken is no longer offered and cannot be booked again', function () {
    expect(($this->times)())->toContain('11:00');
    ($this->book)()->assertSessionHasNoErrors();

    expect(($this->times)())->not->toContain('11:00');
    ($this->book)(['phone' => '9123456789'])->assertSessionHasErrors('start');
    expect(($this->booked)())->toHaveCount(1);
});

test('only a time the page offers can be booked', function (string $start) {
    ($this->book)(['start' => $start])->assertSessionHasErrors('start');

    expect(($this->booked)())->toBeEmpty();
})->with([
    'a Sunday' => '2026-10-25T11:00:00',
    'a month away' => '2026-11-23T11:00:00',
    'before the clinic opens' => '2026-10-22T07:00:00',
    'between two times' => '2026-10-22T11:07:00',
]);

test('one mobile number holds at most two upcoming bookings', function () {
    ($this->book)()->assertSessionHasNoErrors();
    ($this->book)(['start' => '2026-10-22T12:00:00'])->assertSessionHasNoErrors();

    // Written another way, it is still the same number.
    ($this->book)(['start' => '2026-10-23T11:00:00', 'phone' => '9876543210'])->assertSessionHasErrors('phone');

    expect(($this->booked)())->toHaveCount(2);
});

test('another clinic\'s branch cannot be booked through this link', function () {
    $other = ReceptionFixture::make('other-online-booking');

    ($this->book)(['branch_id' => $other->branch->id])->assertNotFound();

    expect(Appointment::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('a script that fills the hidden field books nothing', function () {
    ($this->book)(['website_url' => 'https://spam.example'])->assertRedirect($this->url);

    expect(($this->booked)())->toBeEmpty();
});
