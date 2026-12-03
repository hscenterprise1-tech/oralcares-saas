<?php

use App\EmploymentStatus;
use App\Mail\CompanyEmployeeInvitationMail;
use App\Models\CompanyDepartment;
use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeInvitation;
use App\Models\CompanyTeam;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\UserType;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Mail::fake();
    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);
    $this->department = CompanyDepartment::factory()->create(['status' => 'active']);
});

/** @param  array<string, mixed>  $overrides */
function newEmployee(array $overrides = []): array
{
    return array_merge([
        'name' => 'Asha Nair',
        'email' => 'asha@oralcares.test',
        'phone' => '+91 98765 43210',
        'designation' => 'Sales Executive',
        'department_id' => test()->department->id,
        'joining_date' => '2026-11-02',
        'send_invite' => true,
    ], $overrides);
}

it('adds an employee, gives the role and emails the invitation', function () {
    $role = Role::create(['name' => 'Field Sales', 'guard_name' => 'web']);

    $response = $this->actingAs($this->admin)
        ->post(route('company.people.employees.store'), newEmployee(['role_id' => $role->id]));

    $response->assertSessionHasNoErrors();

    $employee = CompanyEmployee::query()->whereHas('user', fn ($q) => $q->where('email', 'asha@oralcares.test'))->firstOrFail();

    $response->assertRedirect(route('company.people.employees.show', $employee->id))->assertSessionHas('success');

    expect($employee->employment_status)->toBe(EmploymentStatus::Invited)
        ->and($employee->employee_code)->toBe('EMP-1001')
        ->and($employee->user->phone)->toBe('+91 98765 43210')
        ->and(app(CompanyRoleService::class)->heldBy($employee->user)->pluck('name')->all())->toBe(['Field Sales']);

    Mail::assertSent(CompanyEmployeeInvitationMail::class, fn ($mail) => str_contains(
        $mail->render(),
        route('employee.invitation.show', $employee->invitations()->firstOrFail()->token),
    ));
});

it('numbers each new employee after the last one', function () {
    CompanyEmployee::factory()->create(['employee_code' => 'EMP-1006', 'department_id' => $this->department->id]);
    CompanyEmployee::factory()->create(['employee_code' => 'EMP-100001', 'department_id' => $this->department->id]);

    $this->actingAs($this->admin)->post(route('company.people.employees.store'), newEmployee());

    $this->assertDatabaseHas('company_employees', ['employee_code' => 'EMP-1007']);
});

it('refuses a team from another department', function () {
    $elsewhere = CompanyTeam::factory()->create(['department_id' => CompanyDepartment::factory()->create()->id]);

    $this->actingAs($this->admin)
        ->post(route('company.people.employees.store'), newEmployee(['team_id' => $elsewhere->id]))
        ->assertSessionHasErrors('team_id');

    $this->assertDatabaseMissing('users', ['email' => 'asha@oralcares.test']);
});

it('does not let somebody who cannot manage roles hand one out', function () {
    $role = Role::create(['name' => 'Field Sales', 'guard_name' => 'web']);
    $hr = User::factory()->companyUser()->create();
    CompanyEmployee::factory()->create(['user_id' => $hr->id, 'department_id' => $this->department->id]);
    setPermissionsTeamId(CompanyRoleService::TEAM);
    $hr->givePermissionTo(
        Permission::findOrCreate('manage-employees', 'web'),
        Permission::findOrCreate('view-employees', 'web'),
    );

    $this->actingAs($hr)
        ->post(route('company.people.employees.store'), newEmployee(['role_id' => $role->id]))
        ->assertForbidden();

    $this->assertDatabaseMissing('users', ['email' => 'asha@oralcares.test']);
});

it('lets a member of staff use what their role allows, on a request of their own', function () {
    $role = Role::create(['name' => 'People Viewer', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('view-employees', 'web'));
    $employee = CompanyEmployee::factory()->create(['department_id' => $this->department->id]);

    $this->actingAs($this->admin)
        ->post(route('company.people.roles.assign', $role), ['user_id' => $employee->user_id])
        ->assertSessionHasNoErrors();

    /* A new request starts with no permission team, as it does on the server. */
    setPermissionsTeamId(null);

    $this->actingAs($employee->user->fresh())
        ->get(route('company.people.employees.index'))
        ->assertOk();
});

it('reads those permissions during sign in too', function () {
    $role = Role::create(['name' => 'Director', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::findOrCreate('view executive dashboard', 'web'));
    $employee = CompanyEmployee::factory()->create(['department_id' => $this->department->id]);
    $employee->user->forceFill(['password' => 'a-long-password-2026'])->save();
    app(CompanyRoleService::class)->assign($employee->user, $role);
    setPermissionsTeamId(null);

    $this->post('/company/login', ['email' => $employee->user->email, 'password' => 'a-long-password-2026'])
        ->assertRedirect(route('company.dashboard'));
});

it('keeps the new employee when the invitation email cannot be sent', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('mail server down'));

    $this->actingAs($this->admin)
        ->post(route('company.people.employees.store'), newEmployee())
        ->assertSessionHas('error');

    $this->assertDatabaseHas('users', ['email' => 'asha@oralcares.test']);
});

