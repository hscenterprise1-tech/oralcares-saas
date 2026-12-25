<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\Organization;
use App\Models\User;
use App\Services\CommandCenter\CommandCenterAccess;
use App\Services\CompanyRoleService;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * Who may open the Super Admin Command Center.
 *
 * The page is for whoever runs the company and its system. No new permission was created for it: it asks for all four
 * of the executive dashboard, role management, company settings and the audit trail, which only the CEO and Super Admin
 * roles hold together. These tests walk every role in the catalogue so a future change to a role list cannot quietly
 * open the page to a job that should not have it.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

function ccStaff(string $roleName): User
{
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    setPermissionsTeamId(0);
    app(CompanyRoleService::class)->assign($user, Role::findByName($roleName, 'web'));
    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

/** @param  list<string>  $permissions */
function ccStaffWith(array $permissions): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);

    foreach ($permissions as $name) {
        $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    return $user;
}

dataset('company roles', fn () => array_keys(CompanyRoleCatalogue::roles()));

it('opens the page for exactly the CEO and Super Admin roles', function (string $role) {
    $user = ccStaff($role);
    $allowed = in_array($role, ['CEO', 'Super Admin'], true);

    expect(CommandCenterAccess::allows($user))->toBe($allowed);

    $response = $this->actingAs($user)->get(route('company.command-center.index'));
    $allowed ? $response->assertOk() : $response->assertForbidden();
})->with('company roles');

it('refuses every other role the four write actions as well as the page', function (string $role) {
    $user = ccStaff($role);

    if (in_array($role, ['CEO', 'Super Admin'], true)) {
        expect(true)->toBeTrue();

        return;
    }

    foreach (['acknowledge', 'assign', 'resolve', 'reopen'] as $action) {
        $this->actingAs($user)->post(route("company.command-center.alerts.{$action}"), ['ref' => 'payments.late_bills', 'note' => 'x', 'assignee_id' => $user->id])->assertForbidden();
    }
})->with('company roles');

it('opens for the master admin', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    $this->actingAs($admin)->get(route('company.command-center.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Company/CommandCenter/Index')->where('commandCenter.viewer.is_master_admin', true));
});

it('sends a guest to sign in and keeps clinic users out', function () {
    $this->get(route('company.command-center.index'))->assertRedirect();

    $clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser]);
    expect($this->actingAs($clinicUser)->get(route('company.command-center.index'))->status())->toBeIn([302, 403]);
    expect(CommandCenterAccess::allows($clinicUser))->toBeFalse();
});

it('does not open for someone holding three of the four authorities', function (array $held) {
    $user = ccStaffWith($held);

    expect(CommandCenterAccess::allows($user))->toBeFalse();
    $this->actingAs($user)->get(route('company.command-center.index'))->assertForbidden();
})->with([
    'no executive dashboard' => [['roles.manage', 'manage-settings', 'view-audit-logs']],
    'no role management' => [['view executive dashboard', 'manage-settings', 'view-audit-logs']],
    'no company settings' => [['view executive dashboard', 'roles.manage', 'view-audit-logs']],
    'no audit trail' => [['view executive dashboard', 'roles.manage', 'manage-settings']],
]);

it('opens for someone holding all four, and withholds every block they hold no permission for', function () {
    $user = ccStaffWith(CommandCenterAccess::REQUIRED_PERMISSIONS);

    $this->actingAs($user)->get(route('company.command-center.index'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('commandCenter.overview.organizations', null)
        ->where('commandCenter.overview.footprint', null)
        ->where('commandCenter.overview.subscriptions', null)
        ->where('commandCenter.overview.revenue', null)
        ->where('commandCenter.overview.receivables', null)
        ->where('commandCenter.overview.products', null)
        ->where('commandCenter.operations.customer_health', null)
        ->where('commandCenter.operations.provisioning', null)
        ->where('commandCenter.health.checks', [])
        ->where('commandCenter.approvals.total', 0)
        ->where('commandCenter.visible.audit', true)
        ->where('commandCenter.visible.money', false)
        ->where('commandCenter.visible.platform', false));
});

it('gives the money blocks only to someone who may read finance', function () {
    $without = ccStaffWith([...CommandCenterAccess::REQUIRED_PERMISSIONS, 'view-organizations', 'view-subscriptions']);
    $with = ccStaffWith([...CommandCenterAccess::REQUIRED_PERMISSIONS, 'view-organizations', 'view-subscriptions', 'view-finance', 'view-payments']);

    $this->actingAs($without)->get(route('company.command-center.index'))->assertInertia(fn ($page) => $page
        ->where('commandCenter.overview.revenue', null)
        ->where('commandCenter.overview.receivables', null)
        ->whereNot('commandCenter.overview.subscriptions', null));

    $this->actingAs($with)->get(route('company.command-center.index'))->assertInertia(fn ($page) => $page
        ->whereNot('commandCenter.overview.revenue', null)
        ->whereNot('commandCenter.overview.receivables', null));
});

it('keeps contract values from a viewer who may open accounts but not read what they pay', function () {
    $viewer = ccStaffWith([...CommandCenterAccess::REQUIRED_PERMISSIONS, 'view-organizations', 'view-subscriptions']);
    $stripped = ccStaffWith([...CommandCenterAccess::REQUIRED_PERMISSIONS, 'view-organizations', 'view-usage']);

    /* `view-subscriptions` is one of the permissions that opens contract values, so this viewer sees them… */
    $this->actingAs($viewer)->get(route('company.command-center.index'))->assertInertia(fn ($page) => $page->where('commandCenter.overview.subscriptions.mrr', 0));

    /* …and one without any of them never receives the block that carries them. */
    $this->actingAs($stripped)->get(route('company.command-center.index'))->assertInertia(fn ($page) => $page
        ->where('commandCenter.overview.subscriptions', null)
        ->where('commandCenter.overview.products', null));
});

it('keeps the ordinary dashboard where it was', function () {
    $ceo = ccStaff('CEO');

    $this->actingAs($ceo)->get(route('company.dashboard'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('Company/Dashboard'));
    expect(route('company.dashboard', absolute: false))->toBe('/company/dashboard');
});
