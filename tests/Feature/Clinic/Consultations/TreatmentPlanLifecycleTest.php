<?php

use App\ClinicRole;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalProcedure;
use App\Models\ConsentRecord;
use App\Models\PatientTimelineEvent;
use App\Models\TreatmentPlan;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\Dental\DentalRecord;
use App\TreatmentStatus;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    $this->f->clinic->update(['specialties' => ['dental']]);
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Me', $this->doctorUser);
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $this->actingAs($this->doctorUser);
    $this->encounter = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
    $this->rct = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'RCT', 'name' => 'Root canal treatment', 'category' => 'Endodontic', 'is_active' => true]);
    $this->filling = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'FIL', 'name' => 'Composite filling', 'category' => 'Restorative', 'is_active' => true]);
    $this->diagnosis = ClinicalDiagnosis::withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'encounter_id' => $this->encounter->id, 'patient_id' => $this->patient->id,
        'description' => 'Irreversible pulpitis', 'status' => 'confirmed', 'is_primary' => true,
    ]);
    $this->proposed = fn (array $item = []) => app(DentalRecord::class)->proposePlan($this->encounter, 'Lower left', [
        ['clinical_procedure_id' => $this->rct->id, 'tooth_number' => 36, ...$item],
        ['clinical_procedure_id' => $this->filling->id, 'tooth_number' => 37, 'surfaces' => ['O']],
    ], null, $this->me);
    $this->transition = fn (TreatmentPlan $plan, string $name, array $body = []) => ($this->asDoctor)()
        ->post("/clinic/patients/{$this->patient->id}/dental/plans/{$plan->id}/{$name}", $body);
});

test('each treatment on a proposed plan carries what the doctor decided about it', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/plans", [
        'title' => 'Root canal',
        'items' => [[
            'clinical_procedure_id' => $this->rct->id, 'tooth_number' => 36, 'priority' => 'urgent', 'expected_duration' => '2 weeks',
            'remarks' => 'Crown after the canal', 'diagnosis_id' => $this->diagnosis->id, 'sittings' => 3,
        ]],
    ])->assertSessionHasNoErrors();

    $item = TreatmentPlan::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole()->records()->sole();
    expect($item->priority)->toBe('urgent')
        ->and($item->expected_duration)->toBe('2 weeks')
        ->and($item->remarks)->toBe('Crown after the canal')
        ->and($item->diagnosis_id)->toBe($this->diagnosis->id)
        ->and($item->sittings_total)->toBe(3)
        ->and($item->tooth_number)->toBe('36');
});

test('a priority outside the list, or a diagnosis that is not this patient\'s, is refused', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/plans", [
        'items' => [['clinical_procedure_id' => $this->rct->id, 'tooth_number' => 36, 'priority' => 'whenever']],
    ])->assertSessionHasErrors('items.0.priority');

    $other = $this->f->patient('Meera', 'Iyer');
    $theirs = ClinicalDiagnosis::withoutGlobalScopes()->create([
        'clinic_id' => $this->f->clinic->id, 'encounter_id' => $this->encounter->id, 'patient_id' => $other->id, 'description' => 'Gingivitis', 'status' => 'confirmed',
    ]);
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/plans", [
        'items' => [['clinical_procedure_id' => $this->rct->id, 'tooth_number' => 36, 'diagnosis_id' => $theirs->id]],
    ])->assertSessionHasErrors(['dental' => 'That diagnosis is not this patient\'s.']);

    expect(TreatmentPlan::withoutGlobalScopes()->where('patient_id', $this->patient->id)->count())->toBe(0);
});

test('a plan is presented to the patient before the patient answers, and only once', function () {
    $plan = ($this->proposed)();

    ($this->transition)($plan, 'present')->assertSessionHasNoErrors();

    $plan->refresh();
    expect($plan->status)->toBe(TreatmentPlan::PRESENTED)
        ->and($plan->presented_at)->not->toBeNull()
        ->and($plan->presented_by)->toBe($this->me->id)
        ->and($plan->accepted_at)->toBeNull()
        ->and(PatientTimelineEvent::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('event_type', 'treatment_plan_presented')->count())->toBe(1);

    ($this->transition)($plan, 'present')->assertSessionHasErrors('dental');
});

