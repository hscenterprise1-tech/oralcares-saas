<?php

use App\Models\CompanyAttendanceRecord;
use App\Models\CompanyEmployee;
use App\Models\User;
use App\Services\People\AutoAttendance;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function atTime(string $time): void
{
    Carbon::setTestNow(Carbon::parse("2026-09-07 {$time}", config('app.timezone')));
}

function clockTime(?Carbon $at): ?string
{
    return $at?->copy()->setTimezone(config('app.timezone'))->format('H:i');
}

beforeEach(function () {
    atTime('09:20');
    $this->user = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $this->employee = CompanyEmployee::factory()->create(['user_id' => $this->user->id, 'employment_status' => 'active']);
});

it('ignores a visit outside office hours', function (string $time) {
    atTime($time);

    $this->actingAs($this->user)->get(route('company.people.attendance.index'))->assertOk();

    expect(CompanyAttendanceRecord::count())->toBe(0);
})->with(['in the night' => '01:35', 'after closing' => '21:00']);

it('checks out on sign-out and reopens the day on signing back in', function () {
    $this->actingAs($this->user)->get(route('company.people.attendance.index'));

    atTime('13:00');
    $this->actingAs($this->user)->post(route('company.logout'));

    expect(clockTime(CompanyAttendanceRecord::sole()->check_out_at))->toBe('13:00');

    atTime('14:00');
    $this->flushSession();
    $this->actingAs($this->user)->get(route('company.people.attendance.index'));

    $record = CompanyAttendanceRecord::sole();

    expect($record->check_out_at)->toBeNull()
        ->and(clockTime($record->check_in_at))->toBe('09:20');
});

it('closes a day left open at the last time the person was seen', function () {
    $this->actingAs($this->user)->get(route('company.people.attendance.index'));

    atTime('17:45');
    $this->actingAs($this->user)->get(route('company.people.attendance.index'));

    atTime('19:00');
    expect(app(AutoAttendance::class)->closeOpenDays())->toBe(0);

    atTime('22:00');
    expect(app(AutoAttendance::class)->closeOpenDays())->toBe(1)
        ->and(clockTime(CompanyAttendanceRecord::sole()->check_out_at))->toBe('17:45');
});

it('reminds somebody who has not arrived, once, and only after the grace time', function () {
    $remind = fn () => app(AutoAttendance::class)->remindMissing();

    atTime('09:40');
    expect($remind())->toBe(0);

    atTime('09:50');
    expect($remind())->toBe(1)->and($remind())->toBe(0);
});

it('does not remind somebody who has arrived', function () {
    $this->actingAs($this->user)->get(route('company.people.attendance.index'));

    atTime('10:00');

    expect(app(AutoAttendance::class)->remindMissing())->toBe(0);
});
