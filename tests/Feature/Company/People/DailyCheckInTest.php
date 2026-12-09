<?php

use App\AttendanceSource;
use App\LeaveRequestStatus;
use App\Models\CompanyAttendanceRecord;
use App\Models\CompanyEmployee;
use App\Models\CompanyHoliday;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\CompanyWorkingDay;
use App\Models\User;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    /* A Monday morning. */
    Carbon::setTestNow(Carbon::parse('2026-09-07 09:15:00', config('app.timezone')));

    $this->user = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $this->employee = CompanyEmployee::factory()->create(['user_id' => $this->user->id, 'employment_status' => 'active']);
});

it('checks a staff member in on their first page of the day and keeps that time', function () {
    $this->actingAs($this->user)->get(route('company.people.attendance.index'))->assertOk();

    Carbon::setTestNow(now()->addHours(3));
    $this->actingAs($this->user)->get(route('company.people.attendance.index'))->assertOk();

    $record = CompanyAttendanceRecord::sole();

    expect($record->source)->toBe(AttendanceSource::System)
        ->and($record->check_in_at->setTimezone(config('app.timezone'))->format('H:i'))->toBe('09:15');
});

it('does not check anyone in on a day they are not expected', function (Closure $makeDayOff) {
    $makeDayOff($this->employee);

    $this->actingAs($this->user)->get(route('company.people.attendance.index'))->assertOk();

    expect(CompanyAttendanceRecord::count())->toBe(0);
})->with([
    'weekly off' => [fn () => CompanyWorkingDay::create(['day_of_week' => 1, 'is_working' => false])],
    'company holiday' => [fn () => CompanyHoliday::create(['holiday_date' => '2026-09-07', 'name' => 'Founders day'])],
    'approved leave' => [fn (CompanyEmployee $employee) => CompanyLeaveRequest::create([
        'employee_id' => $employee->id,
        'leave_type_id' => CompanyLeaveType::create(['name' => 'Casual', 'code' => 'CL'])->id,
        'start_date' => '2026-09-07',
        'end_date' => '2026-09-08',
        'total_days' => 2,
        'status' => LeaveRequestStatus::Approved,
    ])],
]);

it('does not check in somebody who has resigned', function () {
    $this->employee->update(['employment_status' => 'resigned']);

    $this->actingAs($this->user)->get(route('company.people.attendance.index'))->assertRedirect(route('company.login'));

    expect(CompanyAttendanceRecord::count())->toBe(0);
});

it('does not check anyone in for a background fetch', function () {
    $this->actingAs($this->user)->getJson(route('company.people.attendance.index'));

    expect(CompanyAttendanceRecord::count())->toBe(0);
});
