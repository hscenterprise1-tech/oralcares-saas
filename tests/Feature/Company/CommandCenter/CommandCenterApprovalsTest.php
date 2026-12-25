<?php

declare(strict_types=1);

use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\CompanySupportTicket;
use App\Models\Organization;
use App\Models\PayrollPeriod;
use App\Models\Trial;
use App\Models\TrialExtensionRequest;
use App\Models\User;
use App\Services\CommandCenter\ApprovalsInboxService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/*
 * The inbox decides nothing. It lists what each module says is waiting, and every button posts to that module's own
 * route — so these tests check both halves: the list is right and honest about who may act, and a decision made from
 * the inbox is the module's decision, applied by the module.
 */
beforeEach(function () {
    $this->provider = Organization::factory()->provider()->create();
    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id]);
    $this->other = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id, 'name' => 'Priya Nair']);
});

function ccInbox(User $viewer): array
{
    return app(ApprovalsInboxService::class)->build($viewer);
}

function ccItems(array $inbox, string $type): array
{
    return array_values(array_filter($inbox['items'], fn (array $item) => $item['type'] === $type));
}

function ccExpense(User $submitter, array $extra = []): CompanyExpense
{
    return CompanyExpense::create(array_merge([
        'expense_number' => 'EXP-'.fake()->unique()->numerify('####'), 'description' => 'Server hosting', 'category' => 'infrastructure',
        'amount' => 4200, 'expense_date' => now()->toDateString(), 'status' => 'submitted', 'submitted_by' => $submitter->id, 'submitted_at' => now()->subDays(2),
    ], $extra));
}

function ccStaffHolding(array $permissions): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => test()->provider->id]);

    foreach ($permissions as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    return $user;
}

it('lists an expense with its requester, amount and the two actions the module offers', function () {
    $expense = ccExpense($this->other);

    $item = ccItems(ccInbox($this->admin), 'expense')[0];

    expect($item['id'])->toBe('expense:'.$expense->id)
        ->and($item['requester'])->toBe('Priya Nair')
        ->and($item['amount'])->toBe(4200.0)
        ->and($item['can_decide'])->toBeTrue()
        ->and(array_column($item['actions'], 'key'))->toBe(['approve', 'reject'])
        ->and($item['actions'][1]['note_required'])->toBeTrue()
        ->and($item['actions'][0]['note_required'])->toBeFalse()
        ->and($item['history'])->not->toBeEmpty();
});

it('approves an expense through the finance route the inbox points at', function () {
    $expense = ccExpense($this->other);
    $approve = ccItems(ccInbox($this->admin), 'expense')[0]['actions'][0];

    $this->actingAs($this->admin)->post($approve['url'], $approve['payload'])->assertSessionHasNoErrors();

    expect($expense->fresh()->status->value)->toBe('approved')
        ->and((int) $expense->fresh()->approved_by)->toBe($this->admin->id)
        ->and(ccItems(ccInbox($this->admin), 'expense'))->toBe([]);
});

it('makes a rejection carry a reason, as the finance route does', function () {
    $expense = ccExpense($this->other);
    $reject = ccItems(ccInbox($this->admin), 'expense')[0]['actions'][1];

    $this->actingAs($this->admin)->post($reject['url'], $reject['payload'])->assertSessionHasErrors('reason');
    expect($expense->fresh()->status->value)->toBe('submitted');

    $this->actingAs($this->admin)->post($reject['url'], $reject['payload'] + ['reason' => 'Not budgeted'])->assertSessionHasNoErrors();
    expect($expense->fresh()->status->value)->toBe('rejected');
});

it('shows a request the viewer raised without buttons and says why', function () {
    $mine = ccStaffHolding(['view-expenses', 'approve-expenses']);
    ccExpense($mine);

    $item = ccItems(ccInbox($mine), 'expense')[0];

    expect($item['can_decide'])->toBeFalse()->and($item['actions'])->toBe([])->and($item['blocked_reason'])->toContain('someone else');
});

it('shows a reader of expenses the claim, but no way to decide it', function () {
    $reader = ccStaffHolding(['view-expenses']);
    ccExpense($this->other);

    $item = ccItems(ccInbox($reader), 'expense')[0];

    expect($item['can_decide'])->toBeFalse()->and($item['actions'])->toBe([]);
});

it('names no request type the viewer may not read, and does not count it either', function () {
    ccExpense($this->other);
    PayrollPeriod::create(['code' => '2026-11', 'label' => 'November 2026', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'pending_approval', 'total_net' => 90000, 'entry_count' => 3, 'created_by' => $this->other->id]);

    $inbox = ccInbox(ccStaffHolding(['view-expenses']));

    expect(array_keys($inbox['types']))->toBe(['expense'])->and($inbox['total'])->toBe(1);
    expect(ccInbox(ccStaffHolding(['view-employees']))['total'])->toBe(0);
});

it('refuses payroll approval to whoever prepared the run, however senior', function () {
    PayrollPeriod::create(['code' => '2026-11', 'label' => 'November 2026', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'pending_approval', 'total_net' => 90000, 'entry_count' => 3, 'created_by' => $this->admin->id]);

    $own = ccItems(ccInbox($this->admin), 'payroll')[0];
    expect($own['can_decide'])->toBeFalse()->and($own['blocked_reason'])->toContain('prepared');

    PayrollPeriod::query()->update(['created_by' => $this->other->id]);
    $theirs = ccItems(ccInbox($this->admin), 'payroll')[0];
    expect($theirs['can_decide'])->toBeTrue()->and($theirs['amount'])->toBe(90000.0)->and($theirs['actions'][0]['payload'])->toBe(['status' => 'approved']);
});