test('accepting records how the patient agreed and files the consent, without starting any treatment', function () {
    $plan = ($this->proposed)();
    ($this->transition)($plan, 'present');

    ($this->transition)($plan, 'accept', ['consent_method' => 'verbal', 'consented_by' => 'Sunita Sharma (mother)'])->assertSessionHasNoErrors();

    $plan->refresh();
    $consent = ConsentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    expect($plan->status)->toBe(TreatmentPlan::ACCEPTED)
        ->and($plan->consent_method)->toBe('verbal')
        ->and($plan->consented_by_name)->toBe('Sunita Sharma (mother)')
        ->and($plan->consent_record_id)->toBe($consent->id)
        ->and($consent->capture_method)->toBe('verbal')
        ->and($consent->consent_type)->toBe('dental_treatment')
        // Approval is not the start of treatment: nothing is in progress, nothing is done.
        ->and($plan->records()->pluck('status')->map->value->unique()->all())->toBe(['planned'])
        ->and($plan->records()->whereNotNull('started_at')->count())->toBe(0);
});

test('an acceptance with no consent given is kept as accepted in the visit, with no consent record', function () {
    $plan = ($this->proposed)();

    ($this->transition)($plan, 'accept')->assertSessionHasNoErrors();

    $plan->refresh();
    expect($plan->status)->toBe(TreatmentPlan::ACCEPTED)
        ->and($plan->consent_method)->toBe('chairside')
        ->and($plan->consent_record_id)->toBeNull()
        ->and(ConsentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->count())->toBe(0);

    ($this->transition)(($this->proposed)(), 'accept', ['consent_method' => 'carrier pigeon'])->assertSessionHasErrors('consent_method');
});

test('a treatment is started in the consultation by its doctor, once the patient has accepted, and finishing does not wait for payment', function () {
    $plan = ($this->proposed)();
    $rct = $plan->records()->orderBy('sort_order')->first();
    $start = "/clinic/consultations/{$this->encounter->id}/dental/plans/{$plan->id}/items/{$rct->id}/start";

    ($this->asDoctor)()->post($start)->assertSessionHasErrors(['dental' => 'The patient must accept the plan before a treatment is started.']);

    app(DentalRecord::class)->acceptPlan($plan);
    ($this->asDoctor)()->post($start)->assertSessionHasNoErrors();

    $rct->refresh();
    expect($rct->status)->toBe(TreatmentStatus::Started)
        ->and($rct->started_at)->not->toBeNull()
        ->and($rct->started_by)->toBe($this->me->id)
        ->and($rct->tooth_number)->toBe('36')
        ->and($plan->fresh()->status)->toBe(TreatmentPlan::ACTIVE);
    $event = PatientTimelineEvent::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('event_type', 'treatment_started')->sole();
    expect($event->context['encounter_id'])->toBe($this->encounter->id)->and($event->context['doctor'])->toBe('Dr. Me');

    ($this->asDoctor)()->post($start)->assertSessionHasErrors(['dental' => 'This treatment is already in progress.']);

    // Nothing was billed or paid, and the treatment can still be completed: payment is not a condition of the clinical work.
    app(DentalRecord::class)->completeItem($plan, $rct, $this->encounter, $this->me, 'root_canal');
    expect($rct->fresh()->status)->toBe(TreatmentStatus::Completed)->and($rct->fresh()->started_at)->not->toBeNull();
});