it('lets the invited person set a password and then sign in', function () {
    $employee = CompanyEmployee::factory()->status(EmploymentStatus::Invited)->create(['department_id' => $this->department->id]);
    $invitation = CompanyEmployeeInvitation::factory()->create(['company_employee_id' => $employee->id, 'email' => $employee->user->email]);

    $this->get(route('employee.invitation.show', $invitation->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/AcceptInvitation')->where('email', $invitation->email)->missing('problem'));

    $this->post(route('employee.invitation.accept', $invitation->token), [
        'password' => 'a-long-password-2026',
        'password_confirmation' => 'a-long-password-2026',
    ])->assertRedirect(route('company.login'))->assertSessionHas('status');

    expect(Hash::check('a-long-password-2026', $employee->user->fresh()->password))->toBeTrue()
        ->and($employee->fresh()->employment_status)->toBe(EmploymentStatus::Active);

    $this->post('/company/login', ['email' => $invitation->email, 'password' => 'a-long-password-2026'])
        ->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($employee->user);
});

it('refuses a short password', function () {
    $invitation = CompanyEmployeeInvitation::factory()->create();

    $this->post(route('employee.invitation.accept', $invitation->token), [
        'password' => 'short1',
        'password_confirmation' => 'short1',
    ])->assertSessionHasErrors('password');

    expect($invitation->fresh()->accepted_at)->toBeNull();
});

it('refuses a link that can no longer be used', function (array $state, EmploymentStatus $status) {
    $employee = CompanyEmployee::factory()->status($status)->create(['department_id' => $this->department->id]);
    $invitation = CompanyEmployeeInvitation::factory()->create(['company_employee_id' => $employee->id, ...$state]);

    $this->get(route('employee.invitation.show', $invitation->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('problem')->missing('token'));

    $this->post(route('employee.invitation.accept', $invitation->token), [
        'password' => 'a-long-password-2026',
        'password_confirmation' => 'a-long-password-2026',
    ])->assertSessionHasErrors('password');

    expect(Hash::check('a-long-password-2026', $employee->user->fresh()->password))->toBeFalse();
})->with([
    'expired' => [['expires_at' => '2020-01-01 00:00:00'], EmploymentStatus::Invited],
    'already used' => [['accepted_at' => '2026-01-01 00:00:00'], EmploymentStatus::Active],
    'withdrawn' => [['revoked_at' => '2026-01-01 00:00:00'], EmploymentStatus::Invited],
    'suspended since' => [[], EmploymentStatus::Suspended],
]);

it('sends a fresh invitation and stops the old link', function () {
    $employee = CompanyEmployee::factory()->status(EmploymentStatus::Invited)->create(['department_id' => $this->department->id]);
    $employee->user->forceFill(['email_verified_at' => null])->save();
    $old = CompanyEmployeeInvitation::factory()->create(['company_employee_id' => $employee->id]);

    $this->actingAs($this->admin)
        ->post(route('company.people.employees.invite', $employee))
        ->assertSessionHas('success');

    expect($old->fresh()->revoked_at)->not->toBeNull()
        ->and($employee->invitations()->whereNull('revoked_at')->count())->toBe(1);
    Mail::assertSent(CompanyEmployeeInvitationMail::class);
});

it('does not invite somebody who already signs in, or somebody who has left', function (EmploymentStatus $status) {
    $employee = CompanyEmployee::factory()->status($status)->create(['department_id' => $this->department->id]);

    $this->actingAs($this->admin)
        ->post(route('company.people.employees.invite', $employee))
        ->assertSessionHas('error');

    Mail::assertNothingSent();
    expect($employee->fresh()->employment_status)->toBe($status);
})->with([EmploymentStatus::Active, EmploymentStatus::Resigned]);

it('changes a profile without touching how the person signs in', function () {
    $employee = CompanyEmployee::factory()->create(['department_id' => $this->department->id]);
    $email = $employee->user->email;

    $this->actingAs($this->admin)->put(route('company.people.employees.update', $employee), [
        'name' => 'New Name',
        'phone' => '9876543210',
        'email' => 'someone-else@oralcares.test',
        'designation' => 'Team Lead',
        'department_id' => $this->department->id,
        'joining_date' => '2026-11-02',
    ])->assertRedirect(route('company.people.employees.show', $employee->id));

    expect($employee->fresh()->designation)->toBe('Team Lead')
        ->and($employee->user->fresh()->only(['name', 'phone', 'email']))->toBe(['name' => 'New Name', 'phone' => '9876543210', 'email' => $email]);
});

it('does not let a person report to somebody under them', function () {
    $lead = CompanyEmployee::factory()->create(['department_id' => $this->department->id]);
    $report = CompanyEmployee::factory()->reportsTo($lead)->create(['department_id' => $this->department->id]);

    $this->actingAs($this->admin)->put(route('company.people.employees.update', $lead), [
        'designation' => 'Team Lead',
        'department_id' => $this->department->id,
        'manager_id' => $report->id,
        'joining_date' => '2026-11-02',
    ])->assertSessionHasErrors('manager_id');
});

it('opens the add form, also from the older link', function () {
    $this->actingAs($this->admin)
        ->get(route('company.people.employees.index', ['create' => 1]))
        ->assertRedirect(route('company.people.employees.create'));

    $this->actingAs($this->admin)
        ->get(route('company.people.employees.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Company/People/EmployeeForm')->where('suggestedCode', 'EMP-1001')->has('departments')->has('roles'));
});

it('sends the profile page its roles, invitation and direct reports', function () {
    $lead = CompanyEmployee::factory()->create(['department_id' => $this->department->id]);
    CompanyEmployee::factory()->reportsTo($lead)->create(['department_id' => $this->department->id]);

    $this->actingAs($this->admin)
        ->get(route('company.people.employees.show', $lead->id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('employee.direct_reports', 1)->has('roles', 0)->where('invitation', null)->where('can.manage', true));
});
