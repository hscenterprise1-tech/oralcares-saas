<?php

use App\AppointmentStatus;
use App\BranchStatus;
use App\ClinicRole;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicQueueItem;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Reception\VisitContext;
use Carbon\CarbonImmutable;
use Tests\Support\TreatmentFixture;

/**
 * A doctor's booking, as My schedule opens it: what it is for, how the last visit went and whether the
 * consultation can start from here. Clinical, so only a practitioner who may read clinical records gets it.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-06 10:00', 'Asia/Kolkata'));
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Schedule', $this->doctorUser);
    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
    $this->book = fn (Patient $patient, string $at = '2026-10-06 11:30:00', ?object $doctor = null, array $extra = []): Appointment => Appointment::create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id,
        'practitioner_id' => ($doctor ?? $this->me)->id, 'scheduled_at' => $at, 'duration_minutes' => 30,
        'status' => AppointmentStatus::Scheduled, 'appointment_type' => 'consultation', ...$extra,
    ]);
    $this->brief = fn (Appointment $appointment) => ($this->asDoctor)()->getJson("/clinic/appointments/{$appointment->id}/brief");
});

test('a booking opens with its type, its reason and the patient\'s last visit, and waits for check-in before it can start', function () {
    $patient = $this->f->patient('Meera', 'Nair');
    $visit = PatientVisit::withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'doctor_id' => $this->me->id,
        'registration_type' => 'new', 'visit_date' => '2026-09-20', 'visit_status' => 'completed', 'queue_status' => 'completed',
    ]);
    $encounter = ClinicalEncounter::withoutGlobalScopes()->create([
        'organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id,
        'patient_id' => $patient->id, 'doctor_id' => $this->me->id, 'patient_visit_id' => $visit->id, 'encounter_number' => 'ENC-100001',
        'status' => 'completed', 'started_at' => '2026-09-20 10:00:00', 'finalized_at' => '2026-09-20 10:30:00', 'chief_complaint' => 'Pain on the lower right side',
    ]);
    ClinicalDiagnosis::withoutGlobalScopes()->create([
        'organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'encounter_id' => $encounter->id,
        'patient_id' => $patient->id, 'description' => 'Irreversible pulpitis', 'status' => 'active', 'is_primary' => true, 'diagnosed_by' => $this->doctorUser->id,
    ]);
    // A visit that came after this booking's day is not "previous".
    PatientVisit::withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'doctor_id' => $this->me->id,
        'registration_type' => 'repeat', 'visit_date' => '2026-10-06', 'visit_status' => 'completed', 'queue_status' => 'completed',
    ]);

    $response = ($this->brief)(($this->book)($patient, '2026-10-06 11:30:00', null, ['appointment_type' => 'follow_up']))->assertOk();

    expect($response->json('type'))->toBe('Follow-up')
        ->and($response->json('previous_visit'))->toMatchArray([
            'date' => '2026-09-20', 'doctor' => 'Dr. Schedule', 'complaint' => 'Pain on the lower right side',
            'diagnoses' => ['Irreversible pulpitis'], 'url' => route('clinic.consultations.show', $encounter->id),
        ])
        ->and($response->json('consultation'))->toMatchArray(['state' => 'wait', 'url' => null, 'hint' => 'Starts once the front desk checks the patient in.']);
});

test('once checked in the booking starts the consultation, then continues it, then shows it signed', function () {
    $patient = $this->f->patient('Rahul', 'Patel');
    $appointment = ($this->book)($patient);
    $item = app(ReceptionCheckIn::class)->checkIn(
        $this->f->clinic, $this->f->branch, $patient, appointment: $appointment, doctor: $this->me,
        context: VisitContext::fromInput($this->f->clinic, ['visit_specialty' => 'dental', 'visit_reason' => 'Crown fitting']),
    );

    $start = ($this->brief)($appointment)->assertOk();
    expect($start->json('reason'))->toBe('Crown fitting')
        ->and($start->json('consultation'))->toMatchArray(['state' => 'start', 'url' => route('clinic.consultations.start-from-queue', $item->id)]);

    ($this->asDoctor)()->post("/clinic/consultations/queue/{$item->id}")->assertRedirect();
    $encounter = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $patient->id)->sole();
    expect(($this->brief)($appointment)->json('consultation'))->toMatchArray(['state' => 'continue', 'url' => route('clinic.consultations.show', $encounter->id)]);

    $encounter->update(['finalized_at' => now(), 'status' => 'completed']);
    ClinicQueueItem::query()->whereKey($item->id)->update(['status' => 'completed']);
    expect(($this->brief)($appointment)->json('consultation'))->toMatchArray(['state' => 'done', 'url' => route('clinic.consultations.show', $encounter->id)]);
});

test('another doctor\'s booking cannot be started from here, and the brief stays inside this clinic and branch', function () {
    $patient = $this->f->patient('Their', 'Patient');
    $theirs = ($this->book)($patient, '2026-10-06 12:00:00', $this->f->doctorA);

    // Somebody else's patient is not opened at all.
    ($this->brief)($theirs)->assertForbidden();
    // The doctor's own patient, booked with a colleague, can be read but not started.
    $patient->update(['current_practitioner_id' => $this->me->id]);

    expect(($this->brief)($theirs)->assertOk()->json('consultation'))->toMatchArray(['state' => 'wait', 'url' => null, 'hint' => 'This booking is with another doctor.']);

    $elsewhere = Appointment::withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Riverside', 'is_main' => false, 'status' => BranchStatus::Active])->id, 'patient_id' => $patient->id,
        'practitioner_id' => $this->me->id, 'scheduled_at' => '2026-10-06 12:00:00', 'duration_minutes' => 30, 'status' => AppointmentStatus::Scheduled,
    ]);
    ($this->brief)($elsewhere)->assertNotFound();
});

test('the brief is clinical: reception, who may not read clinical records, is refused', function () {
    [$reception, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $appointment = ($this->book)($this->f->patient('Asha', 'Rao'));

    $this->actingAs($reception)->withSession($session)->getJson("/clinic/appointments/{$appointment->id}/brief")->assertForbidden();

    $props = ($this->asDoctor)()->get('/clinic/appointments')->assertOk()->viewData('page')['props'];
    expect($props['can']['brief'])->toBeTrue()->and($props['links']['brief'])->toContain('__ID__');
    $desk = $this->actingAs($reception)->withSession($session)->get('/clinic/appointments')->assertOk()->viewData('page')['props'];
    expect($desk['can']['brief'])->toBeFalse();
});
