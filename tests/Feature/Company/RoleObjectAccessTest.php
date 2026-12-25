<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * Changing an id in the address must not open somebody else's record. These are the object-level checks per role, over
 * HTTP, for the data a role is NOT allowed to see: another person's attendance and leave, another rep's lead, a customer
 * account outside one's own, an expense one is not entitled to approve.
 */
beforeEach(function () {
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $this->provider = Organization::factory()->provider()->create();
});

function objStaff(?string $role, array $permissions = []): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['organization_id' => test()->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $user->id]);

    if ($role) {
        app(CompanyRoleService::class)->assign($user, Role::findByName($role, 'web'));
    }

    foreach ($permissions as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user->fresh();
}

function objEmployee(User $user): CompanyEmployee
{
    return CompanyEmployee::query()->where('user_id', $user->id)->firstOrFail();
}

/* ═════════════ People ═════════════ */

it('shows an employee\'s attendance to themselves, their direct manager and a holder of the attendance permission, and to nobody else', function () {
    $subject = objStaff(null);
    $stranger = objStaff(null);
    $manager = objStaff(null);
    objEmployee($subject)->update(['manager_id' => objEmployee($manager)->id]);
    $hr = objStaff('HR Executive');
    $url = route('company.people.attendance.show', objEmployee($subject));

    $this->actingAs($stranger)->get($url)->assertForbidden();
    $this->actingAs($subject)->get($url)->assertOk();
    $this->actingAs($manager)->get($url)->assertOk();
    $this->actingAs($hr)->get($url)->assertOk();
});

it('does not let a manager read the attendance of someone further down the line', function () {
    $top = objStaff(null);
    $middle = objStaff(null);
    $bottom = objStaff(null);
    objEmployee($middle)->update(['manager_id' => objEmployee($top)->id]);
    objEmployee($bottom)->update(['manager_id' => objEmployee($middle)->id]);

    $this->actingAs($top)->get(route('company.people.attendance.show', objEmployee($bottom)))->assertForbidden();
    $this->actingAs($middle)->get(route('company.people.attendance.show', objEmployee($bottom)))->assertOk();
});

it('refuses another employee\'s profile to anyone without the employees permission', function () {
    $other = objEmployee(objStaff('HR Executive'));

    $this->actingAs(objStaff('Sales Executive'))->get(route('company.people.employees.show', $other))->assertForbidden();
    $this->actingAs(objStaff('Finance Executive'))->get(route('company.people.employees.show', $other))->assertForbidden();
    $this->actingAs(objStaff('HR Manager'))->get(route('company.people.employees.show', $other))->assertOk();
});

it('lets only someone with a route to decide a leave request decide it, never the person who asked', function () {
    $type = CompanyLeaveType::create(['code' => 'CL', 'name' => 'Casual leave']);
    $asker = objStaff(null);
    $leave = CompanyLeaveRequest::create([
        'employee_id' => objEmployee($asker)->id, 'leave_type_id' => $type->id, 'start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(4)->toDateString(),
        'total_days' => 2, 'reason' => 'Family', 'status' => 'pending', 'submitted_at' => now(),
    ]);
    $decision = ['decision' => 'approved'];

    $this->actingAs(objStaff('Sales Executive'))->post(route('company.people.leave.decide', $leave), $decision)->assertForbidden();
    $this->actingAs(objStaff('Finance Manager'))->post(route('company.people.leave.decide', $leave), $decision)->assertForbidden();
    $this->actingAs($asker)->post(route('company.people.leave.decide', $leave), $decision)->assertForbidden();

    expect($leave->fresh()->status->value)->toBe('pending');
});

/* ═════════════ CRM and customers ═════════════ */

it('keeps one rep\'s lead from another rep, and opens it to the manager and to its owner', function () {
    $owner = objStaff('Sales Executive');
    $other = objStaff('Sales Executive');
    $lead = Lead::factory()->create(['organization_id' => $this->provider->id, 'assigned_user_id' => $owner->id]);
    $url = route('company.crm.leads.show', $lead);

    expect($this->actingAs($other)->get($url)->getStatusCode())->toBeIn([403, 404]);
    $this->actingAs($owner)->get($url)->assertOk();
    $this->actingAs(objStaff('Sales Manager'))->get($url)->assertOk();
    expect($this->actingAs(objStaff('Finance Executive'))->get($url)->getStatusCode())->toBeIn([403, 404]);
});

it('keeps a customer account from someone whose scope does not include it, and from someone who holds no customer permission', function () {
    $account = Organization::factory()->customer()->create();
    $narrow = objStaff(null, ['view-organizations']);

    expect($this->actingAs($narrow)->get(route('company.customer-success.accounts.show', $account))->getStatusCode())->toBeIn([403, 404]);
    expect($this->actingAs(objStaff('Sales Executive'))->get(route('company.customer-success.accounts.show', $account))->getStatusCode())->toBeIn([403, 404]);
    $this->actingAs(objStaff('Customer Success Executive'))->get(route('company.customer-success.accounts.show', $account))->assertOk();
});

/* ═════════════ Money ═════════════ */

it('lets only a holder of the approval permission approve an expense, and never the person who raised it', function () {
    $claimant = objStaff('Finance Manager');
    $expense = CompanyExpense::create(['expense_number' => 'EXP-OBJ', 'description' => 'Hosting', 'category' => 'infrastructure', 'amount' => 5000, 'expense_date' => now()->toDateString(), 'status' => 'submitted', 'submitted_by' => $claimant->id]);
    $approve = ['status' => 'approved'];

    /* Not entitled at all. */
    $this->actingAs(objStaff('Finance Executive'))->post(route('company.finance.expenses.transition', $expense), $approve)->assertForbidden();
    $this->actingAs(objStaff('Sales Manager'))->post(route('company.finance.expenses.transition', $expense), $approve)->assertForbidden();

    /* Entitled, but it is their own claim: refused by the rule on the data, not by the gate. */
    $this->actingAs($claimant)->post(route('company.finance.expenses.transition', $expense), $approve);
    expect($expense->fresh()->status->value)->toBe('submitted');

    /* Another approver can. */
    $this->actingAs(objStaff('Finance Manager'))->post(route('company.finance.expenses.transition', $expense), $approve);
    expect($expense->fresh()->status->value)->toBe('approved');
});

it('does not let the master admin approve their own expense while anyone else holds the approval permission', function () {
    $master = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::MasterAdmin]);
    $expense = CompanyExpense::create(['expense_number' => 'EXP-MA', 'description' => 'Laptop', 'category' => 'equipment', 'amount' => 9000, 'expense_date' => now()->toDateString(), 'status' => 'submitted', 'submitted_by' => $master->id]);
    $approver = objStaff('Finance Manager');

    $this->actingAs($master)->post(route('company.finance.expenses.transition', $expense), ['status' => 'approved']);
    expect($expense->fresh()->status->value)->toBe('submitted');

    $this->actingAs($approver)->post(route('company.finance.expenses.transition', $expense), ['status' => 'approved']);
    expect($expense->fresh()->status->value)->toBe('approved');
});
