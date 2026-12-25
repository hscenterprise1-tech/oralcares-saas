<?php

use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\ClinicPasswordTokenPurpose;
use App\ClinicRole;
use App\Models\Branch;
use App\Models\ClinicEmployee;
use App\Models\ClinicEmployeeInvitation;
use App\Models\ClinicMembership;
use App\Models\CompanySubscription;
use App\Models\SecurityAuditLog;
use App\Services\Auth\ClinicPasswordTokenService;
use App\Services\ClinicContext;
use App\Services\ClinicRoleAssignmentService;
use App\Services\ResourceLimitService;
use App\Services\Staff\BranchRoles;
use App\Services\Staff\LoginAccess;
use App\Services\Staff\SecurityActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\ReceptionFixture;

/**
 * Phase 2 completion: what happens to open sessions when access is switched
 * off or a password changes, the sign-in lockout a manager can see and clear,
 * roles set branch by branch, the security trail, and the invitation list.
 */
beforeEach(function () {
    Mail::fake();
    $this->f = ReceptionFixture::make();

    // Every clinic role exists, as the seeder makes them in a real install.
    setPermissionsTeamId(null);
    foreach (ClinicRole::cases() as $role) {
        Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'branch_id' => null])
            ->syncPermissions(collect($role->permissions())->map(fn (string $perm) => Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']))->all());
    }
    $this->east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'East Branch', 'status' => BranchStatus::Active]);
    CompanySubscription::factory()->create([
        'clinic_id' => $this->f->clinic->id, 'max_users' => 5, 'max_doctors' => 2, 'max_staff' => 3, 'max_branches' => 3,
    ]);

    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession(withOwnerMode($this->f->session));
    $this->ownerMembership = fn () => ClinicMembership::query()->withoutGlobalScopes()->find($this->f->session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);

    /** A person with a working login, placed at the given branches. */
    $this->member = function (ClinicRole $role, string $name, array $branches = []): ClinicEmployee {
        [$user] = $this->f->memberWithRole($role);
        $employee = ClinicEmployee::create([
            'clinic_id' => $this->f->clinic->id, 'name' => $name, 'email' => Str::slug($name).'@clinic.test', 'status' => 'active', 'user_id' => $user->id,
        ]);
        $placed = $branches ?: [$this->f->branch];
        $employee->branches()->sync(array_map(fn (Branch $b) => $b->id, $placed));

        // The role is held where the person works, not wherever the fixture put it.
        app(ClinicRoleAssignmentService::class)->syncRoles($user, [], [$this->f->branch]);
        app(ClinicRoleAssignmentService::class)->syncRoles($user, [$role->value], $placed);

        return $employee;
    };

    $this->openSession = fn (int $userId) => DB::table('sessions')->insert([
        'id' => Str::random(40), 'user_id' => $userId, 'ip_address' => '10.0.0.1', 'user_agent' => 'test', 'payload' => '', 'last_activity' => time(),
    ]);

    /** A manager who reaches only East, and may manage staff there. */
    $this->eastManager = function (): array {
        [$user] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
        $membership = ClinicMembership::query()->withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
        $membership->update(['has_all_branches_access' => false]);
        $membership->assignedBranches()->sync([$this->east->id]);
        app(ClinicRoleAssignmentService::class)->syncRoles($user, [ClinicRole::ClinicAdmin->value], [$this->east]);

        return [$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->east->id]];
    };

    $this->auditEvents = fn (string $event) => SecurityAuditLog::query()->where('event', $event)->get();
});

// ------------------------------------------------------- Sessions after switch-off

test('switching a login off ends its open sessions and remember-me, whichever way it is done', function (string $status) {
    $person = ($this->member)(ClinicRole::Receptionist, 'Rita Desk');
    ($this->openSession)($person->user_id);
    ($this->openSession)($person->user_id);
    $person->user->forceFill(['remember_token' => 'old-token'])->save();

    ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => $status, 'reason' => 'Access ended'])->assertRedirect();

    expect(DB::table('sessions')->where('user_id', $person->user_id)->count())->toBe(0)
        ->and($person->user->fresh()->remember_token)->not->toBe('old-token');

    $entry = ($this->auditEvents)('access.sessions_revoked')->first(fn ($log) => ($log->context['reason'] ?? null) === 'status_'.$status);
    expect($entry)->not->toBeNull()
        ->and($entry->context['sessions'])->toBe(2)
        ->and($entry->clinic_id)->toBe($this->f->clinic->id);
})->with(['suspended', 'inactive', 'resigned']);

