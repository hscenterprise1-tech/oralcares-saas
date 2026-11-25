<?php

use App\Models\Organization;
use App\Models\User;
use App\Support\LegacyPermissionBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    setPermissionsTeamId(0);
    $this->organization = Organization::factory()->create();
});

function legacyRole(string $name, array $keys): Role
{
    foreach ($keys as $key) {
        Permission::findOrCreate($key, 'web');
    }

    $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    $role->syncPermissions($keys);

    return $role;
}

it('grants the view permissions a legacy dotted key stands for', function () {
    $role = legacyRole('Legacy Finance', ['finance.view', 'dashboard.view', 'reports.view']);

    $granted = app(LegacyPermissionBridge::class)->apply($role->fresh());

    expect($granted)->toContain('view-finance', 'view-invoices', 'view executive dashboard', 'view-reports');
    expect($role->fresh()->hasPermissionTo('view-finance'))->toBeTrue();
});

it('lets a legacy Finance Manager into the finance routes that were refusing them', function () {
    $role = legacyRole('Legacy Finance Manager', ['finance.view', 'dashboard.view']);

    $user = User::factory()->companyUser()->create(['organization_id' => $this->organization->id]);
    $user->assignRole($role);

    $this->actingAs($user)->get('/company/finance')->assertForbidden();

    app(LegacyPermissionBridge::class)->applyToAll();

    $this->actingAs($user->fresh())->get('/company/finance')->assertOk();
});

it('only ever adds view permissions and never touches a role without legacy keys', function () {
    $untouched = legacyRole('Plain Role', ['view-leads']);
    $legacy = legacyRole('Legacy Support', ['support.view', 'support.reply']);

    $report = app(LegacyPermissionBridge::class)->applyToAll();

    expect($report)->toHaveKey('Legacy Support')
        ->and($report)->not->toHaveKey('Plain Role')
        ->and($untouched->fresh()->permissions->pluck('name')->all())->toBe(['view-leads']);

    /* Nothing the role held is removed, and nothing that manages is granted. */
    expect($legacy->fresh()->permissions->pluck('name')->all())
        ->toContain('support.view', 'support.reply', 'view-support')
        ->not->toContain('manage-support');
});

it('is safe to run twice', function () {
    $role = legacyRole('Legacy HR', ['employees.view']);

    $bridge = app(LegacyPermissionBridge::class);
    $bridge->apply($role->fresh());

    expect($bridge->apply($role->fresh()))->toBe([]);
});
