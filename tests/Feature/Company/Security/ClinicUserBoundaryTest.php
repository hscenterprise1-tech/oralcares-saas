<?php

use App\Models\Organization;
use App\Models\User;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/*
 * Clinic and Company roles live in one permission table and share names. What keeps a clinic account out of
 * the Company Portal is its user type, not the permission strings, so even an account holding every
 * permission that exists is refused at the door.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser, 'organization_id' => Organization::factory()->create()->id]);
    Permission::all()->each(fn (Permission $permission) => DB::table('spatie_model_has_permissions')->insert(['permission_id' => $permission->id, 'model_type' => User::class, 'model_id' => $this->clinicUser->id, 'branch_id' => 0]));
});

it('keeps a clinic account out of every company page, however many permissions it holds', function (string $route) {
    $this->actingAs($this->clinicUser)->get(route($route))->assertForbidden();
})->with([
    'company.dashboard', 'company.finance.overview', 'company.people.roles.index', 'company.security.index', 'company.reports.index',
    'company.audit.index', 'company.integrations.index', 'company.administration.settings.index', 'company.crm.deals.index',
]);

it('keeps a clinic account from writing to the company side', function () {
    $this->actingAs($this->clinicUser)->postJson(route('company.crm.leads.store'), ['company_name' => 'x'])->assertForbidden();
    $this->actingAs($this->clinicUser)->putJson(route('company.administration.settings.company'), ['name' => 'x'])->assertForbidden();
});
