<?php

declare(strict_types=1);

use App\ActivityType;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\OnboardingProgress;
use App\Models\Organization;
use App\Models\SubscriptionEvent;
use App\Models\Task;
use App\Models\User;
use App\Services\CustomerSuccess\AccountSnapshotService;
use App\Services\CustomerSuccess\CustomerStateService;
use App\SubscriptionStatus;
use App\TaskStatus;
use App\UserType;
use Database\Seeders\CompanyPortalRolesSeeder;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/*
 * Looking after customers: who needs somebody today, what was said to them,
 * what is next, and what their contract is worth.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CrmRolePermissionSeeder::class);
    $this->seed(CompanyPortalRolesSeeder::class);

    $this->vendor = Organization::factory()->provider()->create();

    $staff = function (string $role) {
        $user = User::factory()->create(['organization_id' => $this->vendor->id, 'user_type' => UserType::CompanyUser]);
        $user->assignRole(Role::findByName($role, 'web'));

        return $user;
    };

    $this->manager = $staff('Customer Success Manager');
    $this->executive = $staff('Customer Success Executive');
    /* Sees the whole book; a team member sees the accounts assigned to them. */
    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin]);

    $this->account = Organization::factory()->customer()->create(['name' => 'Northgate Dental', 'assigned_user_id' => $this->manager->id]);
    $this->subscription = CompanySubscription::create([
        'organization_id' => $this->account->id,
        'company_plan_id' => CompanyPlan::factory()->create()->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subMonths(6),
        'ends_at' => now()->addMonths(6),
        'max_users' => 10,
        'max_branches' => 2,
    ]);
    app(AccountSnapshotService::class)->refresh($this->account);
});

/** A customer whose projection says exactly what the case needs. */
function customerWith(array $snapshot, array $organization = []): Organization
{
    $account = Organization::factory()->customer()->create($organization);

    projectSnapshot($account->id, array_merge([
        'has_subscription' => true,
        'stage' => 'live',
        'health_score' => 80,
        'churn_risk' => 'Low',
        'days_to_expiry' => 200,
        'onboarding_status' => 'completed',
        'last_activity_at' => now(),
    ], $snapshot));

    return $account;
}

