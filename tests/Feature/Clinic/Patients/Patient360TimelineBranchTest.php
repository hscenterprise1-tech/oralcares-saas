<?php

use App\BranchStatus;
use App\ClinicRole;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicMembership;
use App\Models\PatientClinicalAccessAudit;
use App\Models\PatientTimelineEvent;
use App\Models\PatientVisit;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\ClinicContext;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/*
 * A branch-limited member's timeline keeps each entry to the branch rule of the record behind it; continuity of care
 * entries stay patient-wide.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('timeline-branch');
    $this->f->clinic->update(['specialties' => ['dental']]);
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $membership = ClinicMembership::withoutGlobalScopes()->findOrFail($session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $membership->update(['has_all_branches_access' => false]);
    $membership->assignBranch($this->f->branch);
    $this->me = $this->f->doctor('Dr. Me', $user);
    $this->asDoctor = fn () => $this->actingAs($user)->withSession($session);
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $other = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Other Branch', 'status' => BranchStatus::Active]);

    $this->elsewhere = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    $this->elsewhere->forceFill(['branch_id' => $other->id, 'finalized_at' => now()])->saveQuietly();
    $booking = Appointment::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $other->id, 'patient_id' => $this->patient->id, 'practitioner_id' => $this->me->id, 'scheduled_at' => now()->addDay(), 'duration_minutes' => 15, 'status' => 'scheduled']);
    PatientVisit::withoutGlobalScopes()->where('patient_id', $this->patient->id)->delete();
    PatientTimelineEvent::withoutGlobalScopes()->where('patient_id', $this->patient->id)->delete();

    $entry = fn (string $type, array $context) => PatientTimelineEvent::create(['organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'event_type' => $type, 'context' => $context]);
    $entry('encounter_finalized', ['encounter_id' => $this->elsewhere->id, 'encounter_number' => $this->elsewhere->encounter_number]);
    $entry('appointment_cancelled', ['appointment_id' => $booking->id, 'reason' => 'x']);
    $entry('treatment_started', ['item' => 'Root canal', 'encounter_id' => $this->elsewhere->id, 'encounter_number' => $this->elsewhere->encounter_number]);
    $entry('demographics_updated', []);

    $this->types = fn () => collect(($this->asDoctor)()->getJson(route('clinic.patients.360.section', [$this->patient->id, 'timeline']))->assertOk()->json('data'))->pluck('type')->sort()->values()->all();
});

test('another branch\'s notes and bookings are left out; care continuity and record entries stay', function () {
    expect(($this->types)())->toBe(['demographics_updated', 'treatment_started']);
});

test('while the patient attends here today the notes show and are audited; bookings stay with their branch', function () {
    PatientVisit::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->patient->id, 'visit_date' => now()->toDateString(), 'visit_status' => 'checked_in']);

    expect(($this->types)())->toBe(['demographics_updated', 'encounter_finalized', 'treatment_started'])
        ->and(PatientClinicalAccessAudit::withoutGlobalScopes()->where('resource_id', $this->elsewhere->id)->count())->toBeGreaterThan(0);
});

test('a member with all-branch access sees every entry', function () {
    ClinicMembership::withoutGlobalScopes()->where('user_id', $this->me->user_id)->update(['has_all_branches_access' => true]);

    expect(($this->types)())->toHaveCount(4);
});