test('a plan referred elsewhere closes what was still to do and keeps what was done', function () {
    $plan = ($this->proposed)();
    $dental = app(DentalRecord::class);
    $dental->acceptPlan($plan);
    $dental->completeItem($plan, $plan->records()->orderBy('sort_order')->first(), $this->encounter, $this->me, 'root_canal');

    ($this->transition)($plan, 'refer', ['reason' => 'Needs an implant surgeon'])->assertSessionHasErrors('referred_to');
    ($this->transition)($plan, 'refer', ['referred_to' => 'Dr. Mehta, City Dental Hospital', 'reason' => 'Needs an implant surgeon'])->assertSessionHasNoErrors();

    $plan->refresh();
    expect($plan->status)->toBe(TreatmentPlan::REFERRED)
        ->and($plan->referred_to)->toBe('Dr. Mehta, City Dental Hospital')
        ->and($plan->referred_at)->not->toBeNull()
        ->and($plan->status_reason)->toBe('Needs an implant surgeon')
        ->and($plan->records()->orderBy('sort_order')->get()->map(fn ($item) => $item->status->value)->all())->toBe(['completed', 'aborted']);

    // A referred plan is closed: nothing more is started or accepted on it.
    ($this->transition)($plan, 'accept')->assertSessionHasErrors('dental');
});

test('the patient\'s record shows where a plan stands, how it was approved and each treatment\'s details', function () {
    $plan = ($this->proposed)(['priority' => 'high', 'expected_duration' => '3 visits', 'remarks' => 'Anxious patient', 'diagnosis_id' => $this->diagnosis->id]);
    ($this->transition)($plan, 'present');

    $url = "/clinic/patients/{$this->patient->id}/360/dental";
    $payload = ($this->asDoctor)()->getJson($url)->assertOk();
    $payload->assertJsonPath('plans.0.status', 'presented')
        ->assertJsonPath('plans.0.consent', null)
        ->assertJsonPath('plans.0.actions.accept_url', route('clinic.patients.dental.plans.transition', [$this->patient->id, $plan->id, 'accept']))
        ->assertJsonPath('plans.0.actions.present_url', null)
        ->assertJsonPath('plans.0.items.0.priority', 'high')
        ->assertJsonPath('plans.0.items.0.duration', '3 visits')
        ->assertJsonPath('plans.0.items.0.remarks', 'Anxious patient')
        ->assertJsonPath('plans.0.items.0.diagnosis', 'Irreversible pulpitis');

    ($this->transition)($plan, 'accept', ['consent_method' => 'written']);
    ($this->asDoctor)()->getJson($url)->assertJsonPath('plans.0.status', 'accepted')
        ->assertJsonPath('plans.0.consent.method', 'written')->assertJsonPath('plans.0.consent.type', 'dental_treatment')->assertJsonPath('plans.0.consent.withdrawn', false)
        ->assertJsonPath('plans.0.actions.refer_url', route('clinic.patients.dental.plans.transition', [$this->patient->id, $plan->id, 'refer']));
});

test('finishing a visit keeps what the doctor wrote on each treatment, and links the diagnosis by its words', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain, lower left', 'diagnosis' => 'Irreversible pulpitis'],
        'work' => [[
            'procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => false, 'visits' => 3,
            'priority' => 'urgent', 'duration' => 'about 3 weeks', 'remarks' => 'Crown to follow', 'diagnosis' => 'Irreversible pulpitis',
        ]],
    ])->assertSessionHasNoErrors();

    $item = TreatmentPlan::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole()->records()->sole();
    expect($item->priority)->toBe('urgent')
        ->and($item->expected_duration)->toBe('about 3 weeks')
        ->and($item->remarks)->toBe('Crown to follow')
        ->and($item->sittings_total)->toBe(3)
        ->and($item->diagnosis->description)->toBe('Irreversible pulpitis')
        ->and($item->diagnosis->patient_id)->toBe($this->patient->id)
        // Only planned, not done: the plan waits for the patient's answer instead of being taken as accepted.
        ->and($item->plan->status)->toBe(TreatmentPlan::PROPOSED)
        ->and($item->plan->accepted_at)->toBeNull()
        ->and($item->status)->toBe(TreatmentStatus::Proposed);
});
