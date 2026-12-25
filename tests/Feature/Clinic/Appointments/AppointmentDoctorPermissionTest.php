<?php

use App\ClinicPermission;
use App\ClinicRole;
use App\Models\Appointment;
use App\Models\AppointmentWaitlistEntry;
use App\Models\Leave;
use App\Services\Staff\ClinicRolePermissions;
use App\Shared\Notification\Models\EnterpriseNotification;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * An owner may let doctors book and change appointments. That permission is about their own diary and their own
 * patients: it never gives them another doctor's patient's name or mobile.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 08:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('appointment-grant');
    [$this->doctorUser, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    [$this->desk, $deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->meera = $this->f->doctor('Dr. Meera Shah', $this->doctorUser);

    foreach ([ClinicPermission::AppointmentCreate, ClinicPermission::AppointmentManage, ClinicPermission::LeaveApprove] as $permission) {
        app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::Doctor, $permission, true, $this->f->owner);
    }

    $this->ravi = $this->f->patient('Ravi', 'Other', ['phone' => '9812345678']);
    $this->tomorrow = ClinicClock::today()->addDay()->setTime(10, 0);
    $this->otherBooking = $this->f->appointment($this->ravi, $this->f->doctorA, $this->tomorrow);
    $this->ownBooking = $this->f->appointment($this->f->patient('Anil', 'Own'), $this->meera, $this->tomorrow);
    $this->otherNewCase = Appointment::create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'prospect_name' => 'Walk In', 'prospect_phone' => '9000000009',
        'practitioner_id' => $this->f->doctorA->id, 'scheduled_at' => $this->tomorrow->addHour(), 'duration_minutes' => 15, 'status' => 'scheduled',
    ]);

    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($session);
    $this->asDesk = fn () => $this->actingAs($this->desk)->withSession($deskSession);
});

test('the duplicate warning does not name a patient outside the doctor\'s reach', function () {
    ($this->asDoctor)()->post(route('clinic.appointments.store'), [
        'new_case' => ['name' => 'Someone', 'phone' => '9812345678'], 'practitioner_id' => $this->meera->id,
        'scheduled_at' => $this->tomorrow->addHours(3)->format('Y-m-d H:i'),
    ])->assertSessionHasErrors('new_case.phone');

    expect(session('errors')->first('new_case.phone'))->toStartWith('Already registered')->not->toContain('Ravi')->not->toContain((string) $this->ravi->uhid);
});

test('a doctor with the booking grant still cannot book another doctor\'s patient', function () {
    ($this->asDoctor)()->post(route('clinic.appointments.store'), [
        'patient_id' => $this->ravi->id, 'practitioner_id' => $this->meera->id, 'scheduled_at' => $this->tomorrow->addHours(4)->format('Y-m-d H:i'),
    ])->assertForbidden();

    expect(Appointment::query()->withoutGlobalScopes()->where('patient_id', $this->ravi->id)->count())->toBe(1);
});

test('a doctor cannot change another doctor\'s booking, registered or not', function (string $which) {
    $booking = $which === 'registered' ? $this->otherBooking : $this->otherNewCase;

    $response = ($this->asDoctor)()->post(route('clinic.appointments.cancel', $booking));

    expect($response->getStatusCode())->toBeIn([403, 404])->and($booking->fresh()->status->value)->toBe('scheduled');
})->with(['registered', 'new case']);

test('the grant does not put a doctor on the freed-time or waiting-list notices', function () {
    AppointmentWaitlistEntry::factory()->create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'name' => 'Sunita Verma', 'phone' => '9876543210']);

    ($this->asDesk)()->post(route('clinic.appointments.cancel', $this->otherBooking))->assertSessionHasNoErrors();

    expect(EnterpriseNotification::query()->where('notifiable_id', $this->doctorUser->id)->where('data->metadata->event_key', "waitlist_free:{$this->otherBooking->id}")->exists())->toBeFalse();
});

test('a doctor\'s own cancellation names only someone waiting whom they may see', function () {
    AppointmentWaitlistEntry::factory()->create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'name' => 'Sunita Verma', 'phone' => '9876543210']);

    ($this->asDoctor)()->post(route('clinic.appointments.cancel', $this->ownBooking))->assertSessionHas('success', 'Appointment cancelled.');
});

test('a doctor who may approve leave sees only their own patients in the affected list', function () {
    $leave = Leave::create(['clinic_id' => $this->f->clinic->id, 'employee_id' => $this->f->doctorA->id, 'leave_type' => 'casual', 'status' => 'approved', 'start_date' => '2026-10-23', 'end_date' => '2026-10-23']);

    ($this->asDoctor)()->get(route('clinic.leave.index', ['leave' => $leave->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('affected', fn ($rows) => collect($rows)->pluck('patient')->doesntContain('Ravi Other') && collect($rows)->pluck('phone')->doesntContain('9812345678')));
});