test('the staff form ends sessions too when it switches a login off', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Form Switch');
    ($this->openSession)($person->user_id);

    ($this->asOwner)()->put(route('admin.employees.update', $person), ['name' => 'Form Switch', 'email' => $person->email, 'status' => 'suspended', 'reason' => 'Under review'])->assertRedirect();

    expect($person->fresh()->status->value)->toBe('suspended')
        ->and(DB::table('sessions')->where('user_id', $person->user_id)->count())->toBe(0);
});

test('reactivating a login does not touch sessions', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Back Again');
    $person->update(['status' => 'suspended', 'reason' => 'Left without notice']);
    ($this->openSession)($person->user_id);

    ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => 'active'])->assertRedirect();

    expect(DB::table('sessions')->where('user_id', $person->user_id)->count())->toBe(1);
});

test('someone who also works at another clinic keeps their sessions, and the trail says why', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Two Clinics');
    $other = ReceptionFixture::make('other-clinic');
    ClinicMembership::factory()->create(['clinic_id' => $other->clinic->id, 'user_id' => $person->user_id, 'status' => ClinicMembershipStatus::Active]);
    ($this->openSession)($person->user_id);

    ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => 'suspended', 'reason' => 'Left without notice'])->assertRedirect();

    expect(DB::table('sessions')->where('user_id', $person->user_id)->count())->toBe(1)
        ->and(($this->auditEvents)('access.sessions_revoked')->last()->context['kept_for_other_clinic'])->toBeTrue();
});

test('a profile with no login is switched off without trouble', function () {
    $nobody = ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'name' => 'Profile Only', 'email' => 'po@clinic.test', 'status' => 'active']);

    ($this->asOwner)()->patch(route('admin.employees.status', $nobody), ['status' => 'inactive', 'reason' => 'On long leave'])->assertRedirect();

    expect($nobody->fresh()->status->value)->toBe('inactive')
        ->and(($this->auditEvents)('access.sessions_revoked'))->toHaveCount(0);
});

// ------------------------------------------------------- Sessions after a password reset

test('choosing a new password through a reset link signs the login out everywhere, and the trail holds no secret', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Reset Rita');
    ($this->openSession)($person->user_id);
    ($this->openSession)($person->user_id);
    $plain = app(ClinicPasswordTokenService::class)->issue($person->user, ClinicPasswordTokenPurpose::Reset);

    $this->post(route('clinic.password.update', $plain), ['password' => 'Brand-New-Pass-77!', 'password_confirmation' => 'Brand-New-Pass-77!'])->assertRedirect();

    expect(DB::table('sessions')->where('user_id', $person->user_id)->count())->toBe(0);

    $entry = ($this->auditEvents)('auth.password_set')->last();
    expect($entry->context['sessions_ended'])->toBe(2)
        ->and(json_encode($entry->context))->not->toContain($plain)->not->toContain('Brand-New-Pass');
});

test('a reset link works once', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Once Only');
    $plain = app(ClinicPasswordTokenService::class)->issue($person->user, ClinicPasswordTokenPurpose::Reset);
    $payload = ['password' => 'Brand-New-Pass-77!', 'password_confirmation' => 'Brand-New-Pass-77!'];

    $this->post(route('clinic.password.update', $plain), $payload)->assertRedirect();
    $second = $this->post(route('clinic.password.update', $plain), ['password' => 'Another-Pass-88!', 'password_confirmation' => 'Another-Pass-88!']);

    expect(Hash::check('Brand-New-Pass-77!', $person->user->fresh()->password))->toBeTrue();
    $second->assertOk();
});

// ------------------------------------------------------- Locked accounts

