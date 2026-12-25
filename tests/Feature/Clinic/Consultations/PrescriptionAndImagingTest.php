<?php

use App\ClinicRole;
use App\Models\AttachedDocument;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedurePrice;
use App\Models\CompanyFeature;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\PatientClinicalEntry;
use App\Models\PatientTimelineEvent;
use App\Models\Prescription;
use App\Models\SecurityAuditLog;
use App\Models\TreatmentRecord;
use App\Services\Clinical\EncounterWorkspace;
use App\Services\ClinicalPrescriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * Phase 8: what a prescription says (quantity, food, who and when), repeating an earlier one on purpose, and an image's own record
 * (when it was taken, what kind, which visit, what the doctors said).
 */

beforeEach(function () {
    Storage::fake();
    $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    $this->f->clinic->update(['specialties' => ['dental']]);
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'appointments', 'billing', 'xray'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'company_plan_id' => $plan->id]);
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Me', $this->doctorUser);
    $this->patient = $this->f->patient('Rahul', 'Sharma', ['current_practitioner_id' => $this->me->id]);
    $this->actingAs($this->doctorUser);
    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
    $this->newVisit = fn () => app(EncounterWorkspace::class)->startForPatient($this->patient, $this->f->branch, $this->me);
    $this->finish = fn ($encounter, array $body) => ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/dental/finish", ['consultation' => ['complaint' => 'Pain'], ...$body]);
    $this->amoxicillin = ['drug_name' => 'Amoxicillin', 'strength' => '500 mg', 'form' => 'Capsule', 'dosage' => '1 capsule', 'frequency' => 'BD', 'duration' => '5 days', 'quantity' => '10 capsules', 'timing' => 'after_food', 'route' => 'oral', 'instructions' => 'Finish the course'];
    $this->png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $this->upload = fn (array $body) => ($this->asDoctor)()->post("/clinic/patients/{$this->patient->id}/documents", [
        'document' => UploadedFile::fake()->createWithContent('bitewing.png', $this->png), 'document_type' => 'xray', ...$body,
    ]);
    $this->dental = fn () => ($this->asDoctor)()->getJson("/clinic/patients/{$this->patient->id}/360/dental")->assertOk();
});

test('a medicine carries its strength, how much to give and when to take it, and the print says so with the doctor and the allergy position', function () {
    ($this->finish)(($this->newVisit)(), ['prescription' => ['items' => [$this->amoxicillin]]])->assertSessionHasNoErrors();

    $prescription = Prescription::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    $line = $prescription->items()->sole();
    expect($line->strength)->toBe('500 mg')->and($line->form)->toBe('Capsule')->and($line->quantity)->toBe('10 capsules')
        ->and($line->timing)->toBe('after_food')->and($line->route)->toBe('oral');

    ($this->asDoctor)()->get(route('clinic.prescriptions.print', $prescription))->assertOk()
        ->assertSee('10 capsules')->assertSee('After food')->assertSee('Dr. Me')->assertSee('Allergies not recorded for this patient');

    // The Patient 360 list shows the quantity and what was known about allergies when it was signed.
    ($this->asDoctor)()->getJson("/clinic/patients/{$this->patient->id}/360/prescriptions")->assertOk()
        ->assertJsonPath('data.0.items.0.quantity', '10 capsules')
        ->assertJsonPath('data.0.allergy', 'Allergies were not recorded');

    // The food timing must be one of the clinic's choices.
    ($this->finish)(($this->newVisit)(), ['prescription' => ['items' => [[...$this->amoxicillin, 'timing' => 'whenever']]]])->assertSessionHasErrors('prescription.items.0.timing');
});

