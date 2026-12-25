<?php

use App\ClinicPermission;
use App\ClinicRole;
use App\Models\Activity;
use App\Models\Appointment;
use App\Models\ClinicalProcedure;
use App\Models\Leave;
use App\Models\Notification;
use App\Models\SecurityAuditLog;
use App\Services\Appointments\AppointmentHistory;
use App\Services\Communication\PatientMessaging;
use App\Services\Staff\ClinicRolePermissions;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/*
 * Editing a booking: the same conflict rules as booking, the member's own branches and reach, one recorded change.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 08:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('appointment-edit');
    [$this->desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->asDesk = fn () => $this->actingAs($this->desk)->withSession($session);

    $this->patient = $this->f->patient('Kavita', 'Joshi', ['phone' => '9812345678']);
    $this->at = CarbonImmutable::parse('2026-10-24 10:00');
    $this->booking = $this->f->appointment($this->patient, $this->f->doctorA, $this->at);
    $this->save = fn (array $with = [], ?Appointment $of = null) => ($this->asDesk)()->patch(route('clinic.appointments.update', $of ?? $this->booking), $with + [
        'scheduled_at' => '2026-10-24 10:00', 'duration_minutes' => 15, 'practitioner_id' => $this->f->doctorA->id,
    ]);
    $this->history = fn () => Activity::query()->where('description', AppointmentHistory::DESCRIPTION)->orderBy('id')->get();
});

test('the desk changes time, doctor, length and notes, and the change is kept with what it was before', function () {
    ($this->save)(['scheduled_at' => '2026-10-24 11:00', 'duration_minutes' => 30, 'practitioner_id' => $this->f->doctorB->id, 'notes' => 'Bring X-ray', 'reason' => 'Patient asked'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Appointment updated.');

    expect($this->booking->fresh())
        ->practitioner_id->toBe($this->f->doctorB->id)->duration_minutes->toBe(30)->notes->toBe('Bring X-ray')->reschedule_count->toBe(1)
        ->and($this->booking->fresh()->scheduled_at->format('H:i'))->toBe('11:00');

    $change = ($this->history)()->sole();
    expect($change->user_id)->toBe($this->desk->id)
        ->and($change->properties['action'])->toBe('rescheduled')
        ->and($change->properties['reason'])->toBe('Patient asked')
        ->and($change->properties['before']['when'])->toBe('2026-10-24 10:00')
        ->and($change->properties['after']['when'])->toBe('2026-10-24 11:00')
        ->and($change->properties['before']['doctor'])->toBe('Dr. Asha Mehta');

    // The shipped security log carries no reason, name or note.
    $audit = SecurityAuditLog::query()->where('event', 'appointment.rescheduled')->sole();
    expect(json_encode($audit->context))->not->toContain('Patient asked')->not->toContain('Bring X-ray');
});

test('a time the doctor is already booked, on leave or in the past is refused and nothing changes', function (string $case) {
    if ($case === 'taken') {
        $this->f->appointment($this->f->patient(), $this->f->doctorA, $this->at->addHour());
    }
    if ($case === 'leave') {
        Leave::create(['clinic_id' => $this->f->clinic->id, 'employee_id' => $this->f->doctorA->id, 'leave_type' => 'casual', 'status' => 'approved', 'start_date' => '2026-10-24', 'end_date' => '2026-10-24']);
    }

    ($this->save)(['scheduled_at' => $case === 'past' ? '2026-10-21 10:00' : '2026-10-24 11:00'])->assertSessionHasErrors('scheduled_at');

    expect($this->booking->fresh()->scheduled_at->format('d H:i'))->toBe('24 10:00')->and(($this->history)())->toHaveCount(0);
})->with(['taken', 'leave', 'past']);

test('saving without a change records nothing', function () {
    ($this->save)()->assertSessionHas('success', 'Nothing was changed.');

    expect(($this->history)())->toHaveCount(0);
});

test('a finished or cancelled booking cannot be edited, and view permission is not enough', function () {
    $this->booking->update(['status' => 'cancelled']);
    ($this->save)(['notes' => 'x'])->assertSessionHasErrors();

    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->f->doctor('Dr. Viewer', $user);
    $this->actingAs($user)->withSession($session)->patch(route('clinic.appointments.update', $this->booking), [])->assertForbidden();
});

test('a doctor who does not give the booked service cannot be chosen', function () {
    $service = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'name' => 'Root canal', 'code' => 'RCT', 'category' => 'dental', 'is_active' => true]);
    $this->f->doctorB->services()->attach(ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'name' => 'Cleaning', 'code' => 'CLN', 'category' => 'dental', 'is_active' => true])->id, ['clinic_id' => $this->f->clinic->id]);
    $this->booking->update(['service_id' => $service->id]);

    ($this->save)(['practitioner_id' => $this->f->doctorB->id, 'service_id' => $service->id])->assertSessionHasErrors();

    expect($this->booking->fresh()->practitioner_id)->toBe($this->f->doctorA->id);
});

test('the doctor\'s reach holds: another doctor\'s booking cannot be read or edited by its id', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->f->doctor('Dr. Meera Shah', $user);
    app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::Doctor, ClinicPermission::AppointmentManage, true, $this->f->owner);
    app()->forgetScopedInstances();
    $asDoctor = fn () => $this->actingAs($user)->withSession($session);

    $asDoctor()->getJson(route('clinic.appointments.edit-options', $this->booking))->assertForbidden();
    $asDoctor()->patch(route('clinic.appointments.update', $this->booking), [])->assertForbidden();
});

test('a branch that is not one of the member\'s is refused', function () {
    ($this->save)(['branch_id' => 999999])->assertSessionHasErrors('branch_id');

    expect($this->booking->fresh()->branch_id)->toBe($this->f->branch->id);
});

test('changing only the doctor keeps one reminder waiting, not none and not two', function () {
    app(PatientMessaging::class)->appointmentsBooked([$this->booking]);

    ($this->save)(['practitioner_id' => $this->f->doctorB->id])->assertSessionHasNoErrors();

    $reminders = Notification::query()->where('event_key', 'like', "appointment_reminder:{$this->booking->id}:%")->get();
    expect($reminders)->toHaveCount(1)->and($reminders->first()->status)->toBe('pending');
});

test('a new case\'s name and mobile can be corrected', function () {
    $case = Appointment::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'prospect_name' => 'Ramesh', 'prospect_phone' => '9000000001',
        'practitioner_id' => $this->f->doctorB->id, 'scheduled_at' => $this->at, 'duration_minutes' => 15, 'status' => 'scheduled']);

    ($this->save)(['practitioner_id' => $this->f->doctorB->id, 'name' => 'Ramesh Iyer', 'phone' => '90000 00002'], $case)->assertSessionHasNoErrors();

    expect($case->fresh())->prospect_name->toBe('Ramesh Iyer')->prospect_phone->toBe('9000000002');
});
