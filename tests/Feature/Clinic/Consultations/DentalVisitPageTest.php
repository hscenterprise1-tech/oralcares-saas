<?php

use App\ClinicRole;
use App\Models\Appointment;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedurePrice;
use App\Models\PatientClinicalEntry;
use App\Models\PatientDentalChart;
use App\Models\PatientFollowUp;
use App\Models\PatientProcedure;
use App\Models\PatientTreatment;
use App\Models\Prescription;
use App\Models\TreatmentPlan;
use App\Models\TreatmentRecord;
use App\Models\TreatmentRecordSitting;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\Clinical\PrescriptionAllergyCheck;
use App\Services\Patient\PatientAutomation;
use App\TreatmentStatus;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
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
});

test('a dental visit opens the dental workspace with the chart, services and history', function () {
    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ClinicPortal/Consultations/Dental')
            ->where('can_edit', true)
            ->has('dental.services', 2)
            ->has('dental.complaints')
            ->where('dental.finished', false));

    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}?record=1")
        ->assertInertia(fn (Assert $page) => $page->component('ClinicPortal/Consultations/Workspace'));
});

test('finishing charts the findings, does today\'s work, plans the rest and signs the visit', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain, lower left', 'diagnosis' => 'Irreversible pulpitis'],
        'findings' => [['tooth' => 36, 'condition' => 'caries', 'surfaces' => ['O']]],
        'work' => [
            ['procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => true, 'condition' => 'root_canal'],
            ['procedure_id' => $this->filling->id, 'tooth' => 37, 'surfaces' => ['O'], 'done' => false],
        ],
    ])->assertSessionHasNoErrors();

    $plan = TreatmentPlan::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    $records = $plan->records()->orderBy('sort_order')->get();

    expect($records[0]->status)->toBe(TreatmentStatus::Completed)
        ->and($records[1]->status)->toBe(TreatmentStatus::Planned)
        ->and(PatientProcedure::withoutGlobalScopes()->where('encounter_id', $this->encounter->id)->count())->toBe(1)
        ->and(PatientDentalChart::withoutGlobalScopes()->where('patient_id', $this->patient->id)->pluck('tooth_number')->all())->toContain(36)
        ->and($this->encounter->fresh()->isFinalized())->toBeTrue()
        ->and($this->encounter->fresh()->chief_complaint)->toBe('Pain, lower left');
});

test('a planned item from an earlier visit is done in place, without a second plan', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/plans", [
        'title' => 'Restore', 'items' => [['clinical_procedure_id' => $this->filling->id, 'tooth_number' => 37, 'surfaces' => ['O']]],
    ])->assertSessionHasNoErrors();
    $item = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();

    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Recall'],
        'work' => [['id' => $item->id, 'done' => true]],
    ])->assertSessionHasNoErrors();

    expect(TreatmentPlan::withoutGlobalScopes()->where('patient_id', $this->patient->id)->count())->toBe(1)
        ->and($item->fresh()->status)->toBe(TreatmentStatus::Completed);
});

test('an empty visit is refused and nothing is signed', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [])
        ->assertSessionHasErrors(['dental']);

    expect($this->encounter->fresh()->isFinalized())->toBeFalse();
});

test('a service that takes several sittings says so, in the list and on the plan', function () {
    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")->assertInertia(function (Assert $page) {
        $services = collect($page->toArray()['props']['dental']['services'])->keyBy('code');
        expect($services['RCT']['visits'])->toBe(3)->and($services['RCT']['step'])->toBe(5)->and($services['FIL']['visits'])->toBe(1);
    });
});

test('the next visits are booked at one time, every few days, when the visit is finished', function () {
    $slot = null;
    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")->assertInertia(function (Assert $page) use (&$slot) {
        $day = collect($page->toArray()['props']['dental']['booking']['days'])->first(fn ($day) => $day['times'] !== []);
        $slot = ['date' => $day['date'], 'time' => $day['times'][0]];
    });

    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Root canal, visit 1'],
        'work' => [['procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => false]],
        'booking' => [...$slot, 'step' => 5, 'count' => 3],
    ])->assertSessionHasNoErrors();

    $dates = Appointment::withoutGlobalScopes()->where('patient_id', $this->patient->id)->orderBy('scheduled_at')->get()
        ->map(fn (Appointment $a) => $a->scheduled_at->format('Y-m-d H:i'))->all();

    expect($dates)->toHaveCount(3)
        ->and($dates[0])->toBe($slot['date'].' '.$slot['time'])
        ->and(CarbonImmutable::parse($dates[0])->diffInDays(CarbonImmutable::parse($dates[1])))->toBeGreaterThanOrEqual(5);
});

