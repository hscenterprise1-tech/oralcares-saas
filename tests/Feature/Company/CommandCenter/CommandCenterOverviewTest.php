<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\CommercialPayment;
use App\Models\CompanySubscription;
use App\Models\CustomerSuccessSnapshot;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Services\CommandCenter\ExecutiveOverviewService;
use App\Services\Dashboard\CompanyDashboardService;
use App\Services\Finance\MrrService;
use App\Services\Finance\RevenueMetrics;
use App\SubscriptionStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/*
 * The executive overview reads the same services as the Dashboard and the pages behind it. These tests pin that: a
 * figure here is equal to the one its source page shows, and what the page cannot say is said, not shown as zero.
 */
beforeEach(function () {
    $this->provider = Organization::factory()->provider()->create();
    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id]);
});

function ccOverview(User $user, string $period = 'month'): array
{
    return app(ExecutiveOverviewService::class)->build($user, $period);
}

function ccContract(Organization $organization, string $status, array $extra = []): CompanySubscription
{
    return CompanySubscription::create(array_merge([
        'organization_id' => $organization->id,
        'status' => $status,
        'starts_at' => now()->subMonths(2),
        'ends_at' => now()->addDays(40),
        'mrr' => 1000,
    ], $extra));
}

it('counts customer organizations by the state of their latest contract and leaves the vendor out', function () {
    $states = [
        ccContract(Organization::factory()->customer()->create(), SubscriptionStatus::Active->value),
        ccContract(Organization::factory()->customer()->create(), SubscriptionStatus::Active->value),
        ccContract(Organization::factory()->customer()->create(), SubscriptionStatus::Active->value, ['trial_ends_at' => now()->addDays(5)]),
        ccContract(Organization::factory()->customer()->create(), SubscriptionStatus::Suspended->value),
        ccContract(Organization::factory()->customer()->create(), SubscriptionStatus::Expired->value),
        ccContract(Organization::factory()->customer()->create(), SubscriptionStatus::Cancelled->value),
    ];
    Organization::factory()->customer()->create();

    $block = ccOverview($this->admin)['organizations'];

    expect($states)->toHaveCount(6)
        ->and($block['total'])->toBe(7)
        ->and($block['states'])->toMatchArray(['active' => 2, 'trial' => 1, 'suspended' => 1, 'expired' => 1, 'cancelled' => 1, 'none' => 1])
        ->and($block['inactive'])->toBe(2)
        ->and($block['registered_in_period'])->toBe(7);
});

it('reads an organization by its newest contract only', function () {
    $organization = Organization::factory()->customer()->create();
    ccContract($organization, SubscriptionStatus::Expired->value);
    ccContract($organization, SubscriptionStatus::Active->value);

    expect(ccOverview($this->admin)['organizations']['states'])->toMatchArray(['active' => 1, 'expired' => 0]);
});

