<?php

use App\Models\Clinic;
use App\Models\CompanyFeature;
use App\Models\CompanyPackageAddon;
use App\Models\CompanyPlan;
use App\Models\CompanyQuotation;
use App\Models\CompanyQuotationItem;
use App\Models\CompanySubscription;
use App\Models\CompanySubscriptionAddon;
use App\Models\Organization;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\Services\CustomerSuccess\SubscriptionActionService;
use App\Services\Provisioning\EntitlementResolver;
use App\Services\ResourceLimitService;
use App\SubscriptionStatus;
use App\UserType;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CrmRolePermissionSeeder::class);

    $this->manager = User::factory()->create([
        'organization_id' => Organization::factory()->create(['name' => 'OralCares HQ'])->id,
        'user_type' => UserType::CompanyUser,
    ]);
    $this->manager->assignRole(Role::findByName('CRM Manager', 'web'));
    /* Acting on a contract asks for `view-renewals` as well as `manage-organizations` (`cs.contracts.manage`); the legacy CRM Manager fixture holds only the second. See CrmManagerAccessTest. */
    $this->manager->givePermissionTo(Permission::findOrCreate('view-renewals', 'web'));

    $this->customer = Organization::factory()->customer()->create(['assigned_user_id' => $this->manager->id]);
    $this->clinic = Clinic::factory()->create(['organization_id' => $this->customer->id]);
    $this->plan = CompanyPlan::factory()->create(['price' => 2500, 'max_doctors' => 2, 'max_users' => 5, 'max_branches' => 1]);

    $this->subscription = CompanySubscription::create([
        'organization_id' => $this->customer->id,
        'clinic_id' => $this->clinic->id,
        'company_plan_id' => $this->plan->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subMonth(),
        'ends_at' => now()->addMonths(11),
        'mrr' => 2500,
        'max_users' => 5,
        'max_doctors' => 2,
        'max_branches' => 1,
    ]);
});

function catalogueAddon(array $attributes = []): CompanyPackageAddon
{
    return CompanyPackageAddon::create(array_merge([
        'name' => 'Extra branch',
        'entitlement' => 'extra_branch',
        'price' => 500,
        'pricing_basis' => 'per_month',
        'is_active' => true,
    ], $attributes));
}

function attach(CompanyPackageAddon $addon, int $quantity = 1, array $extra = [])
{
    return test()->actingAs(test()->manager)->post(
        route('company.customer-success.subscriptions.addons.store', test()->subscription),
        ['company_package_addon_id' => $addon->id, 'quantity' => $quantity] + $extra,
    );
}

/* ═════════════════════════ the catalogue ═════════════════════════════ */

it('lets a settings manager create an add-on that grants a limit or a module', function () {
    $admin = User::factory()->create(['user_type' => UserType::CompanyUser]);
    Permission::findOrCreate('manage-settings', 'web');
    $admin->givePermissionTo('manage-settings');

    $this->actingAs($admin)->post(route('company.admin.addons.store'), [
        'name' => 'Extra doctor login', 'entitlement' => 'additional_doctors', 'price' => 800, 'pricing_basis' => 'per_month',
    ])->assertRedirect();

    $this->actingAs($admin)->post(route('company.admin.addons.store'), [
        'name' => 'Lab module', 'entitlement' => 'module:lab', 'price' => 400, 'pricing_basis' => 'per_month',
    ])->assertRedirect();

    expect(CompanyPackageAddon::pluck('entitlement')->all())->toBe(['additional_doctors', 'module:lab']);
});

it('refuses an entitlement the limit checks do not understand', function () {
    $admin = User::factory()->create(['user_type' => UserType::CompanyUser]);
    Permission::findOrCreate('manage-settings', 'web');
    $admin->givePermissionTo('manage-settings');

    $this->actingAs($admin)->post(route('company.admin.addons.store'), [
        'name' => 'Magic', 'entitlement' => 'unlimited_everything', 'price' => 1, 'pricing_basis' => 'flat',
    ])->assertSessionHasErrors('entitlement');

    expect(CompanyPackageAddon::count())->toBe(0);
});

it('refuses the catalogue to someone without the packages permission', function () {
    $outsider = User::factory()->create(['user_type' => UserType::CompanyUser]);

    $this->actingAs($outsider)->post(route('company.admin.addons.store'), [
        'name' => 'x', 'price' => 1, 'pricing_basis' => 'flat',
    ])->assertForbidden();
});

