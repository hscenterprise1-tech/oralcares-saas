<?php

use App\ClinicMembershipStatus;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicalEncounter;
use App\Models\ClinicMembership;
use App\Models\PatientCoverage;
use App\Models\SecurityAuditLog;
use App\Support\ClinicFrontend;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * A doctor reaches their own patients and those they cover; nobody else's, by any route.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('doctor-access');

    $make = function (string $name): array {
        [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
        $employee = $this->f->doctor($name, $user);

        return ['user' => $user, 'session' => $session, 'employee' => $employee];
    };
    $this->meera = $make('Dr. Meera Shah');
    $this->asha = $make('Dr. Asha Cover');
    $this->ravi = $this->f->patient('Ravi', 'Kumar', ['current_practitioner_id' => $this->meera['employee']->id]);
    $this->own = $this->f->patient('Anil', 'Own', ['current_practitioner_id' => $this->asha['employee']->id]);

    $this->as = function (array $who) {
        app()->forgetScopedInstances();
        foreach (app('router')->getRoutes() as $route) {
            $route->flushController();
        }

        return $this->actingAs($who['user']->fresh())->withSession($who['session']);
    };
    $this->owner = ['user' => $this->f->owner, 'session' => $this->f->session];
    $this->show = fn (array $who, $patient) => ($this->as)($who)->get("/clinic/patients/{$patient->id}");
    $this->cover = fn (array $with = []) => ($this->as)($this->owner)->post('/clinic/patient-coverage', $with + [
        'patient_id' => $this->ravi->id, 'covering_doctor_id' => $this->asha['employee']->id,
        'starts_at' => '2026-10-15T09:00', 'expires_at' => '2026-10-16T09:00',
        'reason' => 'Dr. Meera is away', 'permissions' => ['consult', 'notes', 'treatment'],
    ]);
    $this->events = fn (string $event) => SecurityAuditLog::query()->where('event', $event)->get();
});

test('a doctor opens their own patient and is refused another doctor\'s, by page and by address', function () {
    ($this->show)($this->asha, $this->own)->assertOk();
    ($this->show)($this->asha, $this->ravi)->assertForbidden();
    ($this->as)($this->asha)->get("/clinic/patients/{$this->ravi->id}/appointment-slip")->assertForbidden();
    ($this->as)($this->asha)->getJson("/clinic/patients/{$this->ravi->id}/360/visits")->assertForbidden();
    ($this->show)($this->meera, $this->ravi)->assertOk();
});