test('five wrong passwords lock a login, a manager sees it, and unlocking lets them in', function () {
    RateLimiter::clear('x');
    $person = ($this->member)(ClinicRole::Receptionist, 'Locked Lena');
    $email = $person->user->email;

    foreach (range(1, 5) as $_) {
        $this->post('/clinic/login', ['email' => $email, 'password' => 'definitely-wrong'])->assertSessionHasErrors('email');
    }
    $this->post('/clinic/login', ['email' => $email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $row = collect(app(LoginAccess::class)->rows($this->f->clinic, ($this->ownerMembership)()))->firstWhere('id', $person->id);
    expect($row['lock']['locked'])->toBeTrue()
        ->and($row['lock']['failures'])->toBe(5)
        ->and($row['can_unlock'])->toBeTrue()
        ->and(($this->auditEvents)('auth.locked_out'))->toHaveCount(1)
        ->and(json_encode($row))->not->toContain('definitely-wrong');

    ($this->asOwner)()->post(route('admin.logins.unlock', $person))->assertRedirect()->assertSessionHas('success');

    $after = collect(app(LoginAccess::class)->rows($this->f->clinic, ($this->ownerMembership)()))->firstWhere('id', $person->id);
    expect($after['lock']['locked'])->toBeFalse()->and($after['lock']['failures'])->toBe(0)
        ->and(($this->auditEvents)('access.unlocked'))->toHaveCount(1);

    $this->post('/clinic/login', ['email' => $email, 'password' => 'password'])->assertSessionDoesntHaveErrors();
});

test('the failure record holds no password, and what a manager is shown holds no address', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Private Pat');
    $this->post('/clinic/login', ['email' => $person->user->email, 'password' => 'secret-guess-123'])->assertSessionHasErrors('email');

    $stored = json_encode(cache()->get('clinic-signin-failures|'.sha1(Str::lower($person->user->email))));
    $shown = json_encode(collect(app(LoginAccess::class)->rows($this->f->clinic, ($this->ownerMembership)()))->firstWhere('id', $person->id)['lock']);

    expect($stored)->not->toContain('secret-guess-123')
        ->and($shown)->not->toContain('127.0.0.1')->not->toContain('clinic-login')->not->toContain('secret-guess-123');
});

test('unlocking is for managers who can see the person, never for a doctor, yourself or someone at another branch', function () {
    $mainPerson = ($this->member)(ClinicRole::Receptionist, 'Main Mia');
    $eastPerson = ($this->member)(ClinicRole::Receptionist, 'East Eli', [$this->east]);
    [$eastUser, $eastSession] = ($this->eastManager)();
    [$doctorUser, $doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);

    $this->actingAs($eastUser)->withSession($eastSession)->post(route('admin.logins.unlock', $mainPerson))->assertForbidden();
    $this->actingAs($eastUser)->withSession($eastSession)->post(route('admin.logins.unlock', $eastPerson))->assertRedirect()->assertSessionHas('success');
    $this->actingAs($doctorUser)->withSession($doctorSession)->post(route('admin.logins.unlock', $eastPerson))->assertForbidden();

    $self = ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'name' => 'Owner Self', 'email' => 'o@clinic.test', 'status' => 'active', 'user_id' => $this->f->owner->id]);
    ($this->asOwner)()->post(route('admin.logins.unlock', $self))->assertRedirect()->assertSessionHas('error');
});

// ------------------------------------------------------- Roles branch by branch

test('a person can be Receptionist at Main and Billing Staff at East, and each branch enforces its own', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Split Sam', [$this->f->branch, $this->east]);

    ($this->asOwner)()->put(route('admin.branch-access.update', $person), ['branches' => [
        ['branch_id' => $this->f->branch->id, 'roles' => [ClinicRole::Receptionist->value]],
        ['branch_id' => $this->east->id, 'roles' => [ClinicRole::BillingStaff->value]],
    ]])->assertRedirect()->assertSessionHas('success');

    $held = app(BranchRoles::class)->heldByBranch($person->user_id, [$this->f->branch->id, $this->east->id]);
    expect($held[$this->f->branch->id])->toBe([ClinicRole::Receptionist->value])
        ->and($held[$this->east->id])->toBe([ClinicRole::BillingStaff->value]);

    ClinicMembership::query()->withoutGlobalScopes()->where('user_id', $person->user_id)->update(['has_all_branches_access' => true]);
    $at = fn (Branch $branch) => $this->actingAs($person->user->fresh())->withSession([
        ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => ClinicMembership::query()->withoutGlobalScopes()->where('user_id', $person->user_id)->value('id'),
        ClinicContext::SESSION_BRANCH_ID => $branch->id,
    ]);

    // Reports are Billing's, appointments are Reception's.
    $at($this->f->branch)->get('/clinic/appointments')->assertSuccessful();
    expect($at($this->f->branch)->get('/clinic/reports')->status())->toBe(403);
    $at($this->east)->get('/clinic/reports')->assertSuccessful();
    expect($at($this->east)->get('/clinic/appointments')->status())->toBe(403);

    $changes = ($this->auditEvents)('access.roles_changed')->where('subject_id', $person->user_id);
    expect($changes->pluck('context.branch_id')->all())->toContain($this->east->id);
});

