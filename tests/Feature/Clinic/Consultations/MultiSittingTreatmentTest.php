<?php

use App\ClinicRole;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedurePrice;
use App\Models\PatientDentalChart;
use App\Models\PatientProcedure;
use App\Models\PatientTimelineEvent;
use App\Models\PatientToothStatusHistory;
use App\Models\Prescription;
use App\Models\TreatmentPlan;
use App\Models\TreatmentRecord;
use App\Services\Clinical\EncounterWorkspace;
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
    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
    $this->rct = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'RCT', 'name' => 'Root canal treatment', 'category' => 'Endodontic', 'is_active' => true, 'metadata' => ['sittings' => ['visits' => 2, 'step' => 5, 'stages' => ['Open and clean', 'Fill and seal']]]]);
    ClinicalProcedurePrice::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'clinical_procedure_id' => $this->rct->id, 'price' => 6000, 'is_available' => true]);

    $this->newVisit = fn () => app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    $this->visit = fn ($encounter, array $row) => ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/dental/finish", ['consultation' => ['complaint' => 'Root canal'], 'work' => [$row]]);
    /** Both sittings of a two-sitting root canal on tooth 36, each in its own visit. */
    $this->bothSittings = function () {
        ($this->visit)(($this->newVisit)(), ['procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => true, 'visits' => 2, 'sitting_note' => 'Canals cleaned'])->assertSessionHasNoErrors();
        $item = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
        ($this->visit)(($this->newVisit)(), ['id' => $item->id, 'done' => true, 'visits' => 2, 'sitting_note' => 'Canals filled'])->assertSessionHasNoErrors();

        return $item->fresh();
    };
    $this->signOff = fn ($encounter, TreatmentRecord $item, array $body = []) => ($this->asDoctor)()->post(
        "/clinic/consultations/{$encounter->id}/dental/plans/{$item->treatment_plan_id}/items/{$item->id}/finish",
        ['final_notes' => 'Obturation good, patient comfortable', 'outcome' => 'as_planned', 'signed_off' => true, ...$body],
    );
});

test('a sitting is a record of its own: the doctor, the materials, what the next sitting is for and what the patient is told', function () {
    $first = ($this->newVisit)();
    ($this->visit)($first, [
        'procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => true, 'visits' => 2, 'sitting_note' => 'Canals cleaned',
        'materials' => 'Sodium hypochlorite, calcium hydroxide dressing', 'next_plan' => 'Obturate and seal the canals', 'next_instructions' => 'No chewing on the left for two days',
    ])->assertSessionHasNoErrors();

    $sitting = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole()->sittings()->sole();
    expect($sitting->doctor_id)->toBe($this->me->id)
        ->and($sitting->encounter_id)->toBe($first->id)
        ->and($sitting->stage)->toBe('Open and clean')
        ->and($sitting->note)->toBe('Canals cleaned')
        ->and($sitting->materials)->toBe('Sodium hypochlorite, calcium hydroxide dressing')
        ->and($sitting->next_plan)->toBe('Obturate and seal the canals')
        ->and($sitting->next_instructions)->toBe('No chewing on the left for two days');

    // The next sitting opens with the last one's record in front of the doctor.
    $second = ($this->newVisit)();
    ($this->asDoctor)()->get("/clinic/consultations/{$second->id}")->assertInertia(function (Assert $page) {
        $continuing = $page->toArray()['props']['dental']['continuing'][0];
        expect($continuing['last_note'])->toBe('Canals cleaned')
            ->and($continuing['last_materials'])->toBe('Sodium hypochlorite, calcium hydroxide dressing')
            ->and($continuing['last_plan'])->toBe('Obturate and seal the canals')
            ->and($continuing['last_instructions'])->toBe('No chewing on the left for two days')
            ->and($continuing['all_done'])->toBeFalse()
            ->and($continuing['finish_url'])->toBeNull();
    });
});

