<?php

use App\ClinicRole;
use App\Models\ClinicCustomRole;
use App\Models\ClinicMemberPermissionOverride;
use App\Models\ClinicRolePermissionOverride;
use App\Models\SecurityAuditLog;
use App\Services\ClinicContext;
use App\Services\Staff\ClinicRolePermissions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;
use Tests\Support\TreatmentFixture;

/**
 * Who changed access, undoing one change, and who a change would touch before
 * it is made. Owner only; a change takes effect on the person's next page.
 */
beforeEach(function () {
    ClinicRolePermissions::flush();
    $this->t = TreatmentFixture::make();
    $this->f = $this->t->f;
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->setRole = fn (bool $granted, string $permission = 'catalog.manage') => ($this->asOwner)()
        ->put('/clinic/admin/roles/Receptionist/permissions', ['permission' => $permission, 'granted' => $granted])->assertSessionHasNoErrors();
    $this->newest = fn (string $event) => SecurityAuditLog::query()->where('event', $event)->latest('id')->firstOrFail();
    $this->undo = fn (int $id) => ($this->asOwner)()->post("/clinic/admin/access-history/{$id}/undo");
    $this->preview = fn (array $query) => ($this->asOwner)()->getJson('/clinic/admin/access-preview?'.http_build_query($query));
});

test('the history says who changed what, in plain words, newest first', function () {
    ($this->setRole)(true);

    ($this->asOwner)()->get('/clinic/admin/access-history')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('ClinicPortal/Admin/AccessHistory', false)
        ->where('entries.0.text', 'Gave "Services and treatments" to the Receptionist role')
        ->where('entries.0.by', $this->f->owner->name)
        ->where('entries.0.can_undo', true));
});

test('undoing puts the permission back on the person\'s very next page, and is itself recorded', function () {
    [$reception, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $as = fn () => $this->actingAs($reception)->withSession($session);
    ($this->setRole)(true);
    $as()->get('/clinic/admin/catalog')->assertOk();
    $change = ($this->newest)('access.role_permission_changed');

    ($this->undo)($change->id)->assertSessionHasNoErrors();

    $as()->get('/clinic/admin/catalog')->assertForbidden();
    expect(ClinicRolePermissionOverride::count())->toBe(0)
        ->and(SecurityAuditLog::query()->where('event', 'access.role_permission_changed')->count())->toBe(2);
});

test('a change that has since been changed again cannot be undone', function () {
    ($this->setRole)(true);
    $first = ($this->newest)('access.role_permission_changed');
    ($this->setRole)(false);

    ($this->undo)($first->id)->assertSessionHasErrors('access');

    expect(ClinicRolePermissionOverride::count())->toBe(0);
});

test('a person\'s own choice and their own roles can be undone', function () {
    [, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $member = $session[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID];
    ($this->asOwner)()->post('/clinic/admin/roles/custom', ['name' => 'Accounts', 'template' => 'Accountant']);
    ($this->asOwner)()->put("/clinic/admin/access/{$member}/roles", ['roles' => [ClinicCustomRole::sole()->id]]);
    ($this->asOwner)()->put("/clinic/admin/access/{$member}/permissions", ['permission' => 'reports.view', 'granted' => false]);

    ($this->undo)(($this->newest)('access.member_permission_changed')->id)->assertSessionHasNoErrors();
    ($this->undo)(($this->newest)('access.custom_roles_assigned')->id)->assertSessionHasNoErrors();

    expect(ClinicMemberPermissionOverride::count())->toBe(0)
        ->and(ClinicCustomRole::sole()->members()->count())->toBe(0);
});

test('a custom role\'s permission change can be undone', function () {
    ($this->asOwner)()->post('/clinic/admin/roles/custom', ['name' => 'Accounts', 'template' => 'Accountant']);
    $role = ClinicCustomRole::sole();
    ($this->asOwner)()->put("/clinic/admin/roles/custom/{$role->id}/permissions", ['permission' => 'billing.view', 'granted' => false]);

    ($this->undo)(($this->newest)('access.custom_role_permission_changed')->id)->assertSessionHasNoErrors();

    expect($role->permissions()->where('permission', 'billing.view')->exists())->toBeTrue();
});

test('the preview names who would notice, and leaves out anyone another role or their own choice covers', function () {
    [$plain] = $this->f->memberWithRole(ClinicRole::Receptionist);
    [$chosen, $chosenSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    ($this->asOwner)()->put("/clinic/admin/access/{$chosenSession[ClinicContext::SESSION_CLINIC_MEMBERSHIP_ID]}/permissions", ['permission' => 'catalog.manage', 'granted' => false]);

    ($this->preview)(['role' => 'Receptionist', 'permission' => 'catalog.manage', 'granted' => 1])
        ->assertOk()->assertExactJson(['holders' => 2, 'affected' => [$plain->name]]);

    // A permission the role already has: taking it away is noticed.
    ($this->preview)(['role' => 'Receptionist', 'permission' => 'appointment.view', 'granted' => 0])
        ->assertOk()->assertJsonCount(2, 'affected');

    // Nothing was changed by looking.
    expect(ClinicRolePermissionOverride::count())->toBe(0);
});

test('only the owner sees the history, undoes or previews, and never another clinic\'s', function () {
    ($this->setRole)(true);
    $change = ($this->newest)('access.role_permission_changed');
    [$admin, $session] = $this->f->memberWithRole(ClinicRole::ClinicAdmin);
    $asAdmin = fn () => $this->actingAs($admin)->withSession(withAdminConfirmed($session));

    $asAdmin()->get('/clinic/admin/access-history')->assertForbidden();
    $asAdmin()->post("/clinic/admin/access-history/{$change->id}/undo")->assertForbidden();
    $asAdmin()->getJson('/clinic/admin/access-preview?role=Doctor&permission=patient.view&granted=0')->assertForbidden();

    $other = ReceptionFixture::make('access-history-other');
    $this->actingAs($other->owner)->withSession($other->session)->post("/clinic/admin/access-history/{$change->id}/undo")->assertNotFound();
    $this->actingAs($other->owner)->withSession($other->session)->get('/clinic/admin/access-history')
        ->assertInertia(fn (Assert $page) => $page->has('entries', 0));
});
