<?php

use App\BranchStatus;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicMembership;
use App\Models\PatientClinicalAccessAudit;
use App\Models\PatientVisit;
use App\Models\PeriodontalExam;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\ClinicContext;
use Carbon\CarbonImmutable;
use Inertia\Support\SessionKey;
use Tests\Support\ReceptionFixture;

/*
 * What the dental visit page hands a doctor about other branches, and about the browser's own copy of an unsigned visit.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('visit-privacy');
    $this->f->clinic->update(['specialties' => ['dental']]);
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    ClinicMembership::withoutGlobalScopes()->whereKey($session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID])->update(['has_all_branches_access' => false]);
    ClinicMembership::withoutGlobalScopes()->findOrFail($session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID])->assignBranch($this->f->branch);
    $this->user = $user;
    $this->me = $this->f->doctor('Dr. Me', $user);
    $this->asDoctor = fn () => $this->actingAs($user)->withSession($session);
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $this->other = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Other Branch', 'status' => BranchStatus::Active]);

    // A signed visit with a gum chart at a branch this doctor does not hold.
    $this->elsewhere = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    $this->elsewhere->forceFill(['branch_id' => $this->other->id, 'chief_complaint' => 'Seen elsewhere', 'finalized_at' => now()->subDay(), 'started_at' => now()->subDay()])->saveQuietly();
    PeriodontalExam::create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'encounter_id' => $this->elsewhere->id, 'examined_by' => $this->me->id, 'teeth_examined' => 1, 'sites_4mm_plus' => 3, 'sites_6mm_plus' => 0, 'stage' => 'III']);

    $this->encounter = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    PatientVisit::withoutGlobalScopes()->where('patient_id', $this->patient->id)->delete();
    $this->page = fn () => ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")->assertOk()->viewData('page');
});

test('another branch\'s gum charts and visits stay out of the visit page', function () {
    $dental = ($this->page)()['props']['dental'];

    expect($dental['periodontal']['exams'])->toBe([])
        ->and($dental['history'])->toBe([])
        ->and($dental['context']['previous_visit'])->toBeNull()
        ->and(PatientClinicalAccessAudit::withoutGlobalScopes()->count())->toBe(0);
});

test('while the patient attends here today they are shown, and each opening is audited', function () {
    PatientVisit::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->patient->id, 'visit_date' => now()->toDateString(), 'visit_status' => 'checked_in']);

    $dental = ($this->page)()['props']['dental'];

    expect($dental['periodontal']['exams'])->toHaveCount(1)
        ->and($dental['history'])->toHaveCount(1)
        ->and(PatientClinicalAccessAudit::withoutGlobalScopes()->where('resource_id', $this->elsewhere->id)->pluck('resource_type')->sort()->values()->all())
        ->toBe(['encounter_summary', 'periodontal_exam']);
});

test('the browser copy of a draft is sealed per user, and sign-out drops the history key', function () {
    $page = ($this->page)();

    expect($page['encryptHistory'])->toBeTrue()
        ->and($page['props']['draft_vault']['owner'])->toBe("{$this->f->clinic->id}.{$this->user->id}")
        ->and(strlen(base64_decode($page['props']['draft_vault']['key'])))->toBe(32)
        ->and($page['props']['draft_vault']['key'])->toBe(($this->page)()['props']['draft_vault']['key']);

    ClinicalEncounter::withoutGlobalScopes()->whereKey($this->encounter->id)->update(['finalized_at' => now()]);
    expect(($this->page)()['props']['draft_vault']['key'])->toBeNull();

    ($this->asDoctor)()->post(route('clinic.logout'))->assertSessionHas(SessionKey::CLEAR_HISTORY, true);
});
