<?php

declare(strict_types=1);

use App\Models\CompanyAsset;
use App\Models\CompanyCandidate;
use App\Models\CompanyChecklistItem;
use App\Models\CompanyEmployee;
use App\Models\CompanyIncentive;
use App\Models\CompanyJobOpening;
use App\Models\CompanyLeaveType;
use App\Models\Organization;
use App\Models\PayrollPeriod;
use App\Models\SalesTarget;
use App\Models\User;
use App\PayrollPeriodStatus;
use App\Services\People\ChecklistAutomation;
use App\Services\People\PayrollService;
use App\Services\People\PeopleAutomation;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-01 06:00:00');
    $this->owner = User::factory()->create(['user_type' => UserType::MasterAdmin]);
});

it('grants the year’s leave once, by the months left for somebody who joined during it', function () {
    $old = CompanyEmployee::factory()->create(['joining_date' => '2024-02-01']);
    $new = CompanyEmployee::factory()->create(['joining_date' => '2026-07-15']);

    $this->actingAs($this->owner)->post(route('company.people.leave-types.usual'))->assertSessionHasNoErrors();
    app(PeopleAutomation::class)->grantYearlyLeave();

    $casual = CompanyLeaveType::where('code', 'casual')->sole();

    expect((float) $old->leaveBalances()->where('leave_type_id', $casual->id)->sole()->accrued)->toBe(12.0)
        ->and((float) $new->leaveBalances()->where('leave_type_id', $casual->id)->sole()->accrued)->toBe(6.0);

    $this->actingAs($this->owner)->post(route('company.people.leave-types.usual'))->assertStatus(422);
});

it('calculates last month’s payroll once and leaves it for a person to submit', function () {
    $employee = CompanyEmployee::factory()->create();

    expect(app(PeopleAutomation::class)->draftLastMonthsPayroll())->toBeNull();

    app(PayrollService::class)->setCompensation($employee, ['base_salary' => 30000, 'effective_from' => '2026-01-01']);

    app(PeopleAutomation::class)->draftLastMonthsPayroll();
    app(PeopleAutomation::class)->draftLastMonthsPayroll();

    $period = PayrollPeriod::sole();

    expect($period->status)->toBe(PayrollPeriodStatus::Calculated)
        ->and($period->period_start->toDateString())->toBe('2026-11-01')
        ->and((float) $period->total_gross)->toBe(30000.0);
});

it('writes last month’s earned sales incentive once', function () {
    $employee = CompanyEmployee::factory()->create();
    $target = SalesTarget::query()->forceCreate([
        'organization_id' => $employee->user->organization_id ?? Organization::factory()->create()->id,
        'user_id' => $employee->user_id, 'period_month' => '2026-11-01', 'target_revenue' => 0, 'incentive_bonus' => 5000,
    ]);

    app(PeopleAutomation::class)->recordSalesIncentives();
    app(PeopleAutomation::class)->recordSalesIncentives();

    expect((float) CompanyIncentive::sole()->amount)->toBe((float) $target->incentive_bonus);
});

it('does not send an incentive to salary when it was already paid by hand', function () {
    $employee = CompanyEmployee::factory()->create();
    SalesTarget::query()->forceCreate([
        'organization_id' => $employee->user->organization_id ?? Organization::factory()->create()->id,
        'user_id' => $employee->user_id, 'period_month' => '2026-11-01', 'target_revenue' => 0, 'incentive_bonus' => 5000,
        'incentive_paid_at' => '2026-11-30 12:00:00',
    ]);

    app(PeopleAutomation::class)->recordSalesIncentives();

    expect(CompanyIncentive::count())->toBe(0);
});

it('ticks only the joining steps the records prove', function () {
    $employee = CompanyEmployee::factory()->create(['joining_date' => '2026-11-20']);
    CompanyAsset::create(['asset_code' => 'AST-1', 'name' => 'ThinkPad', 'category' => 'laptop', 'status' => 'assigned', 'employee_id' => $employee->id]);

    app(ChecklistAutomation::class)->sync($employee);

    expect(CompanyChecklistItem::where('employee_id', $employee->id)->whereNotNull('done_at')->pluck('title')->all())
        ->toBe(['Laptop and accessories issued']);
});

it('closes a position when its last seat is filled', function () {
    $opening = CompanyJobOpening::create(['title' => 'Support', 'positions' => 2, 'status' => 'open']);
    [$first, $second] = collect(['A', 'B'])->map(fn (string $name) => $opening->candidates()->create(['name' => $name, 'stage' => 'offer']))->all();
    $hire = fn (CompanyCandidate $candidate) => $this->actingAs($this->owner)->put(route('company.people.hiring.candidates.update', $candidate), ['stage' => 'hired']);

    $hire($first)->assertSessionHasNoErrors();
    expect($opening->fresh()->status)->toBe('open');

    $hire($second)->assertSessionHasNoErrors();
    expect($opening->fresh()->status)->toBe('closed');
});