it('lists a leave request and refuses its own requester the decision', function () {
    $type = CompanyLeaveType::create(['code' => 'CL', 'name' => 'Casual leave']);
    $mine = CompanyEmployee::factory()->create(['user_id' => $this->admin->id]);
    $theirs = CompanyEmployee::factory()->create(['user_id' => $this->other->id]);
    $leave = fn (CompanyEmployee $employee) => CompanyLeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(4)->toDateString(), 'total_days' => 2, 'reason' => 'Family event', 'status' => 'pending', 'submitted_at' => now()]);
    $leave($mine);
    $leave($theirs);

    $items = collect(ccItems(ccInbox($this->admin), 'leave'))->keyBy('requester');

    expect($items)->toHaveCount(2)
        ->and($items['Priya Nair']['can_decide'])->toBeTrue()
        ->and(array_column($items['Priya Nair']['actions'], 'key'))->toBe(['approve', 'reject'])
        ->and($items[$this->admin->name]['can_decide'])->toBeFalse()
        ->and($items[$this->admin->name]['actions'])->toBe([]);
});

it('lists urgent and overdue tickets for opening, not for approving', function () {
    CompanySupportTicket::create(['reference' => 'TKT-1', 'subject' => 'Cannot sign in', 'status' => 'open', 'priority' => 'urgent', 'reporter_name' => 'Dr Rao']);
    CompanySupportTicket::create(['reference' => 'TKT-2', 'subject' => 'Slow reports', 'status' => 'open', 'priority' => 'normal', 'reporter_name' => 'Dr Mehta', 'resolution_due_at' => now()->subDay()]);
    CompanySupportTicket::create(['reference' => 'TKT-3', 'subject' => 'How do I export', 'status' => 'open', 'priority' => 'normal', 'reporter_name' => 'Dr Shah']);
    CompanySupportTicket::create(['reference' => 'TKT-4', 'subject' => 'Resolved one', 'status' => 'resolved', 'priority' => 'urgent', 'reporter_name' => 'Dr Iyer']);

    $items = ccItems(ccInbox($this->admin), 'escalation');

    expect(collect($items)->pluck('title')->all())->toHaveCount(2)
        ->and(collect($items)->every(fn (array $item) => $item['can_decide'] === false && $item['actions'] === []))->toBeTrue()
        ->and(collect($items)->pluck('impact')->implode(' '))->toContain('Urgent priority')->toContain('Resolution overdue');
});

it('keeps the true count when the list is cut off', function () {
    foreach (range(1, ApprovalsInboxService::PER_TYPE_LIMIT + 5) as $n) {
        ccExpense($this->other);
    }

    $inbox = ccInbox($this->admin);

    expect($inbox['types']['expense']['count'])->toBe(ApprovalsInboxService::PER_TYPE_LIMIT + 5)
        ->and(ccItems($inbox, 'expense'))->toHaveCount(ApprovalsInboxService::PER_TYPE_LIMIT);
});

it('puts the request that has waited longest first', function () {
    $new = ccExpense($this->other, ['description' => 'Newer', 'submitted_at' => now()->subHour()]);
    $old = ccExpense($this->other, ['description' => 'Older', 'submitted_at' => now()->subDays(9)]);

    expect(array_column(ccInbox($this->admin)['items'], 'id'))->toBe(['expense:'.$old->id, 'expense:'.$new->id]);
});

it('says plainly which approvals do not exist in this application', function () {
    $keys = array_column(ccInbox($this->admin)['unavailable'], 'key');

    expect($keys)->toBe(['organization', 'plan', 'refund']);
});

it('shows an empty inbox as empty', function () {
    $inbox = ccInbox($this->admin);

    expect($inbox['total'])->toBe(0)->and($inbox['items'])->toBe([])->and($inbox['decidable'])->toBe(0);
});

it('does not count a ticket as a request waiting for a decision', function () {
    ccExpense($this->other);
    CompanySupportTicket::create(['reference' => 'TKT-9', 'subject' => 'Cannot sign in', 'status' => 'open', 'priority' => 'urgent', 'reporter_name' => 'Dr Rao']);

    $inbox = ccInbox($this->admin);

    expect($inbox['total'])->toBe(1)
        ->and($inbox['escalations'])->toBe(1)
        ->and($inbox['attention'])->toBe(2)
        ->and($inbox['decidable'])->toBe(1);
});

it('orders a trial extension by when it was asked for, not ahead of everything for want of a date', function () {
    $trial = Trial::factory()->create(['status' => 'active']);
    $request = TrialExtensionRequest::create(['trial_id' => $trial->id, 'requested_by' => $this->other->id, 'additional_days' => 5, 'reason' => 'IT sign-off pending', 'status' => 'pending']);
    $request->forceFill(['created_at' => now()->subDays(5)])->save();
    $expense = ccExpense($this->other, ['submitted_at' => now()->subDay()]);

    $items = ccInbox($this->admin)['items'];

    expect(array_column($items, 'id'))->toBe(['trial_extension:'.$request->id, 'expense:'.$expense->id])
        ->and($items[0]['requested_at'])->not->toBe('');
});
