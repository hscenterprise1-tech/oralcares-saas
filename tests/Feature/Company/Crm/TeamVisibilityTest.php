<?php

use App\Models\CompanyEmployee;
use App\Models\CompanyTeam;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Team;
use App\Models\User;
use App\Support\CrmScope;
use App\UserType;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/**
 * CRM Phase 2B, P1 — what a Team Leader sees, and where the team comes from.
 *
 * A Team Leader sees their own leads and those of the people on the teams they
 * lead — and nothing wider. Membership is the CRM roster plus, when the CRM
 * team is linked to an HR team, the employees HR places on it.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CrmRolePermissionSeeder::class);

    $this->org = Organization::factory()->create();

    $this->person = function (string $role): User {
        setPermissionsTeamId(0);
        $user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
        $user->assignRole(Role::findByName($role, 'web'));
        $user->forgetCachedPermissions();

        return $user->fresh();
    };

    $this->leadOf = fn (?User $user): Lead => Lead::factory()->create([
        'organization_id' => $this->org->id,
        'assigned_user_id' => $user?->id,
    ]);

    $this->team = fn (User $leader): Team => Team::create([
        'organization_id' => $this->org->id,
        'name' => 'North '.uniqid(),
        'key' => 'north-'.uniqid(),
        'assignment_strategy' => Team::STRATEGY_ROUND_ROBIN,
        'is_active' => true,
        'manager_id' => $leader->id,
    ]);
});

it('shows a Team Leader their own and their team members\' leads', function () {
    $leader = ($this->person)('Team Leader');
    $member = ($this->person)('Sales Executive');
    $stranger = ($this->person)('Sales Executive');
    ($this->team)($leader)->users()->attach($member->id);

    $own = ($this->leadOf)($leader);
    $members = ($this->leadOf)($member);
    $others = ($this->leadOf)($stranger);

    $ids = CrmScope::leads($leader)->pluck('id')->all();

    expect($ids)->toContain($own->id, $members->id)->not->toContain($others->id)
        ->and($leader->can('view', $members))->toBeTrue()
        ->and($leader->can('view', $others))->toBeFalse();
});

it('does not widen a Team Leader to teams they do not lead', function () {
    $leader = ($this->person)('Team Leader');
    $otherLeader = ($this->person)('Team Leader');
    $theirMember = ($this->person)('Sales Executive');
    ($this->team)($otherLeader)->users()->attach($theirMember->id);

    expect($leader->can('view', ($this->leadOf)($theirMember)))->toBeFalse();
});

it('keeps a member from seeing their leader\'s or teammates\' leads', function () {
    $leader = ($this->person)('Team Leader');
    $member = ($this->person)('Sales Executive');
    $mate = ($this->person)('Sales Executive');
    $team = ($this->team)($leader);
    $team->users()->attach([$member->id, $mate->id]);

    expect($member->can('view', ($this->leadOf)($mate)))->toBeFalse()
        ->and($member->can('view', ($this->leadOf)($leader)))->toBeFalse();
});

it('reads membership from the linked HR team', function () {
    $leader = ($this->person)('Team Leader');
    $hrMember = ($this->person)('Sales Executive');

    $companyTeam = CompanyTeam::factory()->create();
    CompanyEmployee::factory()->create(['user_id' => $hrMember->id, 'team_id' => $companyTeam->id]);

    $team = ($this->team)($leader);
    $team->update(['company_team_id' => $companyTeam->id]);

    $lead = ($this->leadOf)($hrMember);

    expect($team->fresh()->memberUserIds())->toContain($hrMember->id)
        ->and($leader->can('view', $lead))->toBeTrue();
});

it('lets the HR team leader lead the linked CRM team', function () {
    $leader = ($this->person)('Team Leader');
    $hrMember = ($this->person)('Sales Executive');

    $leaderEmployee = CompanyEmployee::factory()->create(['user_id' => $leader->id]);
    $companyTeam = CompanyTeam::factory()->create(['leader_employee_id' => $leaderEmployee->id]);
    CompanyEmployee::factory()->create(['user_id' => $hrMember->id, 'team_id' => $companyTeam->id]);

    $unled = Team::create([
        'organization_id' => $this->org->id,
        'name' => 'Linked',
        'key' => 'linked-'.uniqid(),
        'assignment_strategy' => Team::STRATEGY_ROUND_ROBIN,
        'is_active' => true,
        'company_team_id' => $companyTeam->id,
    ]);

    expect($unled->exists)->toBeTrue()
        ->and($leader->can('view', ($this->leadOf)($hrMember)))->toBeTrue();
});

it('scopes a Team Leader\'s tasks and demos to the same people', function () {
    $leader = ($this->person)('Team Leader');
    $member = ($this->person)('Sales Executive');
    $stranger = ($this->person)('Sales Executive');
    ($this->team)($leader)->users()->attach($member->id);

    expect(CrmScope::visibleUserIds($leader))->toContain($leader->id, $member->id)->not->toContain($stranger->id);
});

it('shows the unassigned pool to those allowed to claim from it, and only in their tenant', function () {
    $rep = ($this->person)('Sales Executive');

    $pool = ($this->leadOf)(null);
    $other = Lead::factory()->create(['organization_id' => Organization::factory()->create()->id, 'assigned_user_id' => null]);

    $ids = CrmScope::leads($rep)->pluck('id')->all();

    expect($ids)->toContain($pool->id)->not->toContain($other->id);
});
