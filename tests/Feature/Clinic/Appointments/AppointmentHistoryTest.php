<?php

use App\ClinicRole;
use App\Models\SecurityAuditLog;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * Cancellations and reschedules: by appointment, patient or doctor, within branch and reach; export needs `reports.view`.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 08:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('appointment-history');
    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->desk = $desk;
    $this->asDesk = fn () => $this->actingAs($desk)->withSession($session);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);

    $at = CarbonImmutable::parse('2026-10-24 10:00');
    $this->moved = $this->f->appointment($this->f->patient('Kavita', 'Joshi', ['phone' => '9812345678']), $this->f->doctorA, $at);
    $this->cancelled = $this->f->appointment($this->f->patient('Ravi', 'Kumar'), $this->f->doctorB, $at);
    ($this->asDesk)()->patch(route('clinic.appointments.reschedule', $this->moved), ['scheduled_at' => '2026-10-24 12:00', 'reason' => 'Doctor running late'])->assertSessionHasNoErrors();
    ($this->asDesk)()->post(route('clinic.appointments.cancel', $this->cancelled), ['reason' => '=HYPERLINK("x")'])->assertSessionHasNoErrors();
    app()->forgetScopedInstances();
});

test('both changes are listed with who, when, why and what it was before', function () {
    ($this->asDesk)()->get(route('clinic.appointments.history'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('rows', 2)
        ->where('can.export', false)
        ->where('rows.1.action', 'rescheduled')
        ->where('rows.1.by', $this->desk->name)
        ->where('rows.1.reason', 'Doctor running late')
        ->where('rows.1.changes.0.before', 'Sat 24 Oct 2026, 10:00 AM')
        ->where('rows.1.changes.0.after', 'Sat 24 Oct 2026, 12:00 PM')
        ->where('rows.0.action', 'cancelled')
        ->missing('rows.0.phone'));
});

test('it narrows by appointment, patient, doctor and action', function (string $by) {
    $query = match ($by) {
        'appointment' => ['appointment' => $this->moved->id],
        'patient' => ['patient_id' => $this->moved->patient_id],
        'doctor' => ['practitioner_id' => $this->f->doctorA->id],
        'action' => ['action' => 'rescheduled'],
    };

    ($this->asDesk)()->get(route('clinic.appointments.history', $query))->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)->where('rows.0.appointment_id', $this->moved->id));
})->with(['appointment', 'patient', 'doctor', 'action']);

test('a booking cancelled before changes were kept in detail is still listed, saying so', function () {
    $old = $this->f->appointment($this->f->patient('Old', 'Record'), $this->f->doctorA, CarbonImmutable::parse('2026-10-25 10:00'));
    $old->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => 'Unwell'])->saveQuietly();

    ($this->asDesk)()->get(route('clinic.appointments.history', ['appointment' => $old->id]))->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)->where('rows.0.by', 'Not recorded')->where('rows.0.reason', 'Unwell'));
});

test('a doctor sees only their own patients and cannot ask for another\'s', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $meera = $this->f->doctor('Dr. Meera Shah', $user);
    $asDoctor = function () use ($user, $session) {
        app()->forgetScopedInstances();

        return $this->actingAs($user)->withSession($session);
    };

    $asDoctor()->get(route('clinic.appointments.history'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('rows', 0));
    $asDoctor()->get(route('clinic.appointments.history', ['patient_id' => $this->moved->patient_id]))->assertForbidden();
    $asDoctor()->get(route('clinic.appointments.history', ['appointment' => $this->moved->id]))->assertInertia(fn (Assert $page) => $page->has('rows', 0));
    $asDoctor()->get(route('clinic.appointments.history.export'))->assertForbidden();
});

test('export needs the report permission, holds no mobile number, defuses formulas and is audited', function () {
    ($this->asDesk)()->get(route('clinic.appointments.history.export'))->assertForbidden();

    $response = ($this->asOwner)()->get(route('clinic.appointments.history.export'))->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain('Kavita Joshi')->toContain('Doctor running late')->not->toContain('9812345678')
        ->and($csv)->not->toContain(',"=HYPERLINK')
        ->and(SecurityAuditLog::query()->where('event', 'appointment.history_exported')->count())->toBe(1);
});

test('another clinic sees none of it', function () {
    $other = ReceptionFixture::make('history-other');

    $this->actingAs($other->owner)->withSession($other->session)->get(route('clinic.appointments.history', ['appointment' => $this->moved->id]))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('rows', 0));
});
