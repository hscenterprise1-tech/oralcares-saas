<?php

use App\ClinicRole;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalProcedureMaterial;
use App\Models\InventoryBatch;
use App\Services\Inventory\ClinicInventory;
use App\Services\Reception\ReceptionCheckIn;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/*
 * A service lists what it uses from stock. Signing a consultation with that service takes it out; a short shelf gives
 * what it has and never stops the doctor signing.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-15 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('materials-clinic');
    [$this->doctorUser, $this->doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->me = $this->f->doctor('Dr. Me', $this->doctorUser);
    $this->filling = ClinicalProcedure::create(['clinic_id' => $this->f->clinic->id, 'code' => 'FIL', 'name' => 'Filling', 'category' => 'Restorative', 'is_active' => true]);
    $stock = app(ClinicInventory::class);
    $this->composite = $stock->createItem($this->f->clinic, $this->f->owner, ['name' => 'Composite A2', 'category' => 'dental_materials', 'unit' => 'syringe']);
    $stock->receive($this->f->clinic, $this->f->branch, $this->f->owner, $this->composite, 5);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->uses = fn (array $materials) => ($this->asOwner)()->putJson(route('admin.catalog.procedures.materials', $this->filling->id), ['materials' => $materials]);

    $this->signVisit = function (int $quantity): ClinicalEncounter {
        $patient = $this->f->patient('Rahul', 'Sharma');
        app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $patient, doctor: $this->me);
        $asDoctor = fn () => $this->actingAs($this->doctorUser)->withSession($this->doctorSession);
        $asDoctor()->post(route('clinic.consultations.start-for-patient', $patient))->assertSessionHasNoErrors();
        $encounter = ClinicalEncounter::withoutGlobalScopes()->where('patient_id', $patient->id)->latest('id')->firstOrFail();
        $asDoctor()->patchJson("/clinic/consultations/{$encounter->id}/draft", ['lock_version' => 0, 'chief_complaint' => 'Cavity'])->assertOk();
        $asDoctor()->post("/clinic/consultations/{$encounter->id}/procedures", ['clinical_procedure_id' => $this->filling->id, 'quantity' => $quantity])->assertSessionHasNoErrors();
        $asDoctor()->post("/clinic/consultations/{$encounter->id}/finalize")->assertSessionHasNoErrors();

        return $encounter->fresh();
    };
    $this->held = fn (): float => (float) InventoryBatch::query()->sum('current_quantity');
});

test('signing a visit takes what the service uses, once for each time it was done', function () {
    ($this->uses)([['item_id' => $this->composite->id, 'quantity' => 1.5]])->assertOk();

    ($this->signVisit)(2);

    expect(($this->held)())->toBe(2.0);
});

test('a short shelf gives what it has and the visit is still signed', function () {
    ($this->uses)([['item_id' => $this->composite->id, 'quantity' => 8]])->assertOk();

    $encounter = ($this->signVisit)(1);

    expect($encounter->isFinalized())->toBeTrue()->and(($this->held)())->toBe(0.0);
});

test('only the clinic\'s own stock can be listed, and only by who manages services', function () {
    $other = ReceptionFixture::make('materials-other');
    $theirs = app(ClinicInventory::class)->createItem($other->clinic, $other->owner, ['name' => 'Theirs', 'category' => 'dental_materials', 'unit' => 'box']);

    ($this->uses)([['item_id' => $theirs->id, 'quantity' => 1]])->assertStatus(422);
    $this->actingAs($this->doctorUser)->withSession($this->doctorSession)
        ->putJson(route('admin.catalog.procedures.materials', $this->filling->id), ['materials' => []])->assertForbidden();

    expect(ClinicalProcedureMaterial::query()->withoutGlobalScopes()->count())->toBe(0);
});
