<?php

use App\ClinicRole;
use App\Models\ClinicalEncounter;
use App\Models\ClinicEmployee;
use App\Services\Reception\ReceptionCheckIn;
use App\Services\Staff\ClinicRolePermissions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\ReceptionFixture;

/**
 * A dental clinic never receives physiotherapy. The two physiotherapy
 * permissions stay in the shared role definitions (roles are global, and a
 * physiotherapy clinic needs them), so the separation is held in three layers:
 * the role screen does not offer them, the route refuses them (this file), and
 * the services check the clinic's care again (`SpecialtyEntitlementTest`).
 */
beforeEach(function () {
    $this->f = ReceptionFixture::make();

    setPermissionsTeamId(null);
    foreach (ClinicRole::cases() as $role) {
        Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'branch_id' => null])
            ->syncPermissions(collect($role->permissions())->map(fn (string $perm) => Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']))->all());
    }

    [$this->desk, $this->deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'name' => 'Desk Dina', 'status' => 'active', 'user_id' => $this->desk->id, 'email' => 'dina@clinic.test']);

    $patient = $this->f->patient('Rahul', 'Physio');
    $item = app(ReceptionCheckIn::class)->checkIn($this->f->clinic, $this->f->branch, $patient);
    $encounter = ClinicalEncounter::factory()->create(['clinic_id' => $this->f->clinic->id, 'branch_id' => $this->f->branch->id, 'patient_id' => $patient->id, 'doctor_id' => $this->f->doctorA->id ?? null]);

    $this->deskPhysioRoutes = fn () => [
        ['post', route('clinic.reception.physio-programme', $patient), ['title' => 'Knee care']],
        ['post', route('clinic.reception.queue.physio-session', $item), ['confirm' => true]],
        ['post', route('clinic.reception.physio-desk.open', $item), []],
        ['get', route('clinic.desk-physio.show', $encounter), []],
        ['post', route('clinic.desk-physio.finish', $encounter), []],
    ];
    $this->refusal = 'This is not part of the care your clinic provides.';
});

test('in a dental clinic every desk physiotherapy endpoint is refused at the route, for staff and for the owner', function () {
    $this->f->clinic->update(['specialties' => ['dental']]);
    ClinicRolePermissions::flush();

    foreach (($this->deskPhysioRoutes)() as [$method, $url, $data]) {
        $this->actingAs($this->desk)->withSession($this->deskSession)->{$method}($url, $data)->assertForbidden()->assertSee($this->refusal);
        $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session))->{$method}($url, $data)->assertForbidden()->assertSee($this->refusal);
    }
});

test('in a physiotherapy clinic the same endpoints are not refused for being dental', function () {
    $this->f->clinic->update(['specialties' => ['dental', 'physiotherapy']]);
    ClinicRolePermissions::flush();

    foreach (($this->deskPhysioRoutes)() as [$method, $url, $data]) {
        $response = $this->actingAs($this->desk)->withSession($this->deskSession)->{$method}($url, $data);

        expect($response->getContent())->not->toContain($this->refusal);
    }
});

test('the dental clinic can only give the four clinic roles, none of them physiotherapy', function () {
    expect(ClinicRole::values())->toBe(['Clinic Admin', 'Doctor', 'Receptionist', 'Billing Staff']);

    $this->f->clinic->update(['specialties' => ['dental']]);
    ClinicRolePermissions::flush();

    expect(ClinicRolePermissions::hiddenFor($this->f->clinic))->toBe(['physio.session.confirm', 'package.sell']);
});

test('a dental clinic cannot grant the physiotherapy permissions through a custom role either', function () {
    $this->f->clinic->update(['specialties' => ['dental']]);
    ClinicRolePermissions::flush();

    $areas = collect($this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session))->get('/clinic/admin/roles')->viewData('page')['props']['areas'])
        ->flatMap(fn ($area) => collect($area['items'])->pluck('permission'));

    expect($areas)->not->toContain('physio.session.confirm')->not->toContain('package.sell');
});
