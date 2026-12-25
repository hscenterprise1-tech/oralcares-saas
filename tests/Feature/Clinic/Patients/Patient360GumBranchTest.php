<?php

use App\BranchStatus;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicMembership;
use App\Models\PatientClinicalAccessAudit;
use App\Models\PatientTimelineEvent;
use App\Models\PatientVisit;
use App\Models\PeriodontalExam;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\ClinicContext;
use Carbon\CarbonImmutable;
use Spatie\Permission\Models\Role;
use Tests\Support\ReceptionFixture;

/*
 * Gum data on Patient 360 follows the rule for opening the consultation it was charted in: own branches, or another
 * branch only while the patient attends here today, with the permission, and audited.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('gum-branch');
    $this->f->clinic->update(['specialties' => ['dental']]);
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $membership = ClinicMembership::withoutGlobalScopes()->findOrFail($session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $membership->update(['has_all_branches_access' => false]);
    $membership->assignBranch($this->f->branch);
    $this->me = $this->f->doctor('Dr. Me', $user);
    $this->asDoctor = fn () => $this->actingAs($user)->withSession($session);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $this->other = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Other Branch', 'status' => BranchStatus::Active]);

    $chart = function (?int $branchId, int $tooth, string $stage) {
        $visit = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
        $visit->forceFill(['branch_id' => $branchId ?? $this->f->branch->id, 'finalized_at' => now()])->saveQuietly();
        $exam = PeriodontalExam::create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'encounter_id' => $visit->id, 'examined_by' => $this->me->id, 'teeth_examined' => 1, 'sites_4mm_plus' => 1, 'sites_6mm_plus' => 0, 'stage' => $stage]);
        $exam->teeth()->create(['clinic_id' => $this->f->clinic->id, 'tooth_number' => $tooth, 'probing_depths' => [5, 3, 3, 3, 3, 3]]);
        PatientTimelineEvent::create(['organization_id' => $this->f->clinic->organization_id, 'clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'event_type' => 'periodontal_exam_recorded', 'context' => ['encounter_number' => $visit->encounter_number, 'sites_4mm_plus' => 1]]);

        return $visit;
    };
    $this->mine = $chart(null, 16, 'I');
    // Charted later, so it would be the "latest" one if the branch were ignored.
    $this->elsewhere = $chart($this->other->id, 36, 'IV');
    PatientVisit::withoutGlobalScopes()->where('patient_id', $this->patient->id)->delete();

    $section = fn (string $name, Closure $as) => $as()->getJson(route('clinic.patients.360.section', [$this->patient->id, $name]))->assertOk()->json();
    $this->gums = fn (Closure $as) => [
        'dental' => $section('dental', $as),
        'tooth' => $as()->getJson(route('clinic.patients.360.dental.tooth', [$this->patient->id, 36]))->assertOk()->json(),
        'timeline' => collect($section('timeline', $as)['items'] ?? $section('timeline', $as)['data'])->where('type', 'periodontal_exam_recorded')->values(),
    ];
    $this->audited = fn () => PatientClinicalAccessAudit::withoutGlobalScopes()->where('resource_type', 'periodontal_exam')->where('resource_type', 'periodontal_exam')->pluck('resource_id')->unique()->values()->all();
    $this->attendsToday = fn () => PatientVisit::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->patient->id, 'visit_date' => now()->toDateString(), 'visit_status' => 'checked_in']);
});

function expectOwnBranchOnly(array $seen): void
{
    expect($seen['dental']['periodontal']['history'])->toHaveCount(1)
        ->and($seen['dental']['periodontal']['latest']['stage'])->toBe('I')
        ->and($seen['dental']['summary']['periodontal']['stage'])->toBe('I')
        ->and($seen['dental']['contexts']['periodontal'])->toBe([16])
        ->and(data_get($seen['tooth'], 'data.periodontal', $seen['tooth']['periodontal'] ?? null))->toBeNull()
        ->and($seen['timeline'])->toHaveCount(1);
}

function expectBothBranches(array $seen): void
{
    expect($seen['dental']['periodontal']['history'])->toHaveCount(2)
        ->and($seen['dental']['periodontal']['latest']['stage'])->toBe('IV')
        ->and($seen['dental']['contexts']['periodontal'])->toBe([36])
        ->and(data_get($seen['tooth'], 'data.periodontal', $seen['tooth']['periodontal'] ?? null))->not->toBeNull()
        ->and($seen['timeline'])->toHaveCount(2);
}

test('a branch-limited doctor gets no gum data from another branch', function () {
    expectOwnBranchOnly(($this->gums)($this->asDoctor));
    expect(($this->audited)())->toBe([]);
});

test('while the patient attends here today the doctor gets it, and it is audited', function () {
    ($this->attendsToday)();

    expectBothBranches(($this->gums)($this->asDoctor));
    expect(($this->audited)())->toBe([$this->elsewhere->id]);
});

test('attending today is not enough without the cross-branch permission', function () {
    ($this->attendsToday)();
    Role::where('name', ClinicRole::Doctor->value)->get()->each->revokePermissionTo('clinical.cross_branch');

    expectOwnBranchOnly(($this->gums)($this->asDoctor));
});

test('the owner still sees every branch, with nothing to audit', function () {
    expectBothBranches(($this->gums)($this->asOwner));
    expect(($this->audited)())->toBe([]);
});

test('a member with all-branch access is not narrowed', function () {
    ClinicMembership::withoutGlobalScopes()->where('user_id', $this->me->user_id)->update(['has_all_branches_access' => true]);

    expectBothBranches(($this->gums)($this->asDoctor));
    expect(($this->audited)())->toBe([]);
});
