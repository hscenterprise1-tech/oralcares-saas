<?php

use App\AppointmentStatus;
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
use App\Services\Dental\DentalRecord;
use App\Services\Patient\PatientAutomation;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Reception\VisitContext;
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

    // What was done today is on a plan accepted in the visit; what was only planned waits on its own plan for the patient's answer.
    $done = TreatmentPlan::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('title', 'like', 'Visit %')->sole();
    $later = TreatmentPlan::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('title', 'like', 'Planned on %')->sole();

    expect($done->status)->toBe(TreatmentPlan::COMPLETED)
        ->and($done->consent_method)->toBe(TreatmentPlan::CHAIRSIDE)
        ->and($done->records()->sole()->status)->toBe(TreatmentStatus::Completed)
        ->and($later->status)->toBe(TreatmentPlan::PROPOSED)
        ->and($later->accepted_at)->toBeNull()
        ->and($later->records()->sole()->status)->toBe(TreatmentStatus::Proposed)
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

    $other = $this->f->patient('Meera', 'Iyer', ['current_practitioner_id' => $this->me->id]);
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

test('the visit screen shows the safety alerts staff recorded, the most severe first, and not removed ones', function () {
    $alert = fn (string $description, string $severity) => $this->patient->alerts()->create(['clinic_id' => $this->f->clinic->id, 'type' => 'manual', 'description' => $description, 'severity' => $severity]);
    $alert('Faints at needles', 'moderate');
    $alert('On blood thinners', 'critical');
    $alert('Old warning', 'critical')->forceFill(['resolved_at' => now()])->save();

    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")
        ->assertInertia(fn (Assert $page) => $page->where('dental.alerts', [
            ['kind' => 'alert', 'label' => 'On blood thinners', 'severity' => 'critical'],
            ['kind' => 'alert', 'label' => 'Faints at needles', 'severity' => 'moderate'],
        ]));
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

test('the next visit shows what was prescribed here lately and what was done last time', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain'],
        'prescription' => ['items' => [['drug_name' => 'Amoxicillin 500 mg', 'dosage' => '1 capsule', 'frequency' => 'Three times a day', 'duration' => '5 days']]],
    ])->assertSessionHasNoErrors();
    $next = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);

    ($this->asDoctor)()->get("/clinic/consultations/{$next->id}")->assertInertia(fn (Assert $page) => $page
        ->where('dental.medical.record.recent_medicines', ['Amoxicillin 500 mg'])
        ->where('dental.context.previous_visit.complaint', 'Pain')
        ->where('dental.context.previous_visit.work', []));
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

test('a root canal done over three visits is billed in three shares, resumes at the right stage and stays open after the last until it is signed off', function () {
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
    // The last sitting does not close the treatment: the doctor signs it off (MultiSittingTreatmentTest).
    expect($item->fresh()->status)->toBe(TreatmentStatus::Started)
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

test('the workspace tells the doctor who the visit is for: doctor, booking, last visit and open plans, and offers the examination vocabulary', function () {
    $earlier = app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    ($this->asDoctor)()->post("/clinic/consultations/{$earlier->id}/dental/finish", ['consultation' => ['complaint' => 'Sensitivity to cold', 'diagnosis' => 'Dentine hypersensitivity']])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/plans", [
        'title' => 'Restore', 'items' => [['clinical_procedure_id' => $this->filling->id, 'tooth_number' => 37, 'surfaces' => ['O']]],
    ])->assertSessionHasNoErrors();
    $booking = Appointment::create([
        'clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->patient->id, 'practitioner_id' => $this->me->id,
        'scheduled_at' => '2026-10-02 10:30:00', 'duration_minutes' => 30, 'status' => AppointmentStatus::Scheduled, 'appointment_type' => 'follow_up',
    ]);
    $item = app(ReceptionCheckIn::class)->checkIn(
        $this->f->clinic, $this->f->branch, $this->patient, appointment: $booking, doctor: $this->me,
        context: VisitContext::fromInput($this->f->clinic, ['visit_specialty' => 'dental', 'visit_reason' => 'Crown fitting']),
    );
    ($this->asDoctor)()->post("/clinic/consultations/queue/{$item->id}")->assertRedirect();
    $visit = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $this->patient->id)->whereNull('finalized_at')->latest('id')->first();

    ($this->asDoctor)()->get("/clinic/consultations/{$visit->id}")->assertInertia(fn (Assert $page) => $page
        ->where('dental.context.doctor', 'Dr. Me')
        ->where('dental.context.appointment', ['at' => '2026-10-02T10:30:00', 'type' => 'Follow-up'])
        ->where('dental.context.previous_visit.complaint', 'Sensitivity to cold')
        ->where('dental.context.open_plans.0.title', 'Restore')
        ->where('dental.context.open_plans.0.open', 1)
        // The spec's complaints, several at once, with Other.
        ->where('dental.complaints', fn ($rows) => collect($rows)->pluck('label')->intersect(['Tooth pain', 'Sensitivity', 'Swelling', 'Bleeding gums', 'Broken tooth', 'Missing tooth', 'Difficulty chewing', 'Cosmetic concern', 'Other'])->count() === 9)
        ->where('dental.examination.parts', fn ($parts) => collect($parts)->pluck('key')->all() === ['intraoral', 'extraoral', 'mobility', 'caries', 'periodontal', 'soft_tissue', 'restorations', 'other'])
        ->where('dental.examination.saved', [])
        ->where('dental.diagnosis.priorities', fn ($rows) => collect($rows)->pluck('key')->all() === ['urgent', 'high', 'routine', 'elective']));
});

