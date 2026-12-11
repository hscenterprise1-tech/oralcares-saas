<?php

use App\ClinicRole;
use App\Models\ClinicEmployee;
use App\Models\Leave;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ReceptionFixture;

beforeEach(function () {
    $this->fx = ReceptionFixture::make('leave-balance');
});

it('takes only approved leave of this year off the yearly days', function () {
    $this->actingAs($this->fx->owner)->withSession($this->fx->session)
        ->put(route('clinic.leave.allowance'), ['days' => ['casual' => 12, 'sick' => '']])
        ->assertRedirect()->assertSessionHasNoErrors();

    [$desk, $session] = $this->fx->memberWithRole(ClinicRole::Receptionist);
    $employee = ClinicEmployee::create([
        'clinic_id' => $this->fx->clinic->id, 'name' => 'Desk Person', 'status' => 'active',
        'user_id' => $desk->id, 'email' => 'desk@example.com',
    ]);
    $leave = fn (string $from, string $to, string $status) => Leave::withoutGlobalScopes()->create([
        'clinic_id' => $this->fx->clinic->id, 'employee_id' => $employee->id, 'leave_type' => 'casual',
        'status' => $status, 'start_date' => $from, 'end_date' => $to,
    ]);
    $year = now()->year;
    $leave("{$year}-03-02", "{$year}-03-04", Leave::APPROVED);
    // Two of these four days fall in this year.
    $leave(($year - 1).'-12-30', "{$year}-01-02", Leave::APPROVED);
    $leave("{$year}-05-01", "{$year}-05-09", Leave::REQUESTED);

    $this->actingAs($desk)->withSession($session)->get(route('clinic.leave.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('balances.mine', 1)
            ->where('balances.mine.0.used', 5)
            ->where('balances.mine.0.left', 7)
            ->where('balances.team', [])
            ->where('balances.save_url', null));
});

it('lets only the owner set the yearly days', function () {
    [$desk, $session] = $this->fx->memberWithRole(ClinicRole::Receptionist);

    $this->actingAs($desk)->withSession($session)
        ->put(route('clinic.leave.allowance'), ['days' => ['casual' => 90]])
        ->assertForbidden();

    expect($this->fx->clinic->fresh()->staff_config)->toBeNull();
});
