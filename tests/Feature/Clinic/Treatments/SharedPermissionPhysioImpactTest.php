<?php

use App\ClinicPermission;
use App\ClinicRole;
use App\Models\ClinicEmployee;
use App\Models\DiscountRequest;
use App\Models\PatientBilling;
use App\Models\PatientSessionPackage;
use App\Services\Staff\ClinicRolePermissions;
use App\Services\Treatment\PatientTreatments;
use Carbon\CarbonImmutable;
use Spatie\Permission\Models\Permission;
use Tests\Support\TreatmentFixture;

/*
 * What the 2026-12 money permissions do to a physiotherapy treatment, which
 * shares the roles and the treatment billing with Dental: package selling is
 * as before; discounts follow the shared rules.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-12 10:00', 'Asia/Kolkata'));
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    $this->patient = $this->f->patient('Meera', 'Joshi');
    $owner = $this->t->actAsOwner();
    $this->knee = app(PatientTreatments::class)->startAdHoc($this->patient, 'physiotherapy', 'Knee Rehabilitation', $this->t->physio, $this->f->branch, $owner, ['sessions_planned' => 8]);
    $this->as = function (ClinicRole $role) {
        [$user, $session] = $this->f->memberWithRole($role);
        ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'name' => $role->value, 'email' => str($role->value)->slug().'@example.com', 'status' => 'active']);

        return fn () => $this->actingAs($user)->withSession($session);
    };
    $this->upfront = fn () => app(PatientTreatments::class)->start($this->patient, $this->t->rct('upfront', price: 8000), $this->f->doctorA, $this->f->branch, $this->t->actAsOwner(), ['targets' => ['tooth' => [['tooth_number' => 16]]]]);
    $this->charges = "/clinic/patients/{$this->patient->id}/treatment-charges";
});

test('package selling is unchanged: the same roles sell at the price they enter', function (ClinicRole $role) {
    ($this->as)($role)()->postJson("/clinic/treatments/{$this->knee->id}/packages", ['name' => 'Knee 6-pack', 'sessions_total' => 6, 'price' => 1])->assertCreated();

    expect(PatientSessionPackage::withoutGlobalScopes()->count())->toBe(1)
        ->and((float) PatientBilling::withoutGlobalScopes()->sole()->final_amount)->toBe(1.0);
})->with([ClinicRole::Receptionist, ClinicRole::Doctor]);

test('the desk\'s treatment discount is now refused unless the owner gives discount.apply', function () {
    $treatment = ($this->upfront)();
    $desk = ($this->as)(ClinicRole::Receptionist);
    $body = ['charges' => ["treatment:{$treatment->id}"], 'discount' => 500];

    $desk()->postJson($this->charges, $body)->assertForbidden();
    expect(PatientBilling::withoutGlobalScopes()->count())->toBe(0);

    Permission::firstOrCreate(['name' => ClinicPermission::DiscountApply->value, 'guard_name' => 'web']);
    app(ClinicRolePermissions::class)->set($this->f->clinic, ClinicRole::Receptionist, ClinicPermission::DiscountApply, true, $this->f->owner);
    $desk()->postJson($this->charges, $body)->assertCreated()->assertJsonPath('data.discount_pending', false);

    expect((float) PatientBilling::withoutGlobalScopes()->sole()->discount_amount)->toBe(500.0)
        ->and(DiscountRequest::query()->withoutGlobalScopes()->count())->toBe(0);
});
