<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\CompanySubscription;
use App\Models\CustomerSuccessSnapshot;
use App\Models\Organization;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\SubscriptionStatus;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/*
 * Customer Success's own pages — Today, Setup and the renewals queue — answer to the same permissions the menu
 * asks for. Reading the CRM (`view-crm`) opens the customer accounts a rep is scoped to; it never opened the
 * module's summary of the whole book, and it never opened what the book is worth.
 */

function moduleReader(array $permissions): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['user_type' => UserType::CompanyUser]);

    foreach ($permissions as $name) {
        $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    return $user;
}

function moduleStaff(string $roleName): User
{
    test()->seed(CompanyRoleCatalogueSeeder::class);

    $user = User::factory()->create([
        'organization_id' => Organization::factory()->provider()->create()->id,
        'user_type' => UserType::CompanyUser,
    ]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);
    app(CompanyRoleService::class)->assign($user, Role::findByName($roleName, 'web'));

    return $user;
}

function moduleAccount(User $owner): Organization
{
    $account = Organization::factory()->customer()->create(['assigned_user_id' => $owner->id]);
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

it('refuses the module pages, by address, to the roles whose menu does not list them', function (string $role) {
    $rep = moduleStaff($role);
    moduleAccount($rep);

    $this->actingAs($rep)->get(route('company.customer-success.overview'))->assertForbidden();
    $this->actingAs($rep)->get(route('company.customer-success.setup.index'))->assertForbidden();
})->with(['Sales Manager', 'Sales Executive', 'Team Leader']);

it('refuses the renewals queue, by address, to every CRM-type role', function (string $role) {
    $rep = moduleStaff($role);
    moduleAccount($rep);

    $this->actingAs($rep)->get(route('company.customer-success.renewals.index'))->assertForbidden();
    $this->actingAs($rep)->get(route('company.crm.renewals.index'))->assertForbidden();
})->with(['Sales Manager', 'Sales Executive', 'CRM Manager', 'Team Leader']);

it('still lets the sales roles open the customer accounts they are scoped to, without the price', function (string $role) {
    $rep = moduleStaff($role);
    $account = moduleAccount($rep);

    $page = $this->actingAs($rep)->get(route('company.customer-success.accounts.show', $account))->assertOk();

    expect($page->inertiaProps('contractValueVisible'))->toBeFalse()
        ->and(json_encode($page->inertiaProps()))->not->toContain('4321');
})->with(['Sales Manager', 'Sales Executive', 'Team Leader']);

it('lets the CRM Manager open the accounts they are scoped to, as the catalogue gives them manage-organizations', function () {
    $manager = moduleStaff('CRM Manager');
    $account = moduleAccount($manager);

    $this->actingAs($manager)->get(route('company.customer-success.accounts.show', $account))->assertOk();
});

it('opens the module pages to the roles that run them', function (string $role) {
    $staff = moduleStaff($role);

    $this->actingAs($staff)->get(route('company.customer-success.overview'))->assertOk();
    $this->actingAs($staff)->get(route('company.customer-success.setup.index'))->assertOk();
})->with(['Customer Success Manager', 'Customer Success Executive']);

it('opens the renewals queue to the roles that hold view-renewals and to nobody else', function () {
    $this->actingAs(moduleReader(['view-renewals', 'view-organizations']))->get(route('company.customer-success.renewals.index'))->assertOk();
    $this->actingAs(moduleReader(['view-crm', 'view-organizations']))->get(route('company.customer-success.renewals.index'))->assertForbidden();
});

it('shows Today without the contract value to a reader who may not see what a customer pays', function () {
    $support = moduleReader(['view-organizations']);
    moduleAccount($support);

    $page = $this->actingAs($support)->get(route('company.customer-success.overview'))->assertOk();

    expect($page->inertiaProps('can.seeValue'))->toBeFalse()
        ->and($page->inertiaProps('kpis.mrr'))->toBeNull()
        ->and($page->inertiaProps('kpis.arr'))->toBeNull()
        ->and($page->inertiaProps('money.mrr'))->toBeNull()
        ->and($page->inertiaProps('money.renewing_90_mrr'))->toBeNull()
        ->and(collect($page->inertiaProps('renewalHorizon'))->pluck('mrr')->filter()->all())->toBe([])
        ->and(json_encode($page->inertiaProps()))->not->toContain('4321');
});

it('keeps the contract value on Today for Finance and Customer Success', function (string $permission) {
    $reader = moduleReader(['view-organizations', $permission]);
    moduleAccount($reader);

    $page = $this->actingAs($reader)->get(route('company.customer-success.overview'))->assertOk();

    expect($page->inertiaProps('can.seeValue'))->toBeTrue()
        ->and($page->inertiaProps('money.mrr'))->toEqual(4321);
})->with(['view-subscriptions', 'view-finance']);

it('does not offer the renewals link on Today to a reader who cannot open it', function () {
    $reader = moduleReader(['view-organizations']);

    $this->actingAs($reader)->get(route('company.customer-success.overview'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.openRenewals', false));
});

it('tells the Finance overview whether the reader may open Revenue', function (string $role, bool $expected) {
    $staff = moduleStaff($role);

    $this->actingAs($staff)->get('/company/finance')->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.viewRevenue', $expected));
})->with([
    'Finance Manager' => ['Finance Manager', true],
    'Finance Executive' => ['Finance Executive', false],
]);
