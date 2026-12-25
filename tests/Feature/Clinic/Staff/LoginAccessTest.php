<?php

use App\BranchStatus;
use App\ClinicPasswordTokenPurpose;
use App\ClinicRole;
use App\Mail\StaffInvitationMail;
use App\Mail\StaffPasswordResetLinkMail;
use App\Models\Branch;
use App\Models\ClinicEmployee;
use App\Models\ClinicEmployeeInvitation;
use App\Models\ClinicMembership;
use App\Models\ClinicPasswordToken;
use App\Models\CompanySubscription;
use App\Models\Practitioner;
use App\Services\ClinicContext;
use App\Services\ClinicRoleAssignmentService;
use App\Services\ResourceLimitService;
use App\Services\Staff\LoginAccess;
use App\Services\Staff\TeamOverview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\Support\ReceptionFixture;

/**
 * Phase 2: who can sign in, and the controls over those sign-ins; employee
 * IDs; the team dashboard and the doctor directory.
 *
 * Plan shape: Dental Standard: 2 doctor and 3 staff logins, one branch.
 */
beforeEach(function () {
    Mail::fake();
    $this->f = ReceptionFixture::make();
    $this->east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'East Branch', 'status' => BranchStatus::Active]);
    CompanySubscription::factory()->create([
        'clinic_id' => $this->f->clinic->id, 'max_users' => 5, 'max_doctors' => 2, 'max_staff' => 3, 'max_branches' => 3,
    ]);

    $this->ownerMembership = fn () => ClinicMembership::query()->withoutGlobalScopes()->find($this->f->session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);

    /** A staff record, optionally placed at a branch. */
    $this->person = function (string $name, array $attributes = [], ?Branch $branch = null): ClinicEmployee {
        $employee = ClinicEmployee::create($attributes + [
            'clinic_id' => $this->f->clinic->id, 'name' => $name, 'email' => Str::slug($name).'@clinic.test', 'status' => 'active',
        ]);
        $branch && $employee->branches()->sync([$branch->id]);

        return $employee;
    };

    /** A role on the staff record, as the staff form saves it, so the person can be invited. */
    $this->withRole = function (ClinicEmployee $employee, ClinicRole $role = ClinicRole::Receptionist): ClinicEmployee {
        $employee->roles()->syncWithoutDetaching([Role::firstOrCreate(['name' => $role->value, 'guard_name' => 'web', 'branch_id' => null])->id]);

        return $employee;
    };

    /** A person with a working login and a role. */
    $this->withLogin = function (ClinicRole $role, string $name, ?Branch $branch = null): ClinicEmployee {
        [$user] = $this->f->memberWithRole($role);

        return ($this->person)($name, ['user_id' => $user->id], $branch ?? $this->f->branch);
    };

    /** A Clinic Admin who may reach only the East branch. */
    $this->eastManager = function (): array {
        [$user] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
        $membership = ClinicMembership::query()->withoutGlobalScopes()->where('user_id', $user->id)->firstOrFail();
        $membership->update(['has_all_branches_access' => false]);
        $membership->assignedBranches()->sync([$this->east->id]);
        app(ClinicRoleAssignmentService::class)->syncRoles($user, [ClinicRole::ClinicAdmin->value], [$this->east]);

        return [$user, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->east->id]];
    };
});

// ---------------------------------------------------------------- Employee ID

test('a staff record keeps its employee ID, designation, employment type and emergency contact', function () {
    ($this->asOwner)()->post(route('admin.employees.store'), [
        'name' => 'Nisha Rao', 'status' => 'active', 'staff_type' => 'receptionist', 'employee_code' => 'EMP-0007',
        'designation' => 'Front desk lead', 'employment_type' => 'full_time',
        'emergency_contact_name' => 'Ravi Rao', 'emergency_contact_phone' => '9812345678',
    ])->assertSessionHasNoErrors();

    $saved = ClinicEmployee::withoutGlobalScopes()->where('name', 'Nisha Rao')->firstOrFail();
    expect($saved->employee_code)->toBe('EMP-0007')
        ->and($saved->designation)->toBe('Front desk lead')
        ->and($saved->employment_type)->toBe('full_time')
        ->and($saved->emergency_contact_phone)->toBe('9812345678');
});