test('an earlier prescription is offered for repeat; repeating it is recorded and still signed like a new prescription', function () {
    ($this->finish)(($this->newVisit)(), ['prescription' => ['items' => [$this->amoxicillin]]])->assertSessionHasNoErrors();
    $first = Prescription::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();

    $second = ($this->newVisit)();
    ($this->asDoctor)()->get("/clinic/consultations/{$second->id}")->assertInertia(function (Assert $page) use ($first) {
        $previous = $page->toArray()['props']['dental']['rx']['previous'][0];
        expect($previous['id'])->toBe($first->id)->and($previous['repeatable'])->toBeTrue()->and($previous['doctor'])->toBe('Dr. Me')
            ->and($previous['items'][0]['quantity'])->toBe('10 capsules')
            // The line comes back in words the visit screen shows, not the stored code.
            ->and($previous['items'][0]['frequency'])->toBe('Twice a day')->and($previous['items'][0]['timing'])->toBe('after_food');
    });

    ($this->finish)($second, ['prescription' => ['items' => [[...$this->amoxicillin, 'frequency' => 'Twice a day']], 'repeated_from' => $first->id]])->assertSessionHasNoErrors();

    $repeat = Prescription::withoutGlobalScopes()->where('encounter_id', $second->id)->sole();
    expect($repeat->status)->toBe(Prescription::FINALIZED)->and($repeat->id)->not->toBe($first->id)
        ->and($repeat->details['repeated_from'])->toBe(['id' => $first->id, 'number' => $first->prescription_number])
        ->and(PatientTimelineEvent::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('event_type', 'prescription_issued')->latest('id')->first()->context['repeated_from'])->toBe($first->prescription_number);
    ($this->asDoctor)()->getJson("/clinic/patients/{$this->patient->id}/360/prescriptions")->assertJsonPath('data.0.repeated_from', $first->prescription_number);

    // The visit's own prescription is not offered back to it.
    ($this->asDoctor)()->get("/clinic/consultations/{$second->id}")->assertInertia(fn (Assert $page) => $page->has('dental.rx.previous', 1));
});

test('only a signed prescription of this patient can be repeated, and the allergy review is still needed', function () {
    ($this->finish)(($this->newVisit)(), ['prescription' => ['items' => [$this->amoxicillin]]])->assertSessionHasNoErrors();
    $first = Prescription::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();

    $stranger = $this->f->patient('Meera', 'Iyer');
    $elsewhere = app(ClinicalPrescriptionService::class)->issuePrescription(
        app(EncounterWorkspace::class)->startForPatient($stranger, $this->f->branch, $this->me), [], [$this->amoxicillin], $this->me,
    );

    $visit = ($this->newVisit)();
    $try = fn (int $id) => ($this->finish)($visit, ['prescription' => ['items' => [$this->amoxicillin], 'repeated_from' => $id]]);

    $try($elsewhere->id)->assertSessionHasErrors('dental');
    $try(999999)->assertSessionHasErrors('dental');
    app(ClinicalPrescriptionService::class)->cancel($first, $this->me, 'Wrong dose');
    $try($first->id)->assertSessionHasErrors('dental');
    ($this->asDoctor)()->get("/clinic/consultations/{$visit->id}")->assertInertia(function (Assert $page) {
        $previous = $page->toArray()['props']['dental']['rx']['previous'][0];
        expect($previous['status'])->toBe('cancelled')->and($previous['repeatable'])->toBeFalse()->and($previous['cancellation_reason'])->toBe('Wrong dose');
    });
    expect($visit->fresh()->isFinalized())->toBeFalse()->and(Prescription::withoutGlobalScopes()->where('encounter_id', $visit->id)->count())->toBe(0);

    // A valid earlier prescription repeated for a patient with a documented allergy still needs the allergy list reviewed.
    $valid = app(ClinicalPrescriptionService::class)->issuePrescription($visit, [], [$this->amoxicillin], $this->me);
    PatientClinicalEntry::withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'kind' => 'allergy', 'label' => 'Penicillin', 'severity' => 'high', 'status' => PatientClinicalEntry::ACTIVE, 'source' => 'clinical', 'recorded_at' => now(), 'dedupe_key' => 'allergy:penicillin']);
    $try($valid->id)->assertSessionHasErrors('dental');
    expect($visit->fresh()->isFinalized())->toBeFalse();
});