test('finishing keeps the examination by part with its tooth or region, and several diagnoses each with teeth, severity, priority and proposed procedure', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Tooth pain, Swelling', 'findings' => 'Patient anxious', 'advice' => 'Review in a week; soft diet'],
        'examination' => [
            ['part' => 'mobility', 'finding' => 'Mobile', 'tooth' => 36, 'grade' => '2'],
            ['part' => 'soft_tissue', 'finding' => 'Swelling', 'region' => 'Lower left'],
            ['part' => 'caries', 'finding' => 'Deep caries near pulp', 'tooth' => 46],
        ],
        'diagnoses' => [
            ['description' => 'Irreversible pulpitis', 'teeth' => [46], 'severity' => 'severe', 'priority' => 'urgent', 'procedure_id' => $this->rct->id, 'notes' => 'Night pain'],
            ['description' => 'Chronic periodontitis', 'teeth' => [36, 37], 'severity' => 'moderate', 'priority' => 'routine'],
        ],
    ])->assertSessionHasNoErrors();

    $encounter = $this->encounter->fresh();
    $rows = $encounter->diagnoses()->withoutGlobalScopes()->orderBy('id')->get();

    expect($encounter->examination_findings)->toHaveCount(3)
        ->and($encounter->examination_findings[0])->toBe(['part' => 'mobility', 'finding' => 'Mobile', 'tooth' => 36, 'region' => null, 'grade' => '2'])
        ->and($encounter->examination)->toContain("Tooth mobility: Mobile (Grade 2 · up to 1 mm) — tooth 36\nSoft tissue findings: Swelling — Lower left\nCaries: Deep caries near pulp — tooth 46")
        ->and($encounter->examination)->toEndWith('Patient anxious')
        ->and($rows->pluck('description')->all())->toBe(['Irreversible pulpitis', 'Chronic periodontitis'])
        ->and($rows->pluck('is_primary')->map(fn ($primary) => (bool) $primary)->all())->toBe([true, false])
        ->and($rows[0]->details)->toBe(['teeth' => [46], 'severity' => 'severe', 'priority' => 'urgent', 'procedure' => ['id' => $this->rct->id, 'name' => 'Root canal treatment'], 'notes' => 'Night pain'])
        ->and($rows[1]->details)->toBe(['teeth' => [36, 37], 'severity' => 'moderate', 'priority' => 'routine'])
        ->and($encounter->follow_up_note)->toBe('Review in a week; soft diet')
        ->and(app(EncounterWorkspace::class)->signatureIsIntact($encounter))->toBeTrue();

    // The signed visit reads back exactly what was recorded.
    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")->assertInertia(fn (Assert $page) => $page
        ->where('dental.finished', true)
        ->where('dental.consultation.findings', 'Patient anxious')
        ->has('dental.examination.saved', 3)
        ->where('dental.diagnosis.saved.0', ['description' => 'Irreversible pulpitis', 'status' => 'confirmed', 'teeth' => [46], 'severity' => 'severe', 'priority' => 'urgent', 'procedure_id' => $this->rct->id, 'procedure' => 'Root canal treatment', 'notes' => 'Night pain'])
        ->where('dental.diagnosis.saved.1.teeth', [36, 37]));
});

