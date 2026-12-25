<?php

use App\ClinicRole;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedurePrice;
use App\Models\ClinicEmployee;
use App\Models\PatientBilling;
use App\Models\PatientBillingItem;
use App\Models\PatientVisit;
use App\Models\TreatmentPlan;
use App\Services\Billing\ClinicFees;
use App\Services\Billing\EncounterCheckout;
use App\Services\Reception\PatientFlowConfigService;
use App\Services\Reception\ReceptionCheckIn;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/*
 * Phase 1, Package 1: the fee rules at check-in and at checkout, end to end.
 * The doctor's own fee prices the visit until the owner switches the rules on.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Me', $this->doctorUser);
    $this->me->practitionerProfile()->withoutGlobalScopes()->update(['consultation_fee' => 500]);
    [$this->deskUser, $this->deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $this->deskUser->id, 'name' => 'Front Desk', 'email' => 'desk@example.com', 'status' => 'active']);
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
    $this->asDesk = fn () => $this->actingAs($this->deskUser)->withSession($this->deskSession);
    $this->fees = app(ClinicFees::class);
    $this->set = fn (string $key, float $amount, bool $enabled = true) => $this->fees->change($this->f->clinic, $this->f->owner, $key, null, null, $amount, $enabled);
    $this->switchOn = fn () => $this->f->clinic->update(['billing_config' => [...($this->f->clinic->billing_config ?? []), 'fee_rules_enabled' => true]]);
    $this->checkIn = fn (array $extra = []) => ($this->asDesk)()->postJson('/clinic/reception/check-in', ['patient_id' => $this->patient->id, 'practitioner_id' => $this->me->id, ...$extra]);
});

test('at check-in, the new patient is charged registration and the new-patient fee, itemised', function () {
    app(PatientFlowConfigService::class)->updateCheckIn($this->f->clinic, ['payment' => 'at_check_in'], $this->f->owner);
    ($this->set)('registration', 100);
    ($this->set)('consultation_new', 300);
    ($this->switchOn)();

    ($this->checkIn)(['expected_charge' => 500, 'pay_later' => true])->assertStatus(422);
    ($this->checkIn)(['expected_charge' => 400, 'pay_later' => true])->assertCreated();

    $items = PatientBillingItem::withoutGlobalScopes()->orderBy('id')->get();
    expect($items->pluck('fee_key')->all())->toBe(['registration', 'consultation_new'])
        ->and($items->map(fn ($item) => (float) $item->final_amount)->all())->toBe([100.0, 300.0])
        ->and($items->every(fn ($item) => $item->fee_version_id !== null))->toBeTrue()
        ->and(PatientBilling::withoutGlobalScopes()->sole()->final_amount)->toEqual('400.00');
});

test('an emergency check-in uses the emergency fee when one is set', function () {
    app(PatientFlowConfigService::class)->updateCheckIn($this->f->clinic, ['payment' => 'at_check_in'], $this->f->owner);
    ($this->set)('consultation_new', 300);
    ($this->set)('consultation_emergency', 900);
    ($this->switchOn)();

    ($this->checkIn)(['priority' => 'emergency', 'expected_charge' => 900, 'pay_later' => true])->assertCreated();

    expect(PatientBillingItem::withoutGlobalScopes()->sole()->fee_key)->toBe('consultation_emergency');
});

test('with the rules off the doctor\'s own fee prices the visit exactly as before', function () {
    app(PatientFlowConfigService::class)->updateCheckIn($this->f->clinic, ['payment' => 'at_check_in'], $this->f->owner);
    ($this->set)('consultation_new', 300);

    ($this->checkIn)(['expected_charge' => 500, 'pay_later' => true])->assertCreated();

    $item = PatientBillingItem::withoutGlobalScopes()->sole();
    expect((float) $item->final_amount)->toBe(500.0)->and($item->fee_key)->toBeNull();
});

test('at checkout, the new patient\'s consultation line comes from the fee rules and is stored with its fee key', function () {
    ($this->set)('registration', 100);
    ($this->set)('consultation_new', 300);
    ($this->switchOn)();
    $scaling = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'SCL', 'name' => 'Scaling', 'category' => 'Preventive', 'is_active' => true]);
    ClinicalProcedurePrice::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'clinical_procedure_id' => $scaling->id, 'price' => 1200, 'is_available' => true]);
    app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->me);
    ($this->asDoctor)()->post(route('clinic.consultations.start-for-patient', $this->patient))->assertSessionHasNoErrors();
    $encounter = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $this->patient->id)->latest('id')->first();
    ($this->asDoctor)()->patchJson("/clinic/consultations/{$encounter->id}/draft", ['lock_version' => 0, 'chief_complaint' => 'Pain'])->assertOk();
    ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/procedures", ['clinical_procedure_id' => $scaling->id])->assertSessionHasNoErrors();
    ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/finalize")->assertSessionHasNoErrors();

    $lines = collect(app(EncounterCheckout::class)->lines($encounter->fresh()));
    expect($lines->map(fn ($line) => [$line['description'], (float) $line['unit_price']])->all())
        ->toBe([['Registration fee', 100.0], ['Consultation', 300.0], ['Scaling', 1200.0]]);

    $prices = $lines->mapWithKeys(fn ($line) => [$line['key'] => $line['unit_price']])->all();
    ($this->asDesk)()->post(route('clinic.billing.checkout.store', $encounter), ['prices' => $prices])->assertSessionHasNoErrors();
    expect(PatientBillingItem::withoutGlobalScopes()->whereNotNull('fee_key')->pluck('fee_key')->all())->toBe(['registration', 'consultation_new']);
});

test('the desk quote shows what the server will charge, and says when the rules do not apply', function () {
    ($this->set)('registration', 100);
    ($this->set)('consultation_new', 300);
    ($this->set)('consultation_follow_up', 80);
    $quote = fn (array $query = []) => ($this->asDesk)()->getJson(route('clinic.reception.fee-quote', ['practitioner_id' => $this->me->id, 'patient_id' => $this->patient->id, ...$query]));

    $quote()->assertOk()->assertJson(['applies' => false]);

    ($this->switchOn)();
    $quote()->assertOk()->assertJson(['applies' => true, 'kind' => 'consultation_new', 'total' => 400]);
    ($this->asDesk)()->getJson(route('clinic.reception.fee-quote', ['practitioner_id' => $this->me->id]))->assertJson(['applies' => true, 'total' => 400, 'plans' => []]);

    // An old patient: open plans are offered, a closed one is not, and naming an open one gives the follow-up fee.
    PatientVisit::withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $this->patient->id, 'visit_date' => now()->toDateString(), 'visit_status' => 'completed', 'queue_status' => 'completed']);
    $open = TreatmentPlan::withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'title' => 'Root canal', 'status' => 'active']);
    TreatmentPlan::withoutGlobalScopes()->create(['clinic_id' => $this->f->clinic->id, 'patient_id' => $this->patient->id, 'title' => 'Old filling', 'status' => 'completed']);
    $quote()->assertJson(['kind' => 'consultation_repeat'])->assertJsonCount(1, 'plans')->assertJsonPath('plans.0.title', 'Root canal');
    $quote(['treatment_plan_id' => $open->id])->assertJson(['kind' => 'consultation_follow_up', 'total' => 80]);
});
