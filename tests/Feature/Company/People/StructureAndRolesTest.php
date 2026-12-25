<?php

use App\DepartmentStatus;
use App\Models\CompanyDepartment;
use App\Models\CompanyEmployee;
use App\Models\CompanyTeam;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\TeamStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * The HQ org chart and the role map.
 *
 * Nine departments, nine teams, fourteen roles and roughly ninety permissions
 * existed in this database with no surface at all — `company_employees` files
 * people against a department and a team, and neither could be seen or changed
 * except by writing SQL.
 */
beforeEach(function () {
    setPermissionsTeamId(0);

    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    $this->department = CompanyDepartment::create([
        'name' => 'Revenue',
        'code' => 'REV',
        'status' => DepartmentStatus::Active,
        'sort_order' => 1,
    ]);
});

/* ─────────────────────────────── departments ───────────────────────────── */

it('lists departments with their teams and headcount', function () {
    $team = $this->department->teams()->create([
        'name' => 'Inside Sales',
        'code' => 'REV-IS',
        'status' => TeamStatus::Active,
    ]);

    CompanyEmployee::create([
        'user_id' => User::factory()->create()->id,
        'employee_code' => 'EMP-STRUCT-1',
        'designation' => 'Rep',
        'department_id' => $this->department->id,
        'team_id' => $team->id,
        'employment_status' => 'active',
        'joining_date' => now()->toDateString(),
    ]);

    $this->actingAs($this->admin)
        ->get(route('company.people.structure.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Company/People/StructureWorkspace')
            ->has('departments', 1)
            ->where('departments.0.teams_count', 1)
            ->where('departments.0.employees_count', 1)
            ->where('departments.0.teams.0.name', 'Inside Sales')
        );
});

