<?php

use App\AppointmentStatus;
use App\BranchStatus;
use App\ClinicRole;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicHoliday;
use App\Models\SecurityAuditLog;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Appointments\ClinicHolidays;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/*
 * Clinic holidays: named, for one branch or all, once or every year. Booking is refused on them, the calendar shows
 * the branch closed, and appointments already booked on a new holiday are counted but never moved or cancelled.
 *
 * The clock is frozen on Monday 28 Sep 2026, 10:00 clinic time.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-28 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('holiday-clinic');
    $this->patient = $this->f->patient('Ritu', 'Saxena');
    [$this->desk, $this->deskSession] = $this->f->memberWithRole(ClinicRole::Receptionist);
    $this->asOwner = fn () => $this->actingAs($this->f->owner)->withSession($this->f->session);
    $this->book = fn (string $at) => $this->actingAs($this->desk)->withSession($this->deskSession)->post('/clinic/appointments', [
        'patient_id' => $this->patient->id, 'practitioner_id' => $this->f->doctorA->id, 'scheduled_at' => $at, 'duration_minutes' => 30,
    ]);
    $this->holiday = fn (array $a = []) => ClinicHoliday::create(['clinic_id' => $this->f->clinic->id, 'branch_id' => null, 'name' => 'Diwali', 'holiday_date' => '2026-09-30', 'repeats_yearly' => false, ...$a]);
    $this->holidays = app(ClinicHolidays::class);
});

test('a holiday refuses booking on its day only, and removing it opens the day again', function () {
    $holiday = ($this->holiday)();

    ($this->book)('2026-09-30 10:00:00')->assertSessionHasErrors('scheduled_at');
    expect(session('errors')->first('scheduled_at'))->toContain('Diwali');
    ($this->book)('2026-09-29 10:00:00')->assertSessionHasNoErrors();
    ($this->book)('2026-10-01 10:00:00')->assertSessionHasNoErrors();

    ($this->asOwner)()->delete(route('admin.holidays.destroy', $holiday->id))->assertRedirect();
    ($this->book)('2026-09-30 10:00:00')->assertSessionHasNoErrors();
});

test('a yearly holiday closes the same date every year from its first, a one-off only its own year', function () {
    $yearly = ($this->holiday)(['holiday_date' => '2025-10-02', 'repeats_yearly' => true, 'name' => 'Gandhi Jayanti']);
    ($this->holiday)(['holiday_date' => '2025-11-05', 'name' => 'Founders day']);

    expect($this->holidays->on($this->f->clinic, $this->f->branch, '2026-10-02'))->toBe('Gandhi Jayanti')
        ->and($this->holidays->on($this->f->clinic, $this->f->branch, '2027-10-02'))->toBe('Gandhi Jayanti')
        ->and($this->holidays->on($this->f->clinic, $this->f->branch, '2026-10-03'))->toBeNull()
        ->and($this->holidays->on($this->f->clinic, $this->f->branch, '2024-10-02'))->toBeNull()
        ->and($this->holidays->on($this->f->clinic, $this->f->branch, '2026-11-05'))->toBeNull();

    ($this->book)('2026-10-02 10:00:00')->assertSessionHasErrors('scheduled_at');
    expect($yearly->holiday_date->toDateString())->toBe('2025-10-02');
});

test('a yearly 29 February holiday falls on 28 February in a year without one', function () {
    ($this->holiday)(['holiday_date' => '2028-02-29', 'repeats_yearly' => true, 'name' => 'Leap day']);

    expect($this->holidays->on($this->f->clinic, $this->f->branch, '2028-02-29'))->toBe('Leap day')
        ->and($this->holidays->on($this->f->clinic, $this->f->branch, '2028-02-28'))->toBeNull()
        ->and($this->holidays->on($this->f->clinic, $this->f->branch, '2029-02-28'))->toBe('Leap day')
        ->and($this->holidays->on($this->f->clinic, $this->f->branch, '2029-03-01'))->toBeNull()
        ->and($this->holidays->on($this->f->clinic, $this->f->branch, '2032-02-29'))->toBe('Leap day');
});

test('a branch holiday closes that branch only, and the calendar shows the day closed with its name', function () {
    $east = Branch::factory()->create(['clinic_id' => $this->f->clinic->id, 'name' => 'East', 'status' => BranchStatus::Active]);
    ($this->holiday)(['branch_id' => $east->id, 'name' => 'East repainting']);

    expect($this->holidays->on($this->f->clinic, $east, '2026-09-30'))->toBe('East repainting')
        ->and($this->holidays->on($this->f->clinic, $this->f->branch, '2026-09-30'))->toBeNull();

    $days = app(AppointmentAvailabilityService::class)->branchDays($this->f->clinic, $east, CarbonImmutable::parse('2026-09-29'), CarbonImmutable::parse('2026-10-01'));
    expect($days['2026-09-30'])->toMatchArray(['open' => false, 'reason' => 'Holiday: East repainting'])
        ->and($days['2026-09-29']['open'])->toBeTrue();
    $main = app(AppointmentAvailabilityService::class)->branchDays($this->f->clinic, $this->f->branch, CarbonImmutable::parse('2026-09-30'), CarbonImmutable::parse('2026-09-30'));
    expect($main['2026-09-30']['open'])->toBeTrue();
});

test('the older date list in appointment settings still closes every branch', function () {
    $this->f->clinic->update(['appointment_config' => ['holidays' => ['2026-10-05']]]);

    ($this->book)('2026-10-05 10:00:00')->assertSessionHasErrors('scheduled_at');
    expect($this->holidays->on($this->f->clinic, $this->f->branch, '2026-10-05'))->toBe('Holiday');
});

test('the day before a holiday is open to its last slot and a booking ending at midnight is not a holiday booking', function () {
    ($this->holiday)();

    ($this->book)('2026-09-29 17:30:00')->assertSessionHasNoErrors();
    expect(Appointment::count())->toBe(1);
});

test('adding a holiday over booked appointments counts them and leaves them alone', function () {
    $booked = $this->f->appointment($this->patient, $this->f->doctorA, CarbonImmutable::parse('2026-09-30 11:00', 'Asia/Kolkata'));
    $this->f->appointment($this->patient, $this->f->doctorB, CarbonImmutable::parse('2026-09-30 12:00', 'Asia/Kolkata'), AppointmentStatus::Cancelled);

    ($this->asOwner)()->post(route('admin.holidays.store'), ['name' => 'Diwali', 'holiday_date' => '2026-09-30', 'repeats_yearly' => false])
        ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, '1 appointment is already booked'));

    expect($booked->fresh()->status)->toBe(AppointmentStatus::Scheduled)
        ->and(SecurityAuditLog::where('event', 'clinic.holiday_added')->count())->toBe(1);

    // Holidays are listed inside the branch now.
    ($this->asOwner)()->get(route('admin.holidays.index'))->assertRedirect(route('admin.branches.show', ['branch' => $this->f->branch->id, 'section' => 'holidays']));
    ($this->asOwner)()->get(route('admin.branches.show', $this->f->branch))->assertInertia(fn ($page) => $page->where('holidayRows.0.date', '2026-09-30')->where('holidayRows.0.all_branches', true));
});

test('only a branch manager manages holidays, and every id and branch stays inside the clinic', function () {
    $post = ['name' => 'Diwali', 'holiday_date' => '2026-09-30'];

    $this->actingAs($this->desk)->withSession($this->deskSession)->get(route('admin.holidays.index'))->assertForbidden();
    $this->actingAs($this->desk)->withSession($this->deskSession)->post(route('admin.holidays.store'), $post)->assertForbidden();
    expect(ClinicHoliday::count())->toBe(0);

    $foreign = ReceptionFixture::make('foreign-holiday-clinic');
    $theirs = ClinicHoliday::create(['clinic_id' => $foreign->clinic->id, 'name' => 'Theirs', 'holiday_date' => '2026-09-30']);
    ($this->asOwner)()->delete(route('admin.holidays.destroy', $theirs->id))->assertNotFound();
    ($this->asOwner)()->post(route('admin.holidays.store'), $post + ['branch_id' => $foreign->branch->id])->assertNotFound();
    expect(ClinicHoliday::count())->toBe(1)->and($this->holidays->on($this->f->clinic, $this->f->branch, '2026-09-30'))->toBeNull();
});

test('a holiday needs a name and a real date, and the same day is not added twice', function () {
    ($this->asOwner)()->post(route('admin.holidays.store'), ['name' => '', 'holiday_date' => '2026-09-30'])->assertSessionHasErrors('name');
    ($this->asOwner)()->post(route('admin.holidays.store'), ['name' => 'X', 'holiday_date' => '30/09/2026'])->assertSessionHasErrors('holiday_date');
    ($this->asOwner)()->post(route('admin.holidays.store'), ['name' => 'X', 'holiday_date' => '2026-02-30'])->assertSessionHasErrors('holiday_date');
    ($this->asOwner)()->post(route('admin.holidays.store'), ['name' => 'Diwali', 'holiday_date' => '2026-09-30'])->assertSessionHasNoErrors();
    ($this->asOwner)()->post(route('admin.holidays.store'), ['name' => 'Again', 'holiday_date' => '2026-09-30'])->assertSessionHasErrors('holiday_date');
    expect(ClinicHoliday::count())->toBe(1);
});
