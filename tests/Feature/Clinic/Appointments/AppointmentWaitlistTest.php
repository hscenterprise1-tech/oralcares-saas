<?php

use App\ClinicRole;
use App\Models\Appointment;
use App\Models\AppointmentWaitlistEntry;
use App\Shared\Notification\Models\EnterpriseNotification;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/**
 * The waiting list: who is waiting for a time, who is named when one is freed,
 * and coming off the list once booked or removed.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 08:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('waitlist-clinic');
    [$this->desk, $this->deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);

    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->tomorrow = ClinicClock::today()->addDay()->setTime(10, 0);
    $this->waiting = fn (array $attributes = []) => AppointmentWaitlistEntry::factory()->create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'name' => 'Sunita Verma', 'phone' => '9876543210', ...$attributes,
    ]);
    $this->booking = fn () => $this->f->appointment($this->f->patient(), $this->f->doctorA, $this->tomorrow);
});

test('the desk adds someone to the waiting list and sees them on the calendar', function () {
    ($this->asOwner)()->post(route('clinic.appointments.waitlist.store'), [
        'name' => 'Sunita Verma', 'phone' => '98765 43210', 'practitioner_id' => $this->f->doctorA->id,
        'wanted_date' => '2026-10-23', 'wanted_period' => 'morning', 'note' => 'Tooth pain',
    ])->assertSessionHasNoErrors()->assertRedirect();

    ($this->asOwner)()->get(route('clinic.appointments.index'))->assertInertia(fn (Assert $page) => $page
        ->has('waitlist', 1)
        ->where('waitlist.0.name', 'Sunita Verma')
        ->where('waitlist.0.phone', '9876543210')
        ->where('waitlist.0.provider_name', 'Dr. Asha Mehta')
        ->where('waitlist.0.wanted_date', '2026-10-23')
        ->where('waitlist.0.wanted_period', 'morning'));
});

test('a registered patient is added under their own name and number', function () {
    $patient = $this->f->patient('Kavita', 'Joshi', ['phone' => '9812345678']);

    ($this->asOwner)()->post(route('clinic.appointments.waitlist.store'), ['patient_id' => $patient->id])->assertSessionHasNoErrors();

    expect(AppointmentWaitlistEntry::query()->sole())
        ->patient_id->toBe($patient->id)->name->toBe('Kavita Joshi')->phone->toBe('9812345678');
});

test('the same person is not listed twice, but a relative on the same number can be', function () {
    ($this->waiting)();

    ($this->asOwner)()->post(route('clinic.appointments.waitlist.store'), ['name' => 'sunita verma', 'phone' => '9876543210'])->assertSessionHasErrors('name');
    ($this->asOwner)()->post(route('clinic.appointments.waitlist.store'), ['name' => 'Amit Verma', 'phone' => '9876543210'])->assertSessionHasNoErrors();

    expect(AppointmentWaitlistEntry::query()->count())->toBe(2);
});

test('cancelling a booking names who is waiting for that time and tells the others who book', function () {
    ($this->waiting)();
    $appointment = ($this->booking)();

    ($this->asOwner)()->post(route('clinic.appointments.cancel', $appointment))
        ->assertSessionHas('success', 'Appointment cancelled. Sunita Verma (9876543210) is waiting for a time like this.');

    $notice = EnterpriseNotification::query()->where('notifiable_id', $this->desk->id)->where('data->metadata->event_key', "waitlist_free:{$appointment->id}")->sole();
    expect($notice->data['title'])->toBe('A time is free: Fri 23 Oct, 10:00 AM')
        ->and($notice->data['message'])->toBe('Sunita Verma (9876543210) is waiting.');
});

test('someone the freed time does not suit is not named', function (array $wants) {
    $wants = array_map(fn ($value) => $value === 'other doctor' ? $this->f->doctorB->id : $value, $wants);
    ($this->waiting)($wants);
    $appointment = ($this->booking)();

    ($this->asOwner)()->post(route('clinic.appointments.cancel', $appointment))->assertSessionHas('success', 'Appointment cancelled.');

    expect(EnterpriseNotification::query()->where('data->metadata->event_key', "waitlist_free:{$appointment->id}")->exists())->toBeFalse();
})->with([
    'wants another doctor' => [['practitioner_id' => 'other doctor']],
    'wants another day' => [['wanted_date' => '2026-10-24']],
    'wants an evening' => [['wanted_period' => 'evening']],
    'already booked' => [['status' => AppointmentWaitlistEntry::BOOKED]],
]);

test('booking someone from the list takes them off it', function () {
    $entry = ($this->waiting)();

    ($this->asOwner)()->post(route('clinic.appointments.store'), [
        'new_case' => ['name' => 'Sunita Verma', 'phone' => '9876543210'], 'practitioner_id' => $this->f->doctorA->id,
        'scheduled_at' => $this->tomorrow->format('Y-m-d\TH:i:s'), 'waitlist_id' => $entry->id,
    ])->assertSessionHasNoErrors();

    expect($entry->refresh())->status->toBe(AppointmentWaitlistEntry::BOOKED)
        ->appointment_id->toBe(Appointment::query()->sole()->id);
});

test('removing someone keeps the entry as history', function () {
    $entry = ($this->waiting)();

    ($this->asOwner)()->delete(route('clinic.appointments.waitlist.destroy', $entry))->assertRedirect();

    expect($entry->refresh())->status->toBe(AppointmentWaitlistEntry::REMOVED)->closed_by->toBe($this->f->owner->id);
});

test('another clinic\'s entry cannot be removed', function () {
    $other = ReceptionFixture::make('other-waitlist-clinic');
    $entry = ($this->waiting)(['clinic_id' => $other->clinic->id, 'branch_id' => $other->branch->id]);

    ($this->asOwner)()->delete(route('clinic.appointments.waitlist.destroy', $entry))->assertNotFound();

    expect($entry->refresh()->status)->toBe(AppointmentWaitlistEntry::WAITING);
});

test('someone who cannot book cannot add to the list', function () {
    [$doctor, $session] = $this->f->memberWithRole(ClinicRole::Doctor);

    $this->actingAs($doctor)->withSession($session)
        ->post(route('clinic.appointments.waitlist.store'), ['name' => 'Sunita Verma', 'phone' => '9876543210'])
        ->assertForbidden();
});
