<?php

use App\BranchStatus;
use App\Models\Branch;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Clinical\ClinicalContextResolver;
use App\Services\ClinicContext;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * Phase 1, Package 5 (issue 33): with two branches, a desk, a booking and a
 * patient's page list only the doctors placed at the branch being worked in.
 * A doctor placed nowhere yet shows everywhere only while the clinic has one
 * active branch.
 */

beforeEach(function () {
    $this->f = ReceptionFixture::make();
    $this->east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'Koregaon Park', 'status' => BranchStatus::Active, 'is_main' => false]);
    $this->mainDoctor = $this->f->doctor('Dr Main');
    $this->eastDoctor = $this->f->doctor('Dr Koregaon');
    $this->floatDoctor = $this->f->doctor('Dr Unplaced');
    $this->mainDoctor->branches()->sync([$this->f->branch->id]);
    $this->eastDoctor->branches()->sync([$this->east->id]);
});

test('the desk at a branch offers only that branch\'s doctors', function () {
    $names = fn (Branch $branch) => collect(app(ClinicalContextResolver::class)->practitionerOptions($this->f->clinic, $branch))->pluck('name')->all();

    expect($names($this->east))->toContain('Dr Koregaon')->not->toContain('Dr Main', 'Dr Unplaced')
        ->and($names($this->f->branch))->toContain('Dr Main')->not->toContain('Dr Koregaon', 'Dr Unplaced');
});

test('a clinic with one active branch still shows a doctor placed nowhere', function () {
    $this->east->update(['status' => BranchStatus::Inactive]);

    expect(collect(app(ClinicalContextResolver::class)->practitionerOptions($this->f->clinic, $this->f->branch))->pluck('name')->all())->toContain('Dr Unplaced');
});

test('booking offers only the branch\'s doctors', function () {
    $names = fn (Branch $branch) => app(AppointmentAvailabilityService::class)->providers($this->f->clinic, $branch)->pluck('name')->all();

    expect($names($this->east))->toContain('Dr Koregaon')->not->toContain('Dr Main')
        ->and($names($this->f->branch))->toContain('Dr Main')->not->toContain('Dr Koregaon');
});

test('a patient\'s page offers the doctors of the branch being worked in', function () {
    $patient = $this->f->patient('Asha', 'Rao');
    $session = [...$this->f->session, ClinicContext::SESSION_BRANCH_ID => $this->east->id];

    $this->actingAs($this->f->owner)->withSession($session)->get(route('clinic.patients.show', $patient))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('practitioners', fn ($list) => collect($list)->pluck('name')->contains('Dr Koregaon')
            && ! collect($list)->pluck('name')->contains('Dr Main')));
});
