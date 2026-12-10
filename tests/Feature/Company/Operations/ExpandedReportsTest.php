<?php

use App\Models\CompanySubscription;
use App\Models\CompanySubscriptionAddon;
use App\Models\CustomerSuccessSnapshot;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\PayrollPeriod;
use App\Models\SecurityAuditLog;
use App\Models\SubscriptionEvent;
use App\Models\Trial;
use App\Models\User;
use App\PayrollPeriodStatus;
use App\Services\Reporting\CompanyReportService;
use App\SubscriptionStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function reportFor(?Carbon $from = null, ?Carbon $to = null): array
{
    return app(CompanyReportService::class)->build($from ?? now()->startOfMonth(), $to ?? now()->endOfMonth());
}

function reportSubscription(array $overrides = []): CompanySubscription
{
    return CompanySubscription::create(array_merge([
        'organization_id' => Organization::factory()->customer()->create()->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subMonths(6),
        'ends_at' => now()->addMonths(6),
        'mrr' => 2500,
    ], $overrides));
}

it('counts what is due for renewal and what happened to the last term', function () {
    reportSubscription(['ends_at' => now()->addDays(10)]);
    reportSubscription(['ends_at' => now()->addDays(45), 'mrr' => 1500]);
    reportSubscription(['ends_at' => now()->addDays(80)]);
    reportSubscription(['ends_at' => now()->addDays(5), 'canceled_at' => now()]);

    $subscription = reportSubscription();
    foreach (['renewal_quotation_raised', 'renewed', 'expired', 'canceled'] as $event) {
        SubscriptionEvent::create(['company_subscription_id' => $subscription->id, 'organization_id' => $subscription->organization_id, 'event' => $event, 'changes' => []]);
    }

    $renewals = reportFor()['renewals'];

    expect($renewals)->toMatchArray([
        'due_30_days' => 1,
        'due_60_days' => 2,
        'due_90_days' => 3,
        'mrr_due_60_days' => 4000.0,
        'quotations_raised' => 1,
        'renewed_in_window' => 1,
        'lapsed_in_window' => 1,
        'cancelled_in_window' => 1,
    ]);
});

it('reports add-on sales by type, with their value', function () {
    $subscription = reportSubscription();
    $subscription->addons()->create(['addon_type' => 'extra_branch', 'quantity' => 2, 'price' => 500, 'is_active' => true]);
    $subscription->addons()->create(['addon_type' => 'additional_doctors', 'quantity' => 1, 'price' => 800, 'is_active' => true]);
    $subscription->addons()->create(['addon_type' => 'extra_storage', 'quantity' => 4, 'price' => 100, 'is_active' => false]);
    SubscriptionEvent::create(['company_subscription_id' => $subscription->id, 'organization_id' => $subscription->organization_id, 'event' => 'addon_added', 'changes' => []]);

    $addOns = reportFor()['add_ons'];

    expect($addOns['active'])->toBe(3)
        ->and($addOns['active_value'])->toBe(1800.0)
        ->and($addOns['sold_in_window'])->toBe(1)
        ->and($addOns['by_type'])->toBe(['Extra branches' => 2, 'Extra doctor logins' => 1])
        ->and(CompanySubscriptionAddon::count())->toBe(3);
});

it('reports demo and trial conversion, and says nothing rather than zero when there is nothing to divide', function () {
    expect(reportFor()['conversion'])->toMatchArray(['demo_to_trial_pct' => null, 'trial_to_won_pct' => null]);

    $won = Lead::factory()->create(['status' => 'won']);
    $open = Lead::factory()->create(['status' => 'trial_active']);

    Demo::factory()->count(2)->create(['lead_id' => $won->id, 'scheduled_at' => now(), 'status' => 'completed']);
    Demo::factory()->create(['lead_id' => $open->id, 'scheduled_at' => now(), 'status' => 'no_show']);
    Trial::factory()->create(['lead_id' => $won->id, 'start_date' => now()]);
    Trial::factory()->create(['lead_id' => $open->id, 'start_date' => now()]);

    expect(reportFor()['conversion'])->toMatchArray([
        'demos_scheduled' => 3,
        'demos_completed' => 2,
        'demos_no_show' => 1,
        'trials_started' => 2,
        'trials_won' => 1,
        'demo_to_trial_pct' => 100.0,
        'trial_to_won_pct' => 50.0,
    ]);
});

it('groups new leads by source and by rep', function () {
    $asha = User::factory()->companyUser()->create(['name' => 'Asha']);
    $ravi = User::factory()->companyUser()->create(['name' => 'Ravi']);

    Lead::factory()->create(['source' => 'Website', 'status' => 'won', 'assigned_user_id' => $asha->id]);
    Lead::factory()->create(['source' => 'Website', 'status' => 'new', 'assigned_user_id' => $asha->id]);
    Lead::factory()->create(['source' => 'Referral', 'status' => 'lost', 'assigned_user_id' => $ravi->id]);
    Lead::factory()->create(['source' => 'Old', 'created_at' => now()->subYear(), 'assigned_user_id' => $ravi->id]);

    $report = reportFor();

    expect($report['lead_sources'])->toBe(['Website' => '2 leads, 1 won', 'Referral' => '1 lead, 0 won'])
        ->and($report['sales_team'])->toBe(['Asha' => '2 created · 1 won · 0 lost', 'Ravi' => '1 created · 0 won · 1 lost']);
});