it('counts clinics, branches and specialties for customers only, and people only when usage may be read', function () {
    $customer = Organization::factory()->customer()->create();
    $active = Clinic::factory()->create(['organization_id' => $customer->id]);
    $suspended = Clinic::factory()->create(['organization_id' => $customer->id, 'status' => 'suspended']);
    $vendorClinic = Clinic::factory()->create(['organization_id' => $this->provider->id]);

    Branch::factory()->create(['clinic_id' => $active->id, 'organization_id' => $customer->id, 'status' => 'active']);
    Branch::factory()->create(['clinic_id' => $active->id, 'organization_id' => $customer->id, 'status' => 'inactive']);
    Branch::factory()->create(['clinic_id' => $vendorClinic->id, 'organization_id' => $this->provider->id, 'status' => 'active']);

    foreach ([[$active->id, 'dental'], [$suspended->id, 'dental'], [$active->id, 'physiotherapy'], [$vendorClinic->id, 'dental']] as [$clinicId, $key]) {
        DB::table('clinic_specialties')->insert(['clinic_id' => $clinicId, 'specialty_key' => $key, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    $block = ccOverview($this->admin)['footprint'];

    expect($block['clinics'])->toMatchArray(['total' => 2, 'active' => 1, 'suspended' => 1, 'inactive' => 0])
        ->and($block['branches'])->toMatchArray(['total' => 2, 'active' => 1])
        ->and(collect($block['specialties'])->pluck('clinics', 'key')->all())->toBe(['dental' => 2, 'physiotherapy' => 1])
        ->and($block['doctors'])->toBe(0)
        ->and($block['staff'])->toBe(0);

    setPermissionsTeamId(0);
    $withoutUsage = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id]);
    $withoutUsage->givePermissionTo(Permission::findOrCreate('view-organizations', 'web'));
    expect(ccOverview($withoutUsage)['footprint']['doctors'])->toBeNull();
});

it('agrees with the Dashboard and the money services on every figure they share', function () {
    foreach (range(1, 3) as $n) {
        $organization = Organization::factory()->customer()->create();
        ccContract($organization, SubscriptionStatus::Active->value, ['ends_at' => now()->addDays($n * 25), 'mrr' => 1000 * $n]);
        CustomerSuccessSnapshot::updateOrCreate(['organization_id' => $organization->id], [
            'has_subscription' => true, 'mrr' => 1000 * $n, 'days_to_expiry' => $n * 25, 'churn_risk' => $n === 1 ? 'High' : 'Low', 'computed_at' => now(),
        ]);
    }
    Lead::factory()->count(2)->create(['status' => 'new']);
    CommercialPayment::create(['amount' => 2500, 'payment_method' => 'upi', 'payment_type' => 'payment', 'paid_at' => now(), 'transaction_reference' => 'T-1']);
    CommercialPayment::create(['amount' => 500, 'payment_method' => 'upi', 'payment_type' => 'refund', 'paid_at' => now(), 'transaction_reference' => 'T-2']);

    $overview = ccOverview($this->admin);
    $dashboard = app(CompanyDashboardService::class);
    [$from, $to] = $dashboard->window('month');
    $position = app(MrrService::class)->currentPosition();

    expect($overview['subscriptions']['active'])->toBe($position['active_subscriptions'])
        ->and($overview['subscriptions']['mrr'])->toBe($position['mrr'])
        ->and($overview['subscriptions']['mrr'])->toBe(6000.0)
        ->and(collect($overview['products'])->sum('mrr'))->toBe($position['mrr'])
        ->and($overview['subscriptions']['renewals_due']['d30'])->toBe($dashboard->customers($this->admin)['renewals_due_30'])
        ->and($overview['subscriptions']['may_leave'])->toBe($dashboard->customers($this->admin)['may_leave'])
        ->and($overview['pipeline']['new_leads'])->toBe($dashboard->sales($from, $to)['new_leads'])
        ->and($overview['pipeline']['won'])->toBe($dashboard->sales($from, $to)['won'])
        ->and($overview['revenue']['collected'])->toBe(app(RevenueMetrics::class)->collected($from, $to))
        ->and($overview['revenue']['collected'])->toBe(2000.0)
        ->and($overview['revenue']['refunded'])->toBe(500.0)
        ->and($overview['revenue']['refund_count'])->toBe(1);
});

it('counts renewals at 30, 60 and 90 days as nested windows', function () {
    foreach ([10, 45, 80, 200] as $days) {
        $organization = Organization::factory()->customer()->create();
        ccContract($organization, SubscriptionStatus::Active->value, ['ends_at' => now()->addDays($days)]);
        CustomerSuccessSnapshot::updateOrCreate(['organization_id' => $organization->id], ['has_subscription' => true, 'days_to_expiry' => $days, 'computed_at' => now()]);
    }

    expect(ccOverview($this->admin)['subscriptions']['renewals_due'])->toBe(['d30' => 1, 'd60' => 2, 'd90' => 3]);
});

it('withholds the win rate when nothing was decided instead of showing zero', function () {
    expect(ccOverview($this->admin)['pipeline']['win_rate'])->toBeNull()
        ->and(ccOverview($this->admin)['subscriptions']['renewal_rate'])->toBeNull();
});

it('says what it cannot show instead of showing zero', function () {
    $keys = collect(ccOverview($this->admin)['unavailable'])->pluck('key')->all();

    expect($keys)->toContain('failed_payments')->toContain('churned_mrr');
});

it('shows an empty book as zeros it can stand behind, never as an error', function () {
    $block = ccOverview($this->admin);

    expect($block['organizations']['total'])->toBe(0)
        ->and($block['footprint']['clinics']['total'])->toBe(0)
        ->and($block['subscriptions']['active'])->toBe(0)
        ->and($block['revenue']['collected'])->toBe(0.0)
        ->and($block['receivables']['outstanding'])->toBe(0.0)
        ->and($block['products'])->toBe([]);
});

it('holds the period to the three the Dashboard offers and falls back to the month', function () {
    expect(ccOverview($this->admin, 'year')['period']['key'])->toBe('year')
        ->and(ccOverview($this->admin, 'decade')['period']['key'])->toBe('month')
        ->and(array_column(ccOverview($this->admin)['period']['options'], 'value'))->toBe(['month', 'quarter', 'year']);
});