it('creates a department', function () {
    $this->actingAs($this->admin)
        ->post(route('company.people.structure.departments.store'), [
            'name' => 'Customer Operations',
            'code' => 'CUSOPS',
            'status' => DepartmentStatus::Active->value,
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('company_departments', ['code' => 'CUSOPS', 'status' => 'active']);
});

it('refuses a duplicate department code', function () {
    $this->actingAs($this->admin)
        ->post(route('company.people.structure.departments.store'), [
            'name' => 'Another Revenue',
            'code' => 'REV',
            'status' => DepartmentStatus::Active->value,
        ])
        ->assertSessionHasErrors('code');
});

it('retires a department by status rather than deleting it', function () {
    /* Employees point at it by foreign key; the row has to survive. */
    $this->actingAs($this->admin)
        ->put(route('company.people.structure.departments.update', $this->department), [
            'name' => $this->department->name,
            'code' => $this->department->code,
            'status' => DepartmentStatus::Inactive->value,
        ])
        ->assertSessionHasNoErrors();

    expect($this->department->fresh()->status)->toBe(DepartmentStatus::Inactive)
        ->and(CompanyDepartment::whereKey($this->department->id)->exists())->toBeTrue();
});

/* ────────────────────────────────── teams ──────────────────────────────── */

it('creates a team inside its department', function () {
    $this->actingAs($this->admin)
        ->post(route('company.people.structure.teams.store', $this->department), [
            'name' => 'Field Sales',
            'code' => 'REV-FS',
            'status' => TeamStatus::Active->value,
        ])
        ->assertSessionHasNoErrors();

    $team = CompanyTeam::where('code', 'REV-FS')->sole();

    expect($team->department_id)->toBe($this->department->id);
});

it('refuses a team reached through the wrong department', function () {
    $other = CompanyDepartment::create(['name' => 'Support', 'code' => 'SUP', 'status' => DepartmentStatus::Active]);
    $team = $other->teams()->create(['name' => 'Tier 1', 'code' => 'SUP-T1', 'status' => TeamStatus::Active]);

    $this->actingAs($this->admin)
        ->put(route('company.people.structure.teams.update', [$this->department, $team]), [
            'name' => 'Stolen',
            'code' => 'SUP-T1',
            'status' => TeamStatus::Active->value,
        ])
        ->assertNotFound();

    expect($team->fresh()->name)->toBe('Tier 1');
});

/* ────────────────────────────── authorisation ──────────────────────────── */

it('keeps the org chart from a user without the permissions', function () {
    $nobody = User::factory()->create(['user_type' => UserType::CompanyUser]);

    $this->actingAs($nobody)
        ->get(route('company.people.structure.index'))
        ->assertForbidden();
});

it('lets an HR manager read the chart but a viewer not change it', function () {
    /*
     * `employees.view` reads, `departments.manage` writes — the split the two
     * policies already defined and nothing had ever registered.
     */
    foreach (['employees.view', 'departments.manage'] as $name) {
        Permission::findOrCreate($name, 'web');
    }

    $viewer = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $viewer->givePermissionTo('employees.view');

    $this->actingAs($viewer)->get(route('company.people.structure.index'))->assertOk();

    $this->actingAs($viewer)
        ->post(route('company.people.structure.departments.store'), [
            'name' => 'Nope',
            'code' => 'NOPE',
            'status' => DepartmentStatus::Active->value,
        ])
        ->assertForbidden();
});

/* ────────────────────────────────── roles ──────────────────────────────── */

it('lists roles with their permission and holder counts', function () {
    $role = Role::findOrCreate('Finance Manager', 'web');
    Permission::findOrCreate('view-revenue', 'web');
    $role->givePermissionTo('view-revenue');

    $this->actingAs($this->admin)
        ->get(route('company.people.roles.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Company/People/RolesWorkspace')
            ->has('roles')
            ->has('permissionCount')
        );
});

it('groups the permission matrix by module, in plain words, whatever the naming convention', function () {
    /*
     * Permission names come in four shapes, and only the company ones are offered. The matrix is the curated guide, so a
     * stored name such as `view-crm` or `convert leads` reads as a sentence under its menu area.
     */
    $role = Role::findOrCreate('Matrix Role', 'web');

    foreach (['view-crm', 'crm.view', 'view_crm', 'manage billing'] as $name) {
        Permission::findOrCreate($name, 'web');
    }

    $role->givePermissionTo('view-crm');

    $this->actingAs($this->admin)
        ->get(route('company.people.roles.show', $role))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Company/People/RoleDetail')
            ->where('role.name', 'Matrix Role')
            ->has('matrix')
            ->where('matrix', fn ($matrix) => collect($matrix)->pluck('module')->contains('Sales (CRM)')
                && collect($matrix)->flatMap(fn ($group) => $group['permissions'])->contains(fn ($p) => $p['name'] === 'view-crm' && $p['granted'] === true && $p['label'] === 'Open the sales area'))
        );
});

it('assigns a role inside its own team scope and puts the previous one back', function () {
    /*
     * The team id is global request state. Leaving it moved makes every later
     * permission check look in the wrong team and silently find nothing.
     */
    $role = Role::findOrCreate('Assignable', 'web');
    $target = User::factory()->create(['user_type' => UserType::CompanyUser]);

    setPermissionsTeamId(0);

    $this->actingAs($this->admin)
        ->post(route('company.people.roles.assign', $role), ['user_id' => $target->id])
        ->assertSessionHasNoErrors();

    expect(getPermissionsTeamId())->toBe(0);

    setPermissionsTeamId($role->branch_id);
    expect($target->fresh()->hasRole('Assignable'))->toBeTrue();
});

it('revokes a role from a user', function () {
    $role = Role::findOrCreate('Removable', 'web');
    $target = User::factory()->create(['user_type' => UserType::CompanyUser]);

    setPermissionsTeamId($role->branch_id);
    $target->assignRole($role);
    setPermissionsTeamId(0);

    $this->actingAs($this->admin)
        ->post(route('company.people.roles.revoke', $role), ['user_id' => $target->id])
        ->assertSessionHasNoErrors();

    setPermissionsTeamId($role->branch_id);
    expect($target->fresh()->hasRole('Removable'))->toBeFalse();
});

it('records who gave and who removed a company role, once for each real change', function () {
    $role = Role::findOrCreate('Recorded', 'web');
    $target = User::factory()->create(['user_type' => UserType::CompanyUser]);

    $this->actingAs($this->admin)->post(route('company.people.roles.assign', $role), ['user_id' => $target->id]);
    $this->actingAs($this->admin)->post(route('company.people.roles.assign', $role), ['user_id' => $target->id]);
    $this->actingAs($this->admin)->post(route('company.people.roles.revoke', $role), ['user_id' => $target->id]);
    $this->actingAs($this->admin)->post(route('company.people.roles.revoke', $role), ['user_id' => $target->id]);

    $entries = SecurityAuditLog::query()->whereIn('event', ['company.role_assigned', 'company.role_removed'])->orderBy('id')->get();

    expect($entries->pluck('event')->all())->toBe(['company.role_assigned', 'company.role_removed'])
        ->and($entries->pluck('actor_user_id')->unique()->all())->toBe([$this->admin->id])
        ->and($entries->pluck('subject_id')->map(fn ($id) => (int) $id)->unique()->all())->toBe([$target->id])
        ->and($entries->first()->context['role'])->toBe('Recorded');
});

it('refuses to give a company role to somebody who is not company staff', function () {
    $role = Role::findOrCreate('Company Only', 'web');
    $clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser]);

    $this->actingAs($this->admin)
        ->post(route('company.people.roles.assign', $role), ['user_id' => $clinicUser->id])
        ->assertSessionHasErrors(['user_id' => 'Only company staff can hold a company role.']);

    $this->assertDatabaseMissing('spatie_model_has_roles', ['model_id' => $clinicUser->id, 'role_id' => $role->id]);
    expect(SecurityAuditLog::where('event', 'company.role_assigned')->count())->toBe(0);
});