test('roles are only set at branches the person works at and the manager reaches', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Placed Pia', [$this->f->branch]);
    $set = fn (int $branchId, array $roles) => ($this->asOwner)()->put(route('admin.branch-access.update', $person), ['branches' => [['branch_id' => $branchId, 'roles' => $roles]]]);

    $set($this->east->id, [ClinicRole::BillingStaff->value])->assertSessionHas('error');
    $set($this->f->branch->id, ['Master Admin'])->assertSessionHas('error');
    $set($this->f->branch->id, [])->assertSessionHas('error');

    $held = app(BranchRoles::class)->heldByBranch($person->user_id, [$this->f->branch->id, $this->east->id]);
    expect($held)->toBe([$this->f->branch->id => [ClinicRole::Receptionist->value]]);
});

test('an East manager sets roles at East only: never for someone at Main, never at a Main branch of a shared person', function () {
    $mainPerson = ($this->member)(ClinicRole::Receptionist, 'Main Max', [$this->f->branch]);
    $sharedPerson = ($this->member)(ClinicRole::Receptionist, 'Shared Sia', [$this->f->branch, $this->east]);
    [$eastUser, $eastSession] = ($this->eastManager)();
    $as = fn () => $this->actingAs($eastUser)->withSession(withAdminConfirmed($eastSession));
    $roles = fn (int $branchId, string $role) => ['branches' => [['branch_id' => $branchId, 'roles' => [$role]]]];
    $heldAtMain = fn (ClinicEmployee $e) => app(BranchRoles::class)->heldByBranch($e->user_id, [$this->f->branch->id])[$this->f->branch->id] ?? [];

    // Someone who works only at Main is out of reach altogether.
    $as()->put(route('admin.branch-access.update', $mainPerson), $roles($this->f->branch->id, ClinicRole::BillingStaff->value))->assertForbidden();
    expect($heldAtMain($mainPerson))->toBe([ClinicRole::Receptionist->value]);

    // A person at both: visible, but only the East entry is the East manager's to set.
    $as()->put(route('admin.branch-access.update', $sharedPerson), $roles($this->f->branch->id, ClinicRole::BillingStaff->value))->assertSessionHas('error');
    expect($heldAtMain($sharedPerson))->toBe([ClinicRole::Receptionist->value]);

    $as()->put(route('admin.branch-access.update', $sharedPerson), $roles($this->east->id, ClinicRole::BillingStaff->value))->assertSessionHas('success');
    expect(app(BranchRoles::class)->heldByBranch($sharedPerson->user_id, [$this->east->id]))->toBe([$this->east->id => [ClinicRole::BillingStaff->value]])
        ->and($heldAtMain($sharedPerson))->toBe([ClinicRole::Receptionist->value]);
});

test('a role change by a manager needs their password confirmed first, and a receptionist cannot make one at all', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Confirm Cy', [$this->east]);
    [$eastUser, $eastSession] = ($this->eastManager)();
    $payload = ['branches' => [['branch_id' => $this->east->id, 'roles' => [ClinicRole::BillingStaff->value]]]];

    $this->actingAs($eastUser)->withSession($eastSession)->put(route('admin.branch-access.update', $person), $payload)->assertForbidden();
    expect(app(BranchRoles::class)->heldByBranch($person->user_id, [$this->east->id]))->toBe([$this->east->id => [ClinicRole::Receptionist->value]]);

    [$deskUser, $deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->actingAs($deskUser)->withSession(withAdminConfirmed($deskSession))->put(route('admin.branch-access.update', $person), $payload)->assertForbidden();
});

test('roles of the owner and of yourself are not set here', function () {
    $ownerRecord = ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'name' => 'The Owner', 'email' => 'owner@clinic.test', 'status' => 'active', 'user_id' => $this->f->owner->id]);
    $ownerRecord->branches()->sync([$this->f->branch->id]);

    ($this->asOwner)()->put(route('admin.branch-access.update', $ownerRecord), ['branches' => [['branch_id' => $this->f->branch->id, 'roles' => [ClinicRole::Receptionist->value]]]])
        ->assertSessionHas('error');

    expect(app(BranchRoles::class)->heldByBranch($this->f->owner->id, [$this->f->branch->id]))->toBe([]);
});