test('the date the patient is due back is kept on the sitting once the next visit is booked', function () {
    $first = ($this->newVisit)();
    $slot = null;
    ($this->asDoctor)()->get("/clinic/consultations/{$first->id}")->assertInertia(function (Assert $page) use (&$slot) {
        $day = collect($page->toArray()['props']['dental']['booking']['days'])->first(fn ($day) => $day['date'] > '2026-10-02' && $day['times'] !== []);
        $slot = ['date' => $day['date'], 'time' => $day['times'][0], 'step' => 5, 'count' => 1];
    });

    ($this->asDoctor)()->post("/clinic/consultations/{$first->id}/dental/finish", [
        'consultation' => ['complaint' => 'Root canal'],
        'work' => [['procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => true, 'visits' => 2]],
        'booking' => $slot,
    ])->assertSessionHasNoErrors();

    $sitting = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole()->sittings()->sole();
    expect($sitting->next_visit_on->toDateString())->toBe($slot['date']);
});

test('the last sitting does not complete the treatment: it waits for the doctor to sign it off', function () {
    $item = ($this->bothSittings)();

    expect($item->status)->toBe(TreatmentStatus::Started)
        ->and($item->sittings()->count())->toBe(2)
        ->and($item->completed_at)->toBeNull()
        ->and($item->signed_off_at)->toBeNull()
        ->and($item->plan->status)->toBe(TreatmentPlan::ACTIVE)
        // Every sitting is billed its share, whether or not the treatment is signed off.
        ->and(round((float) $item->sittings()->sum('charged'), 2))->toBe(6000.0)
        ->and(round((float) PatientProcedure::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sum('charged_amount'), 2))->toBe(6000.0);

    $third = ($this->newVisit)();
    ($this->asDoctor)()->get("/clinic/consultations/{$third->id}")->assertInertia(function (Assert $page) use ($item, $third) {
        $continuing = $page->toArray()['props']['dental']['continuing'][0];
        expect($continuing['all_done'])->toBeTrue()
            ->and($continuing['finish_url'])->toBe(route('clinic.consultations.dental.plans.items.finish', [$third, $item->plan, $item]));
    });
    ($this->asDoctor)()->getJson("/clinic/patients/{$this->patient->id}/360/dental")->assertOk()
        ->assertJsonPath('plans.0.items.0.ready_to_complete', true)
        ->assertJsonPath('plans.0.items.0.sittings_done', 2);
    // The doctor's own Today list says the same: every sitting is done, the sign-off is what is left.
    ($this->asDoctor)()->get('/clinic/consultations')->assertInertia(fn (Assert $page) => $page
        ->where('active_treatments.rows.0.ready_to_complete', true)
        ->where('active_treatments.rows.0.status', 'in_progress'));

    // A third sitting on a treatment whose sittings are all done is refused; signing off is the way to finish it.
    ($this->visit)($third, ['id' => $item->id, 'done' => true, 'visits' => 2])
        ->assertSessionHasErrors(['dental' => "All 2 sittings of {$item->description} are done. Complete the treatment instead of recording another sitting."]);
    expect($item->fresh()->sittings()->count())->toBe(2);
});

test('the doctor signs a treatment off: the final record is kept for good, the tooth is charted and nothing more is billed', function () {
    $item = ($this->bothSittings)();
    $signing = ($this->newVisit)();

    ($this->signOff)($signing, $item, [
        'final_notes' => 'Obturation to the apex, patient comfortable', 'outcome' => 'with_changes', 'post_instructions' => 'Avoid hard food until the crown',
        'follow_up_on' => '2026-10-20', 'resulting_condition' => 'root_canal',
    ])->assertSessionHasNoErrors();

    $item->refresh();
    expect($item->status)->toBe(TreatmentStatus::Completed)
        ->and($item->completed_by)->toBe($this->me->id)
        ->and($item->completed_at)->not->toBeNull()
        ->and($item->signed_off_at)->not->toBeNull()
        ->and($item->outcome)->toBe('with_changes')
        ->and($item->final_notes)->toBe('Obturation to the apex, patient comfortable')
        ->and($item->post_instructions)->toBe('Avoid hard food until the crown')
        ->and($item->follow_up_on->toDateString())->toBe('2026-10-20')
        ->and($item->encounter_id)->toBe($signing->id)
        ->and($item->plan->fresh()->status)->toBe(TreatmentPlan::COMPLETED)
        // The tooth takes its final condition, with its history tied to this treatment.
        ->and(PatientDentalChart::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('tooth_number', 36)->value('status'))->toBe('root_canal')
        ->and(PatientToothStatusHistory::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('treatment_record_id', $item->id)->where('status', 'root_canal')->count())->toBe(1)
        // Signing off is not another procedure to bill: the two sittings were all that was charged.
        ->and(PatientProcedure::withoutGlobalScopes()->where('patient_id', $this->patient->id)->count())->toBe(2)
        ->and(round((float) PatientProcedure::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sum('charged_amount'), 2))->toBe(6000.0)
        ->and(PatientTimelineEvent::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('event_type', 'treatment_signed_off')->count())->toBe(1);

    // The sign-off is part of the patient's record, with each sitting, and carries no amounts.
    $payload = ($this->asDoctor)()->getJson("/clinic/patients/{$this->patient->id}/360/dental")->assertOk()
        ->assertJsonPath('plans.0.items.0.completion.outcome', 'with_changes')
        ->assertJsonPath('plans.0.items.0.completion.doctor', 'Dr. Me')
        ->assertJsonPath('plans.0.items.0.completion.follow_up_on', '2026-10-20')
        ->assertJsonPath('plans.0.items.0.sitting_log.0.stage', 'Open and clean')
        ->assertJsonPath('plans.0.items.0.sitting_log.1.stage', 'Fill and seal')
        ->assertJsonPath('plans.0.items.0.sitting_log.1.doctor', 'Dr. Me');
    expect($payload->json('plans.0.items.0.sitting_log.0'))->not->toHaveKey('charged');

    // A signed-off treatment is no longer an open case on the doctor's Today list.
    ($this->asDoctor)()->get('/clinic/consultations')->assertInertia(fn (Assert $page) => $page->where('active_treatments.total', 0));

    // Once closed, the treatment cannot be signed off again.
    ($this->signOff)(($this->newVisit)(), $item)->assertSessionHasErrors(['dental' => 'This treatment is already closed.']);
});

test('a treatment is signed off only with its final notes, an outcome and the doctor\'s sign-off, once every sitting is done', function () {
    $item = ($this->bothSittings)();
    $signing = ($this->newVisit)();

    ($this->signOff)($signing, $item, ['final_notes' => ''])->assertSessionHasErrors('final_notes');
    ($this->signOff)($signing, $item, ['outcome' => 'perfect'])->assertSessionHasErrors('outcome');
    ($this->signOff)($signing, $item, ['signed_off' => false])->assertSessionHasErrors('signed_off');
    ($this->signOff)($signing, $item, ['follow_up_on' => '2026-09-01'])->assertSessionHasErrors('follow_up_on');
    expect($item->fresh()->status)->toBe(TreatmentStatus::Started);

    // One sitting short: the second is still to do.
    $short = TreatmentRecord::withoutGlobalScopes()->whereKey($item->id)->first();
    $short->sittings()->where('number', 2)->delete();
    ($this->signOff)($signing, $short)->assertSessionHasErrors(['dental' => '1 sitting is still to do before this treatment can be completed.']);
    expect($item->fresh()->status)->toBe(TreatmentStatus::Started);
});

test('the last sitting can be signed off in the same visit, and a sign-off that is refused saves nothing of the visit', function () {
    ($this->visit)(($this->newVisit)(), ['procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => true, 'visits' => 2])->assertSessionHasNoErrors();
    $item = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    $second = ($this->newVisit)();

    // Not signed: the whole visit is refused, so the sitting is not half-recorded.
    ($this->visit)($second, ['id' => $item->id, 'done' => true, 'visits' => 2, 'complete' => ['final_notes' => 'All done', 'outcome' => 'as_planned', 'signed_off' => false]])
        ->assertSessionHasErrors('dental');
    expect($item->fresh()->sittings()->count())->toBe(1)->and($second->fresh()->isFinalized())->toBeFalse();

    ($this->visit)($second, [
        'id' => $item->id, 'done' => true, 'visits' => 2, 'sitting_note' => 'Canals filled', 'condition' => 'root_canal',
        'complete' => ['final_notes' => 'All done, patient comfortable', 'outcome' => 'as_planned', 'post_instructions' => 'Crown in two weeks', 'signed_off' => true],
    ])->assertSessionHasNoErrors();

    $item->refresh();
    expect($item->status)->toBe(TreatmentStatus::Completed)
        ->and($item->sittings()->count())->toBe(2)
        ->and($item->completed_by)->toBe($this->me->id)
        ->and($item->post_instructions)->toBe('Crown in two weeks')
        ->and(PatientToothStatusHistory::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('treatment_record_id', $item->id)->where('status', 'root_canal')->count())->toBe(1)
        ->and(round((float) PatientProcedure::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sum('charged_amount'), 2))->toBe(6000.0);
});

test('a sitting that leaves the tooth in a new condition charts it, without closing the treatment', function () {
    ($this->visit)(($this->newVisit)(), ['procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => true, 'visits' => 2, 'condition' => 'root_canal'])->assertSessionHasNoErrors();

    $item = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    expect($item->status)->toBe(TreatmentStatus::Started)
        ->and(PatientDentalChart::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('tooth_number', 36)->value('status'))->toBe('root_canal')
        ->and(PatientToothStatusHistory::withoutGlobalScopes()->where('treatment_record_id', $item->id)->count())->toBe(1);
});

test('another doctor with no part in the visit cannot sign a treatment off', function () {
    $item = ($this->bothSittings)();
    $signing = ($this->newVisit)();
    [$otherUser, $otherSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->f->doctor('Dr. Other', $otherUser);

    $this->actingAs($otherUser)->withSession($otherSession)
        ->post("/clinic/consultations/{$signing->id}/dental/plans/{$item->treatment_plan_id}/items/{$item->id}/finish", ['final_notes' => 'Done', 'outcome' => 'as_planned', 'signed_off' => true])
        ->assertForbidden();
    expect($item->fresh()->status)->toBe(TreatmentStatus::Started);
});

test('each sitting shows what its own visit charted on the tooth and prescribed', function () {
    $visit = ($this->newVisit)();
    ($this->asDoctor)()->post("/clinic/consultations/{$visit->id}/dental/finish", [
        'consultation' => ['complaint' => 'Pain'],
        'findings' => [['tooth' => 36, 'condition' => 'caries', 'surfaces' => ['O']]],
        'work' => [['procedure_id' => $this->rct->id, 'tooth' => 36, 'done' => true, 'visits' => 2]],
        'prescription' => ['items' => [['drug_name' => 'Amoxicillin', 'dosage' => '1 capsule', 'frequency' => 'Twice a day', 'duration' => '5 days']]],
    ])->assertSessionHasNoErrors();

    $sitting = ($this->asDoctor)()->getJson("/clinic/patients/{$this->patient->id}/360/dental")->assertOk()->json('plans.0.items.0.sitting_log.0');
    $rx = Prescription::withoutGlobalScopes()->where('encounter_id', $visit->id)->sole();

    expect(collect($sitting['chart'])->pluck('surfaces')->flatten()->all())->toContain('O')
        ->and($sitting['prescriptions'])->toBe([['number' => $rx->prescription_number, 'print_url' => route('clinic.prescriptions.print', $rx)]]);
});