test('finishing the last treatment of a plan books the six-month recall', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Filling'],
        'work' => [['procedure_id' => $this->filling->id, 'tooth' => 37, 'surfaces' => ['O'], 'done' => true]],
    ])->assertSessionHasNoErrors();

    $recall = PatientFollowUp::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('reason', PatientAutomation::RECALL_REASON)->sole();

    expect($recall->due_on->toDateString())->toBe('2027-04-02');
});

test('a plan left open books no recall yet', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Filling'],
        'work' => [['procedure_id' => $this->filling->id, 'tooth' => 37, 'surfaces' => ['O'], 'done' => false]],
    ])->assertSessionHasNoErrors();

    expect(PatientFollowUp::withoutGlobalScopes()->where('patient_id', $this->patient->id)->count())->toBe(0);
});

test('a plan prints as an estimate for the dentist and the desk, at its own prices, and never under another patient', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain'],
        'work' => [['procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => false], ['procedure_id' => $this->filling->id, 'tooth' => 37, 'surfaces' => ['O'], 'done' => false]],
    ])->assertSessionHasNoErrors();
    $plan = TreatmentPlan::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    $url = route('clinic.patients.dental.plans.estimate', [$this->patient->id, $plan->id]);

    ($this->asDoctor)()->get($url)->assertOk()->assertSee('TREATMENT ESTIMATE')->assertSee('Root canal treatment')->assertSee('Composite filling')->assertSee('To be confirmed');

    [$desk, $deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->actingAs($desk)->withSession($deskSession)->get($url)->assertOk();

    $other = $this->f->patient('Meera', 'Iyer');
    ($this->asDoctor)()->get(route('clinic.patients.dental.plans.estimate', [$other->id, $plan->id]))->assertNotFound();
});

test('the dental visit page carries the patient\'s root canal, implant, braces and lab work, with the address that saves each', function () {
    $id = $this->encounter->id;
    ($this->asDoctor)()->post("/clinic/consultations/{$id}/dental/endodontic", ['tooth_number' => 36, 'stage' => 'access', 'pulp_status' => 'necrotic', 'canals' => [['name' => 'MB', 'working_length' => 19.5]]])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("/clinic/consultations/{$id}/dental/implants", ['tooth_number' => 46, 'status' => 'planned', 'system' => 'Nobel'])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("/clinic/consultations/{$id}/dental/orthodontic", ['appliance' => 'fixed_metal', 'phase' => 'levelling', 'bracketed_teeth' => [13, 12]])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("/clinic/consultations/{$id}/dental/lab", ['teeth' => [36], 'restoration' => 'Zirconia crown'])->assertSessionHasNoErrors();

    ($this->asDoctor)()->get("/clinic/consultations/{$id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('dental.specialty.can_write', true)
        ->where('dental.specialty.endodontic.0.tooth', 36)
        ->where('dental.specialty.endodontic.0.canals.0.name', 'MB')
        ->where('dental.specialty.endodontic.0.url', fn ($url) => str_contains($url, "/clinic/consultations/{$id}/dental/endodontic/"))
        ->where('dental.specialty.implants.0.system', 'Nobel')
        ->where('dental.specialty.ortho.case.phase', 'levelling')
        ->where('dental.specialty.ortho.case.bracketed_teeth', [12, 13])
        ->where('dental.specialty.lab.0.restoration', 'Zirconia crown')
        ->where('dental.specialty.lab.0.status', 'draft')
        ->where('dental.specialty.lab.0.steps', fn ($steps) => collect($steps)->pluck('step')->contains('send'))
        ->has('dental.specialty.vocab.endodontic.stages')
        ->where('dental.specialty.links.lab', fn ($url) => str_ends_with($url, "/clinic/consultations/{$id}/dental/lab")));
});

test('once the visit is signed the specialty records can be read but not written from the page', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", ['consultation' => ['complaint' => 'Checkup'], 'work' => []])->assertSessionHasNoErrors();

    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")->assertInertia(fn (Assert $page) => $page->where('dental.specialty.can_write', false));
});

