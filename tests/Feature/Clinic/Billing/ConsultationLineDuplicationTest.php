<?php

use App\ClinicRole;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedurePrice;
use App\Services\Billing\EncounterCheckout;
use App\Services\Reception\ReceptionCheckIn;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/*
 * Phase 1 verification V4 (2026-12-15): the starter catalogue holds a "Dental
 * consultation" service, and checkout adds the doctor's consultation fee as its
 * own line. These tests record what happens when both exist, so the fee
 * packages start from fact, not from reading the code.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make();
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr Seen', $this->doctorUser);
    $this->me->practitionerProfile()->withoutGlobalScopes()->update(['consultation_fee' => 500]);
    $this->patient = $this->f->patient('Rahul', 'Sharma');
    $this->asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);

    $this->service = function (string $code, string $name, string $category, float $price): ClinicalProcedure {
        $service = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => $code, 'name' => $name, 'category' => $category, 'is_active' => true]);
        ClinicalProcedurePrice::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'clinical_procedure_id' => $service->id, 'price' => $price, 'is_available' => true]);

        return $service;
    };
    /** A signed consultation with the given services recorded on it. */
    $this->signed = function (array $services): ClinicalEncounter {
        app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $this->patient, doctor: $this->me);
        ($this->asDoctor)()->post(route('clinic.consultations.start-for-patient', $this->patient))->assertSessionHasNoErrors();
        $encounter = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $this->patient->id)->latest('id')->first();
        ($this->asDoctor)()->patchJson("/clinic/consultations/{$encounter->id}/draft", ['lock_version' => 0, 'chief_complaint' => 'Pain'])->assertOk();
        foreach ($services as $service) {
            ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/procedures", ['clinical_procedure_id' => $service->id])->assertSessionHasNoErrors();
        }
        ($this->asDoctor)()->post("/clinic/consultations/{$encounter->id}/finalize")->assertSessionHasNoErrors();

        return $encounter->fresh();
    };
    $this->lines = fn (ClinicalEncounter $encounter) => collect(app(EncounterCheckout::class)->lines($encounter))->map(fn (array $line) => [$line['description'], (float) $line['unit_price']])->all();
});

test('one consultation line from the doctor fee, and a treatment beside it', function () {
    $scaling = ($this->service)('SCL', 'Scaling', 'Preventive', 1200);

    expect(($this->lines)(($this->signed)([$scaling])))->toBe([['Consultation', 500.0], ['Scaling', 1200.0]]);
});

test('V4: recording the catalogue consultation service puts a second consultation charge on the checkout', function () {
    $consultation = ($this->service)('DEN-CONS', 'Dental consultation', 'Diagnostics', 500);

    // The doctor's fee line and the recorded service are both offered, so the visit can be billed twice.
    expect(($this->lines)(($this->signed)([$consultation])))->toBe([['Consultation', 500.0], ['Dental consultation', 500.0]]);
});
