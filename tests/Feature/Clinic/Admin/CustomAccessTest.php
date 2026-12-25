<?php

use App\ClinicMembershipStatus;
use App\ClinicPermission;
use App\ClinicRole;
use App\Models\ClinicCustomRole;
use App\Models\ClinicMembership;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Staff\ClinicRolePermissions;
use App\UserType;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;
use Tests\Support\TreatmentFixture;

/**
 * Roles the owner makes for their own clinic, several roles for one login, and
 * what one login is allowed or denied on top. Owner only, per clinic, audited.
 */
beforeEach(function () {
    ClinicRolePermissions::flush();
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);

    // A login that holds no standard role at all.
    $this->plain = function (): array {
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);
        $membership = ClinicMembership::factory()->create([
            'clinic_id' => $this->f->clinic->id, 'user_id' => $user->id, 'is_primary_owner' => false,
            'has_all_branches_access' => true, 'status' => ClinicMembershipStatus::Active,
        ]);

        return [$user, $membership, [ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID => $membership->id, ClinicContext::SESSION_BRANCH_ID => $this->f->branch->id]];
    };
    $this->makeRole = fn (?string $template = 'Accountant', string $name = 'Accounts') => ($this->asOwner)()->post('/clinic/admin/roles/custom', ['name' => $name, 'template' => $template]);
});

test('the owner makes a role from a template, and sees it with its permissions', function () {
    ($this->makeRole)()->assertSessionHasNoErrors();

    $role = ClinicCustomRole::sole();
    expect($role->name)->toBe('Accounts')->and($role->permissions()->pluck('permission')->all())->toContain('billing.view', 'expense.manage')->not->toContain('refund.process');

    ($this->asOwner)()->get('/clinic/admin/roles')->assertInertia(fn (Assert $page) => $page
        ->has('templates', 8)->where('custom_roles.0.name', 'Accounts')->where('custom_roles.0.holders', 0));
});

test('every template names only permissions that exist and can be given', function () {
    foreach (ClinicCustomAccess::TEMPLATES as $template) {
        expect(array_diff($template['permissions'], ClinicPermission::values()))->toBe([])
            ->and(array_intersect($template['permissions'], ClinicRolePermissions::LOCKED))->toBe([]);
    }
});

test('a login holding only a custom role may do what the role allows, and sees it in the menu', function () {
    [$user, $membership, $session] = ($this->plain)();
    $as = fn () => $this->actingAs($user)->withSession($session);
    $as()->get('/clinic/expenses')->assertForbidden();

    ($this->makeRole)();
    ($this->asOwner)()->put("/clinic/admin/access/{$membership->id}/roles", ['roles' => [ClinicCustomRole::sole()->id]])->assertSessionHasNoErrors();

    $as()->get('/clinic/expenses')->assertOk();
    $as()->get('/clinic/admin/catalog')->assertForbidden();

    // Taking the role away takes the access away.
    ($this->asOwner)()->put("/clinic/admin/access/{$membership->id}/roles", ['roles' => []])->assertSessionHasNoErrors();
    $as()->get('/clinic/expenses')->assertForbidden();
});

