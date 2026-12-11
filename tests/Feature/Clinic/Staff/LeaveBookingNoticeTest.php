<?php

use App\ClinicRole;
use App\Models\Leave;
use App\Shared\Notification\Models\EnterpriseNotification;
use Carbon\CarbonImmutable;
use Tests\Support\ReceptionFixture;

/** Approving a doctor's leave tells the desk which booked patients now need another time. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-22 10:00', 'Asia/Kolkata'));
    $this->f = ReceptionFixture::make('leave-notice');
    $this->approve = function (string $from, string $to) {
        $leave = Leave::query()->withoutGlobalScopes()->create([
            'clinic_id' => $this->f->clinic->id, 'employee_id' => $this->f->doctorA->id, 'leave_type' => 'casual', 'status' => Leave::REQUESTED, 'start_date' => $from, 'end_date' => $to,
        ]);
        $this->actingAs($this->f->owner)->withSession($this->f->session)->post(route('clinic.leave.approve', $leave))->assertSessionHasNoErrors();
    };
});

test('the desk is told which patients are booked during the leave, and billing staff are not', function () {
    [$desk] = $this->f->memberWithRole(ClinicRole::Receptionist);
    [$billing] = $this->f->memberWithRole(ClinicRole::BillingStaff);
    $this->f->appointment($this->f->patient('Meena', 'Kapoor'), $this->f->doctorA, CarbonImmutable::parse('2026-10-26 11:30'));
    $this->f->appointment($this->f->patient('Later', 'Booking'), $this->f->doctorA, CarbonImmutable::parse('2026-11-05 11:30'));
    $this->f->appointment($this->f->patient('Other', 'Doctor'), $this->f->doctorB, CarbonImmutable::parse('2026-10-26 12:00'));

    ($this->approve)('2026-10-26', '2026-10-27');

    $notice = EnterpriseNotification::query()->where('notifiable_id', $desk->id)->sole();
    expect($notice->title)->toBe('Dr. Asha Mehta is on leave: 1 booking to move');
    expect($notice->data['message'])->toContain('Meena Kapoor (26 Oct, 11:30 AM)')->not->toContain('Later Booking', 'Other Doctor');
    expect(EnterpriseNotification::query()->where('notifiable_id', $billing->id)->exists())->toBeFalse();
});

test('leave with nothing booked sends no notice', function () {
    [$desk] = $this->f->memberWithRole(ClinicRole::Receptionist);

    ($this->approve)('2026-10-26', '2026-10-27');

    expect(EnterpriseNotification::query()->where('notifiable_id', $desk->id)->exists())->toBeFalse();
});