test('moving a login into a doctor role needs a free doctor seat, and moving out frees it', function () {
    $limits = app(ResourceLimitService::class);
    // The plan's two doctor seats are taken by two logins.
    $docA = ($this->member)(ClinicRole::Doctor, 'Dr Seat A');
    $docB = ($this->member)(ClinicRole::Doctor, 'Dr Seat B');
    $nurse = ($this->member)(ClinicRole::Receptionist, 'Desk Dan');
    expect($limits->getCurrentDoctorCount($this->f->clinic))->toBe(2);

    $toDoctor = ['branches' => [['branch_id' => $this->f->branch->id, 'roles' => [ClinicRole::Doctor->value]]]];
    ($this->asOwner)()->put(route('admin.branch-access.update', $nurse), $toDoctor)->assertSessionHas('error');
    expect(app(BranchRoles::class)->heldByBranch($nurse->user_id, [$this->f->branch->id]))->toBe([$this->f->branch->id => [ClinicRole::Receptionist->value]])
        ->and($limits->getCurrentDoctorCount($this->f->clinic))->toBe(2);

    // Dr Seat A becomes a receptionist: the seat is free, and Desk Dan may take it.
    ($this->asOwner)()->put(route('admin.branch-access.update', $docA), ['branches' => [['branch_id' => $this->f->branch->id, 'roles' => [ClinicRole::Receptionist->value]]]])->assertSessionHas('success');
    expect($limits->getCurrentDoctorCount($this->f->clinic))->toBe(1);

    ($this->asOwner)()->put(route('admin.branch-access.update', $nurse), $toDoctor)->assertSessionHas('success');
    expect($limits->getCurrentDoctorCount($this->f->clinic))->toBe(2);
});

test('a role change that would leave the clinic without a staff seat is refused, not half done', function () {
    CompanySubscription::query()->where('clinic_id', $this->f->clinic->id)->update(['max_users' => 3, 'max_doctors' => 1, 'max_staff' => 2]);
    ($this->member)(ClinicRole::Doctor, 'Only Doctor');
    $a = ($this->member)(ClinicRole::Receptionist, 'Staff One');
    ($this->member)(ClinicRole::Receptionist, 'Staff Two');

    ($this->asOwner)()->put(route('admin.branch-access.update', $a), ['branches' => [['branch_id' => $this->f->branch->id, 'roles' => [ClinicRole::Doctor->value]]]])->assertSessionHas('error');

    expect(app(BranchRoles::class)->heldByBranch($a->user_id, [$this->f->branch->id]))->toBe([$this->f->branch->id => [ClinicRole::Receptionist->value]]);
});

test('the branch access page lists each reachable branch with its people and roles', function () {
    ($this->member)(ClinicRole::Receptionist, 'Main Person', [$this->f->branch]);
    ($this->member)(ClinicRole::BillingStaff, 'East Person', [$this->east]);

    ($this->asOwner)()->get(route('admin.branch-access.index'))->assertInertia(fn ($page) => $page
        ->component('ClinicPortal/Staff/BranchAccess')
        ->has('branches', 2)
        ->where('branches.0.people.0.name', 'Main Person')
        ->where('branches.0.people.0.roles', [ClinicRole::Receptionist->value])
        ->where('branches.1.people.0.name', 'East Person')
        ->where('canChangeRoles', true));

    [$eastUser, $eastSession] = ($this->eastManager)();
    $this->actingAs($eastUser)->withSession($eastSession)->get(route('admin.branch-access.index'))->assertInertia(fn ($page) => $page
        ->has('branches', 1)
        ->where('branches.0.name', 'East Branch')
        ->where('canChangeRoles', true));
});

// ------------------------------------------------------- Security activity

test('the security activity shows who did what to whom, and never a secret', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Trail Tina');
    ($this->asOwner)()->post(route('admin.logins.reset', $person));
    ($this->asOwner)()->post(route('admin.logins.sign-out', $person));
    ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => 'suspended', 'reason' => 'Left without notice']);

    $response = ($this->asOwner)()->get(route('admin.security-activity.index'));
    $response->assertInertia(fn ($page) => $page->component('ClinicPortal/Staff/SecurityActivity')->has('rows'));

    $rows = collect($response->inertiaProps('rows'));
    $labels = $rows->pluck('label');
    expect($labels)->toContain('Password link emailed')->toContain('Signed out of every device')->toContain('Status changed')
        ->and($rows->firstWhere('label', 'Status changed')['detail'])->toBe('Active to suspended. Reason: Left without notice')
        ->and($rows->firstWhere('label', 'Status changed')['target'])->toBe('Trail Tina')
        ->and($rows->firstWhere('label', 'Status changed')['actor'])->toBe($this->f->owner->name)
        ->and(json_encode($rows->all()))->not->toContain('token')->not->toContain('password_hash');
});