test('another doctor\'s consultation cannot be opened by its address', function () {
    $encounter = ClinicalEncounter::factory()->create(['organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->ravi->id, 'doctor_id' => $this->meera['employee']->id]);

    ($this->as)($this->asha)->get("/clinic/consultations/{$encounter->id}")->assertForbidden();
    ($this->as)($this->meera)->get("/clinic/consultations/{$encounter->id}")->assertOk();
});

test('search and the patient list find only patients within reach, and there is no All tab', function () {
    ($this->as)($this->asha)->getJson('/clinic/dashboard/patients?q=Ravi')->assertOk()->assertJsonCount(0, 'patients');
    ($this->as)($this->asha)->getJson('/clinic/search/patients?q=Ravi')->assertOk()->assertJsonMissing(['name' => 'Ravi Kumar']);
    ($this->as)($this->asha)->get('/clinic/patients?view=all')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('options.views', ['mine', 'today', 'followups'])
        ->where('filters.view', 'mine')
        ->where('patients.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$this->own->id]));
});

test('the owner, an administrator and the front desk keep every patient', function (string $job) {
    $who = $job === 'owner' ? $this->owner : array_combine(['user', 'session'], $this->f->memberWithRole($job === 'admin' ? ClinicRole::ClinicAdmin : ClinicRole::Receptionist));

    ($this->show)($who, $this->ravi)->assertOk();
    ($this->show)($who, $this->own)->assertOk();
})->with(['owner', 'admin', 'reception']);

test('cover opens the record while it runs, is listed as its own tab, and closes by itself', function () {
    ($this->cover)()->assertSessionHasNoErrors();

    ($this->show)($this->asha, $this->ravi)->assertOk();
    ($this->as)($this->asha)->get('/clinic/patients?view=covering')->assertInertia(fn (Assert $page) => $page
        ->where('options.views', ['mine', 'today', 'followups', 'covering'])
        ->where('patients.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$this->ravi->id]));
    // The patient is still Dr. Meera's.
    expect($this->ravi->fresh()->current_practitioner_id)->toBe($this->meera['employee']->id);

    $this->travelTo(CarbonImmutable::parse('2026-10-16 09:01', 'Asia/Kolkata'));
    ($this->show)($this->asha, $this->ravi)->assertForbidden();
    $this->artisan('patient-coverage:expire')->assertSuccessful();
    expect(PatientCoverage::query()->withoutGlobalScopes()->value('status'))->toBe(PatientCoverage::EXPIRED)
        ->and(($this->events)('patient.coverage_expired'))->toHaveCount(1);
});

test('ending a cover early closes the record at once', function () {
    ($this->cover)();
    $cover = PatientCoverage::query()->withoutGlobalScopes()->firstOrFail();
    ($this->show)($this->asha, $this->ravi)->assertOk();

    ($this->as)($this->owner)->delete("/clinic/patient-coverage/{$cover->id}")->assertRedirect();

    ($this->show)($this->asha, $this->ravi)->assertForbidden();
    expect(($this->events)('patient.coverage_revoked'))->toHaveCount(1);
});

test('a cover grants only what it names', function () {
    ($this->cover)(['permissions' => []]);

    ($this->show)($this->asha, $this->ravi)->assertOk();
    ($this->as)($this->asha)->post("/clinic/consultations/patients/{$this->ravi->id}")->assertForbidden();
});

test('a covering doctor treats as themselves, and the change is recorded against both doctors', function () {
    ($this->cover)();

    ($this->as)($this->asha)->post("/clinic/consultations/patients/{$this->ravi->id}")->assertSessionHasNoErrors()->assertRedirect();

    $encounter = ClinicalEncounter::query()->withoutGlobalScopes()->where('patient_id', $this->ravi->id)->firstOrFail();
    $change = ($this->events)('patient.covered_change')->first();
    expect($encounter->doctor_id)->toBe($this->asha['employee']->id)
        ->and($this->ravi->fresh()->current_practitioner_id)->toBe($this->meera['employee']->id)
        ->and($change)->not->toBeNull()
        ->and(($this->events)('patient.coverage_assigned'))->toHaveCount(1);
});

test('opening a record is written down once, with how it was reached', function () {
    ($this->cover)();
    ($this->show)($this->asha, $this->ravi)->assertOk();
    ($this->show)($this->asha, $this->ravi)->assertOk();

    expect(($this->events)('patient.record_viewed'))->toHaveCount(1);
});

test('cover never crosses the branch a doctor is limited to', function () {
    $second = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'status' => 'active']);
    ($this->cover)();
    $membership = ClinicMembership::query()->where('user_id', $this->asha['user']->id)->firstOrFail();
    $membership->update(['has_all_branches_access' => false, 'status' => ClinicMembershipStatus::Active]);
    $membership->assignedBranches()->attach($this->f->branch->id);
    // Ravi has only ever been seen at the other branch.
    DB::table('patient_branch_activity')->where('patient_id', $this->ravi->id)->update(['branch_id' => $second->id]);

    ($this->show)($this->asha, $this->ravi)->assertForbidden();
});

test('only the owner or an administrator gives cover, and never to the patient\'s own doctor', function () {
    ($this->as)($this->asha)->get('/clinic/patient-coverage')->assertForbidden();
    ($this->as)($this->asha)->post('/clinic/patient-coverage', [])->assertForbidden();
    ($this->cover)(['covering_doctor_id' => $this->meera['employee']->id])->assertSessionHasErrors('covering_doctor_id');
    ($this->cover)(['expires_at' => '2026-10-15T08:00', 'starts_at' => '2026-10-14T09:00'])->assertSessionHasErrors('expires_at');

    expect(ClinicFrontend::available('clinic.coverage.index'))->toBeTrue();
});

test('a second cover for the same doctor and time is refused, so ending one ends the access', function () {
    ($this->cover)()->assertSessionHasNoErrors();
    ($this->cover)()->assertSessionHasErrors('covering_doctor_id');

    expect(PatientCoverage::query()->withoutGlobalScopes()->count())->toBe(1);
});

test('a patient with no assigned doctor is covered for the doctor who saw them last', function () {
    $this->ravi->update(['current_practitioner_id' => null]);
    ClinicalEncounter::factory()->create(['organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->ravi->id, 'doctor_id' => $this->meera['employee']->id]);

    ($this->cover)()->assertSessionHasNoErrors();

    expect(PatientCoverage::query()->withoutGlobalScopes()->value('original_doctor_id'))->toBe($this->meera['employee']->id);
});

test('work done while covering does not keep the record open after the cover ends', function () {
    ($this->cover)();
    ($this->as)($this->asha)->post("/clinic/consultations/patients/{$this->ravi->id}")->assertRedirect();
    $encounter = ClinicalEncounter::query()->withoutGlobalScopes()->where('patient_id', $this->ravi->id)->firstOrFail();

    $this->travelTo(CarbonImmutable::parse('2026-10-18 10:00', 'Asia/Kolkata'));

    ($this->show)($this->asha, $this->ravi)->assertForbidden();
    ($this->as)($this->asha)->get("/clinic/consultations/{$encounter->id}")->assertForbidden();
    // The treating doctor keeps the record, with what was done while they were away.
    ($this->as)($this->meera)->get("/clinic/consultations/{$encounter->id}")->assertOk();
});

test('a doctor who had seen the patient before covering them still has them afterwards', function () {
    ClinicalEncounter::factory()->create(['organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->ravi->id, 'doctor_id' => $this->asha['employee']->id, 'created_at' => now()->subMonth()]);
    ($this->cover)();

    $this->travelTo(CarbonImmutable::parse('2026-10-18 10:00', 'Asia/Kolkata'));

    ($this->show)($this->asha, $this->ravi)->assertOk();
});
