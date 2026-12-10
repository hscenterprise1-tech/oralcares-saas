<?php

use App\Models\Clinic;
use App\Models\CommercialInvoice;
use App\Models\CompanyEmployee;
use App\Models\CompanyPlan;
use App\Models\CompanyQuotation;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\QuotationStatus;
use App\Services\Lifecycle\SubscriptionLifecycleService;
use App\Shared\Notification\Services\NotificationEngineService;
use App\SubscriptionStatus;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A customer with a subscription, and — unless `$withDeal` is false — the deal
 * that sold it, owned by `$owner`. A renewal is a quotation on that deal.
 */
function lifecycleSubscription(array $overrides = [], ?User $owner = null, bool $withDeal = true): CompanySubscription
{
    $provider = Organization::provider() ?? Organization::factory()->provider()->create(['state' => 'Maharashtra']);
    $owner ??= User::factory()->companyUser()->create(['organization_id' => $provider->id]);

    CompanyEmployee::firstOrCreate(
        ['user_id' => $owner->id],
        ['organization_id' => $provider->id, 'employee_code' => 'EMP-'.$owner->id, 'employment_status' => 'active'],
    );

    $customer = Organization::factory()->create(['assigned_user_id' => $owner->id, 'state' => 'Karnataka']);
    $clinic = Clinic::factory()->create(['organization_id' => $customer->id]);
    $plan = CompanyPlan::factory()->create(['price' => 2500, 'name' => 'Dental Standard']);

    if ($withDeal) {
        Lead::factory()->create([
            'organization_id' => $provider->id,
            'customer_organization_id' => $customer->id,
            'assigned_user_id' => $owner->id,
            'state' => 'Karnataka',
        ]);
    }

    return CompanySubscription::create(array_merge([
        'organization_id' => $customer->id,
        'clinic_id' => $clinic->id,
        'company_plan_id' => $plan->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subMonths(11),
        'ends_at' => now()->addMonths(6),
        'max_users' => 5,
        'max_doctors' => 2,
        'max_branches' => 1,
    ], $overrides));
}

function syncLifecycle(bool $dryRun = false): array
{
    return app(SubscriptionLifecycleService::class)->sync($dryRun);
}

function renewalQuotations(CompanySubscription $subscription)
{
    return CompanyQuotation::whereIn(
        'id',
        SubscriptionEvent::where('company_subscription_id', $subscription->id)
            ->where('event', 'renewal_quotation_raised')
            ->get()
            ->pluck('changes.quotation_id'),
    )->get();
}

it('expires an active subscription whose term has lapsed, once', function () {
    $subscription = lifecycleSubscription(['ends_at' => now()->subDay()]);

    expect(syncLifecycle())->toMatchArray(['expired' => 1]);

    expect($subscription->fresh()->status)->toBe(SubscriptionStatus::Expired);
    expect(SubscriptionEvent::where('company_subscription_id', $subscription->id)->where('event', 'expired')->count())->toBe(1);

    expect(syncLifecycle())->toMatchArray(['expired' => 0]);
});

it('leaves a subscription in trial or grace alone even when its term date has passed', function () {
    $inTrial = lifecycleSubscription(['ends_at' => now()->subDay(), 'trial_ends_at' => now()->addDays(5)]);
    $inGrace = lifecycleSubscription(['ends_at' => now()->subDay(), 'grace_ends_at' => now()->addDays(3)]);

    expect(syncLifecycle())->toMatchArray(['expired' => 0, 'quoted' => 0]);

    expect($inTrial->fresh()->status)->toBe(SubscriptionStatus::Active)
        ->and($inGrace->fresh()->status)->toBe(SubscriptionStatus::Active);
});

it('raises one draft renewal quotation per term on the customer deal, and never an invoice', function () {
    $subscription = lifecycleSubscription(['ends_at' => now()->addDays(20)]);

    expect(syncLifecycle())->toMatchArray(['quoted' => 1]);

    $quotation = renewalQuotations($subscription)->sole();

    expect($quotation->status)->toBe(QuotationStatus::Draft)
        ->and((float) $quotation->subtotal)->toBe(2500.0)
        ->and($quotation->tax_type)->toBe('igst')
        /* The plan's price already has its GST in it. */
        ->and((float) $quotation->grand_total)->toBe(2500.0)
        ->and($quotation->items()->first()->title)->toBe('Dental Standard');

    /* Re-running the same day, or after the rep has moved it on, raises nothing more. */
    $quotation->update(['status' => QuotationStatus::Approved]);

    expect(syncLifecycle())->toMatchArray(['quoted' => 0]);
    expect(CompanyQuotation::count())->toBe(1)
        ->and(CommercialInvoice::count())->toBe(0);
});

it('still prices a renewal for a plan that has since been retired', function () {
    $subscription = lifecycleSubscription(['ends_at' => now()->addDays(20)]);
    $subscription->plan->update(['is_active' => false]);

    syncLifecycle();

    $quotation = renewalQuotations($subscription)->sole();

    expect((float) $quotation->subtotal)->toBe(2500.0)
        ->and($quotation->items)->toHaveCount(1);
});

