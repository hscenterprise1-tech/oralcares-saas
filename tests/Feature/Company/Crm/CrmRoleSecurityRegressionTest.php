<?php

use App\Models\CompanyPlan;
use App\Models\CompanyQuotation;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Task;
use App\Models\Trial;
use App\Models\User;
use App\Support\CrmScope;
use App\UserType;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * CRM Phase 2B, P0 — the permission model, pinned by role.
 *
 * Before this, a Sales Executive and an HR Manager could acquire organisation-wide
 * lead scope and discount approval through legacy permission aliases, and package
 * pricing was open to anyone holding a pricing-adjacent grant. Every case here is
 * a way somebody used to be able to do something they should not.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CrmRolePermissionSeeder::class);

    $this->org = Organization::factory()->create();

    $this->actor = fn (string $role): User => securityPersona($role, $this->org->id);

    $this->ownedBy = fn (User $user): Lead => Lead::factory()->create([
        'organization_id' => $this->org->id,
        'assigned_user_id' => $user->id,
    ]);
});

function securityPersona(string $roleName, int $orgId): User
{
    setPermissionsTeamId(0);

    $user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $orgId]);
    $user->assignRole(Role::findByName($roleName, 'web'));
    $user->forgetCachedPermissions();

    return $user->fresh();
}

/* ─────────────────────────────────────────── lead visibility ──────────── */

it('lets a Sales Executive open only their own lead, never a colleague\'s', function () {
    $exec = ($this->actor)('Sales Executive');
    $colleague = ($this->actor)('Sales Executive');

    $mine = ($this->ownedBy)($exec);
    $theirs = ($this->ownedBy)($colleague);

    expect($exec->can('view', $mine))->toBeTrue()
        ->and($exec->can('view', $theirs))->toBeFalse()
        ->and($exec->can('update', $theirs))->toBeFalse();

    $this->actingAs($exec)->get(route('company.crm.leads.show', $theirs))->assertForbidden();
    $this->actingAs($exec)->get(route('company.crm.leads.show', $mine))->assertSuccessful();
});

it('keeps a Sales Executive\'s list to their own leads', function () {
    $exec = ($this->actor)('Sales Executive');
    $colleague = ($this->actor)('Sales Representative');

    $mine = ($this->ownedBy)($exec);
    $theirs = ($this->ownedBy)($colleague);

    $ids = CrmScope::leads($exec)->pluck('id')->all();

    expect($ids)->toContain($mine->id)->not->toContain($theirs->id);
});

it('shows a Sales Manager every lead in the organisation', function () {
    $manager = ($this->actor)('Sales Manager');
    $rep = ($this->actor)('Sales Executive');

    expect($manager->can('view', ($this->ownedBy)($rep)))->toBeTrue()
        ->and(CrmScope::level($manager))->toBe(CrmScope::LEVEL_ORGANIZATION);
});

it('shows a Team Leader neither the whole organisation nor a stranger\'s lead', function () {
    $leader = ($this->actor)('Team Leader');
    $stranger = ($this->actor)('Sales Executive');

    expect(CrmScope::level($leader))->not->toBe(CrmScope::LEVEL_ORGANIZATION)
        ->and($leader->can('view', ($this->ownedBy)($stranger)))->toBeFalse();
});

it('gives only the unassigned pool to those allowed to take from it', function () {
    $pool = Lead::factory()->create(['organization_id' => $this->org->id, 'assigned_user_id' => null, 'assigned_team_id' => null]);

    expect(($this->actor)('Sales Executive')->can('view', $pool))->toBeTrue();

    $noPool = ($this->actor)('Sales Executive');
    $noPool->givePermissionTo('view-crm');
    $noPool->revokePermissionTo('view-unassigned-pool');
    $noPool->forgetCachedPermissions();

    /* A role without the pool permission sees owned leads only. */
    $role = Role::findByName('Sales Executive', 'web');
    $role->revokePermissionTo('view-unassigned-pool');
    $user = $noPool->fresh();
    $user->forgetCachedPermissions();

    expect($user->can('view', $pool))->toBeFalse();
});

it('refuses another tenant\'s lead even to a Sales Manager', function () {
    $other = Organization::factory()->create();
    $lead = Lead::factory()->create(['organization_id' => $other->id]);

    expect(($this->actor)('Sales Manager')->can('view', $lead))->toBeFalse();
});

/* ─────────────────────────────────────────── approvals ──────────────────── */

it('lets only a Sales Manager approve discounts and trial extensions', function (string $role, bool $allowed) {
    $user = ($this->actor)($role);

    expect($user->can('crm.quotations.approve'))->toBe($allowed)
        ->and($user->can('crm.trials.approve-extension'))->toBe($allowed);
})->with([
    ['Sales Manager', true],
    ['Sales Executive', false],
    ['Sales Representative', false],
    ['Team Leader', false],
    ['CRM Manager', false],
    ['HR Manager', false],
    ['Finance Manager', false],
]);