test('what is signed cannot be changed underneath: editing the examination or a diagnosis after signing breaks the signature', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'examination' => [['part' => 'caries', 'finding' => 'Moderate caries', 'tooth' => 46]],
        'diagnoses' => [['description' => 'Dental caries', 'teeth' => [46], 'severity' => 'mild']],
    ])->assertSessionHasNoErrors();
    $workspace = app(EncounterWorkspace::class);
    expect($workspace->signatureIsIntact($this->encounter->fresh()))->toBeTrue();

    $diagnosis = $this->encounter->diagnoses()->withoutGlobalScopes()->sole();
    $diagnosis->forceFill(['details' => ['teeth' => [46], 'severity' => 'severe']])->saveQuietly();
    expect($workspace->signatureIsIntact($this->encounter->fresh()))->toBeFalse();

    $diagnosis->forceFill(['details' => ['teeth' => [46], 'severity' => 'mild']])->saveQuietly();
    expect($workspace->signatureIsIntact($this->encounter->fresh()))->toBeTrue();

    ClinicalEncounter::withoutGlobalScopes()->whereKey($this->encounter->id)->update(['examination_findings' => json_encode([['part' => 'caries', 'finding' => 'Healthy', 'tooth' => 46, 'region' => null, 'grade' => null]])]);
    expect($workspace->signatureIsIntact($this->encounter->fresh()))->toBeFalse();
});

test('a visit signed with a plain diagnosis, as before, still verifies and keeps no structure', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", ['consultation' => ['complaint' => 'Pain', 'diagnosis' => 'Dental caries']])->assertSessionHasNoErrors();

    $encounter = $this->encounter->fresh();

    expect($encounter->examination_findings)->toBeNull()
        ->and($encounter->diagnoses()->withoutGlobalScopes()->sole()->details)->toBeNull()
        ->and(app(EncounterWorkspace::class)->signatureIsIntact($encounter))->toBeTrue();
});

test('the visit tells the screen where a tooth\'s record is, when it was charted, and whether an image may be filed for it', function () {
    app(DentalRecord::class)->recordFinding($this->encounter, 36, 'caries', ['O'], null, $this->me);

    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('links.tooth', url("/clinic/consultations/{$this->encounter->id}/dental/teeth/__TOOTH__"))
        ->where('dental.teeth.0.tooth', 36)
        ->where('dental.teeth.0.at', fn ($at) => str_starts_with((string) $at, '2026-10-02'))
        ->where('attach.url', route('clinic.patients.documents.store', $this->patient->id))
        ->where('attach.types', fn ($types) => collect($types)->pluck('key')->contains('intraoral_photo')));

    // A signed visit takes no more images: there is nothing to attach them to.
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", ['consultation' => ['complaint' => 'Pain']])->assertSessionHasNoErrors();
    ($this->asDoctor)()->get("/clinic/consultations/{$this->encounter->id}")->assertInertia(fn (Assert $page) => $page->where('attach', null));
});

test('a note on a tooth is kept with that finding in the chart and in its history', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain'],
        'findings' => [['tooth' => 36, 'condition' => 'caries', 'surfaces' => ['O', 'D'], 'note' => 'Deep, near the pulp'], ['tooth' => 85, 'condition' => 'caries', 'surfaces' => ['O']]],
    ])->assertSessionHasNoErrors();

    $chart = PatientDentalChart::withoutGlobalScopes()->where('patient_id', $this->patient->id)->orderBy('tooth_number')->get();

    // A child tooth (FDI 85) is charted as readily as an adult one.
    expect($chart->pluck('tooth_number')->all())->toBe([36, 85])
        ->and($chart[0]->notes)->toBe('Deep, near the pulp')
        ->and($chart[0]->surfaces)->toBe(['O', 'D'])
        ->and($chart[1]->notes)->toBeNull();

    ($this->asDoctor)()->getJson("/clinic/consultations/{$this->encounter->id}/dental/teeth/36")->assertOk()->assertJsonPath('data.0.notes', 'Deep, near the pulp');
});

test('an examination part, severity or priority outside the vocabulary, or a finding tied to nothing, is refused', function () {
    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain'],
        'examination' => [['part' => 'bogus', 'finding' => 'x']],
        'diagnoses' => [['description' => 'Caries', 'severity' => 'dire', 'priority' => 'whenever', 'teeth' => [99]]],
    ])->assertSessionHasErrors(['examination.0.part', 'diagnoses.0.severity', 'diagnoses.0.priority', 'diagnoses.0.teeth.0']);

    ($this->asDoctor)()->post("/clinic/consultations/{$this->encounter->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain'],
        'examination' => [['part' => 'caries', 'finding' => 'Deep caries']],
    ])->assertSessionHasErrors(['examination.0.tooth', 'examination.0.region']);

    expect($this->encounter->fresh()->isFinalized())->toBeFalse();
});