it('puts each customer in one lane of today, the most urgent that applies', function () {
    projectSnapshot($this->account->id, ['days_to_expiry' => 200, 'last_activity_at' => now(), 'churn_risk' => 'Low']);

    customerWith(['days_to_expiry' => -3, 'churn_risk' => 'High', 'stage' => 'lapsed'], ['name' => 'Late']);
    customerWith(['churn_risk' => 'High', 'purchased_seats' => 5, 'used_seats' => 9], ['name' => 'Leaving']);
    customerWith(['purchased_seats' => 5, 'used_seats' => 9], ['name' => 'Grown']);
    customerWith(['onboarding_status' => 'in_progress'], ['name' => 'New']);
    /* Quiet is not work: nothing is wrong with this one. */
    customerWith(['last_activity_at' => now()->subDays(90)], ['name' => 'Silent']);
    customerWith(['has_subscription' => false, 'stage' => 'not_provisioned', 'last_activity_at' => null], ['name' => 'Only a record']);

    $this->actingAs($this->admin)
        ->get(route('company.customer-success.overview'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('lanes', function ($lanes) {
                expect(collect($lanes)->mapWithKeys(fn ($lane) => [$lane['key'] => collect($lane['rows'])->pluck('name')->all()])->all())
                    ->toBe(['renew' => ['Late'], 'rescue' => ['Leaving'], 'grow' => ['Grown'], 'setup' => ['New']]);

                return true;
            })
            ->where('money.no_contract', 1)
            ->where('money.customers', 6));
});

it('words one account the same way for every page', function (array $facts, string $key) {
    $facts = array_merge(['has_subscription' => true, 'days_to_expiry' => 200, 'last_activity_at' => now(), 'owner_id' => 1], $facts);

    expect(app(CustomerStateService::class)->describe($facts)['key'])->toBe($key);
})->with([
    'nothing sold' => [['has_subscription' => false, 'stage' => 'not_provisioned'], 'no_contract'],
    'past the date, whatever else' => [['days_to_expiry' => -1, 'churn_risk' => 'High'], 'overdue'],
    'ends this month' => [['days_to_expiry' => 30], 'renewing'],
    'marked as leaving' => [['churn_risk' => 'critical'], 'may_leave'],
    'on trial' => [['is_trial' => true], 'trial'],
    'a trial that ran out' => [['is_trial' => true, 'days_to_expiry' => -3], 'trial_ended'],
    'over their users' => [['purchased_seats' => 2, 'used_seats' => 3], 'over_limit'],
    'still being set up' => [['onboarding_status' => 'pending'], 'setup'],
    'never spoken to is not a problem' => [['last_activity_at' => null], 'good'],
    'nobody owns it' => [['owner_id' => null], 'unowned'],
    'nothing waiting' => [[], 'good'],
]);

it('opens the Customers menu on customers and keeps other records apart', function () {
    Organization::factory()->customer()->create(['name' => 'Only a record']);

    $this->actingAs($this->admin)
        ->get(route('company.customer-success.customers.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.view', 'customers')
            ->has('accounts', 1)
            ->where('accounts.0.name', 'Northgate Dental')
            ->where('accounts.0.standing.key', 'good'));

    $this->actingAs($this->admin)
        ->get(route('company.customer-success.customers.index', ['view' => 'no_contract']))
        ->assertInertia(fn ($page) => $page->has('accounts', 1)->where('accounts.0.name', 'Only a record'));
});

it('records a contact against the customer', function () {
    $this->account->update(['assigned_user_id' => $this->executive->id]);

    $this->actingAs($this->executive)
        ->post(route('company.customer-success.accounts.contact', $this->account), ['type' => 'call', 'summary' => 'Happy with billing.'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $snapshot = $this->account->fresh()->snapshot;

    expect($this->account->activities()->latest('id')->first()->type)->toBe(ActivityType::Call)
        ->and($snapshot->last_activity_at)->not->toBeNull()
        ->and($snapshot->churn_reasons)->not->toContain('No contact has ever been recorded');
});

it('does not count the system’s own entries as contact', function () {
    $this->account->activities()->create(['type' => ActivityType::SystemUpdate, 'description' => 'Step marked complete']);

    expect(app(AccountSnapshotService::class)->refresh($this->account)->last_activity_at)->toBeNull();
});

it('refuses a contact entry it cannot read', function () {
    $this->actingAs($this->manager)
        ->post(route('company.customer-success.accounts.contact', $this->account), ['type' => 'system_update', 'summary' => ''])
        ->assertSessionHasErrors(['type', 'summary']);
});

it('keeps a team member to their own customers', function () {
    $this->actingAs($this->executive)
        ->post(route('company.customer-success.accounts.contact', $this->account), ['type' => 'call', 'summary' => 'Not mine.'])
        ->assertForbidden();

    expect($this->account->activities()->where('type', ActivityType::Call->value)->exists())->toBeFalse();
});

it('adds a follow-up, shows it on the customer and marks it done', function () {
    $this->account->update(['assigned_user_id' => $this->executive->id]);

    $this->actingAs($this->executive)
        ->post(route('company.customer-success.accounts.follow-ups.store', $this->account), ['title' => 'Send the renewal quote', 'due_on' => now()->addDays(3)->toDateString()])
        ->assertSessionHasNoErrors();

    $task = Task::query()->firstOrFail();

    expect($task->assigned_user_id)->toBe($this->executive->id)
        ->and($task->organization_id)->toBe($this->vendor->id);

    $this->actingAs($this->executive)
        ->get(route('company.customer-success.accounts.show', $this->account))
        ->assertInertia(fn ($page) => $page->has('followUps', 1)->where('followUps.0.title', 'Send the renewal quote'));

    $this->actingAs($this->executive)
        ->post(route('company.customer-success.accounts.follow-ups.complete', [$this->account, $task]))
        ->assertSessionHasNoErrors();

    expect($task->fresh()->status)->toBe(TaskStatus::Completed);
});

it('will not complete a follow-up through another customer', function () {
    $this->actingAs($this->manager)
        ->post(route('company.customer-success.accounts.follow-ups.store', $this->account), ['title' => 'Call back', 'due_on' => now()->toDateString()]);

    $other = customerWith([], ['assigned_user_id' => $this->manager->id]);

    $this->actingAs($this->manager)
        ->post(route('company.customer-success.accounts.follow-ups.complete', [$other, Task::query()->firstOrFail()]))
        ->assertNotFound();
});

it('records what a contract is worth, with who said so', function () {
    $this->actingAs($this->manager)
        ->post(route('company.customer-success.subscriptions.value', $this->subscription), ['mrr' => 8500])
        ->assertSessionHasNoErrors();

    expect((float) $this->subscription->fresh()->mrr)->toBe(8500.0)
        ->and((float) $this->account->fresh()->snapshot->mrr)->toBe(8500.0)
        ->and(SubscriptionEvent::query()->latest('id')->first()->only(['event', 'actor_id']))->toBe(['event' => 'value_recorded', 'actor_id' => $this->manager->id]);
});

it('keeps the contract value to people who may change contracts', function () {
    $this->actingAs($this->executive)
        ->post(route('company.customer-success.subscriptions.value', $this->subscription), ['mrr' => 8500])
        ->assertForbidden();

    expect($this->subscription->fresh()->mrr)->toBeNull();
});

it('lists the setups still waiting, and the ones that have stopped moving', function () {
    $stuck = OnboardingProgress::create(['organization_id' => $this->account->id, 'status' => 'in_progress', 'current_step' => 'go_live', 'completed_steps' => []]);
    OnboardingProgress::query()->whereKey($stuck->id)->update(['updated_at' => now()->subDays(12), 'created_at' => now()->subDays(20)]);

    $this->actingAs($this->manager)
        ->get(route('company.customer-success.setup.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Company/CustomerSuccess/Setup/Index')
            ->where('summary.waiting', 1)
            ->where('summary.stuck', 1)
            ->where('rows.0.name', 'Northgate Dental')
            ->where('rows.0.is_stuck', true)
            ->where('rows.0.waiting_days', 20));
});

it('gives each waiting setup the owner\'s number so somebody can ring them from the list', function () {
    $this->account->update(['mobile' => '9822200000']);
    OnboardingProgress::create(['organization_id' => $this->account->id, 'status' => 'in_progress', 'current_step' => 'go_live', 'completed_steps' => []]);

    $this->actingAs($this->manager)
        ->get(route('company.customer-success.setup.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.mobile', '9822200000'));
});

it('counts the paid contracts ending in each period, leaving trials out', function () {
    $contract = fn (array $dates) => CompanySubscription::create([
        'organization_id' => Organization::factory()->customer()->create()->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subYear(),
        'max_users' => 5,
        ...$dates,
    ]);

    $contract(['ends_at' => now()->subDays(2)]);
    $contract(['ends_at' => now()->addDays(45)]);
    $contract(['ends_at' => now()->addDays(10), 'trial_ends_at' => now()->addDays(3)]);

    $this->actingAs($this->admin)
        ->get(route('company.customer-success.renewals.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('periods', function ($periods) {
                expect(collect($periods)->mapWithKeys(fn ($period) => [$period['key'] => $period['count']])->all())
                    ->toBe(['overdue' => 1, '0-30' => 0, '31-90' => 1, 'later' => 1]);

                return true;
            })
            ->has('renewals', 3));
});

it('leaves a finished term out once a later one has replaced it', function () {
    CompanySubscription::create([
        'organization_id' => $this->account->id,
        'status' => SubscriptionStatus::Expired,
        'starts_at' => now()->subYears(2),
        'ends_at' => now()->subYear(),
        'max_users' => 5,
    ]);

    $this->actingAs($this->admin)
        ->get(route('company.customer-success.renewals.index'))
        ->assertInertia(fn ($page) => $page->has('renewals', 1));
});