test('standard and custom roles add up for one login', function () {
    [$reception, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $membership = ClinicMembership::query()->withoutGlobalScopes()->findOrFail($session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $as = fn () => $this->actingAs($reception)->withSession($session);
    $as()->get('/clinic/expenses')->assertForbidden();

    ($this->makeRole)();
    ($this->asOwner)()->put("/clinic/admin/access/{$membership->id}/roles", ['roles' => [ClinicCustomRole::sole()->id]]);

    $as()->get('/clinic/expenses')->assertOk();
    $as()->get('/clinic/appointments')->assertOk();
});

test('a choice for one login beats its roles: deny takes away, allow adds, clearing follows the roles again', function () {
    [$reception, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $membership = ClinicMembership::query()->withoutGlobalScopes()->findOrFail($session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]);
    $as = fn () => $this->actingAs($reception)->withSession($session);
    $set = fn (string $permission, ?bool $granted) => ($this->asOwner)()->put("/clinic/admin/access/{$membership->id}/permissions", ['permission' => $permission, 'granted' => $granted])->assertSessionHasNoErrors();

    $as()->get('/clinic/admin/catalog')->assertForbidden();
    $set('catalog.manage', true);
    $as()->get('/clinic/admin/catalog')->assertOk();

    $as()->get('/clinic/appointments')->assertOk();
    $set('appointment.view', false);
    $as()->get('/clinic/appointments')->assertForbidden();

    $set('appointment.view', null);
    $set('catalog.manage', null);
    $as()->get('/clinic/appointments')->assertOk();
    $as()->get('/clinic/admin/catalog')->assertForbidden();
});

test('the owner-only permissions can never be given to a role or a person', function () {
    ($this->makeRole)();
    $role = ClinicCustomRole::sole();
    [, $membership] = ($this->plain)();

    ($this->asOwner)()->put("/clinic/admin/roles/custom/{$role->id}/permissions", ['permission' => 'roles.manage', 'granted' => true])->assertSessionHasErrors('access');
    ($this->asOwner)()->put("/clinic/admin/access/{$membership->id}/permissions", ['permission' => 'specialty.configure', 'granted' => true])->assertSessionHasErrors('access');

    expect($role->permissions()->where('permission', 'roles.manage')->exists())->toBeFalse();
});

test('only the owner may make roles or choose for a person, not even a clinic admin', function () {
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $as = fn () => $this->actingAs($admin)->withSession(withAdminConfirmed($session));

    $as()->post('/clinic/admin/roles/custom', ['name' => 'Sneaky', 'template' => null])->assertForbidden();
    $as()->get('/clinic/admin/access')->assertForbidden();
    expect(ClinicCustomRole::count())->toBe(0);
});

test('a role name cannot repeat or take a standard role\'s name', function () {
    ($this->makeRole)()->assertSessionHasNoErrors();
    ($this->makeRole)()->assertSessionHasErrors('access');
    ($this->makeRole)(null, 'Doctor')->assertSessionHasErrors('access');

    expect(ClinicCustomRole::count())->toBe(1);
});

test('another clinic\'s roles and logins cannot be reached', function () {
    $other = ReceptionFixture::make('custom-access-other');
    $theirRole = app(ClinicCustomAccess::class)->create($other->clinic, 'Theirs', 'Nurse', $other->owner);
    [, $theirMembership] = (function () use ($other) {
        $user = User::factory()->create(['user_type' => UserType::ClinicUser]);

        return [$user, ClinicMembership::factory()->create(['clinic_id' => $other->clinic->id, 'user_id' => $user->id, 'is_primary_owner' => false, 'status' => ClinicMembershipStatus::Active])];
    })();
    [, $mine] = ($this->plain)();

    ($this->asOwner)()->put("/clinic/admin/roles/custom/{$theirRole->id}/permissions", ['permission' => 'patient.view', 'granted' => false])->assertNotFound();
    ($this->asOwner)()->delete("/clinic/admin/roles/custom/{$theirRole->id}")->assertNotFound();
    ($this->asOwner)()->put("/clinic/admin/access/{$theirMembership->id}/roles", ['roles' => []])->assertNotFound();
    ($this->asOwner)()->put("/clinic/admin/access/{$mine->id}/roles", ['roles' => [$theirRole->id]])->assertSessionHasErrors('access');

    expect($theirRole->fresh())->not->toBeNull();
});

test('deleting a role takes what it gave away from everyone who held it', function () {
    [$user, $membership, $session] = ($this->plain)();
    ($this->makeRole)();
    $role = ClinicCustomRole::sole();
    ($this->asOwner)()->put("/clinic/admin/access/{$membership->id}/roles", ['roles' => [$role->id]]);
    $as = fn () => $this->actingAs($user)->withSession($session);
    $as()->get('/clinic/expenses')->assertOk();

    ($this->asOwner)()->delete("/clinic/admin/roles/custom/{$role->id}")->assertSessionHasNoErrors();

    $as()->get('/clinic/expenses')->assertForbidden();
    expect(ClinicCustomRole::count())->toBe(0);
});

test('each change goes into the security trail', function () {
    [, $membership] = ($this->plain)();
    ($this->makeRole)();
    $role = ClinicCustomRole::sole();
    ($this->asOwner)()->put("/clinic/admin/roles/custom/{$role->id}/permissions", ['permission' => 'refund.process', 'granted' => true]);
    ($this->asOwner)()->put("/clinic/admin/access/{$membership->id}/roles", ['roles' => [$role->id]]);
    ($this->asOwner)()->put("/clinic/admin/access/{$membership->id}/permissions", ['permission' => 'reports.view', 'granted' => false]);

    $events = SecurityAuditLog::query()->where('event', 'like', 'access.%')->pluck('event')->all();
    expect($events)->toContain('access.custom_role_created', 'access.custom_role_permission_changed', 'access.custom_roles_assigned', 'access.member_permission_changed');
});