test('a filed image keeps the day it was taken, what kind of X-ray it is and the visit it belongs to', function () {
    $visit = ($this->newVisit)();
    ($this->upload)(['tooth_numbers' => [36], 'taken_on' => '2026-09-30', 'image_kind' => 'bitewing', 'encounter_id' => $visit->id])->assertSessionHasNoErrors();
    ($this->upload)(['tooth_numbers' => [46]])->assertSessionHasNoErrors();
    ($this->upload)(['document_type' => 'intraoral_photo', 'image_kind' => 'opg'])->assertSessionHasNoErrors();

    $files = AttachedDocument::withoutGlobalScopes()->where('patient_id', $this->patient->id)->orderBy('id')->get();
    expect($files[0]->taken_on->toDateString())->toBe('2026-09-30')->and($files[0]->image_kind)->toBe('bitewing')->and($files[0]->encounter_id)->toBe($visit->id)
        // Not told, it was taken the day it is filed; a photo has no X-ray kind.
        ->and($files[1]->taken_on->toDateString())->toBe('2026-10-02')->and($files[1]->image_kind)->toBeNull()
        ->and($files[2]->image_kind)->toBeNull();

    ($this->upload)(['image_kind' => 'x-ray-ish'])->assertSessionHasErrors('image_kind');
    ($this->upload)(['taken_on' => '2026-10-20'])->assertSessionHasErrors('taken_on');
    expect(AttachedDocument::withoutGlobalScopes()->where('patient_id', $this->patient->id)->count())->toBe(3);

    // The record lists them newest taken first, each with its own details and the visit it was filed in.
    $images = ($this->dental)()->json('images');
    expect(collect($images)->pluck('taken_on')->all())->toBe(['2026-10-02', '2026-10-02', '2026-09-30'])
        ->and($images[2]['kind_label'])->toBe('Bitewing')->and($images[2]['teeth'])->toBe([36])->and($images[2]['visit']['number'])->toBe($visit->encounter_number)
        ->and($images[2]['type_label'])->toBe('X-ray')->and($images[2]['seen'])->toBeNull()->and($images[2]['remarks'])->toBe([]);
});

test('doctors\' remarks on an image are added, never overwritten, and the first one marks the X-ray seen', function () {
    ($this->upload)(['tooth_numbers' => [36], 'image_kind' => 'iopa'])->assertSessionHasNoErrors();
    $xray = AttachedDocument::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();

    ($this->asDoctor)()->get(route('clinic.imaging.index', ['waiting' => 1]))->assertInertia(fn (Assert $page) => $page
        ->where('waiting_count', 1)->where('files.data.0.remark_url', route('clinic.imaging.remarks', $xray->id, false))->where('files.data.0.kind_label', 'IOPA (single tooth)'));

    // The record offers the doctor the way to write on each image.
    expect(($this->dental)()->json('images.0.remark_url'))->toBe(route('clinic.imaging.remarks', $xray->id, false));

    ($this->asDoctor)()->post(route('clinic.imaging.remarks', $xray->id), ['remarks' => 'Periapical radiolucency at the apex of 36'])->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2026-10-09 10:00', 'Asia/Kolkata'));
    ($this->asDoctor)()->post(route('clinic.imaging.remarks', $xray->id), ['remarks' => 'Healing well at review'])->assertSessionHasNoErrors();

    $xray->refresh();
    expect($xray->remarks)->toHaveCount(2)->and($xray->remarks[0]['text'])->toBe('Periapical radiolucency at the apex of 36')->and($xray->remarks[1]['text'])->toBe('Healing well at review')
        ->and($xray->remarks[1]['by_name'])->toBe($this->doctorUser->name)
        // Seen by the doctor who first wrote on it; the later remark does not change that.
        ->and($xray->reviewed_by)->toBe($this->doctorUser->id)->and($xray->reviewed_at->toDateString())->toBe('2026-10-02')
        ->and(PatientTimelineEvent::withoutGlobalScopes()->where('patient_id', $this->patient->id)->where('event_type', 'image_remarked')->count())->toBe(2)
        ->and(SecurityAuditLog::query()->where('event', 'imaging.remarked')->count())->toBe(2);

    // Newest remark first on the record; the X-ray is no longer waiting.
    expect(($this->dental)()->json('images.0.remarks.0.text'))->toBe('Healing well at review');
    ($this->asDoctor)()->get(route('clinic.imaging.index', ['waiting' => 1]))->assertInertia(fn (Assert $page) => $page->where('waiting_count', 0));

    ($this->asDoctor)()->post(route('clinic.imaging.remarks', $xray->id), ['remarks' => 'ok'])->assertSessionHasErrors('remarks');
    expect($xray->fresh()->remarks)->toHaveCount(2);
});