test('the visit summary prints what the patient takes home: complaint, diagnosis, work done, advice', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain, lower left', 'diagnosis' => 'Irreversible pulpitis', 'advice' => 'Avoid chewing on the left for two days.'],
        'work' => [['procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => true]],
    ])->assertSessionHasNoErrors();

    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}/dental/summary")->assertOk()
        ->assertSee('Dental visit summary')->assertSee('Rahul Sharma')->assertSee('Pain, lower left')->assertSee('Irreversible pulpitis')
        ->assertSee('Root canal treatment')->assertSee('tooth 36')->assertSee('Avoid chewing on the left for two days.');

    [$billing, $session] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    $this->actingAs($billing)->withSession($session)->get("/clinic/consultations/{$this->encounter->id}/dental/summary")->assertForbidden();
});

test('the visit screen carries the patient\'s allergy and what is usually done for a finding', function () {
    PatientClinicalEntry::withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'kind' => 'allergy', 'label' => 'Penicillin', 'severity' => 'high', 'status' => PatientClinicalEntry::ACTIVE, 'source' => 'clinical', 'recorded_at' => now(), 'dedupe_key' => 'allergy:penicillin']);

    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('dental.alerts.0', ['kind' => 'allergy', 'label' => 'Penicillin'])
            ->where('dental.rx.can_prescribe', true)
            ->where('dental.rx.allergy.status', 'documented')
            ->where('dental.suggestions.caries.services.0', 'filling'));
});

test('a prescription written on the visit screen is issued with the visit', function () {
    $line = ['drug_name' => 'Amoxicillin 500 mg', 'dosage' => '1 capsule', 'frequency' => 'Three times a day', 'duration' => '5 days'];

    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain'],
        'prescription' => ['items' => [$line]],
    ])->assertSessionHasNoErrors();

    $prescription = Prescription::withoutGlobalScopes()->where('encounter_id', $this->encounter->id)->sole();
    expect($prescription->status)->toBe(Prescription::FINALIZED)
        ->and($prescription->items()->count())->toBe(1)
        ->and($this->encounter->fresh()->isFinalized())->toBeTrue();
});

test('with a documented allergy the prescription is refused until the allergy list is reviewed, and nothing is signed', function () {
    PatientClinicalEntry::withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'kind' => 'allergy', 'label' => 'Penicillin', 'severity' => 'high', 'status' => PatientClinicalEntry::ACTIVE, 'source' => 'clinical', 'recorded_at' => now(), 'dedupe_key' => 'allergy:penicillin']);
    $body = ['consultation' => ['complaint' => 'Pain'], 'prescription' => ['items' => [['drug_name' => 'Amoxicillin 500 mg', 'dosage' => '1', 'frequency' => 'Three times a day', 'duration' => '5 days']]]];

    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", $body)->assertSessionHasErrors('dental');
    expect($this->encounter->fresh()->isFinalized())->toBeFalse()
        ->and(Prescription::withoutGlobalScopes()->where('encounter_id', $this->encounter->id)->count())->toBe(0);

    $fingerprint = app(PrescriptionAllergyCheck::class)->stateFor($this->patient)['fingerprint'];
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [...$body, 'prescription' => [...$body['prescription'], 'allergy_fingerprint' => $fingerprint]])->assertSessionHasNoErrors();
    expect($this->encounter->fresh()->isFinalized())->toBeTrue();
});

test('every one-tap prescription template fits what a prescription line can hold, and can be issued', function () {
    foreach (config('clinic_dental.prescription_templates') as $template) {
        foreach ($template['lines'] as $line) {
            expect(strlen($line['drug_name']))->toBeLessThanOrEqual(150)
                ->and(strlen($line['dosage']))->toBeLessThanOrEqual(60)
                ->and(strlen($line['frequency']))->toBeLessThanOrEqual(30)
                ->and(strlen($line['duration']))->toBeLessThanOrEqual(40);
        }
    }

    // The same lines go through the real finish, which also files each medicine in the clinic's formulary.
    $lines = collect(config('clinic_dental.prescription_templates'))->flatMap(fn (array $template) => $template['lines'])->unique('drug_name')->values()->all();
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", ['consultation' => ['complaint' => 'Pain'], 'prescription' => ['items' => $lines]])
        ->assertSessionHasNoErrors();
    expect(Prescription::withoutGlobalScopes()->where('encounter_id', $this->encounter->id)->sole()->items()->count())->toBe(count($lines));
});

