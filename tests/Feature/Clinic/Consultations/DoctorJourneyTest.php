<?php

use App\ClinicRole;
use App\Models\ClinicalDiagnosis;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\PatientFollowUp;
use App\Models\PatientToothStatusHistory;
use App\Models\Prescription;
use App\Models\SecurityAuditLog;
use App\Models\TreatmentPlan;
use App\QueueItemStatus;
use App\Services\Reception\ReceptionCheckIn;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

/*
 * One dental patient from Reception's check-in to the signed consultation: every record lands on that patient, clinic
 * and branch, the queue follows, the audit has each step, and nothing of physiotherapy comes along.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('doctor-journey');
    $this->f->clinic->update(['specialties' => ['dental']]);
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Me', $user);
    $this->asDoctor = fn () => $this->actingAs($user)->withSession($session);
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $this->procedure = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'FIL', 'name' => 'Filling', 'category' => 'dental', 'is_active' => true]);
});

test('check-in, call, consultation, diagnosis, chart, plan, prescription, follow-up and completion stay one patient\'s', function () {
    $item = app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->me);

    ($this->asDoctor)()->post('/clinic/queue/call-next')->assertSessionHasNoErrors();
    expect($item->fresh()->status)->toBe(QueueItemStatus::Called);

    ($this->asDoctor)()->post("/clinic/consultations/queue/{$item->id}")->assertRedirect();
    $encounter = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole();
    $base = "/clinic/consultations/{$encounter->id}";
    expect($item->fresh()->status)->toBe(QueueItemStatus::InConsultation);

    ($this->asDoctor)()->get($base)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ClinicPortal/Consultations/Dental', false)->where('encounter.id', $encounter->id));
    ($this->asDoctor)()->patchJson("{$base}/draft", ['lock_version' => 0, 'chief_complaint' => 'Toothache', 'follow_up_on' => '2026-10-16'])->assertOk();
    ($this->asDoctor)()->post("{$base}/diagnoses", ['description' => 'Dental caries', 'is_primary' => true, 'status' => 'confirmed'])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("{$base}/dental/chart", ['tooth' => 36, 'condition' => 'caries', 'surfaces' => ['O']])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("{$base}/dental/plans", ['title' => 'Restore 36', 'items' => [['clinical_procedure_id' => $this->procedure->id, 'tooth_number' => 36]]])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("{$base}/prescription")->assertSessionHasNoErrors();
    $prescription = Prescription::withoutGlobalScopes()->where('encounter_id', $encounter->id)->sole();
    ($this->asDoctor)()->post("/clinic/prescriptions/{$prescription->id}/items", ['drug_name' => 'Ibuprofen', 'strength' => '400 mg', 'form' => 'Tablet', 'dosage' => '1 tablet', 'frequency' => 'TDS', 'duration' => '3 days', 'timing' => 'after_food', 'route' => 'oral'])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("/clinic/prescriptions/{$prescription->id}/finalize")->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("{$base}/finalize")->assertSessionHasNoErrors();

    $encounter->refresh();
    expect($encounter->isFinalized())->toBeTrue()
        ->and($item->fresh()->status)->toBe(QueueItemStatus::Completed)
        ->and([$encounter->patient_id, $encounter->clinic_id, $encounter->branch_id, $encounter->doctor_id])
        ->toBe([$this->patient->id, $this->f->clinic->id, $this->f->branch->id, $this->me->id]);

    foreach ([ClinicalDiagnosis::class, PatientToothStatusHistory::class, TreatmentPlan::class, Prescription::class] as $model) {
        $record = $model::query()->withoutGlobalScopes()->sole();
        expect([(int) $record->patient_id, (int) $record->clinic_id])->toBe([$this->patient->id, $this->f->clinic->id], $model);
    }
    expect(PatientFollowUp::query()->withoutGlobalScopes()->where('patient_id', $this->patient->id)->sole()->due_on->toDateString())->toBe('2026-10-16');

    $events = SecurityAuditLog::query()->pluck('event');
    expect($events)->toContain('encounter.diagnosis.created', 'dental.tooth.created', 'dental.plan.created', 'prescription.created', 'follow_up.created', 'queue.start');
});

test('the dental consultation record carries no physiotherapy part', function () {
    $item = app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->me);
    ($this->asDoctor)()->post("/clinic/consultations/queue/{$item->id}");
    $encounter = ClinicalEncounter::withoutGlobalScopes()->sole();

    ($this->asDoctor)()->get("/clinic/consultations/{$encounter->id}?record=1")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ClinicPortal/Consultations/Workspace', false)->where('physio', null));
});

test('another doctor cannot open, write or sign it by its address', function () {
    $item = app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->me);
    ($this->asDoctor)()->post("/clinic/consultations/queue/{$item->id}");
    $encounter = ClinicalEncounter::withoutGlobalScopes()->sole();
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->f->doctor('Dr. Other', $user);
    app()->forgetScopedInstances();
    $asOther = fn () => $this->actingAs($user)->withSession($session);

    $asOther()->get("/clinic/consultations/{$encounter->id}")->assertForbidden();
    $asOther()->post("/clinic/consultations/{$encounter->id}/diagnoses", ['description' => 'x'])->assertForbidden();
    $asOther()->post("/clinic/consultations/{$encounter->id}/finalize")->assertForbidden();
});

test('gum charting is offered in the visit itself, through the same record, and closes when the visit is signed', function () {
    $item = app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->me);
    ($this->asDoctor)()->post("/clinic/consultations/queue/{$item->id}");
    $encounter = ClinicalEncounter::withoutGlobalScopes()->sole();
    $periodontal = fn () => ($this->asDoctor)()->get("/clinic/consultations/{$encounter->id}")->viewData('page')['props']['dental']['periodontal'];

    ($this->asDoctor)()->post($periodontal()['url'], ['teeth' => [['tooth' => 36, 'probing_depths' => [3, 4, 5, 3, 3, 4], 'bleeding' => [false, true, true, false, false, false]]], 'stage' => 'III', 'grade' => 'B'])->assertSessionHasNoErrors();

    ($this->asDoctor)()->patchJson("/clinic/consultations/{$encounter->id}/draft", ['lock_version' => $encounter->fresh()->lock_version, 'chief_complaint' => 'Bleeding gums'])->assertOk();
    expect($periodontal()['exams'])->toHaveCount(1)
        ->and($periodontal()['exams'][0])->toMatchArray(['stage' => 'III', 'grade' => 'B', 'by' => 'Dr. Me']);

    ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/finalize")->assertSessionHasNoErrors();
    expect($periodontal()['url'])->toBeNull();
});
