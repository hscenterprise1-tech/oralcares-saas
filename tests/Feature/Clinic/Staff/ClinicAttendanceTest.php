<?php

use App\ClinicRole;
use App\Models\ClinicAttendance;
use App\Models\ClinicDutyHour;
use App\Models\ClinicEmployee;
use App\Models\ClinicPayrollEntry;
use App\Models\ClinicPayrollEntryLine;
use App\Models\ClinicSalaryStructure;
use App\Models\ClinicShift;
use App\Models\Leave;
use App\Models\User;
use App\Services\Business\ClinicPayroll;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/**
 * Attendance: staff check themselves in and out, whoever manages the team marks
 * days and sets duty hours, and payroll takes absent days off monthly pay and
 * counts the days or hours for the rest.
 */
beforeEach(function () {
    // A Thursday.
    $this->travelTo(CarbonImmutable::parse('2026-10-22 10:20', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('attendance');
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->employee = fn (string $name, ?User $user = null) => ClinicEmployee::create([
        'clinic_id' => $this->f->clinic->id, 'name' => $name, 'status' => 'active', 'user_id' => $user?->id, 'email' => str($name)->slug().'@example.com',
    ]);
    $this->records = fn () => ClinicAttendance::query()->withoutGlobalScopes();
    $this->attended = fn (ClinicEmployee $who, string $date, array $attributes = []) => ClinicAttendance::factory()->create([
        'clinic_id' => $who->clinic_id, 'clinic_employee_id' => $who->id, 'work_date' => $date, ...$attributes,
    ]);
    $this->salary = fn (ClinicEmployee $who, string $type, float $amount) => ClinicSalaryStructure::query()->withoutGlobalScopes()->create([
        'clinic_id' => $who->clinic_id, 'clinic_employee_id' => $who->id, 'salary_type' => $type, 'base_amount' => $amount, 'effective_from' => '2026-01-01', 'created_by' => $this->f->owner->id,
    ]);
    $this->leave = fn (ClinicEmployee $who, string $type, string $date) => Leave::query()->withoutGlobalScopes()->create([
        'clinic_id' => $who->clinic_id, 'employee_id' => $who->id, 'leave_type' => $type, 'status' => Leave::APPROVED, 'start_date' => $date, 'end_date' => $date,
    ]);
});

test('a staff member checks in and out once a day and sees only their own day', function () {
    [$user, $session] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $me = ($this->employee)('Riya Desk', $user);
    $asMe = fn () => $this->actingAs($user)->withSession($session);

    $asMe()->post('/clinic/attendance/check-out')->assertSessionHasErrors(['attendance' => 'Check in first.']);
    $asMe()->post('/clinic/attendance/check-in')->assertSessionHasNoErrors();
    $asMe()->post('/clinic/attendance/check-in')->assertSessionHasErrors(['attendance' => 'You have already checked in today.']);
    $this->travelTo(CarbonImmutable::parse('2026-10-22 18:50', 'Asia/Kolkata'));
    $asMe()->post('/clinic/attendance/check-out')->assertSessionHasNoErrors();

    $record = ($this->records)()->sole();
    expect($record)->clinic_employee_id->toBe($me->id)->status->toBe('present')->work_date->toBe('2026-10-22');
    expect($record->minutesWorked())->toBe(510);
    $asMe()->get('/clinic/attendance')->assertInertia(fn ($page) => $page->component('ClinicPortal/Attendance/Index')
        ->where('me.check_in', '10:20')->where('me.check_out', '18:50')->where('mine.present', 1)
        ->where('can.manage', false)->has('people', 0)->has('days', 0));
});

test('the manager sees who came, who was late, who is on leave and who has the day off', function () {
    $onTime = ($this->employee)('Amit Ontime');
    $weekend = ($this->employee)('Sunil Weekend');
    $quiet = ($this->employee)('Neha Unmarked');
    $late = $this->f->doctorA;
    $away = $this->f->doctorB;
    foreach ([[$late, [1, 2, 3, 4, 5, 6]], [$onTime, [4]], [$weekend, [0]]] as [$who, $days]) {
        ($this->asOwner)()->put("/clinic/attendance/{$who->id}/roster", ['days' => $days, 'from' => '10:00', 'to' => '19:00'])->assertSessionHasNoErrors();
    }
    ($this->asOwner)()->put("/clinic/attendance/{$late->id}", ['date' => '2026-10-22', 'status' => 'present', 'check_in' => '10:16'])->assertSessionHasNoErrors();
    ($this->asOwner)()->put("/clinic/attendance/{$onTime->id}", ['date' => '2026-10-22', 'status' => 'present', 'check_in' => '10:15'])->assertSessionHasNoErrors();
    ($this->leave)($away, 'casual', '2026-10-22');

    $response = ($this->asOwner)()->get('/clinic/attendance');

    $response->assertInertia(fn ($page) => $page
        ->where('days', fn ($days) => collect($days)->pluck('state', 'employee_id')->sortKeys()->all() === collect([
            $late->id => 'present', $away->id => 'leave', $onTime->id => 'present', $weekend->id => 'day_off', $quiet->id => 'not_marked',
        ])->sortKeys()->all())
        ->where('days', fn ($days) => collect($days)->where('late', true)->pluck('employee_id')->all() === [$late->id]));
});

test('a manager can correct a day and clear it, and one tap keeps the times already recorded', function () {
    $url = "/clinic/attendance/{$this->f->doctorA->id}";
    ($this->asOwner)()->put($url, ['date' => '2026-10-21', 'status' => 'present', 'check_in' => '10:00', 'check_out' => '18:00'])->assertSessionHasNoErrors();

    ($this->asOwner)()->put($url, ['date' => '2026-10-21', 'status' => 'half_day'])->assertSessionHasNoErrors();

    $record = ($this->records)()->sole();
    expect($record->status)->toBe('half_day');
    expect($record->minutesWorked())->toBe(480);

    ($this->asOwner)()->put($url, ['date' => '2026-10-21', 'status' => null])->assertSessionHasNoErrors();
    expect(($this->records)()->count())->toBe(0);
});

test('a day that cannot be right is refused', function (array $payload, string $field, string $message) {
    ($this->asOwner)()->put("/clinic/attendance/{$this->f->doctorA->id}", $payload)->assertSessionHasErrors([$field => $message]);

    expect(($this->records)()->count())->toBe(0);
})->with([
    'tomorrow' => [['date' => '2026-10-23', 'status' => 'present'], 'date', 'Attendance cannot be marked for a day that has not come.'],
    'months ago' => [['date' => '2026-08-01', 'status' => 'present'], 'date', 'That day is too far back to change.'],
    'left before arriving' => [['date' => '2026-10-21', 'status' => 'present', 'check_in' => '18:00', 'check_out' => '09:00'], 'check_out', 'The leaving time must be after the arrival time.'],
    'a time later today' => [['date' => '2026-10-22', 'status' => 'present', 'check_in' => '10:00', 'check_out' => '19:00'], 'check_out', 'That time has not come yet.'],
]);

test('only whoever manages the team may mark others or set their duty hours', function (ClinicRole $role) {
    [$user, $session] = $this->f->memberWithRole($role);
    $url = "/clinic/attendance/{$this->f->doctorA->id}";

    $this->actingAs($user)->withSession($session)->put($url, ['date' => '2026-10-22', 'status' => 'absent'])->assertForbidden();
    $this->actingAs($user)->withSession($session)->put("{$url}/roster", ['days' => [1], 'from' => '10:00', 'to' => '19:00'])->assertForbidden();

    expect(($this->records)()->count())->toBe(0);
})->with([ClinicRole::Receptionist, ClinicRole::Doctor, ClinicRole::BillingStaff]);

test('another clinic\'s staff cannot be marked', function () {
    $other = ReceptionFixture::make('attendance-other');

    ($this->asOwner)()->put("/clinic/attendance/{$other->doctorA->id}", ['date' => '2026-10-22', 'status' => 'absent'])->assertNotFound();

    expect(($this->records)()->count())->toBe(0);
});

test('payroll takes absent days and half days off a monthly salary, but not a day already on unpaid leave', function () {
    $who = $this->f->doctorA;
    ($this->salary)($who, 'monthly', 30000);
    ($this->leave)($who, 'unpaid', '2026-09-14');
    ($this->attended)($who, '2026-09-07', ['status' => 'absent']);
    ($this->attended)($who, '2026-09-08', ['status' => 'absent']);
    ($this->attended)($who, '2026-09-09', ['status' => 'half_day']);
    ($this->attended)($who, '2026-09-14', ['status' => 'absent']);

    $period = app(ClinicPayroll::class)->open($this->f->clinic, '2026-09', $this->f->owner);

    $entry = ClinicPayrollEntry::query()->withoutGlobalScopes()->where('payroll_period_id', $period->id)->sole();
    $lines = ClinicPayrollEntryLine::query()->where('payroll_entry_id', $entry->id)->get();
    expect($lines->pluck('amount', 'kind')->map(fn ($amount) => (float) $amount)->all())->toEqual(['base' => 30000.0, 'unpaid_leave' => -1000.0, 'absence' => -2500.0]);
    expect($lines->firstWhere('kind', 'absence')->description)->toBe('2 days absent, 1 half day');
    expect((float) $entry->net)->toEqual(26500.0);
});

test('daily pay counts the days they came plus paid leave, and hourly pay the hours they were in', function () {
    $daily = $this->f->doctorA;
    $hourly = $this->f->doctorB;
    $untracked = ($this->employee)('Kiran Untracked');
    ($this->salary)($daily, 'daily', 500);
    ($this->salary)($hourly, 'hourly', 100);
    ($this->salary)($untracked, 'daily', 100);
    foreach (['2026-09-07', '2026-09-08', '2026-09-09'] as $date) {
        ($this->attended)($daily, $date);
    }
    ($this->attended)($daily, '2026-09-10', ['status' => 'half_day']);
    ($this->attended)($daily, '2026-09-11', ['status' => 'absent']);
    ($this->leave)($daily, 'casual', '2026-09-15');
    ($this->leave)($daily, 'unpaid', '2026-09-16');
    ($this->attended)($hourly, '2026-09-07', ['check_in_at' => '2026-09-07 10:00:00', 'check_out_at' => '2026-09-07 18:30:00']);
    ($this->attended)($hourly, '2026-09-08', ['check_in_at' => '2026-09-08 10:00:00', 'check_out_at' => '2026-09-08 14:00:00']);
    // No attendance kept: every day of the month, less unpaid leave.
    ($this->leave)($untracked, 'unpaid', '2026-09-16');

    $period = app(ClinicPayroll::class)->open($this->f->clinic, '2026-09', $this->f->owner);

    $pay = ClinicPayrollEntry::query()->withoutGlobalScopes()->where('payroll_period_id', $period->id)->get()
        ->mapWithKeys(fn (ClinicPayrollEntry $entry) => [$entry->clinic_employee_id => [(float) $entry->units, (float) $entry->net]]);
    expect($pay[$daily->id])->toBe([4.5, 2250.0]);
    expect($pay[$hourly->id])->toBe([12.5, 1250.0]);
    expect($pay[$untracked->id])->toBe([29.0, 2900.0]);
});

test('a named shift gives its hours to whoever is put on it, and changing it moves them too', function () {
    $who = ($this->employee)('Shift Person');
    ($this->asOwner)()->post('/clinic/attendance/shifts', ['name' => 'Morning', 'from' => '09:00', 'to' => '14:00'])->assertSessionHasNoErrors();
    $shift = ClinicShift::query()->withoutGlobalScopes()->where('clinic_id', $this->f->clinic->id)->sole();

    // The hours sent with the request are ignored: the shift decides them.
    ($this->asOwner)()->put("/clinic/attendance/{$who->id}/roster", ['days' => [1, 2], 'from' => '01:00', 'to' => '02:00', 'shift_id' => $shift->id])->assertSessionHasNoErrors();
    expect(ClinicDutyHour::query()->withoutGlobalScopes()->where('clinic_employee_id', $who->id)->pluck('starts_at', 'day_of_week')->all())->toBe([1 => '09:00:00', 2 => '09:00:00']);

    ($this->asOwner)()->put("/clinic/attendance/shifts/{$shift->id}", ['name' => 'Early', 'from' => '08:00', 'to' => '13:00'])->assertSessionHasNoErrors();
    $hours = ClinicDutyHour::query()->withoutGlobalScopes()->where('clinic_employee_id', $who->id)->get();
    expect($hours->pluck('starts_at')->unique()->all())->toBe(['08:00:00'])->and($hours->pluck('ends_at')->unique()->all())->toBe(['13:00:00']);

    ($this->asOwner)()->get('/clinic/attendance?view=roster')->assertInertia(fn ($page) => $page
        ->where('shifts.0.name', 'Early')->where('rosters', fn ($rosters) => collect($rosters)->get($who->id)['shift_id'] === $shift->id));

    // Removing the shift keeps the hours, now as the person's own.
    ($this->asOwner)()->delete("/clinic/attendance/shifts/{$shift->id}")->assertSessionHasNoErrors();
    expect(ClinicShift::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(ClinicDutyHour::query()->withoutGlobalScopes()->where('clinic_employee_id', $who->id)->whereNull('clinic_shift_id')->count())->toBe(2);
});

test('a shift must end after it starts and its name is not used twice', function () {
    ($this->asOwner)()->post('/clinic/attendance/shifts', ['name' => 'Night', 'from' => '20:00', 'to' => '06:00'])->assertSessionHasErrors('to');
    ($this->asOwner)()->post('/clinic/attendance/shifts', ['name' => 'Day', 'from' => '09:00', 'to' => '17:00'])->assertSessionHasNoErrors();
    ($this->asOwner)()->post('/clinic/attendance/shifts', ['name' => 'Day', 'from' => '10:00', 'to' => '18:00'])->assertSessionHasErrors('name');

    expect(ClinicShift::query()->withoutGlobalScopes()->count())->toBe(1);
});

test('only whoever manages the team may add, change or remove shifts, and never another clinic\'s', function (ClinicRole $role) {
    $shift = ClinicShift::factory()->create(['clinic_id' => $this->f->clinic->id]);
    [$user, $session] = $this->f->memberWithRole($role);
    $as = fn () => $this->actingAs($user)->withSession($session);

    $as()->post('/clinic/attendance/shifts', ['name' => 'Late', 'from' => '14:00', 'to' => '20:00'])->assertForbidden();
    $as()->put("/clinic/attendance/shifts/{$shift->id}", ['name' => 'Hacked', 'from' => '14:00', 'to' => '20:00'])->assertForbidden();
    $as()->delete("/clinic/attendance/shifts/{$shift->id}")->assertForbidden();

    expect($shift->fresh()->name)->toBe($shift->name);
})->with([ClinicRole::Receptionist, ClinicRole::Doctor, ClinicRole::BillingStaff]);

test('a shift of another clinic cannot be opened, changed or put on someone', function () {
    $other = ReceptionFixture::make('other-shifts');
    $theirs = ClinicShift::factory()->create(['clinic_id' => $other->clinic->id]);
    $who = ($this->employee)('Own Person');

    ($this->asOwner)()->put("/clinic/attendance/shifts/{$theirs->id}", ['name' => 'Mine', 'from' => '09:00', 'to' => '10:00'])->assertNotFound();
    ($this->asOwner)()->delete("/clinic/attendance/shifts/{$theirs->id}")->assertNotFound();
    ($this->asOwner)()->put("/clinic/attendance/{$who->id}/roster", ['days' => [1], 'shift_id' => $theirs->id])->assertNotFound();

    expect(ClinicDutyHour::query()->withoutGlobalScopes()->where('clinic_employee_id', $who->id)->count())->toBe(0);
});
