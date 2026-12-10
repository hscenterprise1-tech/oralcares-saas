<?php

use App\LeadStatus;
use App\Models\CompanyEmployee;
use App\Models\CompanyIncentive;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\PayrollPeriod;
use App\Models\SalesTarget;
use App\Models\Team;
use App\Models\User;
use App\PayrollPeriodStatus;
use App\Services\CRM\SalesTargetService;
use App\Services\People\PayrollService;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->org = Organization::factory()->provider()->create();
    $this->manager = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads', 'view-all-leads', 'manage-sales-targets', 'edit own leads']);
    $this->rep = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads', 'edit own leads']);
    $this->month = now()->startOfMonth();
});

function setTarget($test, User $as, array $data = [])
{
    return $test->actingAs($as)->post(route('company.crm.targets.store'), array_merge([
        'user_id' => $test->rep->id,
        'month' => $test->month->format('Y-m'),
        'target_deals' => 4,
        'target_revenue' => 400000,
    ], $data));
}

it('lets a manager set a rep target and records it', function () {
    setTarget($this, $this->manager)->assertSessionHas('success');

    $this->assertDatabaseHas('sales_targets', ['user_id' => $this->rep->id, 'target_deals' => 4]);
    $this->assertDatabaseHas('security_audit_logs', ['event' => 'crm.sales_target_set']);
});

it('updates the same rep and month instead of adding a second target', function () {
    setTarget($this, $this->manager);
    setTarget($this, $this->manager, ['target_deals' => 9])->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(SalesTarget::count())->toBe(1)->and(SalesTarget::first()->target_deals)->toBe(9);
});

it('keeps a rep from setting targets', function () {
    setTarget($this, $this->rep)->assertForbidden();

    expect(SalesTarget::count())->toBe(0);
});

it('refuses a rep from another organisation', function () {
    $stranger = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => Organization::factory()->provider()->create()->id]);

    setTarget($this, $this->manager, ['user_id' => $stranger->id])->assertNotFound();
});

it('rejects a malformed month and a negative amount', function () {
    setTarget($this, $this->manager, ['month' => '2026-13'])->assertSessionHasErrors('month');
    setTarget($this, $this->manager, ['target_revenue' => -5])->assertSessionHasErrors('target_revenue');
});

it('counts only deals won inside the month and adds the weighted pipeline to the forecast', function () {
    setTarget($this, $this->manager);

    Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'status' => LeadStatus::Won,
        'stage_entered_at' => $this->month->copy()->addDays(3), 'expected_arr' => 100000,
    ]);
    Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'status' => LeadStatus::Won,
        'stage_entered_at' => $this->month->copy()->subDays(5), 'expected_arr' => 999999,
    ]);
    Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'status' => LeadStatus::Negotiation,
        'expected_arr' => 200000, 'probability_to_close' => 50,
    ]);

    $this->actingAs($this->manager)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.won_deals', 1)
            ->where('rows.0.won_revenue', 100000)
            ->where('rows.0.weighted_pipeline', 100000)
            ->where('rows.0.forecast_revenue', 200000)
            ->where('rows.0.revenue_percent', 25)
            ->where('rows.0.on_track', false)
            ->where('canSet', true));
});

it('shows a rep only their own row and no way to set targets', function () {
    setTarget($this, $this->manager);
    SalesTarget::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->manager->id, 'period_month' => $this->month->toDateString()]);

    $this->actingAs($this->rep)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page->has('rows', 1)->where('rows.0.user_id', $this->rep->id)->where('canSet', false));
});

it('falls back to the current month for a bad month in the address', function () {
    $this->actingAs($this->manager)->get(route('company.crm.targets.index', ['month' => 'nonsense']))
        ->assertInertia(fn ($page) => $page->where('month', now()->format('Y-m')));
});

it('lets a master admin, who belongs to no organisation, set and see targets in the provider organisation', function () {
    $admin = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => null]);

    setTarget($this, $admin)->assertSessionHas('success');

    $this->assertDatabaseHas('sales_targets', ['organization_id' => $this->org->id, 'user_id' => $this->rep->id]);
    $this->actingAs($admin)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page->has('rows', 1)->where('canSet', true)->has('reps'));
});

it('lists a team member before their first deal so they can be given a target', function () {
    $newRep = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id]);
    $team = Team::factory()->create(['organization_id' => $this->org->id]);
    $team->users()->attach($newRep->id);

    $this->actingAs($this->manager)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page->where('rows', fn ($rows) => collect($rows)->pluck('user_id')->contains($newRep->id)));
});

it('works out what a rep has earned from commission, the target bonus and the share above target', function () {
    setTarget($this, $this->manager, [
        'target_revenue' => 100000,
        'incentive_commission_percent' => 2,
        'incentive_bonus' => 5000,
        'incentive_accelerator_percent' => 10,
    ]);
    Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'status' => LeadStatus::Won,
        'stage_entered_at' => $this->month->copy()->addDays(2), 'expected_arr' => 120000,
    ]);

    // 2% of 120,000 = 2,400; bonus 5,000 for reaching 100,000; 10% of the 20,000 above = 2,000.
    $this->actingAs($this->manager)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.incentive.earned', 9400)
            ->where('rows.0.incentive.target_reached', true)
            ->where('rows.0.incentive.at_target', 7000));
});

it('pays no bonus until the target is reached', function () {
    setTarget($this, $this->manager, ['target_revenue' => 100000, 'incentive_bonus' => 5000]);
    Lead::factory()->create([
        'organization_id' => $this->org->id, 'assigned_user_id' => $this->rep->id, 'status' => LeadStatus::Won,
        'stage_entered_at' => $this->month->copy()->addDays(2), 'expected_arr' => 99000,
    ]);

    $this->actingAs($this->manager)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page->where('rows.0.incentive.earned', 0)->where('rows.0.incentive.target_reached', false));
});

