<?php

use App\Models\CompanyHoliday;
use App\Models\CompanyLeaveType;
use App\Models\CompanySupportSlaTarget;
use App\Services\Company\FirstDayDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('fills a new company with the usual leave types, response targets and fixed holidays', function () {
    $added = app(FirstDayDefaults::class)->apply();

    expect($added)->toBe(['leave_types' => 3, 'support_targets' => 4, 'holidays' => 4])
        ->and(CompanyLeaveType::pluck('code')->sort()->values()->all())->toBe(['casual', 'earned', 'sick'])
        ->and(CompanySupportSlaTarget::where('priority', 'urgent')->value('first_response_minutes'))->toBe(30)
        ->and(CompanyHoliday::pluck('name')->sort()->values()->all())->toBe(['Christmas', 'Gandhi Jayanti', 'Independence Day', 'Republic Day']);
});

it('runs once: what the company later deletes on purpose is not put back', function () {
    app(FirstDayDefaults::class)->apply();
    CompanyLeaveType::query()->delete();
    CompanyHoliday::query()->delete();

    expect(app(FirstDayDefaults::class)->apply())->toBe(['leave_types' => 0, 'support_targets' => 0, 'holidays' => 0])
        ->and(CompanyLeaveType::count())->toBe(0)
        ->and(CompanyHoliday::count())->toBe(0);
});

it('leaves alone anything the company set up itself', function () {
    CompanyLeaveType::create(['code' => 'wfh', 'name' => 'Work from home', 'days_per_year' => 10, 'is_paid' => true, 'requires_approval' => false, 'allows_half_day' => false, 'is_active' => true, 'sort_order' => 0]);
    CompanySupportSlaTarget::create(['priority' => 'urgent', 'first_response_minutes' => 10, 'resolution_minutes' => 60]);

    $added = app(FirstDayDefaults::class)->apply();

    expect($added['leave_types'])->toBe(0)
        ->and($added['support_targets'])->toBe(0)
        ->and(CompanyLeaveType::pluck('code')->all())->toBe(['wfh'])
        ->and(CompanySupportSlaTarget::count())->toBe(1);
});

it('has a command that does the same and says what it added', function () {
    $this->artisan('company:apply-defaults')->expectsOutputToContain('Leave types: 3, support targets: 4, holidays: 4 added.')->assertSuccessful();
});