it('reports seat and branch utilisation from the account snapshots', function () {
    /* Creating a customer already projects a snapshot for it, so the figures go onto that row. */
    $snapshot = fn (array $figures) => CustomerSuccessSnapshot::updateOrCreate(
        ['organization_id' => Organization::factory()->customer()->create()->id],
        $figures + ['has_subscription' => true, 'computed_at' => now()],
    );

    $snapshot(['purchased_seats' => 10, 'used_seats' => 12, 'seat_utilization_pct' => 120, 'purchased_branches' => 1, 'active_branches' => 2]);
    $snapshot(['purchased_seats' => 10, 'used_seats' => 9, 'seat_utilization_pct' => 90, 'purchased_branches' => 2, 'active_branches' => 1]);
    $snapshot(['purchased_seats' => 10, 'used_seats' => 3, 'seat_utilization_pct' => 30, 'purchased_branches' => 1, 'active_branches' => 1]);

    expect(reportFor()['utilization'])->toBe([
        'accounts' => 3,
        'avg_seat_utilization_pct' => 80.0,
        'seats_over_capacity' => 1,
        'seats_near_capacity' => 1,
        'branches_over_capacity' => 1,
    ]);
});

it('counts security audit entries by event within the window', function () {
    $user = User::factory()->create();
    foreach (['session.revoked', 'session.revoked', 'two_factor.enabled'] as $event) {
        SecurityAuditLog::forceCreate(['event' => $event, 'actor_user_id' => $user->id, 'occurred_at' => now(), 'entry_hash' => bin2hex(random_bytes(16))]);
    }
    SecurityAuditLog::forceCreate(['event' => 'old.event', 'actor_user_id' => $user->id, 'occurred_at' => now()->subYear(), 'entry_hash' => bin2hex(random_bytes(16))]);

    $audit = reportFor()['audit'];

    expect($audit['entries'])->toBe(3)
        ->and($audit['by_event'])->toBe(['session.revoked' => 2, 'two_factor.enabled' => 1]);
});

it('flattens every new domain into the csv export', function () {
    $rows = collect(app(CompanyReportService::class)->toRows(reportFor()));

    foreach (['renewals', 'add_ons', 'conversion', 'utilization', 'messaging', 'audit'] as $domain) {
        expect($rows->where('domain', $domain))->not->toBeEmpty("{$domain} is missing from the export");
    }

    expect($rows->firstWhere('metric', 'demo_to_trial_pct')['value'])->toBe('not available');
});

it('serves the expanded report and its export behind the reports permission', function () {
    setPermissionsTeamId(0);
    Permission::findOrCreate('view-reports', 'web');
    $reader = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $reader->givePermissionTo('view-reports');
    /* Opening Reports is one right; each section needs its own module's. */
    foreach (['view-subscriptions', 'view-audit-logs'] as $name) {
        $reader->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }
    $outsider = User::factory()->create(['user_type' => UserType::CompanyUser]);

    $this->actingAs($reader)->get(route('company.reports.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('report.renewals')->has('report.add_ons')->has('report.utilization')->has('report.audit'));

    $this->actingAs($reader)->get('/company/reports/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $this->actingAs($outsider)->get(route('company.reports.index'))->assertForbidden();
});

it('never counts a trial that had no demo towards demo to trial', function () {
    $shown = Lead::factory()->create();
    Demo::factory()->create(['lead_id' => $shown->id, 'scheduled_at' => now(), 'status' => 'completed']);
    Trial::factory()->count(2)->create(['start_date' => now()]);

    expect(reportFor()['conversion']['demo_to_trial_pct'])->toBe(0.0);
});

it('counts a paid payroll run as money spent, and shows it only to someone who may see payroll', function () {
    setPermissionsTeamId(0);
    PayrollPeriod::create([
        'code' => 'PR-20261101-TEST',
        'label' => 'November 2026',
        'period_start' => '2026-11-01',
        'period_end' => '2026-11-30',
        'status' => PayrollPeriodStatus::Paid,
        'total_net' => 450000,
        'paid_at' => now(),
    ]);
    PayrollPeriod::create([
        'code' => 'PR-20260901-TEST',
        'label' => 'September 2026',
        'period_start' => '2026-09-01',
        'period_end' => '2026-09-30',
        'status' => PayrollPeriodStatus::Paid,
        'total_net' => 99000,
        'paid_at' => now()->subMonths(3),
    ]);

    expect(reportFor()['spend']['payroll_paid'])->toBe(450000.0);

    $bookkeeper = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $bookkeeper->givePermissionTo(Permission::findOrCreate('view-expenses', 'web'));
    $payroll = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $payroll->givePermissionTo([Permission::findOrCreate('view-expenses', 'web'), Permission::findOrCreate('view-payroll', 'web')]);

    $service = app(CompanyReportService::class);

    expect($service->buildFor($bookkeeper, now()->startOfMonth(), now()->endOfMonth())['spend'])
        ->toHaveKey('expenses_paid')
        ->not->toHaveKey('payroll_paid')
        ->and($service->buildFor($payroll, now()->startOfMonth(), now()->endOfMonth())['spend']['payroll_paid'])->toBe(450000.0);
});
