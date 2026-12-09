<?php

use App\EmploymentStatus;
use App\Models\CompanyEmployee;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('signs out a company user on their next request once their employment has ended', function (EmploymentStatus $status) {
    $employee = CompanyEmployee::factory()->status($status)->create();

    $this->actingAs($employee->user)
        ->get(route('company.me.index'))
        ->assertRedirect(route('company.login'));

    $this->assertGuest();
})->with([
    'resigned' => EmploymentStatus::Resigned,
    'suspended' => EmploymentStatus::Suspended,
    'inactive' => EmploymentStatus::Inactive,
]);

it('keeps an active company user signed in', function () {
    $employee = CompanyEmployee::factory()->create();

    $this->actingAs($employee->user)->get(route('company.me.index'))->assertOk();

    $this->assertAuthenticatedAs($employee->user);
});