it('keeps an add-on that quotations use, and deletes one that nothing uses', function () {
    $admin = User::factory()->create(['user_type' => UserType::CompanyUser]);
    Permission::findOrCreate('manage-settings', 'web');
    $admin->givePermissionTo('manage-settings');

    $used = catalogueAddon(['name' => 'Used']);
    $unused = catalogueAddon(['name' => 'Unused']);
    CompanyQuotationItem::create([
        'company_quotation_id' => CompanyQuotation::factory()->create()->id,
        'company_package_addon_id' => $used->id,
        'title' => 'Used', 'quantity' => 1, 'unit_price' => 500, 'discount' => 0, 'total' => 500,
    ]);

    $this->actingAs($admin)->delete(route('company.admin.addons.destroy', $used))->assertSessionHas('error');
    $this->actingAs($admin)->delete(route('company.admin.addons.destroy', $unused))->assertSessionHas('success');

    expect(CompanyPackageAddon::pluck('name')->all())->toBe(['Used']);
});

/* ═════════════════════════ attaching to a contract ═══════════════════ */

it('raises the clinic limit by the quantity bought and records who did it', function () {
    $limits = app(ResourceLimitService::class);
    expect($limits->getAllowedBranches($this->subscription))->toBe(1);

    attach(catalogueAddon(), 2)->assertSessionHas('success');

    expect($limits->getAllowedBranches($this->subscription->fresh()))->toBe(3);

    $event = SubscriptionEvent::where('company_subscription_id', $this->subscription->id)->where('event', 'addon_added')->sole();
    expect($event->actor_id)->toBe($this->manager->id)
        ->and($event->changes['addon'])->toBe('Extra branches')
        ->and($event->changes['quantity'])->toBe(2);
});

it('moves monthly revenue only when asked to', function () {
    attach(catalogueAddon(), 2, ['add_to_mrr' => false]);
    expect((float) $this->subscription->fresh()->mrr)->toBe(2500.0);

    attach(catalogueAddon(['name' => 'Another']), 2, ['add_to_mrr' => true]);
    /* ₹1,000 a month paid, ₹847.46 of it revenue once the GST inside is taken out. */
    expect((float) $this->subscription->fresh()->mrr)->toBe(3347.46);
});

it('keeps the price it was sold at when the catalogue changes later', function () {
    $addon = catalogueAddon();
    attach($addon);

    $addon->update(['price' => 9999]);

    expect((float) CompanySubscriptionAddon::sole()->price)->toBe(500.0);
});

it('unlocks a module for the contract, once', function () {
    $feature = CompanyFeature::query()->firstOrCreate(['key' => 'lab'], ['name' => 'Lab', 'is_active' => true]);
    $addon = catalogueAddon(['name' => 'Lab module', 'entitlement' => 'module:lab']);
    $resolver = app(EntitlementResolver::class);

    expect($resolver->fromSubscription($this->subscription, $this->customer)['modules'])->not->toContain('lab');

    attach($addon, 5)->assertSessionHas('success');

    expect(CompanySubscriptionAddon::sole()->quantity)->toBe(1)
        ->and($resolver->fromSubscription($this->subscription->fresh(), $this->customer)['modules'])->toContain('lab');

    attach($addon)->assertSessionHasErrors('subscription');
    expect(CompanySubscriptionAddon::count())->toBe(1);

    expect($feature->exists)->toBeTrue();
});

it('refuses a module the plan already includes', function () {
    $feature = CompanyFeature::query()->firstOrCreate(['key' => 'lab'], ['name' => 'Lab', 'is_active' => true]);
    $this->plan->features()->attach($feature->id);

    attach(catalogueAddon(['name' => 'Lab module', 'entitlement' => 'module:lab']))->assertSessionHasErrors('subscription');
    expect(CompanySubscriptionAddon::count())->toBe(0);
});

it('attaches a plain service that grants no limit, under its catalogue name', function () {
    $service = catalogueAddon(['name' => 'Annual maintenance', 'entitlement' => null]);

    attach($service, 7)->assertSessionHas('success');

    $attached = CompanySubscriptionAddon::sole();
    expect($attached->quantity)->toBe(1)
        ->and($attached->label())->toBe('Annual maintenance');
});