test('a root canal done over three visits is billed in three shares, resumes at the right stage and closes on the last', function () {
    ClinicalProcedurePrice::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'clinical_procedure_id' => $this->rct->id, 'price' => 6500, 'is_available' => true]);

    $visit = function (array $row, $encounter) {
        ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/dental/finish", ['consultation' => ['complaint' => 'Root canal'], 'work' => [$row]])->assertSessionHasNoErrors();
    };

    $visit(['procedure_id' => $this->rct->id, 'tooth' => 46, 'done' => true, 'visits' => 3, 'sitting_note' => 'Canals located'], $this->encounter);
    $item = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    expect($item->status)->toBe(TreatmentStatus::Started)->and($item->sittings_total)->toBe(3)->and($item->sittings()->count())->toBe(1);
    $listed = PatientTreatment::withoutGlobalScopes()->where('legacy_treatment_record_id', $item->id)->sole();
    expect($listed->stages_total)->toBe(3)->and($listed->stages_completed)->toBe(1);

    $second = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    ($this->asDoctor)()->get("/clinic/consultations/{$second->id}")->assertInertia(function (Assert $page) {
        $continuing = $page->toArray()['props']['dental']['continuing'];
        expect($continuing)->toHaveCount(1)->and($continuing[0]['next_stage'])->toBe('Cleaning and dressing')->and($continuing[0]['sittings_done'])->toBe(1)
            ->and($continuing[0]['last_note'])->toBe('Canals located')->and(array_column($continuing[0]['stages'], 'state'))->toBe(['done', 'next', 'later']);
    });
    $visit(['id' => $item->id, 'done' => true, 'visits' => 3], $second);
    expect($item->fresh()->status)->toBe(TreatmentStatus::Started);

    $third = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    $visit(['id' => $item->id, 'done' => true, 'visits' => 3, 'condition' => 'root_canal'], $third);

    $sittings = $item->fresh()->sittings;
    expect($item->fresh()->status)->toBe(TreatmentStatus::Completed)
        ->and($sittings->pluck('stage')->all())->toBe(['Access opening and cleaning', 'Cleaning and dressing', 'Obturation'])
        ->and(round((float) $sittings->sum('charged'), 2))->toBe(6500.0)
        ->and(round((float) PatientProcedure::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sum('charged_amount'), 2))->toBe(6500.0)
        ->and(PatientDentalChart::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('tooth_number', 46)->value('status'))->toBe('root_canal');
});

test('a service the clinic gave its own named visits shows and records those names', function () {
    $this->rct->forceFill(['metadata' => ['sittings' => ['visits' => 2, 'step' => 4, 'stages' => ['Open and clean', 'Fill and seal']]]])->save();

    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Root canal'],
        'work' => [['procedure_id' => $this->rct->id, 'tooth' => 46, 'done' => true, 'visits' => 2]],
    ])->assertSessionHasNoErrors();

    $item = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    expect($item->sittings()->pluck('stage')->all())->toBe(['Open and clean']);

    $second = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    ($this->asDoctor)()->get("/clinic/consultations/{$second->id}")->assertInertia(function (Assert $page) {
        $continuing = $page->toArray()['props']['dental']['continuing'];
        expect($continuing[0]['next_stage'])->toBe('Fill and seal')->and(array_column($continuing[0]['stages'], 'name'))->toBe(['Open and clean', 'Fill and seal']);
    });
});

test('naming the visits of a service sets its number of visits and drops blank names', function () {
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);

    $this->actingAs($admin)->withSession($session)->putJson(route('admin.catalog.procedures.update', $this->rct->id, false), [
        'code' => $this->rct->code, 'name' => $this->rct->name,
        'sittings' => ['visits' => 9, 'step' => 5, 'stages' => ['Clean', '  ', 'Fill']],
    ])->assertSuccessful();

    expect($this->rct->fresh()->metadata['sittings'])->toBe(['visits' => 2, 'step' => 5, 'stages' => ['Clean', 'Fill']]);
});

test('a treatment of one visit is still done and billed in one go, even when the screen sends a visit count of one', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Filling'],
        'work' => [['procedure_id' => $this->filling->id, 'tooth' => 37, 'surfaces' => ['O'], 'done' => true, 'visits' => 1]],
    ])->assertSessionHasNoErrors();

    $item = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    expect($item->status)->toBe(TreatmentStatus::Completed)->and($item->sittings()->count())->toBe(0)->and($item->sittings_total)->toBeNull();
});

