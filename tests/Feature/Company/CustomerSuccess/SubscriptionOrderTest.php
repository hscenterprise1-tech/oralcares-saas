<?php

declare(strict_types=1);

use App\LeadStatus;
use App\Models\Clinic;
use App\Models\CommercialInvoice;
use App\Models\CompanyPackageAddon;
use App\Models\CompanyPlan;
use App\Models\CompanyQuotation;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\QuotationStatus;
use App\Services\CustomerSuccess\SubscriptionOrderService;
use App\Services\Lifecycle\SubscriptionLifecycleService;
use App\SubscriptionOrderStatus;
use App\SubscriptionOrderType;
use App\SubscriptionStatus;
use App\UserType;
use Database\Seeders\CrmRolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * A customer's renewal, upgrade or add-on is billed first and starts the
 * moment that bill is paid.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CrmRolePermissionSeeder::class);

    $provider = Organization::factory()->provider()->create(['state' => 'Gujarat']);
    $this->admin = User::factory()->create(['organization_id' => $provider->id, 'user_type' => UserType::MasterAdmin]);

    $this->customer = Organization::factory()->customer()->create(['state' => 'Gujarat', 'assigned_user_id' => $this->admin->id]);
    $clinic = Clinic::factory()->create(['organization_id' => $this->customer->id]);

    /* Prices include GST: ₹3,540 a month is ₹3,000 of ours, which is what a contract's monthly figure holds. */
    $this->starter = CompanyPlan::factory()->create(['name' => 'Starter', 'price' => 3540, 'billing_period' => 'monthly', 'max_users' => 5, 'max_doctors' => 2, 'max_branches' => 1]);
    $this->growth = CompanyPlan::factory()->create(['name' => 'Growth', 'price' => 7080, 'billing_period' => 'monthly', 'max_users' => 20, 'max_doctors' => 5, 'max_branches' => 3]);

    /* The deal that sold the contract is won: later bills must not move it. */
    $this->deal = Lead::factory()->create([
        'organization_id' => $provider->id,
        'customer_organization_id' => $this->customer->id,
        'assigned_user_id' => $this->admin->id,
        'status' => LeadStatus::Won,
        'state' => 'Gujarat',
    ]);

    $this->subscription = CompanySubscription::create([
        'organization_id' => $this->customer->id,
        'clinic_id' => $clinic->id,
        'company_plan_id' => $this->starter->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subDays(182),
        'ends_at' => now()->addDays(183),
        'mrr' => 3000,
        'max_users' => 5,
        'max_doctors' => 2,
        'max_branches' => 1,
    ]);
});

function orders(): SubscriptionOrderService
{
    return app(SubscriptionOrderService::class);
}

function payInFull(SubscriptionOrder $order): void
{
    orders()->pay($order, (float) $order->quotation->grand_total, 'Bank transfer', 'UTR-1', test()->admin);
}

it('bills an upgrade for the days left and applies it only when paid', function () {
    $order = orders()->planChange($this->subscription, $this->growth, $this->admin);

    /* 3,000 more a month for 183 days, to within the paisa lost taking GST out of a rounded bill. */
    expect($order->type)->toBe(SubscriptionOrderType::Upgrade)
        ->and((float) $order->amount)->toEqualWithDelta(3000 * 183 * 12 / 365, 0.02)
        ->and($order->quotation->status)->toBe(QuotationStatus::Approved)
        ->and($this->subscription->fresh()->company_plan_id)->toBe($this->starter->id)
        ->and($this->deal->fresh()->status)->toBe(LeadStatus::Won);

    payInFull($order);

    $subscription = $this->subscription->fresh();

    expect($order->fresh()->status)->toBe(SubscriptionOrderStatus::Applied)
        ->and($subscription->company_plan_id)->toBe($this->growth->id)
        ->and($subscription->max_users)->toBe(20)
        ->and((float) $subscription->mrr)->toBe(6000.0)
        ->and(CommercialInvoice::count())->toBe(1);
});

it('waits for the whole bill before switching anything on', function () {
    $order = orders()->planChange($this->subscription, $this->growth, $this->admin);

    orders()->pay($order, 100, 'Cash', null, $this->admin);

    expect($order->fresh()->status)->toBe(SubscriptionOrderStatus::AwaitingPayment)
        ->and($this->subscription->fresh()->company_plan_id)->toBe($this->starter->id);
});

it('switches an add-on on when its bill is paid and adds it to the monthly figure', function () {
    $seat = CompanyPackageAddon::factory()->create(['name' => 'Extra login', 'entitlement' => 'additional_users', 'price' => 299, 'is_active' => true]);

    $order = orders()->addon($this->subscription, $seat, 2, $this->admin);

    expect($this->subscription->addons()->count())->toBe(0);

    payInFull($order);

    /* Two at ₹299 is ₹598 a month paid, ₹506.78 of it ours. */
    expect($this->subscription->addons()->sole()->quantity)->toBe(2)
        ->and((float) $this->subscription->fresh()->mrr)->toBe(3506.78);
});

it('renews once, and refuses more than the renewal bill', function () {
    $ends = $this->subscription->ends_at->copy();
    $order = orders()->renewal($this->subscription, 12, $this->admin);
    $total = (float) $order->quotation->grand_total;

    expect(fn () => orders()->pay($order, $total + 1, 'cash', null, $this->admin))->toThrow(InvalidArgumentException::class);

    orders()->pay($order, $total, 'cash', null, $this->admin, 'form-9');
    orders()->pay($order->fresh(), $total, 'cash', null, $this->admin, 'form-9');

    expect($order->quotation->payments()->count())->toBe(1)
        ->and($this->subscription->fresh()->ends_at->toDateString())->toBe($ends->addMonths(12)->toDateString())
        ->and(CommercialInvoice::count())->toBe(1);
});