test('a branch manager sees the activity of their own branch only', function () {
    $mainPerson = ($this->member)(ClinicRole::Receptionist, 'Hidden Hana', [$this->f->branch]);
    $eastPerson = ($this->member)(ClinicRole::Receptionist, 'Shown Sol', [$this->east]);
    ($this->asOwner)()->patch(route('admin.employees.status', $mainPerson), ['status' => 'inactive', 'reason' => 'On long leave']);
    ($this->asOwner)()->patch(route('admin.employees.status', $eastPerson), ['status' => 'inactive', 'reason' => 'On long leave']);
    [$eastUser, $eastSession] = ($this->eastManager)();

    $rows = collect($this->actingAs($eastUser)->withSession($eastSession)->get(route('admin.security-activity.index'))->inertiaProps('rows'));

    expect($rows->pluck('target')->filter()->unique()->values()->all())->toContain('Shown Sol')->not->toContain('Hidden Hana');
});

test('the security activity can be narrowed by type and by name', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Filter Fay');
    ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => 'inactive', 'reason' => 'On long leave']);
    ($this->asOwner)()->post(route('admin.logins.sign-out', $person));

    $access = collect(($this->asOwner)()->get(route('admin.security-activity.index', ['type' => 'access']))->inertiaProps('rows'));
    $staff = collect(($this->asOwner)()->get(route('admin.security-activity.index', ['type' => 'staff']))->inertiaProps('rows'));
    $named = collect(($this->asOwner)()->get(route('admin.security-activity.index', ['q' => 'filter fay']))->inertiaProps('rows'));
    $none = collect(($this->asOwner)()->get(route('admin.security-activity.index', ['q' => 'nobody by this name']))->inertiaProps('rows'));

    expect($access->pluck('event')->unique()->all())->each->toStartWith('access.')
        ->and($staff->pluck('event')->unique()->all())->each->toStartWith('staff.')
        ->and($named->count())->toBeGreaterThan(0)
        ->and($none)->toHaveCount(0);
});

test('the security activity is closed to people who do not manage staff', function () {
    [$doctorUser, $doctorSession] = $this->f->memberWithRole(ClinicRole::Doctor);
    $this->actingAs($doctorUser)->withSession($doctorSession)->get(route('admin.security-activity.index'))->assertForbidden();
    $this->actingAs($doctorUser)->withSession($doctorSession)->get(route('admin.branch-access.index'))->assertForbidden();
    $this->actingAs($doctorUser)->withSession($doctorSession)->get(route('admin.invitations.index'))->assertForbidden();
});

// ------------------------------------------------------- Invitations

test('the invitation list shows every state and who may be resent or cancelled', function () {
    $mk = fn (string $name, array $invite) => tap(ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'name' => $name, 'email' => Str::slug($name).'@clinic.test', 'status' => 'invited']), fn ($e) => ClinicEmployeeInvitation::create([
        'clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $e->id, 'email' => $e->email, 'token' => hash('sha256', Str::random(40)), 'created_by' => $this->f->owner->id,
    ] + $invite));
    $mk('Pending Pam', ['expires_at' => now()->addDays(2)]);
    $mk('Expired Eve', ['expires_at' => now()->subDay()]);
    $mk('Accepted Ann', ['expires_at' => now()->addDays(2), 'accepted_at' => now()]);
    $mk('Cancelled Cal', ['expires_at' => now()->addDays(2), 'revoked_at' => now()]);

    $response = ($this->asOwner)()->get(route('admin.invitations.index'));
    $rows = collect($response->inertiaProps('rows'))->keyBy('name');

    expect($rows->pluck('state', 'name')->all())->toBe(['Cancelled Cal' => 'cancelled', 'Accepted Ann' => 'accepted', 'Expired Eve' => 'expired', 'Pending Pam' => 'pending'])
        ->and($rows['Pending Pam']['can_cancel'])->toBeTrue()->and($rows['Pending Pam']['can_resend'])->toBeTrue()
        ->and($rows['Expired Eve']['can_cancel'])->toBeFalse()->and($rows['Expired Eve']['can_resend'])->toBeTrue()
        ->and($rows['Accepted Ann']['can_resend'])->toBeFalse()
        ->and($response->inertiaProps('counts'))->toMatchArray(['all' => 4, 'pending' => 1, 'expired' => 1, 'accepted' => 1, 'cancelled' => 1])
        ->and(json_encode($rows->all()))->not->toContain('token');
});

