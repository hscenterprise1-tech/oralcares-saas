<?php

use App\Models\CompanySubscription;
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

it('refuses the calendar to someone without the tasks permission', function () {
    $this->actingAs(calendarUser(['view-crm']))->get(route('company.calendar'))->assertForbidden();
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
        ->assertInertia(fn ($page) => $page->where('view', 'month')->where('date', now()->toDateString()));
});

it('keeps the same time the server recorded, with its own offset', function () {
    $rep = calendarUser();
    $lead = Lead::factory()->create(['assigned_user_id' => $rep->id]);
    Demo::factory()->create(['lead_id' => $lead->id, 'scheduled_at' => $this->now->copy()->addDay()->setTime(15, 30)]);

    $event = calendarEvents($rep)[0];

    expect(substr($event['at'], 11, 5))->toBe('15:30')
        ->and($event['all_day'])->toBeFalse();
});