it('will not attach an add-on that is off sale', function () {
    attach(catalogueAddon(['is_active' => false]))->assertSessionHasErrors('subscription');

    expect(CompanySubscriptionAddon::count())->toBe(0);
});

/* ═════════════════════════ taking one back ═══════════════════════════ */

it('switches an add-on off, keeps its history and drops the limit back', function () {
    attach(catalogueAddon(), 2);
    $attached = CompanySubscriptionAddon::sole();

    $this->actingAs($this->manager)->delete(
        route('company.customer-success.subscriptions.addons.destroy', [$this->subscription, $attached]),
        ['subtract_from_mrr' => true],
    )->assertSessionHas('success');

    expect($attached->fresh()->is_active)->toBeFalse()
        ->and(app(ResourceLimitService::class)->getAllowedBranches($this->subscription->fresh()))->toBe(1)
        ->and(SubscriptionEvent::where('event', 'addon_removed')->count())->toBe(1);
});

it('refuses to take back a branch the clinic is already using', function () {
    attach(catalogueAddon(), 2);
    $attached = CompanySubscriptionAddon::sole();

    $limits = Mockery::mock(ResourceLimitService::class)->makePartial();
    $limits->shouldReceive('getCurrentBranchCount')->andReturn(3);
    app()->instance(ResourceLimitService::class, $limits);

    $this->actingAs($this->manager)->delete(
        route('company.customer-success.subscriptions.addons.destroy', [$this->subscription, $attached]),
    )->assertSessionHasErrors('subscription');

    expect($attached->fresh()->is_active)->toBeTrue();
});

it('will not remove an add-on that belongs to another contract', function () {
    $other = CompanySubscription::create([
        'organization_id' => $this->customer->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now(),
        'ends_at' => now()->addYear(),
    ]);
    $foreign = $other->addons()->create(['addon_type' => 'extra_branch', 'quantity' => 1, 'price' => 500, 'is_active' => true]);

    $this->actingAs($this->manager)->delete(
        route('company.customer-success.subscriptions.addons.destroy', [$this->subscription, $foreign]),
    )->assertNotFound();

    expect($foreign->fresh()->is_active)->toBeTrue();
});

it('keeps a contract outside the reader book out of reach', function () {
    $stranger = Organization::factory()->customer()->create();
    $theirs = CompanySubscription::create([
        'organization_id' => $stranger->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now(),
        'ends_at' => now()->addYear(),
    ]);

    $this->actingAs($this->manager)->post(
        route('company.customer-success.subscriptions.addons.store', $theirs),
        ['company_package_addon_id' => catalogueAddon()->id, 'quantity' => 1],
    )->assertNotFound();

    expect(CompanySubscriptionAddon::count())->toBe(0);
});

it('uses a service layer that refuses a quantity of zero', function () {
    expect(fn () => app(SubscriptionActionService::class)->addAddon($this->subscription, catalogueAddon(), 0))
        ->toThrow(InvalidArgumentException::class);
});

/* ═════════════════════════ doctor and staff logins ═══════════════════ */

it('changes the doctor and staff login caps from the contract and records the change', function () {
    $this->actingAs($this->manager)->post(
        route('company.customer-success.subscriptions.entitlements', $this->subscription),
        ['max_doctors' => 4, 'max_staff' => 3, 'max_users' => 7],
    )->assertSessionHas('success');

    $fresh = $this->subscription->fresh();
    $limits = app(ResourceLimitService::class);

    expect($fresh->max_doctors)->toBe(4)
        ->and($fresh->max_staff)->toBe(3)
        ->and($limits->getAllowedDoctors($fresh))->toBe(4)
        ->and($limits->getAllowedStaff($fresh))->toBe(3);

    $event = SubscriptionEvent::where('event', 'entitlements_changed')->sole();
    expect($event->changes['max_doctors'])->toBe(['from' => 2, 'to' => 4])
        ->and($event->changes['max_staff'])->toBe(['from' => null, 'to' => 3]);
});

it('shows the contract own doctor and staff caps on the account page', function () {
    $this->subscription->update(['max_staff' => 3]);

    $this->actingAs($this->manager)
        ->get(route('company.customer-success.accounts.show', ['organization' => $this->customer, 'tab' => 'contract']))
        ->assertInertia(fn ($page) => $page
            ->where('activeSubscription.max_doctors', 2)
            ->where('activeSubscription.max_staff', 3));
});
