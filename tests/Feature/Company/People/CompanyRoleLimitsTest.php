<?php

use App\Models\CompanyEmployee;
use App\Models\CompanySupportSlaTarget;
use App\Models\Task;
use App\Models\User;
use App\SupportTicketPriority;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->seed(CompanyRoleCatalogueSeeder::class));

function staffHolding(string $role): User
{
    setPermissionsTeamId(0);

    $user = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $user->assignRole(Role::findByName($role, 'web'));

    return $user;
}

it('lets a job add a task only when it does more than read', function (string $role, bool $allowed) {
    $response = $this->actingAs(staffHolding($role))->post(route('company.crm.tasks.store'), [
        'title' => 'Ring the clinic', 'type' => 'call', 'priority' => 'high', 'status' => 'pending',
        'due_at' => now()->addDay()->toDateTimeString(),
    ]);

    $allowed ? $response->assertSessionHasNoErrors()->assertRedirect() : $response->assertForbidden();

    expect(Task::query()->where('title', 'Ring the clinic')->exists())->toBe($allowed);
})->with([
    'reads customers only' => ['Customer Success Executive', false],
    'answers tickets' => ['Support Executive', true],
    'sells' => ['Sales Executive', true],
]);

it('lets only the people who run a desk set the response targets', function (string $role, bool $allowed) {
    $response = $this->actingAs(staffHolding($role))->post(route('company.support.sla.update'), [
        'targets' => [['priority' => SupportTicketPriority::Urgent->value, 'first_response_minutes' => 30]],
    ]);

    $allowed ? $response->assertRedirect() : $response->assertForbidden();

    expect(CompanySupportSlaTarget::query()->exists())->toBe($allowed);

    /* The screen is told the same, so the button is not offered to someone it would refuse. */
    $this->get(route('company.support.index'))
        ->assertInertia(fn ($page) => $page->where('can.manageTargets', $allowed));
})->with([
    'Support Executive' => ['Support Executive', false],
    'Support Manager' => ['Support Manager', true],
    'Customer Success Manager' => ['Customer Success Manager', true],
    'Operations Manager' => ['Operations Manager', true],
]);

it('gives the new permission to desk leads on a database that already has the roles', function () {
    $manager = Role::findByName('Support Manager', 'web');
    $manager->revokePermissionTo('manage-support-targets');

    (require database_path('migrations/2026_12_13_150853_grant_support_targets_permission_to_support_managers.php'))->up();

    expect($manager->fresh()->hasPermissionTo('manage-support-targets'))->toBeTrue()
        ->and(Role::findByName('Support Executive', 'web')->hasPermissionTo('manage-support-targets'))->toBeFalse();
});

it('does not list colleagues to a login that has no employee record and manages nobody', function () {
    CompanyEmployee::factory()->count(3)->create();

    $this->actingAs(User::factory()->create(['user_type' => UserType::CompanyUser]))
        ->get(route('company.work.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('employees', 0));

    $this->actingAs(staffHolding('HR Manager'))
        ->get(route('company.work.index'))
        ->assertInertia(fn ($page) => $page->has('employees', 3));
});