test('only a clinician writes remarks on an image, and only on this clinic\'s images', function () {
    ($this->upload)(['tooth_numbers' => [36]])->assertSessionHasNoErrors();
    $xray = AttachedDocument::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();

    [$desk, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->actingAs($desk)->withSession($session)->post(route('clinic.imaging.remarks', $xray->id), ['remarks' => 'Looks fine to me'])->assertForbidden();
    $this->actingAs($desk)->withSession($session)->post("/clinic/patients/{$this->patient->id}/documents", [
        'document' => UploadedFile::fake()->createWithContent('opg.png', $this->png), 'document_type' => 'intraoral_photo', 'remarks' => 'Looks fine to me',
    ])->assertForbidden();

    $other = ReceptionFixture::make('imaging-other');
    $plan = CompanyPlan::factory()->create();
    $plan->features()->sync(collect(['patients', 'xray'])->map(fn (string $key) => (CompanyFeature::where('key', $key)->first() ?? CompanyFeature::factory()->create(['key' => $key]))->id)->all());
    CompanySubscription::factory()->create(['clinic_id' => $other->clinic->id, 'company_plan_id' => $plan->id]);
    $this->actingAs($other->owner)->withSession($other->session)->post(route('clinic.imaging.remarks', $xray->id), ['remarks' => 'Not mine to read'])->assertNotFound();

    expect($xray->fresh()->remarks)->toBeNull();
});

test('a doctor may add remarks as the image is filed', function () {
    ($this->upload)(['tooth_numbers' => [11], 'remarks' => 'Fracture line in the crown of 11'])->assertSessionHasNoErrors();

    $xray = AttachedDocument::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    expect($xray->remarks)->toHaveCount(1)->and($xray->reviewed_by)->toBe($this->doctorUser->id);
});

test('each sitting shows the images taken in its visit of its tooth', function () {
    $rct = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'RCT', 'name' => 'Root canal treatment', 'category' => 'Endodontic', 'is_active' => true, 'metadata' => ['sittings' => ['visits' => 2, 'step' => 5, 'stages' => ['Open and clean', 'Fill and seal']]]]);
    ClinicalProcedurePrice::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'clinical_procedure_id' => $rct->id, 'price' => 6000, 'is_available' => true]);

    $first = ($this->newVisit)();
    ($this->upload)(['tooth_numbers' => [36], 'image_kind' => 'iopa', 'encounter_id' => $first->id, 'taken_on' => '2026-10-01'])->assertSessionHasNoErrors();
    ($this->upload)(['tooth_numbers' => [46], 'encounter_id' => $first->id])->assertSessionHasNoErrors();
    ($this->finish)($first, ['work' => [['procedure_id' => $rct->id, 'tooth' => 36, 'done' => true, 'visits' => 2, 'sitting_note' => 'Canals cleaned']]])->assertSessionHasNoErrors();

    $item = TreatmentRecord::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    $second = ($this->newVisit)();
    ($this->upload)(['tooth_numbers' => [36], 'image_kind' => 'bitewing', 'encounter_id' => $second->id])->assertSessionHasNoErrors();
    ($this->finish)($second, ['work' => [['id' => $item->id, 'done' => true, 'visits' => 2, 'sitting_note' => 'Canals filled']]])->assertSessionHasNoErrors();

    $log = ($this->dental)()->json('plans.0.items.0.sitting_log');
    expect(collect($log[0]['images'])->pluck('label')->all())->toBe(['IOPA (single tooth)'])
        ->and(collect($log[1]['images'])->pluck('label')->all())->toBe(['Bitewing'])
        ->and($log[0]['images'][0]['taken_on'])->toBe('2026-10-01');
});
