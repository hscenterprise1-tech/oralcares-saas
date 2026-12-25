<?php

use App\ClinicRole;
use App\Models\AppointmentWaitlistEntry;
use App\Models\Leave;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * A doctor's calendar carries only their own patients: the bookings, the day's
 * figures, the leave review and the waiting list.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 08:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('appointment-reach');
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    [$desk, $deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->meera = $this->f->doctor('Dr. Meera Shah', $user);

    $today = ClinicClock::today()->setTime(10, 0);
    $this->own = $this->f->appointment($this->f->patient('Anil', 'Own'), $this->meera, $today);
    $this->other = $this->f->appointment($this->f->patient('Ravi', 'Other'), $this->f->doctorA, $today);
    Leave::create(['clinic_id' => $this->f->clinic->id, 'employee_id' => $this->f->doctorA->id, 'leave_type' => 'casual', 'status' => 'approved', 'start_date' => '2026-10-22', 'end_date' => '2026-10-22']);

    $waiting = fn (array $with) => AppointmentWaitlistEntry::factory()->create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, ...$with]);
    $this->forMeera = $waiting(['name' => 'Waits For Meera', 'phone' => '9000000001', 'practitioner_id' => $this->meera->id]);
    $this->forOther = $waiting(['name' => 'Waits For Asha', 'phone' => '9000000002', 'practitioner_id' => $this->f->doctorA->id]);
    $this->forAnyone = $waiting(['name' => 'Waits For Anyone', 'phone' => '9000000003']);

    $this->asDoctor = fn () => $this->actingAs($user)->withSession($session);
    $this->asDesk = fn () => $this->actingAs($desk)->withSession($deskSession);
});

test('a doctor sees no other doctor\'s patient on the calendar, its figures, leave review or waiting list', function () {
    ($this->asDoctor)()->get(route('clinic.appointments.index', ['providers' => ['']]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('appointments', fn ($rows) => collect($rows)->pluck('id')->all() === [$this->own->id])
        ->where('kpis.today', 1)
        ->where('waitlist', fn ($rows) => collect($rows)->pluck('name')->all() === ['Waits For Meera'])
        ->loadDeferredProps(fn (Assert $reload) => $reload->has('context.onLeave', 0)));
});

test('the desk still sees the whole branch', function () {
    ($this->asDesk)()->get(route('clinic.appointments.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('appointments', 2)
        ->where('kpis.today', 2)
        ->has('waitlist', 3)
        ->loadDeferredProps(fn (Assert $reload) => $reload->has('context.onLeave', 1)->where('context.onLeave.0.id', $this->other->id)));
});
