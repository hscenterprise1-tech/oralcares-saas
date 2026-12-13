<?php

use App\LeaveDayPortion;
use App\LeaveRequestStatus;
use App\Models\CompanyEmployee;
use App\Models\CompanyExpense;
use App\Models\CompanyHoliday;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveType;
use App\Models\CompanySubscription;
use App\Models\CompanyWorkingDay;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\Task;
use App\Models\Trial;
use App\Models\User;
use App\SubscriptionStatus;
use App\TaskStatus;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function calendarUser(array $permissions = ['view-tasks']): User
{
    setPermissionsTeamId(0);

    foreach ($permissions as $name) {
        Permission::findOrCreate($name, 'web');
    }

    $user = User::factory()->create(['user_type' => UserType::CompanyUser]);
    $user->givePermissionTo($permissions);

    return $user;
}

/** The calendar's events for a user, as the page receives them. */
function calendarEvents(User $user, array $query = []): array
{
    $events = [];

    test()->actingAs($user)
        ->get(route('company.calendar', $query + ['view' => 'month', 'date' => now()->toDateString()]))
        ->assertOk()
        ->assertInertia(function ($page) use (&$events) {
            $events = $page->toArray()['props']['events'];
        });

    return $events;
}

function calendarKinds(array $events): array
{
    return collect($events)->pluck('kind')->sort()->values()->all();
}

beforeEach(function () {
    $this->now = now()->setTime(11, 0);
    $this->travelTo($this->now);
});

/** An employee record with approved leave on one day. */
function calendarLeave(User $user, string $date, LeaveRequestStatus $status = LeaveRequestStatus::Approved, ?string $reason = null): void
{
    $employee = CompanyEmployee::query()->where('user_id', $user->id)->first()
        ?? CompanyEmployee::factory()->create(['user_id' => $user->id, 'joining_date' => null]);

    $type = CompanyLeaveType::firstOrCreate(['code' => 'ANN'], ['name' => 'Annual leave']);

    CompanyLeaveRequest::create([
        'employee_id' => $employee->id,
        'leave_type_id' => $type->id,
        'start_date' => $date,
        'end_date' => $date,
        'total_days' => 1,
        'reason' => $reason,
        'status' => $status,
    ])->days()->create(['leave_date' => $date, 'portion' => LeaveDayPortion::Full, 'day_value' => 1]);
}

