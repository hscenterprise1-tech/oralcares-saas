<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\CompanySubscription;
use App\Models\CustomerSuccessSnapshot;
use App\Models\Organization;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\SubscriptionOrderStatus;
use App\SubscriptionStatus;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/*
 * The CRM Manager administers customer accounts and does not run renewals.
 *
 * The role carried `manage-organizations` ("customer-account administration the role has always carried") without
 * `view-organizations`, so it could edit accounts its menu never listed. It now holds both, and still holds no
 * renewals permission: not the queue, and not the contract actions (renew, change plan, value, bills, payments,
 * add-ons, cancel), which now ask for `view-renewals` as well as `manage-organizations`.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

function crmStaff(string $roleName): User
{
    $user = User::factory()->create([
        'organization_id' => test()->provider->id,
        'user_type' => UserType::CompanyUser,
    ]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    app(CompanyRoleService::class)->assign($user, Role::findByName($roleName, 'web'));

    return $user;
}

/** A staff member holding exactly these permissions, in the same company. */
function crmStaffWith(array $permissions): User
{
    setPermissionsTeamId(0);

    $user = User::factory()->create([
        'organization_id' => test()->provider->id,
        'user_type' => UserType::CompanyUser,
    ]);

    foreach ($permissions as $name) {
        $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    return $user;
}

/** A customer account in the book, with a priced contract and its snapshot. */
function crmAccount(User $owner, string $name = 'Alpha Dental Group'): Organization
{
    $account = Organization::factory()->customer()->create(['name' => $name, 'assigned_user_id' => $owner->id]);
    CompanySubscription::create([
        'organization_id' => $account->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subMonth(),
        'ends_at' => now()->addDays(40),
        'mrr' => 4321,
    ]);
    CustomerSuccessSnapshot::updateOrCreate(['organization_id' => $account->id], ['mrr' => 4321, 'has_subscription' => true, 'days_to_expiry' => 40, 'computed_at' => now()]);

    return $account;
}

/** The address of every contract action, as [route name, parameters]. */
function crmContractActions(Organization $account): array
{
    $subscription = $account->subscriptions()->firstOrFail();
    $order = SubscriptionOrder::factory()->create([
        'company_subscription_id' => $subscription->id,
        'organization_id' => $account->id,
        'status' => SubscriptionOrderStatus::AwaitingPayment,
    ]);

    return [
        ['company.customer-success.subscriptions.renew', [$subscription]],
        ['company.customer-success.subscriptions.change-plan', [$subscription]],
        ['company.customer-success.subscriptions.value', [$subscription]],
        ['company.customer-success.subscriptions.entitlements', [$subscription]],
        ['company.customer-success.subscriptions.orders.store', [$subscription]],
        ['company.customer-success.subscriptions.addons.store', [$subscription]],
        ['company.customer-success.subscriptions.cancel', [$subscription]],
        ['company.customer-success.subscriptions.bulk-renew', []],
        ['company.customer-success.subscriptions.bill-renewals', []],
        ['company.customer-success.orders.payments.store', [$order]],
    ];
}

it('gives the CRM Manager account administration and nothing from renewals', function () {
    $held = CompanyRoleCatalogue::roles()['CRM Manager']['permissions'];

    expect($held)->toContain('view-organizations', 'manage-organizations', 'view-crm', 'view-all-leads')
        ->not->toContain('view-renewals')
        ->not->toContain('view-subscriptions')
        ->not->toContain('view-all-customers')
        ->not->toContain('view-support')
        ->not->toContain('manage-support')
        ->not->toContain('view-usage')
        ->not->toContain('view-provisioning')
        ->not->toContain('view-onboarding');

    /* The CRM seeder rewrites only the CRM slice of each role; it must not carry (or strip) a customer permission. */
    expect(CrmRolePermissionSeeder::CRM_MANAGER_PERMISSIONS)->not->toContain('view-organizations')
        ->and(CrmRolePermissionSeeder::CRM_PERMISSIONS)->not->toContain('view-organizations');
    expect(Role::findByName('CRM Manager', 'web')->hasPermissionTo('view-organizations'))->toBeTrue()
        ->and(Role::findByName('CRM Manager', 'web')->hasPermissionTo('view-renewals'))->toBeFalse();
});

it('reuses the existing permission rather than creating another', function () {
    expect(Permission::where('name', 'view-organizations')->where('guard_name', 'web')->count())->toBe(1);
});

it('leaves the other CRM roles exactly as they were', function (string $role) {
    $held = CompanyRoleCatalogue::roles()[$role]['permissions'];

    expect($held)->toContain('view-crm')
        ->not->toContain('view-organizations')
        ->not->toContain('manage-organizations')
        ->not->toContain('view-renewals');

    /* Their reading of the accounts they are scoped to is unchanged: view-crm, through the policy. */
    $rep = crmStaff($role);
    crmAccount($rep);
    $this->actingAs($rep)->get(route('company.customer-success.accounts.index'))->assertOk();
})->with(['Sales Manager', 'Sales Executive', 'Team Leader']);

it('lets the CRM Manager view the accounts inside their scope and open one', function () {
    $manager = crmStaff('CRM Manager');
    $mine = crmAccount($manager, 'Inside Scope Dental');

    $list = $this->actingAs($manager)->get(route('company.customer-success.accounts.index'))->assertOk();
    $names = collect($list->inertiaProps('accounts'))->pluck('name')->all();

    expect($names)->toContain('Inside Scope Dental');

    $this->actingAs($manager)->get(route('company.customer-success.accounts.show', $mine))->assertOk();
});

it('keeps the CRM Manager inside the company scope, and says nothing about what is outside it', function () {
    $manager = crmStaff('CRM Manager');
    $stranger = User::factory()->create([
        'organization_id' => Organization::factory()->provider()->create()->id,
        'user_type' => UserType::CompanyUser,
    ]);
    $outside = crmAccount($stranger, 'Outside Scope Clinic');

    $names = collect($this->actingAs($manager)->get(route('company.customer-success.accounts.index'))->inertiaProps('accounts'))->pluck('name')->all();
    expect($names)->not->toContain('Outside Scope Clinic');

    $response = $this->actingAs($manager)->get(route('company.customer-success.accounts.show', $outside));
    $response->assertForbidden();
    expect($response->getContent())->not->toContain('Outside Scope Clinic')->not->toContain('4321');

    $this->actingAs($manager)->put(route('company.customer-success.accounts.update', $outside), ['health_score' => 10])->assertForbidden();
    expect($outside->fresh()->health_score)->not->toBe(10);
});

it('lets the CRM Manager manage an account in scope, as manage-organizations allows', function () {
    $manager = crmStaff('CRM Manager');
    $account = crmAccount($manager);
    $newOwner = crmStaff('Sales Executive');

    $this->actingAs($manager)
        ->put(route('company.customer-success.accounts.update', $account), ['health_score' => 45, 'churn_risk' => 'High'])
        ->assertSessionHasNoErrors();
    expect($account->fresh()->health_score)->toBe(45);

    $this->actingAs($manager)
        ->post(route('company.customer-success.accounts.bulk'), ['ids' => [$account->id], 'assigned_user_id' => $newOwner->id])
        ->assertSessionHasNoErrors();
    expect($account->fresh()->assigned_user_id)->toBe($newOwner->id);
});

it('shows the CRM Manager the account page with account controls and no contract controls', function () {
    $manager = crmStaff('CRM Manager');
    $account = crmAccount($manager);

    $page = $this->actingAs($manager)->get(route('company.customer-success.accounts.show', $account))->assertOk();

    expect($page->inertiaProps('can.manage'))->toBeTrue()
        ->and($page->inertiaProps('can.manageContract'))->toBeFalse();
});

it('refuses the CRM Manager the renewals queue by address, page or request', function () {
    $manager = crmStaff('CRM Manager');
    $account = crmAccount($manager);

    foreach ([route('company.customer-success.renewals.index'), route('company.crm.renewals.index')] as $url) {
        $this->actingAs($manager)->get($url)->assertForbidden();
        $json = $this->actingAs($manager)->getJson($url)->assertForbidden();
        expect($json->getContent())->not->toContain('Alpha Dental Group')->not->toContain('4321');
    }

    expect($account->fresh()->name)->toBe('Alpha Dental Group');
});

it('refuses the CRM Manager every contract action, and leaves the contract as it was', function () {
    $manager = crmStaff('CRM Manager');
    $account = crmAccount($manager);
    $subscription = $account->subscriptions()->firstOrFail();
    $orders = SubscriptionOrder::count();

    foreach (crmContractActions($account) as [$name, $parameters]) {
        $this->actingAs($manager)->post(route($name, $parameters), [])->assertForbidden();
        $this->actingAs($manager)->postJson(route($name, $parameters), [])->assertForbidden();
    }

    $this->actingAs($manager)->delete(route('company.customer-success.orders.destroy', SubscriptionOrder::first()))->assertForbidden();

    expect((float) $subscription->fresh()->mrr)->toBe(4321.0)
        ->and($subscription->fresh()->ends_at->toDateString())->toBe($subscription->ends_at->toDateString())
        ->and(SubscriptionOrder::count())->toBe($orders + 1);
});

it('opens Today and Setup to the CRM Manager, who now holds the permission the menu asks for', function () {
    $manager = crmStaff('CRM Manager');
    crmAccount($manager);

    $today = $this->actingAs($manager)->get(route('company.customer-success.overview'))->assertOk();
    $this->actingAs($manager)->get(route('company.customer-success.setup.index'))->assertOk();

    /* Today shows the summary, and its renewals link goes to the customers, not to the queue. */
    expect($today->inertiaProps('can.openRenewals'))->toBeFalse();
});

it('refuses Today and Setup to a CRM Manager who lacks view-organizations, while the accounts stay readable', function () {
    $without = array_values(array_diff(CompanyRoleCatalogue::roles()['CRM Manager']['permissions'], ['view-organizations']));
    $manager = crmStaffWith($without);
    crmAccount($manager);

    $this->actingAs($manager)->get(route('company.customer-success.overview'))->assertForbidden();
    $this->actingAs($manager)->get(route('company.customer-success.setup.index'))->assertForbidden();
    $this->actingAs($manager)->get(route('company.customer-success.accounts.index'))->assertOk();
});

it('keeps contract value hidden from a CRM-type reader who holds no contract-value permission', function () {
    $without = array_values(array_diff(CompanyRoleCatalogue::roles()['CRM Manager']['permissions'], ['manage-organizations']));
    $reader = crmStaffWith($without);
    $account = crmAccount($reader);

    $page = $this->actingAs($reader)->get(route('company.customer-success.accounts.show', $account))->assertOk();
    expect($page->inertiaProps('contractValueVisible'))->toBeFalse()
        ->and(json_encode($page->inertiaProps()))->not->toContain('4321');

    $today = $this->actingAs($reader)->get(route('company.customer-success.overview'))->assertOk();
    expect($today->inertiaProps('can.seeValue'))->toBeFalse()
        ->and($today->inertiaProps('money.mrr'))->toBeNull()
        ->and(json_encode($today->inertiaProps()))->not->toContain('4321');
});

it('keeps the roles that run renewals able to act on a contract', function (string $role) {
    $staff = crmStaff($role);
    $account = crmAccount($staff);
    $subscription = $account->subscriptions()->firstOrFail();

    $this->actingAs($staff)->get(route('company.customer-success.renewals.index'))->assertOk();

    /* An empty body fails validation (a redirect with errors) — what matters is that it is not refused. */
    $this->actingAs($staff)->post(route('company.customer-success.subscriptions.value', $subscription), [])->assertSessionHasErrors();
    $page = $this->actingAs($staff)->get(route('company.customer-success.accounts.show', $account))->assertOk();
    expect($page->inertiaProps('can.manageContract'))->toBeTrue();
})->with(['Customer Success Manager', 'Operations Manager']);

it('keeps the read-only renewals roles read-only', function (string $role) {
    $staff = crmStaff($role);
    $account = crmAccount($staff);
    $subscription = $account->subscriptions()->firstOrFail();

    $this->actingAs($staff)->get(route('company.customer-success.renewals.index'))->assertOk();
    $this->actingAs($staff)->post(route('company.customer-success.subscriptions.value', $subscription), [])->assertForbidden();
})->with(['Customer Success Executive', 'Finance Manager']);

it('answers a user with no part in this with 403 and no data', function () {
    $rep = crmStaff('Sales Executive');
    $account = crmAccount($rep, 'Private Dental Co');
    $subscription = $account->subscriptions()->firstOrFail();

    foreach ([
        route('company.customer-success.renewals.index'),
        route('company.customer-success.overview'),
        route('company.customer-success.setup.index'),
    ] as $url) {
        $response = $this->actingAs($rep)->get($url)->assertForbidden();
        expect($response->getContent())->not->toContain('Private Dental Co')->not->toContain('4321');
    }

    $this->actingAs($rep)->postJson(route('company.customer-success.subscriptions.renew', $subscription), [])->assertForbidden();
});