test('a branch manager sees only the invitations of their own branch', function () {
    $mk = fn (string $name, Branch $branch) => tap(ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'name' => $name, 'email' => Str::slug($name).'@clinic.test', 'status' => 'invited']), function ($e) use ($branch) {
        $e->branches()->sync([$branch->id]);
        ClinicEmployeeInvitation::create(['clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $e->id, 'email' => $e->email, 'token' => hash('sha256', Str::random(40)), 'expires_at' => now()->addDays(2), 'created_by' => $this->f->owner->id]);
    });
    $mk('Main Invitee', $this->f->branch);
    $mk('East Invitee', $this->east);
    [$eastUser, $eastSession] = ($this->eastManager)();

    $rows = collect($this->actingAs($eastUser)->withSession($eastSession)->get(route('admin.invitations.index'))->inertiaProps('rows'));

    expect($rows->pluck('name')->all())->toBe(['East Invitee']);
});

// ------------------------------------------------------- Who may open what

test('every team page and control is open to the roles that manage staff and closed to the rest', function (ClinicRole $role, bool $allowed) {
    [$user, $session] = $this->f->memberWithRole($role);
    $person = ($this->member)(ClinicRole::Receptionist, 'Probe Pat');
    $invitee = ClinicEmployee::create(['clinic_id' => $this->f->clinic->id, 'name' => 'Probe Invitee', 'email' => 'probe-invitee@clinic.test', 'status' => 'invited']);
    $invitation = ClinicEmployeeInvitation::create(['clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $invitee->id, 'email' => $invitee->email, 'token' => hash('sha256', Str::random(40)), 'expires_at' => now()->addDays(2), 'created_by' => $this->f->owner->id]);

    $as = fn () => $this->actingAs($user)->withSession(withAdminConfirmed($session));
    $pages = [
        route('admin.team.overview'), route('admin.employees.index'), route('admin.doctors.index'), route('admin.logins.index'),
        route('admin.invitations.index'), route('admin.branch-access.index'), route('admin.security-activity.index'), route('admin.employees.show', $person),
    ];
    $writes = [
        ['post', route('admin.logins.unlock', $person)], ['post', route('admin.logins.reset', $person)], ['post', route('admin.logins.sign-out', $person)],
        ['post', route('admin.logins.resend', $invitee)], ['post', route('admin.invitations.revoke', $invitation)],
        ['patch', route('admin.employees.status', $person), ['status' => 'inactive', 'reason' => 'On long leave']],
        ['put', route('admin.branch-access.update', $person), ['branches' => [['branch_id' => $this->f->branch->id, 'roles' => [ClinicRole::Receptionist->value]]]]],
    ];

    $wrong = [];
    foreach ($pages as $url) {
        $status = $as()->get($url)->status();
        if (($status === 403) === $allowed) {
            $wrong[] = "GET {$url} gave {$status}";
        }
    }
    foreach ($writes as $write) {
        $status = $as()->{$write[0]}($write[1], $write[2] ?? [])->status();
        if (($status === 403) === $allowed) {
            $wrong[] = strtoupper($write[0])." {$write[1]} gave {$status}";
        }
    }

    expect($wrong)->toBe([]);
})->with([
    'Clinic Admin' => [ClinicRole::ClinicAdmin, true],
    'Doctor' => [ClinicRole::Doctor, false],
    'Receptionist' => [ClinicRole::Receptionist, false],
    'Billing Staff' => [ClinicRole::BillingStaff, false],
]);

test('nobody signed out of the clinic reaches any team page or control', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Guest Probe');

    foreach ([route('admin.team.overview'), route('admin.logins.index'), route('admin.branch-access.index'), route('admin.security-activity.index'), route('admin.invitations.index')] as $url) {
        $this->get($url)->assertRedirect();
    }
    $this->post(route('admin.logins.unlock', $person))->assertRedirect();
    $this->put(route('admin.branch-access.update', $person), [])->assertRedirect();
});

// ------------------------------------------------------- Typed reasons

test('switching a login off needs a typed reason, and nothing changes without one', function (string $status) {
    $person = ($this->member)(ClinicRole::Receptionist, 'Reason Rita');
    ($this->openSession)($person->user_id);

    $asOwner = fn (array $data) => ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => $status] + $data);

    $asOwner([])->assertSessionHasErrors('reason');
    $asOwner(['reason' => '   '])->assertSessionHasErrors('reason');
    $asOwner(['reason' => 'abcd'])->assertSessionHasErrors('reason');
    $asOwner(['reason' => str_repeat('x', 301)])->assertSessionHasErrors('reason');

    expect($person->fresh()->status->value)->toBe('active')
        ->and(DB::table('sessions')->where('user_id', $person->user_id)->count())->toBe(1)
        ->and(($this->auditEvents)('access.sessions_revoked'))->toHaveCount(0);

    $asOwner(['reason' => '  Resigned by email on Friday  '])->assertSessionHasNoErrors();

    expect($person->fresh()->status->value)->toBe($status)
        ->and(DB::table('sessions')->where('user_id', $person->user_id)->count())->toBe(0);
})->with(['suspended', 'inactive', 'resigned']);

