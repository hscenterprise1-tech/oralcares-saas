<?php

declare(strict_types=1);

use App\Models\SecurityAuditLog;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * `company:sync-role-catalogue --apply` changes who may do what, so each role it changes is on the audit trail, written
 * in the same transaction as the change. A report (no --apply) and a second run (nothing left to add) write nothing.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->role = Role::findByName('CRM Manager', 'web');
});

function dropFromCrmManager(string $permission): void
{
    $role = Role::findByName('CRM Manager', 'web');
    $role->revokePermissionTo($permission);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

function catalogueSyncRows(): Collection
{
    return SecurityAuditLog::query()->where('event', 'company.role_catalogue_synced')->get();
}

it('records what it added, to which role, and how many permissions the role held before and after', function () {
    $held = $this->role->permissions()->count();
    dropFromCrmManager('view-organizations');

    $this->artisan('company:sync-role-catalogue', ['--apply' => true])->assertSuccessful();

    $rows = catalogueSyncRows();

    expect($this->role->fresh()->hasPermissionTo('view-organizations'))->toBeTrue()
        ->and($rows)->toHaveCount(1)
        ->and($rows->first()->subject_type)->toBe('Role')
        ->and($rows->first()->subject_id)->toBe($this->role->id)
        ->and($rows->first()->context)->toMatchArray([
            'role' => 'CRM Manager',
            'added' => ['view-organizations'],
            'permissions_before' => $held - 1,
            'permissions_after' => $held,
            'source' => 'company:sync-role-catalogue',
        ]);
});

it('writes nothing when it only reports', function () {
    dropFromCrmManager('view-organizations');

    $this->artisan('company:sync-role-catalogue')->assertSuccessful();

    expect(catalogueSyncRows())->toBeEmpty()
        ->and($this->role->fresh()->hasPermissionTo('view-organizations'))->toBeFalse();
});

it('writes nothing the second time, when there is nothing left to add', function () {
    dropFromCrmManager('view-organizations');

    $this->artisan('company:sync-role-catalogue', ['--apply' => true])->assertSuccessful();
    $this->artisan('company:sync-role-catalogue', ['--apply' => true])->assertSuccessful();

    expect(catalogueSyncRows())->toHaveCount(1);
});

it('leaves every other role exactly as it was', function () {
    $others = Role::query()->where('name', '!=', 'CRM Manager')->get()->mapWithKeys(fn (Role $role) => [$role->name => $role->permissions()->pluck('name')->sort()->values()->all()]);
    dropFromCrmManager('view-organizations');

    $this->artisan('company:sync-role-catalogue', ['--apply' => true])->assertSuccessful();

    $after = Role::query()->where('name', '!=', 'CRM Manager')->get()->mapWithKeys(fn (Role $role) => [$role->name => $role->permissions()->pluck('name')->sort()->values()->all()]);

    expect($after->all())->toBe($others->all());
});
