<?php

declare(strict_types=1);

use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Support\Company\CompanyPermissionGuide;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * The CEO decides what Marketing and Support may do. The screen offers only company permissions, in plain words; the CEO role is
 * fixed; one permission cannot be delegated; every change is on the audit trail; and a change the CEO made is not undone by the
 * catalogue seeder or the sync command.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $this->marketing = Role::findByName('Marketing Manager', 'web');
});

function putPermissions(Role $role, array $names)
{
    return test()->actingAs(test()->admin)->put(route('company.people.roles.permissions.update', $role), ['permissions' => $names]);
}

function heldBy(Role $role): array
{
    return $role->fresh()->permissions()->pluck('name')->sort()->values()->all();
}

it('has a plain-words entry for every permission the CEO holds and no other', function () {
    $ceo = CompanyRoleCatalogue::roles()['CEO']['permissions'];

    expect(array_diff($ceo, CompanyPermissionGuide::names()))->toBe([])
        ->and(array_diff(CompanyPermissionGuide::names(), $ceo))->toBe([]);
});

it('lets the CEO take a permission away and add another, and says what changed', function () {
    $names = collect(heldBy($this->marketing))->reject(fn ($n) => $n === 'view-ai-content')->push('view-support')->values()->all();

    putPermissions($this->marketing, $names)->assertSessionHasNoErrors();

    expect(heldBy($this->marketing))->toBe(collect($names)->sort()->values()->all());

    $row = SecurityAuditLog::query()->where('event', 'company.role_permissions_changed')->latest('id')->firstOrFail();

    expect($row->subject_id)->toBe($this->marketing->id)
        ->and($row->context)->toMatchArray(['role' => 'Marketing Manager', 'added' => ['view-support'], 'removed' => ['view-ai-content']]);
});

it('refuses a permission that cannot be delegated, one that is not a company permission, and the CEO role', function () {
    $held = heldBy($this->marketing);

    putPermissions($this->marketing, [...$held, 'roles.manage'])->assertStatus(422);
    putPermissions($this->marketing, [...$held, 'patients.delete'])->assertSessionHasErrors('permissions.'.count($held));
    putPermissions(Role::findByName('CEO', 'web'), ['view-support'])->assertForbidden();
    putPermissions(Role::findByName('Sales Manager', 'web'), ['view-support'])->assertStatus(422);

    expect(heldBy($this->marketing))->toBe($held);
});

it('keeps a person without roles.manage out, and leaves the role untouched', function () {
    $held = heldBy($this->marketing);
    $other = User::factory()->create(['user_type' => UserType::CompanyUser]);

    $this->actingAs($other)->put(route('company.people.roles.permissions.update', $this->marketing), ['permissions' => []])->assertForbidden();

    expect(heldBy($this->marketing))->toBe($held);
});

it('does not write an audit row when nothing changed', function () {
    putPermissions($this->marketing, heldBy($this->marketing))->assertSessionHasNoErrors();

    expect(SecurityAuditLog::query()->where('event', 'company.role_permissions_changed')->count())->toBe(0);
});

it('is not undone by the seeder or the sync command, until the role is put back', function () {
    $recommended = CompanyRoleCatalogue::roles()['Marketing Manager']['permissions'];
    $names = array_values(array_diff($recommended, ['view-reports']));

    putPermissions($this->marketing, $names)->assertSessionHasNoErrors();
    expect(app(CompanyRoleService::class)->customisedRoleNames())->toBe(['Marketing Manager']);

    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->artisan('company:sync-role-catalogue', ['--apply' => true])->assertSuccessful();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($this->marketing->fresh()->hasPermissionTo('view-reports'))->toBeFalse();

    $this->actingAs($this->admin)->post(route('company.people.roles.permissions.reset', $this->marketing))->assertSessionHasNoErrors();

    expect(heldBy($this->marketing))->toBe(collect($recommended)->sort()->values()->all())
        ->and(app(CompanyRoleService::class)->customisedRoleNames())->toBe([]);
});

it('shows the screen the plain list, with the role flagged as editable only when it may be', function () {
    $page = fn (Role $role) => $this->actingAs($this->admin)->get(route('company.people.roles.show', $role))->original->getData()['page']['props'];

    $marketing = $page($this->marketing);
    $ceo = $page(Role::findByName('CEO', 'web'));

    expect($marketing['role']['label'])->toBe('Marketing')
        ->and($marketing['role']['editable'])->toBeTrue()
        ->and($ceo['role']['editable'])->toBeFalse()
        ->and(collect($marketing['matrix'])->flatMap(fn ($g) => $g['permissions'])->pluck('name')->sort()->values()->all())->toBe(collect(CompanyPermissionGuide::names())->sort()->values()->all());
});