it('stops a Sales Executive from approving a quotation they can reach', function () {
    $exec = ($this->actor)('Sales Executive');
    $quotation = CompanyQuotation::factory()->create([
        'organization_id' => $this->org->id,
        'lead_id' => ($this->ownedBy)($exec)->id,
    ]);

    expect($exec->can('update', $quotation))->toBeTrue()
        ->and($exec->can('approve', $quotation))->toBeFalse()
        ->and($exec->can('delete', $quotation))->toBeFalse();
});

it('stops a Sales Executive reaching a quotation on a colleague\'s lead', function () {
    $exec = ($this->actor)('Sales Executive');
    $other = ($this->actor)('Sales Executive');
    $quotation = CompanyQuotation::factory()->create([
        'organization_id' => $this->org->id,
        'lead_id' => ($this->ownedBy)($other)->id,
    ]);

    expect($exec->can('view', $quotation))->toBeFalse()
        ->and($exec->can('update', $quotation))->toBeFalse();
});

it('stops a Sales Executive reaching a demo or trial on a colleague\'s lead', function () {
    $exec = ($this->actor)('Sales Executive');
    $lead = ($this->ownedBy)(($this->actor)('Sales Executive'));
    $demo = Demo::factory()->create(['lead_id' => $lead->id]);
    $trial = Trial::factory()->create(['lead_id' => $lead->id]);

    expect($exec->can('view', $demo))->toBeFalse()
        ->and($exec->can('update', $demo))->toBeFalse()
        ->and($exec->can('view', $trial))->toBeFalse();
});

/* ─────────────────────────────────────────── packages / teams / targets ─── */

it('reserves package pricing for the super admin', function (string $role) {
    $user = ($this->actor)($role);
    $plan = CompanyPlan::factory()->create();

    expect($user->can('crm.packages.manage'))->toBeFalse();

    $this->actingAs($user)->put(route('company.admin.packages.update', $plan), ['name' => 'Hijacked'])->assertForbidden();
    $this->actingAs($user)->delete(route('company.admin.packages.destroy', $plan))->assertForbidden();
    $this->actingAs($user)->post(route('company.admin.addons.store'), [])->assertForbidden();
})->with(['Sales Executive', 'Sales Representative', 'Sales Manager', 'CRM Manager', 'Finance Manager']);

it('keeps team and target management away from reps and departments', function (string $role) {
    $user = ($this->actor)($role);

    expect($user->can('crm.teams.manage'))->toBeFalse()
        ->and($user->can('crm.targets.manage'))->toBeFalse();
})->with(['Sales Executive', 'Sales Representative', 'Team Leader', 'CRM Manager', 'HR Manager', 'Finance Manager']);

it('lets a Sales Manager manage teams and targets', function () {
    $manager = ($this->actor)('Sales Manager');

    expect($manager->can('crm.teams.manage'))->toBeTrue()
        ->and($manager->can('crm.targets.manage'))->toBeTrue();
});

/* ─────────────────────────────────────────── other departments ──────────── */

it('gives HR and Finance no CRM scope, management or approval', function (string $role) {
    $user = ($this->actor)($role);

    expect(CrmScope::isManager($user))->toBeFalse()
        ->and($user->can('crm.teams.manage'))->toBeFalse()
        ->and($user->can('crm.quotations.approve'))->toBeFalse()
        ->and($user->can('crm.operations.view'))->toBeFalse()
        ->and($user->can('viewAny', Lead::class))->toBeFalse();
})->with(['HR Manager', 'Finance Manager']);

it('keeps the CRM Manager a configuration role, not a sales owner or approver', function () {
    $user = ($this->actor)('CRM Manager');

    expect($user->can('manage-crm-settings'))->toBeTrue()
        ->and($user->can('crm.quotations.approve'))->toBeFalse()
        ->and($user->can('crm.trials.approve-extension'))->toBeFalse()
        ->and($user->can('crm.packages.manage'))->toBeFalse()
        ->and($user->can('assign-leads'))->toBeFalse();
});

it('lets a master admin do everything', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    expect($admin->can('crm.packages.manage'))->toBeTrue()
        ->and($admin->can('crm.quotations.approve'))->toBeTrue()
        ->and($admin->can('crm.teams.manage'))->toBeTrue()
        ->and($admin->can('view', Lead::factory()->create(['organization_id' => $this->org->id])))->toBeTrue();
});

it('refuses another rep\'s task to a Sales Executive', function () {
    $exec = ($this->actor)('Sales Executive');
    $other = ($this->actor)('Sales Executive');

    $task = Task::factory()->create([
        'organization_id' => $this->org->id,
        'assigned_user_id' => $other->id,
        'creator_id' => $other->id,
        'taskable_type' => Lead::class,
        'taskable_id' => ($this->ownedBy)($other)->id,
    ]);

    expect($exec->can('view', $task))->toBeFalse()
        ->and($exec->can('delete', $task))->toBeFalse();
});