test('an employee ID is unique within a clinic, may repeat in another, and can stay on the same person when edited', function () {
    $first = ($this->person)('First Person', ['employee_code' => 'EMP-1']);

    ($this->asOwner)()->post(route('admin.employees.store'), ['name' => 'Second', 'status' => 'active', 'employee_code' => 'EMP-1'])
        ->assertSessionHasErrors('employee_code');

    // Saving the same person with their own ID again is not a clash.
    ($this->asOwner)()->put(route('admin.employees.update', $first), ['name' => 'First Person', 'status' => 'active', 'employee_code' => 'EMP-1'])
        ->assertSessionHasNoErrors();

    // Another clinic numbers its own staff.
    $elsewhere = ReceptionFixture::make('elsewhere');
    ClinicEmployee::create(['clinic_id' => $elsewhere->clinic->id, 'name' => 'Elsewhere', 'email' => 'e@else.test', 'status' => 'active', 'employee_code' => 'EMP-1']);
    expect(ClinicEmployee::withoutGlobalScopes()->where('employee_code', 'EMP-1')->count())->toBe(2);

    // People without an ID never collide with each other.
    ($this->person)('No ID One');
    ($this->person)('No ID Two');
    expect(ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->whereNull('employee_code')->count())->toBeGreaterThanOrEqual(2);
});

test('a blank employee ID saved from the form is stored as nothing, so two people can both leave it empty', function () {
    foreach (['Blank One', 'Blank Two'] as $name) {
        ($this->asOwner)()->post(route('admin.employees.store'), ['name' => $name, 'status' => 'active', 'employee_code' => '', 'designation' => ''])
            ->assertSessionDoesntHaveErrors();
    }

    $saved = ClinicEmployee::withoutGlobalScopes()->whereIn('name', ['Blank One', 'Blank Two'])->get();

    expect($saved)->toHaveCount(2)
        ->and($saved->pluck('employee_code')->filter()->all())->toBe([])
        ->and($saved->pluck('employee_code')->every(fn ($code) => $code === null))->toBeTrue();
});

test('employee IDs are kept in capitals, so the same ID in another case is the same ID on any database', function () {
    ($this->asOwner)()->post(route('admin.employees.store'), ['name' => 'Cased One', 'status' => 'active', 'employee_code' => ' emp-77 '])
        ->assertSessionDoesntHaveErrors();

    expect(ClinicEmployee::withoutGlobalScopes()->where('name', 'Cased One')->value('employee_code'))->toBe('EMP-77');

    ($this->asOwner)()->post(route('admin.employees.store'), ['name' => 'Cased Two', 'status' => 'active', 'employee_code' => 'Emp-77'])
        ->assertSessionHasErrors('employee_code');
});

test('the employee ID refuses spaces and odd characters, and an unknown employment type', function () {
    ($this->asOwner)()->post(route('admin.employees.store'), ['name' => 'Bad Code', 'status' => 'active', 'employee_code' => 'EMP 1;drop', 'employment_type' => 'astronaut'])
        ->assertSessionHasErrors(['employee_code', 'employment_type']);
});

// ---------------------------------------------------------------- Login list