it('gives several reps the same target in one save', function () {
    $other = grantCrmPermissions(User::factory()->create([
        'user_type' => UserType::CompanyUser, 'organization_id' => $this->org->id,
    ]), ['view-crm', 'view-leads']);

    $this->actingAs($this->manager)->post(route('company.crm.targets.store'), [
        'user_ids' => [$this->rep->id, $other->id],
        'month' => $this->month->format('Y-m'),
        'target_revenue' => 250000,
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(SalesTarget::where('target_revenue', 250000)->count())->toBe(2);
    $this->actingAs($this->manager)->post(route('company.crm.targets.store'), ['month' => $this->month->format('Y-m')])
        ->assertSessionHasErrors();
});

it('lets a target be raised or lowered at any time and reopens a paid incentive when it changes', function () {
    setTarget($this, $this->manager, ['target_revenue' => 100000, 'incentive_bonus' => 5000]);
    $this->actingAs($this->manager)->post(route('company.crm.targets.paid', $this->rep->id), ['month' => $this->month->format('Y-m'), 'paid' => true])
        ->assertSessionHas('success');
    expect(SalesTarget::first()->incentive_paid_at)->not->toBeNull();

    setTarget($this, $this->manager, ['target_revenue' => 80000, 'incentive_bonus' => 5000]);

    expect(SalesTarget::count())->toBe(1)
        ->and((float) SalesTarget::first()->target_revenue)->toBe(80000.0)
        ->and(SalesTarget::first()->incentive_paid_at)->toBeNull();
});

it('keeps a rep from marking incentives paid or copying targets', function () {
    setTarget($this, $this->manager, ['incentive_bonus' => 1000]);

    $this->actingAs($this->rep)->post(route('company.crm.targets.paid', $this->rep->id), ['month' => $this->month->format('Y-m'), 'paid' => true])->assertForbidden();
    $this->actingAs($this->rep)->post(route('company.crm.targets.copy'), ['month' => $this->month->format('Y-m')])->assertForbidden();
});

it('copies last month’s targets and incentives only for reps who have none yet', function () {
    SalesTarget::factory()->create([
        'organization_id' => $this->org->id, 'user_id' => $this->rep->id,
        'period_month' => $this->month->copy()->subMonth()->toDateString(), 'target_revenue' => 300000, 'incentive_bonus' => 2500,
    ]);
    SalesTarget::factory()->create([
        'organization_id' => $this->org->id, 'user_id' => $this->manager->id,
        'period_month' => $this->month->copy()->subMonth()->toDateString(), 'target_revenue' => 111,
    ]);
    SalesTarget::factory()->create([
        'organization_id' => $this->org->id, 'user_id' => $this->manager->id,
        'period_month' => $this->month->toDateString(), 'target_revenue' => 999000,
    ]);

    $this->actingAs($this->manager)->post(route('company.crm.targets.copy'), ['month' => $this->month->format('Y-m')])
        ->assertSessionHas('success');

    $copied = SalesTarget::where('user_id', $this->rep->id)->whereDate('period_month', $this->month->toDateString())->firstOrFail();
    expect((float) $copied->target_revenue)->toBe(300000.0)
        ->and((float) $copied->incentive_bonus)->toBe(2500.0)
        ->and((float) SalesTarget::where('user_id', $this->manager->id)->whereDate('period_month', $this->month->toDateString())->value('target_revenue'))->toBe(999000.0);
});

function salesIncentiveAwaitingSalary($test): CompanyIncentive
{
    setTarget($test, $test->manager, ['target_revenue' => 0, 'incentive_bonus' => 5000]);
    $employee = CompanyEmployee::factory()->create(['user_id' => $test->rep->id]);

    return CompanyIncentive::create([
        'employee_id' => $employee->id,
        'description' => SalesTargetService::awardName(CarbonImmutable::parse($test->month)),
        'amount' => 5000,
        'awarded_date' => now()->toDateString(),
    ]);
}

it('keeps an incentive off the payslip once it is marked paid by hand, and puts it back when undone', function () {
    $award = salesIncentiveAwaitingSalary($this);
    $mark = fn (bool $paid) => $this->actingAs($this->manager)
        ->post(route('company.crm.targets.paid', $this->rep->id), ['month' => $this->month->format('Y-m'), 'paid' => $paid]);

    $mark(true)->assertSessionHas('success');
    expect($award->fresh()->outside_payroll)->toBeTrue();

    $mark(false)->assertSessionHas('success');
    expect($award->fresh()->outside_payroll)->toBeFalse();
});

it('refuses to pay by hand an incentive that is already on a payslip', function () {
    $award = salesIncentiveAwaitingSalary($this);
    app(PayrollService::class)->setCompensation($award->employee, ['base_salary' => 30000, 'effective_from' => '2020-01-01']);
    $period = PayrollPeriod::create([
        'code' => 'PR-TARGET', 'label' => 'This month', 'status' => PayrollPeriodStatus::Draft,
        'period_start' => now()->startOfMonth()->toDateString(), 'period_end' => now()->endOfMonth()->toDateString(),
    ]);
    app(PayrollService::class)->calculate($period);

    $this->actingAs($this->manager)
        ->post(route('company.crm.targets.paid', $this->rep->id), ['month' => $this->month->format('Y-m'), 'paid' => true])
        ->assertSessionHas('warning');

    expect(SalesTarget::sole()->incentive_paid_at)->toBeNull();
    $this->actingAs($this->manager)->get(route('company.crm.targets.index'))
        ->assertInertia(fn ($page) => $page
            ->where('rows.0.incentive.on_payslip', true)
            ->where('rows.0.incentive.salary_label', 'On This month payslip'));
});