it('keeps the roles surface from a user without roles.manage', function () {
    $nobody = User::factory()->create(['user_type' => UserType::CompanyUser]);

    $this->actingAs($nobody)->get(route('company.people.roles.index'))->assertForbidden();
    $this->actingAs($nobody)->get(route('company.people.roles.show', Role::findOrCreate('Any', 'web')))->assertForbidden();
});

it('offers no way to edit or delete a role', function () {
    /*
     * `spatie_roles` carries no column marking a system role, and every seeded
     * role has a null `branch_id` — the seeders' template scope. There is no
     * safe rule for who may strip permissions from `Organization Admin`, so the
     * surface does not offer one.
     */
    foreach (['company.people.roles.store', 'company.people.roles.update', 'company.people.roles.destroy'] as $name) {
        expect(Route::has($name))->toBeFalse("route {$name} should not exist yet");
    }
});

it('keeps a clinic role off the company roles page and out of reach of its assignment actions', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    Role::query()->where('name', 'Team Leader')->delete();
    $clinicRole = Role::create(['name' => 'Receptionist', 'guard_name' => 'web']);
    $companyRole = Role::create(['name' => 'Marketing Manager', 'guard_name' => 'web']);

    $this->actingAs($admin)->get(route('company.people.roles.index'))
        ->assertInertia(fn ($page) => $page->where('roles', fn ($roles) => collect($roles)->pluck('name')->all() === ['Marketing Manager']));

    $this->actingAs($admin)->get(route('company.people.roles.show', $clinicRole))->assertNotFound();
    $this->actingAs($admin)->post(route('company.people.roles.assign', $clinicRole), ['user_id' => $admin->id])->assertNotFound();
    $this->actingAs($admin)->get(route('company.people.roles.show', $companyRole))->assertOk();
});

