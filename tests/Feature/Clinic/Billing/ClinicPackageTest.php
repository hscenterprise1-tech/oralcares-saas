<?php

use App\ClinicRole;
use App\Models\ClinicalProcedure;
use App\Models\ClinicPackage;
use App\Models\PatientBilling;
use Tests\Support\ReceptionFixture;

/**
 * Services sold together at one price, billed to a patient.
 */
test('the owner makes a package and billing it makes one bill at the package price', function () {
    $f = ReceptionFixture::make('package');
    $patient = $f->patient();
    $asOwner = fn () => $this->actingAs($f->owner)->withSession(withOwnerMode($f->session));
    $ids = collect(['Cleaning', 'Whitening'])->map(fn (string $name) => ClinicalProcedure::query()->withoutGlobalScopes()->create([
        'clinic_id' => $f->clinic->id, 'code' => strtoupper($name), 'name' => $name, 'category' => 'Dental', 'is_active' => true, 'is_billable' => true,
    ])->id)->all();

    $asOwner()->post('/clinic/admin/catalog/packages', ['name' => 'Smile package', 'price' => 3000, 'procedure_ids' => $ids])
        ->assertSessionHasNoErrors();
    $package = ClinicPackage::query()->withoutGlobalScopes()->sole();

    $asOwner()->post("/clinic/patients/{$patient->id}/packages", ['package_id' => $package->id])->assertSessionHasNoErrors();

    $bill = PatientBilling::query()->withoutGlobalScopes()->with('items')->sole();
    expect((float) $bill->final_amount)->toBe(3000.0)
        ->and($bill->items->sole()->description)->toBe('Smile package (includes Cleaning, Whitening)');

    [$desk, $session] = $f->memberWithRole(ClinicRole::Receptionist);
    $this->actingAs($desk)->withSession($session)->post('/clinic/admin/catalog/packages', ['name' => 'X', 'price' => 1, 'procedure_ids' => $ids])
        ->assertForbidden();
});