test('the reason is kept in the trail as typed, trimmed, and shown on Security activity', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Trail Tess');
    ($this->openSession)($person->user_id);

    ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => 'suspended', 'reason' => '  Under review after a complaint  ']);

    $changed = ($this->auditEvents)('staff.status_changed')->first();
    $revoked = ($this->auditEvents)('access.sessions_revoked')->first();
    expect($changed->context['reason'])->toBe('Under review after a complaint')
        ->and($revoked->context['note'])->toBe('Under review after a complaint')
        ->and($revoked->context['reason'])->toBe('status_suspended');

    $entries = collect(app(SecurityActivity::class)->recent($this->f->clinic, ($this->ownerMembership)(), null, null)['rows']);
    expect($entries->pluck('detail')->filter()->implode(' | '))->toContain('Reason: Under review after a complaint');
});

test('reactivating, signing out and unlocking take a reason but never need one', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Optional Olive');

    // Sign out: with and without.
    ($this->asOwner)()->post(route('admin.logins.sign-out', $person))->assertSessionHasNoErrors()->assertSessionHas('success');
    ($this->asOwner)()->post(route('admin.logins.sign-out', $person), ['reason' => 'Left a shared computer open'])->assertSessionHasNoErrors();
    ($this->asOwner)()->post(route('admin.logins.sign-out', $person), ['reason' => 'x'])->assertSessionHasErrors('reason');

    $notes = ($this->auditEvents)('access.sessions_revoked')->pluck('context.note')->all();
    expect($notes)->toContain('Left a shared computer open')->toContain(null);

    // Unlock: with a reason.
    ($this->asOwner)()->post(route('admin.logins.unlock', $person), ['reason' => 'Asked by phone, identity checked'])->assertSessionHasNoErrors();
    expect(($this->auditEvents)('access.unlocked')->first()->context['note'])->toBe('Asked by phone, identity checked');

    // Reactivate: no reason.
    $person->update(['status' => 'suspended']);
    ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => 'active'])->assertSessionHasNoErrors();
    expect($person->fresh()->status->value)->toBe('active');
});

test('the staff form asks for the same reason when it switches a login off, and not otherwise', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Form Fay');
    $payload = ['name' => 'Form Fay', 'email' => $person->email];

    ($this->asOwner)()->put(route('admin.employees.update', $person), $payload + ['status' => 'suspended'])->assertSessionHasErrors('reason');
    expect($person->fresh()->status->value)->toBe('active');

    // Saving without changing the status needs none, even if the status is an "off" one already.
    ($this->asOwner)()->put(route('admin.employees.update', $person), $payload + ['status' => 'active'])->assertSessionHasNoErrors();

    ($this->asOwner)()->put(route('admin.employees.update', $person), $payload + ['status' => 'suspended', 'reason' => 'Pending an investigation'])->assertSessionHasNoErrors();
    expect($person->fresh()->status->value)->toBe('suspended');

    ($this->asOwner)()->put(route('admin.employees.update', $person), $payload + ['status' => 'suspended'])->assertSessionHasNoErrors();
});

test('a status change keeps only the typed reason in the trail, never other request fields', function () {
    $person = ($this->member)(ClinicRole::Receptionist, 'Plain Pam');

    ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => 'inactive', 'reason' => '<script>alert(1)</script> left the clinic', 'password' => 'Should-Not-Be-Kept-1!', 'token' => 'abc123secrettoken']);

    $json = SecurityAuditLog::query()->get()->map(fn ($log) => json_encode($log->context))->implode(' ');
    expect($json)->not->toContain('Should-Not-Be-Kept-1!')->not->toContain('abc123secrettoken');
});

test('a pasted link is refused as a reason, so a sign-in or reset link never reaches the trail', function (string $typed) {
    $person = ($this->member)(ClinicRole::Receptionist, 'Link Lee');

    ($this->asOwner)()->patch(route('admin.employees.status', $person), ['status' => 'suspended', 'reason' => $typed])->assertSessionHasErrors('reason');

    expect($person->fresh()->status->value)->toBe('active')
        ->and(SecurityAuditLog::query()->where('event', 'staff.status_changed')->count())->toBe(0);
})->with([
    'a web address' => 'See https://oralcares.test/clinic/invitation/abc for details',
    'a bare domain' => 'Reset done at www.example.com/reset-link now',
    'an invitation path' => 'Used /invitation/8f3c to get in',
]);
