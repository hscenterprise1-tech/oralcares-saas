<?php

use App\AppointmentSource;
use App\BranchStatus;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\Notification;
use App\Services\Appointments\AppointmentBookingService;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/*
 * Phase 1, Package 4: a patient sees the branch they are dealing with. The
 * message is signed "Clinic · Branch" when the clinic has more than one active
 * branch (same variables, so no new template), and the slip carries the
 * branch's address and phone.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    [$this->doctorUser] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Me', $this->doctorUser);
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $this->actingAs($this->doctorUser);
    $this->book = fn (Branch $branch) => app(AppointmentBookingService::class)->book($this->f->clinic, $branch, $this->patient, $this->me, [
        'scheduled_at' => CarbonImmutable::parse('2026-10-05 11:00'), 'duration_minutes' => 15, 'source' => AppointmentSource::cases()[0],
    ], $this->doctorUser);
    $this->signedAs = fn () => Notification::query()->where('clinic_id', $this->f->clinic->id)->where('event_key', 'like', 'appointment_confirmed:%')->latest('id')->first()->metadata['placeholders']['clinic'];
});

test('a one-branch clinic signs messages with its own name only', function () {
    ($this->book)($this->f->branch);

    expect(($this->signedAs)())->toBe($this->f->clinic->name);
});

test('with two active branches the message names the branch the appointment is at', function () {
    $east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Koregaon Park', 'status' => BranchStatus::Active, 'is_main' => false]);

    ($this->book)($east);

    expect(($this->signedAs)())->toBe($this->f->clinic->name.' · Koregaon Park');
});

test('a closed branch does not make the clinic a multi-branch one', function () {
    Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Old', 'status' => BranchStatus::Inactive, 'is_main' => false]);

    ($this->book)($this->f->branch);

    expect(($this->signedAs)())->toBe($this->f->clinic->name);
});

test('the appointment slip carries the branch address and phone', function () {
    $east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Koregaon Park', 'status' => BranchStatus::Active, 'is_main' => false,
        'address_line1' => '12 Lane 5', 'city' => 'Pune', 'pincode' => '411001', 'phone' => '9811122233']);
    ($this->book)($east);

    $this->actingAs($this->f->owner)->withSession($this->f->session)->get(route('clinic.patients.appointment-slip', $this->patient))
        ->assertOk()->assertSee('Koregaon Park')->assertSee('12 Lane 5, Pune, 411001')->assertSee('9811122233');
});