it('moves the end date when a renewal is paid', function () {
    $ends = $this->subscription->ends_at->copy();
    $order = orders()->renewal($this->subscription, 12, $this->admin);

    expect((float) $order->amount)->toBe(36000.0)
        ->and($this->subscription->fresh()->ends_at->toDateString())->toBe($ends->toDateString());

    payInFull($order);

    expect($this->subscription->fresh()->ends_at->toDateString())->toBe($ends->addMonths(12)->toDateString());
});

it('brings an ended contract back from today when its renewal is paid', function () {
    $this->subscription->update(['ends_at' => now()->subDays(10), 'status' => SubscriptionStatus::Expired]);

    payInFull(orders()->renewal($this->subscription->fresh(), 1, $this->admin));

    $subscription = $this->subscription->fresh();

    expect($subscription->status)->toBe(SubscriptionStatus::Active)
        ->and($subscription->ends_at->toDateString())->toBe(now()->addMonth()->toDateString());
});

it('books a smaller plan for the next renewal and applies it then', function () {
    $this->subscription->update(['company_plan_id' => $this->growth->id, 'mrr' => 6000]);

    $change = orders()->planChange($this->subscription->fresh(), $this->starter, $this->admin);

    expect($change->status)->toBe(SubscriptionOrderStatus::Scheduled)
        ->and($change->quotation)->toBeNull()
        ->and($this->subscription->fresh()->company_plan_id)->toBe($this->growth->id);

    $renewal = orders()->renewal($this->subscription->fresh(), 1, $this->admin);

    expect((float) $renewal->amount)->toBe(3000.0);

    payInFull($renewal);

    expect($this->subscription->fresh()->company_plan_id)->toBe($this->starter->id)
        ->and((float) $this->subscription->fresh()->mrr)->toBe(3000.0)
        ->and($change->fresh()->status)->toBe(SubscriptionOrderStatus::Applied);
});

it('renews by itself when the overnight renewal bill on a won deal is paid', function () {
    $this->subscription->update(['ends_at' => now()->addDays(20)]);

    expect(app(SubscriptionLifecycleService::class)->sync())->toMatchArray(['quoted' => 1, 'failed' => 0]);

    $order = SubscriptionOrder::sole();
    $ends = $this->subscription->fresh()->ends_at;

    payInFull($order);

    expect($this->subscription->fresh()->ends_at->toDateString())->toBe($ends->addMonth()->toDateString());
});

it('replaces the older renewal bill when a new one is raised', function () {
    $first = orders()->renewal($this->subscription, 1, $this->admin);
    orders()->renewal($this->subscription, 12, $this->admin);

    expect($first->fresh()->status)->toBe(SubscriptionOrderStatus::Cancelled)
        ->and($first->quotation->fresh()->status)->toBe(QuotationStatus::Superseded)
        ->and(CompanyQuotation::count())->toBe(2);
});

it('takes a request and its payment from the customer page', function () {
    $this->actingAs($this->admin)
        ->post(route('company.customer-success.subscriptions.orders.store', $this->subscription), ['type' => 'plan', 'company_plan_id' => $this->growth->id])
        ->assertSessionHasNoErrors();

    $order = SubscriptionOrder::sole();

    $this->actingAs($this->admin)
        ->post(route('company.customer-success.orders.payments.store', $order), ['amount' => $order->quotation->grand_total, 'gateway' => 'UPI'])
        ->assertSessionHasNoErrors();

    expect($this->subscription->fresh()->company_plan_id)->toBe($this->growth->id);
});

it('does not take a change for a customer the reader cannot reach', function () {
    $outsider = User::factory()->companyUser()->create(['organization_id' => $this->admin->organization_id]);

    $this->actingAs($outsider)
        ->post(route('company.customer-success.subscriptions.orders.store', $this->subscription), ['type' => 'renewal', 'months' => 1])
        ->assertForbidden();

    expect(SubscriptionOrder::count())->toBe(0);
});

it('raises renewal bills for several contracts at once, and raising them again replaces the old bill rather than adding another', function () {
    $url = route('company.customer-success.subscriptions.bill-renewals');

    $this->actingAs($this->admin)->post($url, ['ids' => [$this->subscription->id], 'months' => 12])->assertSessionHasNoErrors()->assertSessionHas('success');
    $first = SubscriptionOrder::sole();

    $this->actingAs($this->admin)->post($url, ['ids' => [$this->subscription->id], 'months' => 1])->assertSessionHasNoErrors();

    expect($first->fresh()->status)->toBe(SubscriptionOrderStatus::Cancelled)
        ->and(SubscriptionOrder::where('status', '!=', SubscriptionOrderStatus::Cancelled->value)->count())->toBe(1);
});

it('refuses a bulk renewal without account authority and for contracts the reader cannot reach, and validates the request', function () {
    $outsider = User::factory()->companyUser()->create(['organization_id' => $this->admin->organization_id]);
    $url = route('company.customer-success.subscriptions.bill-renewals');

    $this->actingAs($outsider)->post($url, ['ids' => [$this->subscription->id], 'months' => 1])->assertForbidden();

    $this->actingAs($this->admin)->post($url, ['ids' => [], 'months' => 1])->assertSessionHasErrors('ids');
    $this->actingAs($this->admin)->post($url, ['ids' => [$this->subscription->id], 'months' => 0])->assertSessionHasErrors('months');
    $this->actingAs($this->admin)->post($url, ['ids' => [999999], 'months' => 1])->assertSessionHasErrors('order');

    expect(SubscriptionOrder::count())->toBe(0);
});
