<?php

use App\ExpenseStatus;
use App\LeaveRequestStatus;
use App\Models\CompanyDepartment;
use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyLeaveBalance;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\Finance\ExpenseService;
use App\Services\People\LeaveRequestService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function claimant(): User
{
    return User::factory()->create(['user_type' => UserType::CompanyUser]);
}

function claim(float $amount, ?User $by): CompanyExpense
{
    return app(ExpenseService::class)->submit(['description' => 'Taxi', 'category' => 'travel', 'amount' => $amount, 'expense_date' => now()->toDateString()], $by);
}

function employeeWithLeave(float $days, bool $needsApproval = true): array
{
    $department = CompanyDepartment::firstOrCreate(['code' => 'OPS'], ['name' => 'Operations', 'status' => 'active']);
    $employee = CompanyEmployee::create(['user_id' => claimant()->id, 'employee_code' => 'EMP-'.fake()->unique()->numerify('####'), 'designation' => 'Analyst', 'department_id' => $department->id, 'employment_status' => 'active', 'joining_date' => '2026-01-01']);
    $type = CompanyLeaveType::create(['code' => 'CL-'.fake()->unique()->numerify('###'), 'name' => 'Casual', 'is_paid' => true, 'requires_approval' => $needsApproval, 'allows_half_day' => true, 'is_active' => true]);
    CompanyLeaveBalance::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'period_year' => 2026, 'opening_balance' => $days]);

    return [$employee, $type];
}

function askFor(CompanyEmployee $employee, CompanyLeaveType $type, string $from, string $to): CompanyLeaveRequest
{
    return app(LeaveRequestService::class)->request($employee, $type, Carbon::parse($from), Carbon::parse($to));
}

/* ───────────────────────────── expenses ───────────────────────────── */

it('leaves every claim for a person while no limit is set', function () {
    expect(claim(100, claimant())->status)->toBe(ExpenseStatus::Submitted);
});

it('approves a small claim as it is made, and says so on the record', function () {
    config(['company.auto_approve_expense_up_to' => 500]);

    $expense = claim(450, claimant());

    expect($expense->status)->toBe(ExpenseStatus::Approved)
        ->and($expense->approved_by)->toBeNull()
        ->and(SecurityAuditLog::where('event', 'company.expense_auto_approved')->exists())->toBeTrue();
});

it('still sends a claim above the limit, or a recurring charge the system raised, to a person', function () {
    config(['company.auto_approve_expense_up_to' => 500]);

    $raised = app(ExpenseService::class)->submit(['description' => 'Hosting', 'category' => 'infrastructure', 'amount' => 100, 'expense_date' => now()->toDateString()], claimant(), mayAutoApprove: false);

    expect(claim(501, claimant())->status)->toBe(ExpenseStatus::Submitted)
        ->and($raised->status)->toBe(ExpenseStatus::Submitted);
});

/* ─────────────────────────────── leave ────────────────────────────── */

it('leaves all leave for a person while no limit is set', function () {
    [$employee, $type] = employeeWithLeave(5);

    expect(askFor($employee, $type, '2026-10-05', '2026-10-05')->status)->toBe(LeaveRequestStatus::Pending);
});

it('approves short leave the employee has the days for, and takes the days off their balance', function () {
    config(['company.auto_approve_leave_up_to_days' => 2]);
    [$employee, $type] = employeeWithLeave(5);

    $leave = askFor($employee, $type, '2026-10-05', '2026-10-06');

    expect($leave->status)->toBe(LeaveRequestStatus::Approved)
        ->and($leave->decided_by)->toBeNull()
        ->and($leave->decided_via)->toBe('auto')
        ->and(CompanyLeaveBalance::first()->available())->toBe(3.0);
});

it('still sends leave to a person when it is too long, the days are not there, or no approval is needed anyway', function () {
    config(['company.auto_approve_leave_up_to_days' => 2]);
    [$employee, $type] = employeeWithLeave(5);
    [$poor, $poorType] = employeeWithLeave(1);

    expect(askFor($employee, $type, '2026-10-05', '2026-10-09')->status)->toBe(LeaveRequestStatus::Pending)
        ->and(askFor($poor, $poorType, '2026-10-05', '2026-10-06')->status)->toBe(LeaveRequestStatus::Pending);
});
