<?php

use App\Models\CompanySubscription;
use App\Models\CustomerSuccessSnapshot;
use App\Models\Organization;
use App\Models\User;
use App\SubscriptionStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function valueReader(array $permissions): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['user_type' => UserType::CompanyUser]);

    foreach ($permissions as $name) {
        $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    return $user;
}

function accountWithContractValue(User $owner): Organization
{
    $account = Organization::factory()->customer()->create(['assigned_user_id' => $owner->id]);
    CompanySubscription::create([
        'organization_id' => $account->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subMonth(),
        'ends_at' => now()->addMonths(11),
        'mrr' => 4321,
    ]);
    CustomerSuccessSnapshot::updateOrCreate(['organization_id' => $account->id], ['mrr' => 4321, 'has_subscription' => true, 'computed_at' => now()]);

    return $account;
}

test('support staff open a customer account but never see what the customer pays', function () {
    $support = valueReader(['view-organizations']);
    $account = accountWithContractValue($support);

    $list = $this->actingAs($support)->get(route('company.customer-success.accounts.index'))->assertOk();
    $row = collect($list->inertiaProps('accounts'))->firstWhere('id', $account->id);

    expect($row['mrr_raw'])->toBeNull()
        ->and($row['mrr'])->toBe('—')
        ->and($row['arr'])->toBe('—');

    $page = $this->actingAs($support)->get(route('company.customer-success.accounts.show', $account))->assertOk();
    expect($page->inertiaProps('activeSubscription.mrr_raw'))->toBeNull()
        ->and($page->inertiaProps('contractValueVisible'))->toBeFalse();
    expect(json_encode($page->inertiaProps()))->not->toContain('4321');
});

test('the customer export gives support no MRR or ARR columns', function () {
    $support = valueReader(['view-organizations']);
    accountWithContractValue($support);

    $csv = $this->actingAs($support)->get(route('company.customer-success.accounts.export'))->assertOk()->streamedContent();

    expect($csv)->not->toContain('MRR')->not->toContain('ARR')->not->toContain('4321');
});

test('ordering the list by value is ignored for support so it cannot reveal the ranking', function () {
    $support = valueReader(['view-organizations']);
    $cheap = Organization::factory()->customer()->create(['name' => 'Zeta Clinic', 'assigned_user_id' => $support->id]);
    $dear = Organization::factory()->customer()->create(['name' => 'Alpha Clinic', 'assigned_user_id' => $support->id]);
    CustomerSuccessSnapshot::updateOrCreate(['organization_id' => $cheap->id], ['mrr' => 100, 'computed_at' => now()]);
    CustomerSuccessSnapshot::updateOrCreate(['organization_id' => $dear->id], ['mrr' => 9000, 'computed_at' => now()]);

    $names = collect($this->actingAs($support)->get(route('company.customer-success.accounts.index', ['sort' => 'mrr', 'direction' => 'asc']))->inertiaProps('accounts'))->pluck('name')->all();

    expect($names)->toBe(['Alpha Clinic', 'Zeta Clinic']);
});

test('customer success and finance still see the contract value', function (string $permission) {
    $reader = valueReader(['view-organizations', $permission]);
    $account = accountWithContractValue($reader);

    $row = collect($this->actingAs($reader)->get(route('company.customer-success.accounts.index'))->inertiaProps('accounts'))->firstWhere('id', $account->id);
    $page = $this->actingAs($reader)->get(route('company.customer-success.accounts.show', $account))->assertOk();
    $csv = $this->actingAs($reader)->get(route('company.customer-success.accounts.export'))->streamedContent();

    expect($row['mrr_raw'])->toEqual(4321)
        ->and($page->inertiaProps('activeSubscription.mrr_raw'))->toEqual(4321)
        ->and($page->inertiaProps('contractValueVisible'))->toBeTrue()
        ->and($csv)->toContain('MRR (INR)')->toContain('4321.00');
})->with(['view-subscriptions', 'view-finance', 'manage-organizations']);