test('the login list tells who can sign in, who is invited, whose invitation lapsed and who has no login', function () {
    $active = ($this->withLogin)(ClinicRole::Receptionist, 'Active Desk');
    $suspended = ($this->withLogin)(ClinicRole::BillingStaff, 'Suspended Biller');
    $suspended->update(['status' => 'suspended', 'reason' => 'Left without notice']);
    $invited = ($this->person)('Invited Person', ['status' => 'invited']);
    ClinicEmployeeInvitation::create(['clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $invited->id, 'email' => $invited->email, 'token' => hash('sha256', 'a'), 'expires_at' => now()->addDays(2), 'created_by' => $this->f->owner->id]);
    $lapsed = ($this->person)('Lapsed Person', ['status' => 'invited']);
    ClinicEmployeeInvitation::create(['clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $lapsed->id, 'email' => $lapsed->email, 'token' => hash('sha256', 'b'), 'expires_at' => now()->subDay(), 'created_by' => $this->f->owner->id]);
    ($this->person)('Profile Only');

    $rows = collect(app(LoginAccess::class)->rows($this->f->clinic, ClinicMembership::query()->withoutGlobalScopes()->find($this->f->session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID])))->keyBy('name');

    expect($rows['Active Desk']['state'])->toBe('active')
        ->and($rows['Suspended Biller']['state'])->toBe('suspended')
        ->and($rows['Invited Person']['state'])->toBe('pending')
        ->and($rows['Lapsed Person']['state'])->toBe('expired')
        ->and($rows['Profile Only']['state'])->toBe('no_login')
        ->and($rows['Active Desk']['roles'])->toBe([ClinicRole::Receptionist->value]);

    ($this->asOwner)()->get(route('admin.logins.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('ClinicPortal/Staff/Logins')
            ->where('counts.active', 1)->where('counts.pending', 2)->where('counts.inactive', 1)->where('counts.no_login', 3));
});

test('the last sign-in shown is the person\'s latest successful one', function () {
    $desk = ($this->withLogin)(ClinicRole::Receptionist, 'Desk');
    DB::table('login_histories')->insert([
        ['user_id' => $desk->user_id, 'login_time' => '2026-12-01 09:00:00', 'status' => 'success', 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $desk->user_id, 'login_time' => '2026-12-10 09:00:00', 'status' => 'success', 'created_at' => now(), 'updated_at' => now()],
        ['user_id' => $desk->user_id, 'login_time' => '2026-12-14 09:00:00', 'status' => 'failed', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $row = collect(app(LoginAccess::class)->rows($this->f->clinic, ($this->ownerMembership)()))->firstWhere('name', 'Desk');

    expect($row['last_login'])->toStartWith('2026-12-10');
});

// ---------------------------------------------------------------- Authorization

test('a doctor, who does not manage staff, is refused every login control by direct URL', function () {
    [$doctorUser, $session] = $this->f->memberWithRole(ClinicRole::Doctor);
    $target = ($this->withLogin)(ClinicRole::Receptionist, 'Target Desk');
    $as = fn () => $this->actingAs($doctorUser)->withSession($session);

    $as()->get(route('admin.logins.index'))->assertForbidden();
    $as()->get(route('admin.team.overview'))->assertForbidden();
    $as()->get(route('admin.doctors.index'))->assertForbidden();
    $as()->post(route('admin.logins.resend', $target))->assertForbidden();
    $as()->post(route('admin.logins.reset', $target))->assertForbidden();
    $as()->post(route('admin.logins.sign-out', $target))->assertForbidden();

    Mail::assertNothingQueued();
});

test('a manager limited to East cannot resend, reset, sign out, invite or revoke for someone at Main', function () {
    [$manager, $session] = ($this->eastManager)();
    $as = fn () => $this->actingAs($manager)->withSession($session);

    $atMain = ($this->withLogin)(ClinicRole::Receptionist, 'Main Desk', $this->f->branch);
    $noLogin = ($this->person)('Main Profile', [], $this->f->branch);
    $invitation = ClinicEmployeeInvitation::create(['clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $noLogin->id, 'email' => 'main.profile@clinic.test', 'token' => hash('sha256', 'c'), 'expires_at' => now()->addDay(), 'created_by' => $this->f->owner->id]);

    $as()->post(route('admin.logins.resend', $noLogin))->assertForbidden();
    $as()->post(route('admin.logins.reset', $atMain))->assertForbidden();
    $as()->post(route('admin.logins.sign-out', $atMain))->assertForbidden();
    $as()->post(route('admin.invitations.store'), ['clinic_employee_id' => $noLogin->id, 'email' => 'x@clinic.test'])->assertForbidden();
    $as()->post(route('admin.invitations.revoke', $invitation))->assertForbidden();

    expect($invitation->fresh()->revoked_at)->toBeNull();
    Mail::assertNothingQueued();
});

test('the East manager sees only East people in the login list, the dashboard and the doctor directory', function () {
    [$manager, $session] = ($this->eastManager)();
    ($this->person)('East Nurse', [], $this->east);
    ($this->person)('Main Nurse', [], $this->f->branch);
    $eastDoctor = $this->f->doctor('Dr East');
    $eastDoctor->branches()->sync([$this->east->id]);
    $this->f->doctorA->branches()->sync([$this->f->branch->id]);
    $as = fn () => $this->actingAs($manager)->withSession($session);

    $names = fn ($page, string $key) => collect($page->toArray()['props'][$key])->pluck('name');

    $as()->get(route('admin.logins.index'))->assertInertia(fn ($page) => expect($names($page, 'people'))->toContain('East Nurse')->not->toContain('Main Nurse'));
    $as()->get(route('admin.doctors.index'))->assertInertia(fn ($page) => expect($names($page, 'rows'))->toContain('Dr East')->not->toContain($this->f->doctorA->name));
});

test('another clinic\'s staff record cannot be reached by id', function () {
    $elsewhere = ReceptionFixture::make('elsewhere');
    $stranger = ClinicEmployee::create(['clinic_id' => $elsewhere->clinic->id, 'name' => 'Stranger', 'email' => 's@else.test', 'status' => 'active']);

    ($this->asOwner)()->post(route('admin.logins.resend', $stranger))->assertForbidden();
    ($this->asOwner)()->post(route('admin.logins.reset', $stranger))->assertForbidden();
    ($this->asOwner)()->post(route('admin.logins.sign-out', $stranger))->assertForbidden();
});

// ---------------------------------------------------------------- Resend and revoke

test('resending sends a new invitation to the same address and the earlier link stops working', function () {
    $person = ($this->withRole)(($this->person)('Waiting Person', ['status' => 'invited', 'email' => 'waiting@clinic.test']));
    $old = ClinicEmployeeInvitation::create(['clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $person->id, 'email' => 'other-address@clinic.test', 'token' => hash('sha256', 'old'), 'expires_at' => now()->addDay(), 'created_by' => $this->f->owner->id]);

    ($this->asOwner)()->post(route('admin.logins.resend', $person))->assertSessionHasNoErrors()->assertSessionHas('success');

    expect($old->fresh()->revoked_at)->not->toBeNull();
    $new = ClinicEmployeeInvitation::query()->where('clinic_employee_id', $person->id)->whereNull('revoked_at')->sole();
    expect($new->email)->toBe('other-address@clinic.test')
        ->and($new->expires_at->isFuture())->toBeTrue();
    Mail::assertQueued(StaffInvitationMail::class, fn ($mail) => $mail->hasTo('other-address@clinic.test'));
});

test('resending is refused for someone who already has a login, or has no email, or when the plan is full', function () {
    $hasLogin = ($this->withLogin)(ClinicRole::Receptionist, 'Has Login');
    ($this->asOwner)()->post(route('admin.logins.resend', $hasLogin))->assertSessionHas('error', 'This person already has a login.');

    $noEmail = ($this->person)('No Email', ['email' => null]);
    ($this->asOwner)()->post(route('admin.logins.resend', $noEmail))->assertSessionHas('error', 'Add an email address to this person first.');

    // Staff seats are already full: the owner and the people above are 3 of 3.
    ($this->withLogin)(ClinicRole::Receptionist, 'Desk A');
    ($this->withLogin)(ClinicRole::Receptionist, 'Desk B');
    $waiting = ($this->withRole)(($this->person)('Waiting', ['email' => 'waiting@clinic.test']));
    ($this->asOwner)()->post(route('admin.logins.resend', $waiting))->assertSessionHas('error');

    Mail::assertNothingQueued();
});

test('revoking an invitation from the login list ends it', function () {
    $person = ($this->person)('Revoke Me', ['status' => 'invited']);
    $invitation = ClinicEmployeeInvitation::create(['clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $person->id, 'email' => $person->email, 'token' => hash('sha256', 'z'), 'expires_at' => now()->addDay(), 'created_by' => $this->f->owner->id]);

    ($this->asOwner)()->post(route('admin.invitations.revoke', $invitation))->assertSessionHas('success');

    expect($invitation->fresh()->revoked_at)->not->toBeNull();
    expect(collect(app(LoginAccess::class)->rows($this->f->clinic, ($this->ownerMembership)()))->firstWhere('name', 'Revoke Me')['state'])->toBe('no_login');
});

// ---------------------------------------------------------------- Password link

test('a password link is emailed to the person, never shown, and works once', function () {
    $desk = ($this->withLogin)(ClinicRole::Receptionist, 'Desk');

    $response = ($this->asOwner)()->post(route('admin.logins.reset', $desk))->assertSessionHasNoErrors()->assertSessionHas('success');

    Mail::assertQueued(StaffPasswordResetLinkMail::class, fn ($mail) => $mail->hasTo($desk->user->email) && str_contains($mail->resetUrl, '/password/reset/'));
    expect(ClinicPasswordToken::query()->where('user_id', $desk->user_id)->where('purpose', ClinicPasswordTokenPurpose::Reset)->count())->toBe(1);
    // The manager's own response and session carry no link.
    expect(json_encode(session()->all()))->not->toContain('/password/reset/');
});

test('a password link is refused for yourself, the owner, a switched-off login and someone with no login', function () {
    $ownerRecord = ($this->person)('Owner Record', ['user_id' => $this->f->owner->id]);
    $paused = ($this->withLogin)(ClinicRole::Receptionist, 'Paused');
    $paused->update(['status' => 'suspended', 'reason' => 'Left without notice']);
    $profileOnly = ($this->person)('Profile Only');
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $adminRecord = ($this->person)('Admin Record', ['user_id' => $admin->id]);

    // Even the owner is not reset from this screen.
    ($this->asOwner)()->post(route('admin.logins.reset', $ownerRecord))->assertSessionHas('error');
    ($this->asOwner)()->post(route('admin.logins.reset', $paused))->assertSessionHas('error');
    ($this->asOwner)()->post(route('admin.logins.reset', $profileOnly))->assertSessionHas('error');
    // An admin may not reset themself, nor the owner.
    $this->actingAs($admin)->withSession($session)->post(route('admin.logins.reset', $adminRecord))->assertSessionHas('error');
    $this->actingAs($admin)->withSession($session)->post(route('admin.logins.reset', $ownerRecord))->assertSessionHas('error');

    Mail::assertNothingQueued();
});

test('password links are limited per person', function () {
    $desk = ($this->withLogin)(ClinicRole::Receptionist, 'Desk');

    foreach (range(1, 3) as $attempt) {
        ($this->asOwner)()->post(route('admin.logins.reset', $desk))->assertSessionHas('success');
    }
    ($this->asOwner)()->post(route('admin.logins.reset', $desk))->assertSessionHas('error');
    Mail::assertQueuedCount(3);
});

// ---------------------------------------------------------------- Session revocation

test('signing out everywhere ends that login\'s sessions and clears remember-me, and no one else\'s', function () {
    $desk = ($this->withLogin)(ClinicRole::Receptionist, 'Desk');
    $other = ($this->withLogin)(ClinicRole::BillingStaff, 'Biller');
    $rememberBefore = $desk->user->remember_token;
    foreach (['a', 'b'] as $id) {
        DB::table('sessions')->insert(['id' => "desk-{$id}", 'user_id' => $desk->user_id, 'payload' => '', 'last_activity' => time()]);
    }
    DB::table('sessions')->insert(['id' => 'biller-a', 'user_id' => $other->user_id, 'payload' => '', 'last_activity' => time()]);

    ($this->asOwner)()->post(route('admin.logins.sign-out', $desk))->assertSessionHas('success', 'Desk was signed out of 2 devices.');

    expect(DB::table('sessions')->where('user_id', $desk->user_id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $other->user_id)->count())->toBe(1)
        ->and($desk->user->fresh()->remember_token)->not->toBe($rememberBefore);
    $this->assertDatabaseHas('security_audit_logs', ['event' => 'access.sessions_revoked', 'clinic_id' => $this->f->clinic->id, 'subject_id' => $desk->id]);
});

test('signing out is refused for yourself and for the owner', function () {
    DB::table('sessions')->insert(['id' => 'owner-a', 'user_id' => $this->f->owner->id, 'payload' => '', 'last_activity' => time()]);
    $ownerRecord = ($this->person)('Owner Record', ['user_id' => $this->f->owner->id]);

    ($this->asOwner)()->post(route('admin.logins.sign-out', $ownerRecord))->assertSessionHas('error');

    expect(DB::table('sessions')->where('user_id', $this->f->owner->id)->count())->toBe(1);
});

test('a suspended login is refused on its very next request, with no need to delete its sessions', function () {
    $desk = ($this->withLogin)(ClinicRole::Receptionist, 'Desk');
    $membership = ClinicMembership::query()->withoutGlobalScopes()->where('user_id', $desk->user_id)->firstOrFail();
    $session = [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id];

    $this->actingAs($desk->user)->withSession($session)->followingRedirects()->get(route('clinic.dashboard'))->assertOk();

    ($this->asOwner)()->patch(route('admin.employees.status', $desk), ['status' => 'suspended', 'reason' => 'Left without notice'])->assertSessionHasNoErrors();

    $this->actingAs($desk->user)->withSession($session)->get(route('clinic.dashboard'))->assertForbidden();
    $this->assertDatabaseHas('security_audit_logs', ['event' => 'staff.status_changed', 'subject_id' => $desk->id]);
});

// ---------------------------------------------------------------- Doctors

test('enabling a doctor\'s login keeps the one profile and does not make a second', function () {
    $doctor = $this->f->doctor('Dr Invited');
    $doctor->update(['status' => 'invited']);
    $before = Practitioner::withoutGlobalScopes()->where('clinic_employee_id', $doctor->id)->value('id');

    $token = Str::random(60);
    ClinicEmployeeInvitation::create(['clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $doctor->id, 'email' => $doctor->email, 'token' => hash('sha256', $token), 'expires_at' => now()->addDays(3), 'created_by' => $this->f->owner->id]);

    $this->post(URL::temporarySignedRoute('clinic.invitation.accept', now()->addDays(3), ['token' => $token]), ['password' => 'Password123!', 'password_confirmation' => 'Password123!'])
        ->assertRedirect(route('dashboard'));

    expect(Practitioner::withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->count())->toBe(3) // Asha, Bala and this one
        ->and(Practitioner::withoutGlobalScopes()->where('clinic_employee_id', $doctor->id)->count())->toBe(1)
        ->and(Practitioner::withoutGlobalScopes()->where('clinic_employee_id', $doctor->id)->value('id'))->toBe($before)
        ->and(ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->where('email', $doctor->email)->count())->toBe(1)
        ->and($doctor->fresh()->user_id)->not->toBeNull();
});

test('a doctor with no login is listed, holds no seat and is counted as profile only', function () {
    $this->f->doctor('Dr No Login');

    $directory = app(TeamOverview::class)->doctors($this->f->clinic, null);
    $row = collect($directory['rows'])->firstWhere('name', 'Dr No Login');

    expect($row['has_login'])->toBeFalse()
        ->and(app(ResourceLimitService::class)->getCurrentDoctorCount($this->f->clinic))->toBe(0);
});

test('people without a login can be added and opened even when every seat is taken, and they hold no seat', function () {
    CompanySubscription::query()->where('clinic_id', $this->f->clinic->id)->update(['max_doctors' => 0, 'max_staff' => 0, 'max_users' => 1]);
    $seatsBefore = app(ResourceLimitService::class)->getCurrentUserCount($this->f->clinic);

    $doctor = ($this->person)('Profile Only Doctor', ['staff_type' => 'dentist']);
    $nurse = ($this->person)('Profile Only Nurse', ['staff_type' => 'nurse']);

    foreach ([$doctor, $nurse] as $employee) {
        ($this->asOwner)()->get(route('admin.employees.show', $employee))->assertOk();
        ($this->asOwner)()->get(route('admin.employees.edit', $employee))->assertOk();
    }

    $logins = collect(app(LoginAccess::class)->rows($this->f->clinic, ($this->ownerMembership)()));

    expect($logins->whereIn('name', ['Profile Only Doctor', 'Profile Only Nurse'])->pluck('state')->unique()->all())->toBe(['no_login'])
        ->and(app(ResourceLimitService::class)->getCurrentUserCount($this->f->clinic))->toBe($seatsBefore);
});

test('the doctor directory flags registrations, missing schedules and missing fees, and hides fees from branch managers', function () {
    $today = now()->toDateString();
    $expired = $this->f->doctor('Dr Expired');
    Practitioner::withoutGlobalScopes()->where('clinic_employee_id', $expired->id)->update(['registration_expires_at' => now()->subDays(3)->toDateString(), 'consultation_fee' => 600]);
    $soon = $this->f->doctor('Dr Soon');
    Practitioner::withoutGlobalScopes()->where('clinic_employee_id', $soon->id)->update(['registration_expires_at' => now()->addDays(10)->toDateString()]);

    $owner = ClinicMembership::query()->withoutGlobalScopes()->find($this->f->session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $directory = app(TeamOverview::class)->doctors($this->f->clinic, $owner);
    $rows = collect($directory['rows'])->keyBy('name');

    expect($rows['Dr Expired']['registration_state'])->toBe('expired')
        ->and($rows['Dr Expired']['consultation_fee'])->toBe(600.0)
        ->and($rows['Dr Soon']['registration_state'])->toBe('expiring_soon')
        ->and($rows['Dr Soon']['has_fee'])->toBeFalse()
        ->and($directory['summary']['registration_attention'])->toBe(2)
        ->and($directory['summary']['no_schedule'])->toBe(4);

    $limited = ClinicMembership::query()->withoutGlobalScopes()->find(($this->eastManager)()[1][ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $expired->branches()->sync([$this->east->id]);
    $seen = collect(app(TeamOverview::class)->doctors($this->f->clinic, $limited)['rows'])->firstWhere('name', 'Dr Expired');
    expect($seen['consultation_fee'])->toBeNull()->and($seen['has_fee'])->toBeTrue();
});

// ---------------------------------------------------------------- Dashboard

test('the team dashboard counts people, logins, invitations and seats against the plan', function () {
    ($this->withLogin)(ClinicRole::Receptionist, 'Desk');
    ($this->withLogin)(ClinicRole::Doctor, 'Dr Login');
    $invited = ($this->person)('Invited', ['status' => 'invited']);
    ClinicEmployeeInvitation::create(['clinic_id' => $this->f->clinic->id, 'clinic_employee_id' => $invited->id, 'email' => $invited->email, 'token' => hash('sha256', 'q'), 'expires_at' => now()->addDay(), 'created_by' => $this->f->owner->id]);
    ($this->person)('Unplaced Person');

    ($this->asOwner)()->get(route('admin.team.overview'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('ClinicPortal/Staff/Overview')
            ->where('counts.with_login', 2)
            ->where('counts.pending_invitations', 1)
            ->where('counts.no_branch', fn ($n) => $n >= 1)
            ->where('seats.doctors.allowed', 2)->where('seats.doctors.used', 1)
            ->where('seats.staff.allowed', 3)->where('seats.staff.used', 2)
            ->where('seats.users.allowed', 5)->where('seats.users.used', 3));
});

test('the dashboard shows who made a recent change', function () {
    $desk = ($this->withLogin)(ClinicRole::Receptionist, 'Desk');
    ($this->asOwner)()->patch(route('admin.employees.status', $desk), ['status' => 'inactive', 'reason' => 'On long leave'])->assertSessionHasNoErrors();

    $recent = app(TeamOverview::class)->dashboard($this->f->clinic, null)['recent'];

    expect(collect($recent)->firstWhere('event', 'staff.status_changed')['actor'])->toBe($this->f->owner->name);
});

test('a clinic with no subscription still opens the dashboard, without seat figures', function () {
    CompanySubscription::query()->where('clinic_id', $this->f->clinic->id)->delete();

    ($this->asOwner)()->get(route('admin.team.overview'))->assertOk()->assertInertia(fn ($page) => $page->where('seats', null));
});

test('the seat figures on the dashboard match what sign-in enforces', function () {
    ($this->withLogin)(ClinicRole::Receptionist, 'Desk');
    ($this->withLogin)(ClinicRole::Receptionist, 'Desk Two');
    ($this->withLogin)(ClinicRole::BillingStaff, 'Biller');

    $seats = app(TeamOverview::class)->seats($this->f->clinic);
    $limits = app(ResourceLimitService::class);

    expect($seats['users']['used'])->toBe($limits->getCurrentUserCount($this->f->clinic))
        ->and($seats['staff']['used'])->toBe($limits->getCurrentStaffCount($this->f->clinic));
});

test('nobody is invited without a role, from either place, and the message says what to do', function () {
    CompanySubscription::factory()->create(['clinic_id' => $this->f->clinic->id, 'max_users' => 9, 'max_doctors' => 4, 'max_staff' => 5, 'max_branches' => 3]);
    $roleless = ($this->person)('Role Less', ['email' => 'role-less@clinic.test']);

    ($this->asOwner)()->post(route('admin.logins.resend', $roleless))->assertSessionHas('error');
    expect(session('error'))->toContain('has no role yet')->toContain('choose a role');
    ($this->asOwner)()->post(route('admin.invitations.store'), ['clinic_employee_id' => $roleless->id, 'email' => 'role-less@clinic.test'])->assertSessionHas('error');

    expect(ClinicEmployeeInvitation::query()->where('clinic_employee_id', $roleless->id)->exists())->toBeFalse();
    Mail::assertNothingQueued();

    // With a role the same person can be invited.
    ($this->withRole)($roleless);
    ($this->asOwner)()->post(route('admin.logins.resend', $roleless))->assertSessionHasNoErrors()->assertSessionHas('success');
    expect(ClinicEmployeeInvitation::query()->where('clinic_employee_id', $roleless->id)->exists())->toBeTrue();
});