it('adds the add-ons active on the subscription as their own lines', function () {
    $subscription = lifecycleSubscription(['ends_at' => now()->addDays(20)]);
    $subscription->addons()->create(['addon_type' => 'extra_branch', 'quantity' => 2, 'price' => 500, 'is_active' => true]);
    $subscription->addons()->create(['addon_type' => 'extra_storage', 'quantity' => 1, 'price' => 100, 'is_active' => false]);

    syncLifecycle();

    $quotation = renewalQuotations($subscription)->sole();

    expect($quotation->items->pluck('title')->all())->toBe(['Dental Standard', 'Extra branches'])
        ->and((float) $quotation->subtotal)->toBe(3500.0);
});

it('raises the next term quotation after the subscription is renewed', function () {
    $subscription = lifecycleSubscription(['ends_at' => now()->addDays(20)]);
    syncLifecycle();

    $subscription->update(['ends_at' => now()->addDays(25)]);

    expect(syncLifecycle())->toMatchArray(['quoted' => 1]);
    expect(renewalQuotations($subscription))->toHaveCount(2);
});

it('does not quote a subscription more than 30 days from its end', function () {
    lifecycleSubscription(['ends_at' => now()->addDays(45)]);

    expect(syncLifecycle())->toMatchArray(['quoted' => 0, 'reminded' => 0]);
    expect(CompanyQuotation::count())->toBe(0);
});

it('does not quote or remind a cancelled contract but still expires it at term end', function () {
    $ending = lifecycleSubscription(['ends_at' => now()->addDays(5), 'canceled_at' => now()->subDay()]);
    $ended = lifecycleSubscription(['ends_at' => now()->subDay(), 'canceled_at' => now()->subMonth()]);

    expect(syncLifecycle())->toMatchArray(['expired' => 1, 'quoted' => 0, 'reminded' => 0]);

    expect($ending->fresh()->status)->toBe(SubscriptionStatus::Active)
        ->and($ended->fresh()->status)->toBe(SubscriptionStatus::Expired);
});

it('reports a subscription with no deal linked and quotes it once a deal exists', function () {
    $subscription = lifecycleSubscription(['ends_at' => now()->addDays(10)], withDeal: false);

    expect(syncLifecycle())->toMatchArray(['quoted' => 0, 'no_deal' => 1]);
    expect(CompanyQuotation::count())->toBe(0);

    Lead::factory()->create([
        'organization_id' => Organization::provider()->id,
        'customer_organization_id' => $subscription->organization_id,
        'assigned_user_id' => User::factory()->companyUser()->create()->id,
    ]);

    expect(syncLifecycle())->toMatchArray(['quoted' => 1, 'no_deal' => 0]);
});

it('sends each reminder milestone once, and a late run sends the one it owes', function () {
    $subscription = lifecycleSubscription(['ends_at' => now()->addDays(6)]);

    expect(syncLifecycle())->toMatchArray(['reminded' => 1]);
    expect(syncLifecycle())->toMatchArray(['reminded' => 0]);

    expect(SubscriptionEvent::where('company_subscription_id', $subscription->id)->where('event', 'renewal_reminder')->get()->pluck('changes.days')->all())
        ->toBe([7]);

    $this->travel(5)->days();

    expect(syncLifecycle())->toMatchArray(['reminded' => 1]);
    expect(SubscriptionEvent::where('company_subscription_id', $subscription->id)->where('event', 'renewal_reminder')->count())->toBe(2);
});

it('writes nothing on a dry run but reports what it would do', function () {
    $lapsed = lifecycleSubscription(['ends_at' => now()->subDay()]);
    $renewing = lifecycleSubscription(['ends_at' => now()->addDays(10)]);

    expect(syncLifecycle(dryRun: true))->toMatchArray(['expired' => 1, 'quoted' => 1, 'reminded' => 1]);

    expect($lapsed->fresh()->status)->toBe(SubscriptionStatus::Active)
        ->and(CompanyQuotation::count())->toBe(0)
        ->and(SubscriptionEvent::where('company_subscription_id', $renewing->id)->count())->toBe(0);
});

it('skips the quotation for a subscription with no plan rather than quoting zero', function () {
    lifecycleSubscription(['company_plan_id' => null, 'ends_at' => now()->addDays(10)]);

    expect(syncLifecycle())->toMatchArray(['quoted' => 0, 'no_deal' => 0]);
    expect(CompanyQuotation::count())->toBe(0);
});

it('registers the command on the daily schedule', function () {
    $this->artisan('subscriptions:sync-lifecycle', ['--dry-run' => true])->assertSuccessful();

    $scheduled = collect(app(Schedule::class)->events())
        ->contains(fn ($event) => str_contains($event->command ?? '', 'subscriptions:sync-lifecycle'));

    expect($scheduled)->toBeTrue();
});

it('tells the account owner when a term expires, a quotation is ready and a renewal is due', function () {
    $owner = User::factory()->companyUser()->create();
    lifecycleSubscription(['ends_at' => now()->subDay()], $owner);
    lifecycleSubscription(['ends_at' => now()->addDays(6)], $owner);

    $titles = [];
    $engine = Mockery::mock(NotificationEngineService::class);
    $engine->shouldReceive('send')->andReturnUsing(function ($user, $dto) use (&$titles, $owner) {
        expect($user->id)->toBe($owner->id);
        $titles[] = $dto->title;
    });
    app()->instance(NotificationEngineService::class, $engine);

    syncLifecycle();

    expect($titles)->toContain('Subscription expired')->toContain('Renewal quotation ready')->toContain('Renewal due soon');
});