it('offers only company people as holders of a company role', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $rep = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser]);
    $role = Role::create(['name' => 'Marketing Manager', 'guard_name' => 'web']);

    $this->actingAs($admin)->get(route('company.people.roles.show', $role))
        ->assertInertia(fn ($page) => $page->where('assignableUsers', fn ($users) => collect($users)->pluck('id')->contains($rep->id) && ! collect($users)->pluck('id')->contains($clinicUser->id)));
});

it('names the people who are in no team', function () {
    $employee = CompanyEmployee::factory()->create(['team_id' => null]);

    $this->actingAs($this->admin)
        ->get('/company/people/structure')
        ->assertInertia(fn ($page) => $page->where('unplaced', fn ($rows) => collect($rows)->contains('id', $employee->id)));
});

/* ───────────────────────── who may grant authority ─────────────────────── */

function systemAdmin(): User
{
    Permission::findOrCreate('roles.manage', 'web');
    $user = User::factory()->create(['user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    $user->givePermissionTo('roles.manage');

    return $user;
}

it('lets only a master admin give or take CEO', function (string $name, string $action) {
    $role = Role::findOrCreate($name, 'web');
    $colleague = User::factory()->create(['user_type' => UserType::CompanyUser]);

    $this->actingAs(systemAdmin())
        ->postJson(route("company.people.roles.{$action}", $role), ['user_id' => $colleague->id])
        ->assertForbidden();

    expect(SecurityAuditLog::where('event', 'company.role_change_refused')->count())->toBe(1)
        ->and(SecurityAuditLog::whereIn('event', ['company.role_assigned', 'company.role_removed'])->count())->toBe(0);
})->with(['CEO'])->with(['assign', 'revoke']);

it('blocks giving yourself a role', function () {
    $role = Role::findOrCreate('Marketing Manager', 'web');
    $admin = systemAdmin();

    $this->actingAs($admin)->post(route('company.people.roles.assign', $role), ['user_id' => $admin->id])->assertForbidden();

    expect($admin->fresh()->hasRole('Marketing Manager'))->toBeFalse();
});

it('lets a master admin give CEO, and records it', function () {
    $role = Role::findOrCreate('CEO', 'web');
    $colleague = User::factory()->create(['user_type' => UserType::CompanyUser]);

    $this->actingAs($this->admin)
        ->post(route('company.people.roles.assign', $role), ['user_id' => $colleague->id])
        ->assertSessionHasNoErrors();

    expect(SecurityAuditLog::where('event', 'company.role_assigned')->sole()->actor_user_id)->toBe($this->admin->id);
});

it('does not let a new employee be created as CEO by anyone else', function () {
    $role = Role::findOrCreate('CEO', 'web');
    $admin = systemAdmin();
    Permission::findOrCreate('manage-employees', 'web');
    $admin->givePermissionTo('manage-employees');

    $this->actingAs($admin)->post(route('company.people.employees.store'), [
        'name' => 'New Person', 'email' => 'new.person@example.test', 'designation' => 'Rep',
        'department_id' => $this->department->id, 'joining_date' => now()->toDateString(), 'role_id' => $role->id,
    ])->assertForbidden();

    expect(User::where('email', 'new.person@example.test')->exists())->toBeFalse();
});

it('does not offer or give a role the company does not use yet, and still offers the three it does', function () {
    $this->seed(\Database\Seeders\CompanyRoleCatalogueSeeder::class);
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $staff = User::factory()->create(['user_type' => UserType::CompanyUser]);

    $this->actingAs($admin)->get(route('company.people.roles.index'))
        ->assertInertia(fn ($page) => $page->where('roles', fn ($roles) => collect($roles)->pluck('name')->sort()->values()->all() === ['CEO', 'Marketing Manager', 'Support Manager']));

    $this->actingAs($admin)->post(route('company.people.roles.assign', Role::findByName('Sales Manager', 'web')), ['user_id' => $staff->id])->assertStatus(422);
    $this->actingAs($admin)->post(route('company.people.roles.assign', Role::findByName('Support Manager', 'web')), ['user_id' => $staff->id])->assertSessionHasNoErrors();
});