test('what the dentist has typed is kept on the server, comes back on another screen and is cleared when the visit is signed', function () {
    $draft = ['complaintText' => 'Pain, lower left', 'advice' => 'Soft food for two days'];

    ($this->asDoctor)()->putJson("/clinic/consultations/{$this->encounter->id}/dental/draft", ['draft' => $draft])
        ->assertOk()->assertJson(['saved' => true]);

    expect($this->encounter->fresh()->workspace_draft)->toBe($draft);

    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")
        ->assertInertia(fn (Assert $page) => $page->where('draft.complaintText', 'Pain, lower left')->where('links.draft', fn ($url) => str_ends_with($url, "/consultations/{$this->encounter->id}/dental/draft")));

    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", ['consultation' => ['complaint' => 'Pain, lower left']])
        ->assertSessionHasNoErrors();

    expect($this->encounter->fresh()->workspace_draft)->toBeNull();
    ($this->asDoctor)()->putJson("/clinic/consultations/{$this->encounter->id}/dental/draft", ['draft' => $draft])->assertForbidden();
});

test('a draft from someone who cannot write dental notes is refused', function () {
    [$reception, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);

    $this->actingAs($reception)->withSession($session)
        ->putJson("/clinic/consultations/{$this->encounter->id}/dental/draft", ['draft' => ['advice' => 'x']])
        ->assertForbidden();
    expect($this->encounter->fresh()->workspace_draft)->toBeNull();
});

test('a draft saves while the visit is open, but no draft request can bring data back once it is signed', function () {
    $url = "/clinic/consultations/{$this->encounter->id}/dental/draft";
    $draft = ['complaintText' => 'Pain, lower left', 'advice' => 'Soft food'];

    ($this->asDoctor)()->putJson($url, ['draft' => $draft])->assertOk()->assertJson(['saved' => true]);
    expect($this->encounter->fresh()->workspace_draft)->toBe($draft);

    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain, lower left', 'diagnosis' => 'Pulpitis', 'advice' => 'Soft food'],
        'findings' => [['tooth' => 36, 'condition' => 'caries', 'surfaces' => ['O']]],
    ])->assertSessionHasNoErrors();

    $signed = $this->encounter->fresh();
    expect($signed->isFinalized())->toBeTrue()->and($signed->workspace_draft)->toBeNull();

    // A late request, refused at the door...
    ($this->asDoctor)()->putJson($url, ['draft' => ['advice' => 'LATE']])->assertForbidden();
    // ...and one that was let in while the visit was still open and writes after it was signed: the write refuses it.
    $armed = true;
    ClinicalEncounter::retrieved(function (ClinicalEncounter $loaded) use (&$armed) {
        if ($armed && $loaded->id === $this->encounter->id) {
            $armed = false;
            $loaded->setRawAttributes([...$loaded->getAttributes(), 'finalized_at' => null, 'status' => 'in_progress', 'workspace_draft' => null], true);
        }
    });
    ($this->asDoctor)()->putJson($url, ['draft' => ['advice' => 'LATE']])->assertOk()->assertJson(['saved' => false]);
    expect($armed)->toBeFalse();

    $after = $this->encounter->fresh();
    expect($after->workspace_draft)->toBeNull()
        ->and($after->isFinalized())->toBeTrue()
        ->and($after->chief_complaint)->toBe('Pain, lower left')
        ->and(PatientDentalChart::withoutGlobalScopes()->where('patient_id', $this->patient->id)->pluck('tooth_number')->all())->toContain(36);
});

test('a diagnosis list typed with commas is saved as one diagnosis each, the first as the primary', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain', 'diagnosis' => 'Dental caries, Dental abscess,  Dental caries'],
    ])->assertSessionHasNoErrors();

    $rows = $this->encounter->diagnoses()->withoutGlobalScopes()->orderBy('id')->get();

    expect($rows->pluck('description')->all())->toBe(['Dental caries', 'Dental abscess'])
        ->and($rows->pluck('is_primary')->map(fn ($primary) => (bool) $primary)->all())->toBe([true, false]);
});

test('Still to do counts only what is left to bill of a treatment already billed in sittings', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/plans", [
        'title' => 'Crown', 'items' => [['clinical_procedure_id' => $this->filling->id, 'tooth_number' => 36, 'surfaces' => ['O']]],
    ])->assertSessionHasNoErrors();
    $item = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    $item->update(['price' => 9000, 'sittings_total' => 2]);
    TreatmentRecordSitting::query()->create(['clinic_id' => $item->clinic_id, 'treatment_record_id' => $item->id, 'encounter_id' => $this->encounter->id, 'number' => 1, 'stage' => 'Preparation', 'charged' => 4500, 'done_at' => now()]);

    $response = ($this->asDoctor)()->getJson("/clinic/patients/{$this->patient->id}/360/dental")->assertOk();

    expect((float) $response->json('summary.estimate_to_do'))->toBe(4500.0)->and($response->json('summary.items_to_do'))->toBe(1);
});