it('opens to any company employee and shows only what their permissions allow', function () {
    $employee = calendarUser([]);
    Task::factory()->create(['assigned_user_id' => $employee->id, 'title' => 'My errand', 'due_at' => $this->now->copy()->addDay()]);
    Task::factory()->create(['assigned_user_id' => calendarUser()->id, 'title' => 'Not mine', 'due_at' => $this->now->copy()->addDay()]);
    CompanyExpense::create([
        'expense_number' => 'EXP-1', 'description' => 'Server bill', 'category' => 'software',
        'amount' => 900, 'expense_date' => $this->now->toDateString(), 'status' => 'submitted', 'submitted_by' => calendarUser([])->id,
    ]);

    $this->actingAs($employee)->get(route('company.calendar'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('kinds', ['holiday', 'demo', 'task', 'follow_up'])
            ->where('can.addTask', false)
            ->where('can.addHoliday', false));

    expect(collect(calendarEvents($employee))->pluck('title')->all())->toBe(['My errand']);
});

it('shows the owner every kind of entry', function () {
    $owner = User::factory()->masterAdmin()->create();
    Task::factory()->create(['assigned_user_id' => calendarUser()->id, 'title' => 'Somebody else', 'due_at' => $this->now->copy()->addDay()]);
    CompanyExpense::create([
        'expense_number' => 'EXP-1', 'description' => 'Server bill', 'category' => 'software',
        'amount' => 900, 'expense_date' => $this->now->toDateString(), 'status' => 'submitted', 'submitted_by' => calendarUser([])->id,
    ]);

    $this->actingAs($owner)->get(route('company.calendar'))
        ->assertInertia(fn ($page) => $page->has('kinds', 16));

    expect(collect(calendarEvents($owner))->pluck('title')->all())->toContain('Somebody else', 'Expense — Server bill');
});

it('refuses the calendar to a clinic user', function () {
    $clinicUser = User::factory()->create(['user_type' => UserType::ClinicUser]);

    $this->actingAs($clinicUser)->get(route('company.calendar'))->assertForbidden();
});

it('shows holidays to everyone and counts only the days actually marked off', function () {
    $employee = calendarUser([]);
    CompanyHoliday::create(['holiday_date' => $this->now->toDateString(), 'name' => 'Founders Day']);

    $this->actingAs($employee)->get(route('company.calendar'))
        ->assertInertia(fn ($page) => $page->where('weeklyOff', []));

    expect(calendarEvents($employee)[0])->toMatchArray(['kind' => 'holiday', 'title' => 'Founders Day', 'href' => null]);

    CompanyWorkingDay::create(['day_of_week' => 0, 'is_working' => false]);

    $this->actingAs($employee)->get(route('company.calendar'))
        ->assertInertia(fn ($page) => $page->where('weeklyOff', [0]));
});

it('shows an employee their own leave but nobody elses, and never the reason', function () {
    $employee = calendarUser([]);
    $colleague = calendarUser([]);
    calendarLeave($employee, $this->now->toDateString(), reason: 'A private matter');
    calendarLeave($colleague, $this->now->toDateString());

    $events = calendarEvents($employee);

    expect(collect($events)->pluck('title')->all())->toBe(["{$employee->name} on leave"])
        ->and(json_encode($events))->not->toContain('A private matter');
});

it('warns when work falls on a holiday or on somebody who is away', function () {
    $rep = calendarUser();
    $holiday = $this->now->copy()->addDay();
    $leave = $this->now->copy()->addDays(2);
    CompanyHoliday::create(['holiday_date' => $holiday->toDateString(), 'name' => 'Founders Day']);
    calendarLeave($rep, $leave->toDateString());
    Task::factory()->create(['assigned_user_id' => $rep->id, 'title' => 'On the holiday', 'due_at' => $holiday]);
    Task::factory()->create(['assigned_user_id' => $rep->id, 'title' => 'While away', 'due_at' => $leave]);

    $events = collect(calendarEvents($rep))->keyBy('title');

    expect($events['On the holiday']['warnings'])->toBe(['Company holiday: Founders Day'])
        ->and($events['While away']['warnings'])->toBe(["{$rep->name} is on leave"]);
});

it('does not warn for an optional holiday or for leave still waiting', function () {
    $rep = calendarUser();
    $day = $this->now->copy()->addDay();
    CompanyHoliday::create(['holiday_date' => $day->toDateString(), 'name' => 'Optional day', 'is_optional' => true]);
    calendarLeave($rep, $day->toDateString(), LeaveRequestStatus::Pending);
    Task::factory()->create(['assigned_user_id' => $rep->id, 'title' => 'Still on', 'due_at' => $day]);

    expect(collect(calendarEvents($rep))->firstWhere('title', 'Still on')['warnings'])->toBe([]);
});

it('warns when one presenter has two demos at the same time', function () {
    $rep = calendarUser();
    $lead = Lead::factory()->create(['assigned_user_id' => $rep->id]);
    $at = $this->now->copy()->addDay()->setTime(15, 0);

    foreach ([$at, $at->copy()->addMinutes(30), $at->copy()->addHours(4)] as $time) {
        Demo::factory()->create(['lead_id' => $lead->id, 'presenter_id' => $rep->id, 'status' => 'scheduled', 'duration_minutes' => 60, 'scheduled_at' => $time]);
    }

    $clashing = collect(calendarEvents($rep))->where('kind', 'demo')->map(fn (array $demo) => $demo['warnings'] !== [])->values()->all();

    expect($clashing)->toBe([true, true, false]);
});

it('shows a task and a holiday as soon as they are added', function () {
    $manager = calendarUser(['view-tasks', 'create leads', 'view-attendance', 'manage-attendance']);

    $this->actingAs($manager)->post(route('company.crm.tasks.store'), [
        'title' => 'Ring the clinic', 'type' => 'call', 'priority' => 'high', 'status' => 'pending',
        'due_at' => $this->now->toDateString().' 00:00', 'assigned_user_id' => $manager->id,
    ])->assertSessionHasNoErrors();

    $this->actingAs($manager)->post(route('company.people.working-calendar.holidays.store'), [
        'holiday_date' => $this->now->toDateString(), 'name' => 'Founders Day',
    ])->assertSessionHasNoErrors();

    $events = collect(calendarEvents($manager))->keyBy('title');

    expect($events['Ring the clinic'])->toMatchArray(['all_day' => true, 'flag' => null])
        ->and($events)->toHaveKey('Founders Day');
});

it('lets the owner of a task finish it from the calendar, and nobody unrelated', function () {
    $rep = calendarUser();
    $rep->update(['organization_id' => Organization::factory()->create()->id]);
    $task = Task::factory()->create(['assigned_user_id' => $rep->id, 'due_at' => $this->now->copy()]);

    expect(calendarEvents($rep)[0]['complete_url'])->toBe(route('company.crm.tasks.complete', $task));

    $this->actingAs(calendarUser())->post(route('company.crm.tasks.complete', $task))->assertForbidden();
    $this->actingAs($rep)->post(route('company.crm.tasks.complete', $task))->assertRedirect();

    expect($task->refresh()->status)->toBe(TaskStatus::Completed)
        ->and(calendarEvents($rep)[0])->toMatchArray(['done' => true, 'complete_url' => null]);
});

it('lists what is overdue even when it is outside the month on screen', function () {
    $rep = calendarUser();
    Task::factory()->create(['assigned_user_id' => $rep->id, 'title' => 'Long forgotten', 'status' => TaskStatus::Pending, 'due_at' => $this->now->copy()->subDays(40)]);

    $this->actingAs($rep)->get(route('company.calendar', ['date' => $this->now->copy()->addMonths(2)->toDateString()]))
        ->assertInertia(fn ($page) => $page
            ->tap(fn ($loaded) => $loaded
                ->where('outlook.overdue_count', 1)
                ->where('outlook.overdue.0.title', 'Long forgotten')));
});

it('shows a rep their own demos and tasks and nobody else', function () {
    $rep = calendarUser();
    $other = calendarUser();

    $mine = Lead::factory()->create(['assigned_user_id' => $rep->id, 'company_name' => 'My Clinic']);
    $theirs = Lead::factory()->create(['assigned_user_id' => $other->id, 'company_name' => 'Their Clinic']);

    Demo::factory()->create(['lead_id' => $mine->id, 'scheduled_at' => $this->now->copy()->addDay()]);
    Demo::factory()->create(['lead_id' => $theirs->id, 'scheduled_at' => $this->now->copy()->addDay()]);
    Task::factory()->create(['assigned_user_id' => $rep->id, 'title' => 'Call back', 'due_at' => $this->now->copy()->addDay()]);
    Task::factory()->create(['assigned_user_id' => $other->id, 'title' => 'Not mine', 'due_at' => $this->now->copy()->addDay()]);

    $titles = collect(calendarEvents($rep))->pluck('title')->all();

    expect($titles)->toContain('Demo — My Clinic', 'Call back')
        ->not->toContain('Demo — Their Clinic')
        ->not->toContain('Not mine');
});

it('tells a follow-up from an ordinary task', function () {
    $rep = calendarUser();

    Task::factory()->create(['assigned_user_id' => $rep->id, 'type' => 'follow_up', 'due_at' => $this->now->copy()->addDay()]);
    Task::factory()->create(['assigned_user_id' => $rep->id, 'type' => 'to_do', 'due_at' => $this->now->copy()->addDay()]);

    expect(calendarKinds(calendarEvents($rep)))->toBe(['follow_up', 'task']);
});

it('leaves cancelled tasks off and marks completed ones done', function () {
    $rep = calendarUser();

    Task::factory()->create(['assigned_user_id' => $rep->id, 'title' => 'Dropped', 'status' => TaskStatus::Cancelled, 'due_at' => $this->now->copy()->addDay()]);
    Task::factory()->create(['assigned_user_id' => $rep->id, 'title' => 'Finished', 'status' => TaskStatus::Completed, 'due_at' => $this->now->copy()->addDay()]);

    $events = collect(calendarEvents($rep));

    expect($events->pluck('title')->all())->toBe(['Finished'])
        ->and($events->first()['done'])->toBeTrue();
});

it('shows renewals and trial endings only to people who may see those lists', function () {
    $reader = calendarUser(['view-tasks']);
    $sales = calendarUser(['view-tasks', 'view-renewals', 'view-trials']);

    foreach ([$reader, $sales] as $user) {
        $customer = Organization::factory()->customer()->create(['assigned_user_id' => $user->id, 'name' => 'Renewing Dental']);
        CompanySubscription::create([
            'organization_id' => $customer->id,
            'status' => SubscriptionStatus::Active,
            'starts_at' => now()->subMonths(11),
            'ends_at' => $this->now->copy()->addDays(3),
        ]);
        $lead = Lead::factory()->create(['assigned_user_id' => $user->id, 'company_name' => 'Trialling Clinic']);
        Trial::factory()->create(['lead_id' => $lead->id, 'assigned_user_id' => $user->id, 'end_date' => $this->now->copy()->addDays(2)]);
    }

    /* Creating a trial also raises a task for its owner, so the reader may still see that one. */
    expect(calendarKinds(calendarEvents($reader)))->not->toContain('renewal')->not->toContain('trial')
        ->and(calendarKinds(calendarEvents($sales)))->toContain('renewal')->toContain('trial');
});

it('leaves a cancelled contract off the renewals', function () {
    $user = calendarUser(['view-tasks', 'view-renewals']);
    $customer = Organization::factory()->customer()->create(['assigned_user_id' => $user->id]);

    CompanySubscription::create([
        'organization_id' => $customer->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subMonths(11),
        'ends_at' => $this->now->copy()->addDays(3),
        'canceled_at' => now()->subDay(),
    ]);

    expect(calendarEvents($user))->toBe([]);
});

it('keeps each view to its own range', function () {
    $rep = calendarUser();
    Task::factory()->create(['assigned_user_id' => $rep->id, 'title' => 'Today', 'due_at' => $this->now->copy()]);
    Task::factory()->create(['assigned_user_id' => $rep->id, 'title' => 'Next fortnight', 'due_at' => $this->now->copy()->addDays(14)]);

    expect(collect(calendarEvents($rep, ['view' => 'day']))->pluck('title')->all())->toBe(['Today'])
        ->and(collect(calendarEvents($rep, ['view' => 'week']))->pluck('title')->all())->toBe(['Today']);
});

it('opens the month around the date it is given, and survives a bad one', function () {
    $rep = calendarUser();

    $this->actingAs($rep)->get(route('company.calendar', ['view' => 'month', 'date' => '2026-02-14']))
        ->assertInertia(fn ($page) => $page->where('date', '2026-02-14')->where('from', '2026-01-26')->where('to', '2026-03-01'));

    $this->actingAs($rep)->get(route('company.calendar', ['view' => 'bogus', 'date' => 'not a date']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('view', 'day')->where('date', now()->toDateString()));
});

it('opens on the day, loading its week for the days above it', function () {
    $this->actingAs(calendarUser())->get(route('company.calendar', ['date' => '2026-02-12']))
        ->assertInertia(fn ($page) => $page->where('view', 'day')->where('from', '2026-02-09')->where('to', '2026-02-15'));
});

it('offers a join link only for a web address on a demo still to happen', function () {
    $rep = calendarUser();
    $lead = Lead::factory()->create(['assigned_user_id' => $rep->id]);
    $links = ['https://meet.example.test/room', 'javascript:alert(1)'];

    foreach ($links as $hour => $link) {
        Demo::factory()->create([
            'lead_id' => $lead->id, 'presenter_id' => $rep->id, 'status' => 'scheduled', 'meeting_platform' => 'google_meet',
            'meeting_link' => $link, 'duration_minutes' => 30, 'scheduled_at' => $this->now->copy()->addDay()->setTime(10 + $hour * 3, 0),
        ]);
    }

    $demos = collect(calendarEvents($rep))->where('kind', 'demo')->values();

    expect($demos->pluck('join_url')->all())->toBe(['https://meet.example.test/room', null])
        ->and($demos->first()['minutes'])->toBe(30);
});

it('traces how the overdue pile built up', function () {
    $rep = calendarUser();
    Task::factory()->create(['assigned_user_id' => $rep->id, 'status' => TaskStatus::Pending, 'due_at' => $this->now->copy()->subDays(3)]);

    $this->actingAs($rep)->get(route('company.calendar'))
        ->assertInertia(fn ($page) => $page->tap(fn ($loaded) => $loaded
            ->where('outlook.overdue_trend', [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1, 1, 1])));
});

it('keeps the same time the server recorded, with its own offset', function () {
    $rep = calendarUser();
    $lead = Lead::factory()->create(['assigned_user_id' => $rep->id]);
    Demo::factory()->create(['lead_id' => $lead->id, 'scheduled_at' => $this->now->copy()->addDay()->setTime(15, 30)]);

    $event = calendarEvents($rep)[0];

    expect(substr($event['at'], 11, 5))->toBe('15:30')
        ->and($event['all_day'])->toBeFalse();
});

it('shows the day a trial loses access, only to people who may see trials', function () {
    $reader = calendarUser(['view-tasks']);
    $sales = calendarUser(['view-tasks', 'view-trials']);

    $lead = Lead::factory()->create(['assigned_user_id' => $sales->id, 'company_name' => 'Grace Clinic']);
    Trial::factory()->create([
        'lead_id' => $lead->id,
        'assigned_user_id' => $sales->id,
        'status' => 'in_grace',
        'end_date' => $this->now->copy()->subDay(),
        'grace_ends_at' => $this->now->copy()->addDays(2),
    ]);

    expect(collect(calendarEvents($sales))->pluck('title')->all())->toContain('Trial access ends — Grace Clinic')
        ->and(collect(calendarEvents($reader))->pluck('title')->all())->not->toContain('Trial access ends — Grace Clinic');
});

it('shows the day a customer\'s grace period ends, only to people who may see renewals', function () {
    $reader = calendarUser(['view-tasks']);
    $sales = calendarUser(['view-tasks', 'view-renewals']);

    $customer = Organization::factory()->customer()->create(['assigned_user_id' => $sales->id, 'name' => 'Lapsing Dental']);
    CompanySubscription::create([
        'organization_id' => $customer->id,
        'status' => SubscriptionStatus::Active,
        'starts_at' => now()->subMonths(12),
        'ends_at' => $this->now->copy()->subDays(5),
        'grace_ends_at' => $this->now->copy()->addDays(2),
    ]);

    expect(collect(calendarEvents($sales))->pluck('title')->all())->toContain('Access ends — Lapsing Dental')
        ->and(collect(calendarEvents($reader))->pluck('title')->all())->not->toContain('Access ends — Lapsing Dental');
});
