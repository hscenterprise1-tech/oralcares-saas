<?php

namespace App\Services\Calendar;

use App\Models\CompanySubscription;
use App\Models\Demo;
use App\Models\Lead;
use App\Models\Task;
use App\Models\Trial;
use App\Models\User;
use App\Services\People\WorkingCalendarService;
use App\Support\CrmScope;
use App\TaskStatus;
use App\TrialStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * One calendar over the things that have a date.
 *
 * Demos, tasks, follow-ups, trial endings and renewals are the working day, and
 * the dashboard's agenda reads just those. The calendar page asks for
 * everything, which adds trial starts, holidays, leave and joinings
 * (`PeopleCalendarEvents`), the rest of the business
 * (`BusinessCalendarEvents`) and a warning wherever the plan cannot work
 * (`CalendarClashes`).
 *
 * It reads each source through the same scope the rest of the portal uses, so a
 * rep sees their own work and a manager sees the team's, never more than the
 * page they would open anyway. Nothing here is stored: it is a view over rows
 * that already exist, which is why it cannot drift from them.
 */
class CompanyCalendarService
{
    /** How far back an unfinished item still counts as needing attention. */
    public const OVERDUE_DAYS = 90;

    /** How far ahead "coming up" looks. */
    public const UPCOMING_DAYS = 7;

    private const OUTLOOK_ROWS = 20;

    /** Days shown in the line that traces how the overdue pile built up. */
    private const TREND_DAYS = 14;

    public function __construct(
        protected PeopleCalendarEvents $people,
        protected BusinessCalendarEvents $business,
        protected CalendarClashes $clashes,
        protected WorkingCalendarService $workingCalendar,
    ) {}

    /**
     * @return array{events: list<array<string, mixed>>, truncated: bool}
     */
    public function events(User $user, CarbonInterface $from, CarbonInterface $to, bool $everything = false): array
    {
        /* Holidays lead, so they head their day among the other all-day entries. */
        $events = collect()
            ->merge($everything ? $this->people->between($user, $from, $to) : [])
            ->merge($this->demos($user, $from, $to))
            ->merge($this->tasks($user, $from, $to))
            ->merge(Gate::forUser($user)->allows('view-trials') ? $this->trials($user, $from, $to, 'end_date') : [])
            ->merge($everything && Gate::forUser($user)->allows('view-trials') ? $this->trials($user, $from, $to, 'start_date') : [])
            ->merge($everything && Gate::forUser($user)->allows('view-trials') ? $this->trials($user, $from, $to, 'grace_ends_at') : [])
            ->merge(Gate::forUser($user)->allows('view-renewals') ? $this->renewals($user, $from, $to) : [])
            ->merge(Gate::forUser($user)->allows('view-renewals') ? $this->graceEnds($user, $from, $to) : [])
            ->merge($everything ? $this->business->between($user, $from, $to) : []);

        $truncated = $events->groupBy('kind')->contains(fn (Collection $group) => $group->count() >= CalendarEvent::LIMIT);

        if ($everything) {
            $events = $this->clashes->mark($events, $this->weeklyOff());
        }

        return [
            'events' => $events->sortBy('at')->values()->all(),
            'truncated' => $truncated,
        ];
    }

    /**
     * What is slipping and what is next, whichever month is on screen.
     *
     * @return array{overdue: list<array<string, mixed>>, overdue_count: int, overdue_trend: list<int>, upcoming: list<array<string, mixed>>, upcoming_count: int}
     */
    public function outlook(User $user): array
    {
        $today = CarbonImmutable::today();

        $overdue = collect($this->events($user, $today->subDays(self::OVERDUE_DAYS), CarbonImmutable::now(), true)['events'])
            ->where('flag', 'overdue')
            ->reverse()
            ->values();

        $upcoming = collect($this->events($user, $today, $today->addDays(self::UPCOMING_DAYS)->endOfDay(), true)['events'])
            ->reject(fn (array $event) => $event['done'] || $event['happened'] || $event['flag'] === 'overdue')
            ->values();

        return [
            'overdue' => $overdue->take(self::OUTLOOK_ROWS)->all(),
            'overdue_count' => $overdue->count(),
            /* Of what is overdue now, how much was already due by each recent day. */
            'overdue_trend' => collect(range(self::TREND_DAYS - 1, 0))
                ->map(fn (int $ago) => $overdue->filter(fn (array $event) => substr($event['at'], 0, 10) <= $today->subDays($ago)->toDateString())->count())
                ->all(),
            'upcoming' => $upcoming->take(self::OUTLOOK_ROWS)->all(),
            'upcoming_count' => $upcoming->count(),
        ];
    }

    /**
     * The kinds of entry this user's calendar can hold, whether or not any fall
     * in the period on screen.
     *
     * @return list<string>
     */
    public function kinds(User $user): array
    {
        return array_values(array_filter([
            ...$this->people->kinds($user),
            'demo',
            'task',
            'follow_up',
            Gate::forUser($user)->allows('view-trials') ? 'trial' : null,
            Gate::forUser($user)->allows('view-renewals') ? 'renewal' : null,
            ...$this->business->kinds($user),
        ]));
    }

    /**
     * Days of the week somebody has marked as off; an unset week assumes nothing.
     *
     * @return list<int>
     */
    public function weeklyOff(): array
    {
        return collect($this->workingCalendar->weeklyPattern())
            /* Strictly false: an unset day is null, which `where()` would read as off. */
            ->whereStrict('is_working', false)
            ->pluck('day_of_week')
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function demos(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CrmScope::demos($user)
            ->with(['lead:id,company_name', 'presenter:id,name'])
            ->whereBetween('scheduled_at', [$from, $to])
            ->orderBy('scheduled_at')
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(function (Demo $demo) {
                $done = in_array(CalendarEvent::value($demo->status), ['completed', 'cancelled', 'no_show'], true);

                return CalendarEvent::make(
                    id: "demo-{$demo->id}",
                    kind: 'demo',
                    title: 'Demo — '.($demo->lead?->company_name ?? 'Lead'),
                    at: $demo->scheduled_at,
                    allDay: false,
                    href: route('company.crm.demos.show', $demo),
                    detail: CalendarEvent::label($demo->status),
                    facts: [
                        CalendarEvent::label($demo->status),
                        $demo->presenter ? "Presented by {$demo->presenter->name}" : 'No presenter',
                        $demo->duration_minutes ? "{$demo->duration_minutes} minutes" : null,
                    ],
                    notes: $demo->notes,
                    owner: $demo->presenter,
                    done: $done,
                    minutes: $demo->duration_minutes,
                    joinUrl: ! $done && $demo->isRemote() ? $demo->meeting_link : null,
                );
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function tasks(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $tasks = CrmScope::tasks($user)
            ->with('assignedUser:id,name')
            ->whereBetween('due_at', [$from, $to])
            ->where('status', '!=', TaskStatus::Cancelled->value)
            ->orderBy('due_at')
            ->limit(CalendarEvent::LIMIT)
            ->get();

        $mayOpenCrm = Gate::forUser($user)->allows('viewAny', Lead::class);
        $clinics = $mayOpenCrm ? $this->leadNames($user, $tasks) : collect();
        $closes = $this->completableBy($user);

        return $tasks->map(function (Task $task) use ($clinics, $mayOpenCrm, $closes) {
            $type = CalendarEvent::value($task->type);
            /* A task due at midnight was given a day, not a time. */
            $allDay = $task->due_at->format('H:i') === '00:00';
            $done = $task->status === TaskStatus::Completed;
            $late = $allDay ? $task->due_at->toDateString() < now()->toDateString() : $task->due_at->isPast();

            return CalendarEvent::make(
                id: "task-{$task->id}",
                kind: $type === 'follow_up' ? 'follow_up' : 'task',
                title: $task->title,
                at: $task->due_at,
                allDay: $allDay,
                href: $mayOpenCrm ? route('company.crm.my-workspace') : null,
                detail: CalendarEvent::label($task->priority),
                facts: [
                    $this->isAboutLead($task) ? $clinics->get($task->taskable_id) : null,
                    $task->priority ? CalendarEvent::label($task->priority).' priority' : null,
                    $task->assignedUser ? "Assigned to {$task->assignedUser->name}" : 'Not assigned',
                ],
                notes: $task->description,
                owner: $task->assignedUser,
                flag: ! $done && $late ? 'overdue' : null,
                completeUrl: ! $done && $closes($task) ? route('company.crm.tasks.complete', $task) : null,
                done: $done,
            );
        });
    }

    /**
     * Whether a task gets a "Mark done" button. A narrower reading of
     * `TaskPolicy::update`, so a list of tasks costs no query per row; the route
     * authorizes with the policy itself.
     *
     * @return \Closure(Task): bool
     */
    private function completableBy(User $user): \Closure
    {
        if ($user->isMasterAdmin()) {
            return fn (Task $task) => true;
        }

        $tenant = (int) $user->resolveOrganizationId();
        $manages = CrmScope::isManager($user) && Gate::forUser($user)->allows('viewAny', Task::class);

        return fn (Task $task) => $tenant && (int) $task->organization_id === $tenant
            && ($manages || (int) $task->assigned_user_id === (int) $user->id || (int) $task->creator_id === (int) $user->id);
    }

    /**
     * The clinic behind each task, only for leads this user may read.
     *
     * @param  Collection<int, Task>  $tasks
     * @return Collection<int, string>
     */
    private function leadNames(User $user, Collection $tasks): Collection
    {
        $ids = $tasks->filter(fn (Task $task) => $this->isAboutLead($task))->pluck('taskable_id')->unique()->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return CrmScope::leads($user)->whereKey($ids->all())->pluck('company_name', 'id');
    }

    /** Older rows hold the class name where newer ones hold its alias. */
    private function isAboutLead(Task $task): bool
    {
        return in_array($task->taskable_type, [(new Lead)->getMorphClass(), Lead::class], true);
    }

    /**
     * @param  'start_date'|'end_date'|'grace_ends_at'  $column
     * @return Collection<int, array<string, mixed>>
     */
    private function trials(User $user, CarbonInterface $from, CarbonInterface $to, string $column): Collection
    {
        /* Where the trial's access finally stops: still on screen only while the trial is unresolved. */
        $graceEnding = $column === 'grace_ends_at';
        $starting = $column === 'start_date';
        $label = $graceEnding ? 'Trial access ends — ' : ($starting ? 'Trial starts — ' : 'Trial ends — ');

        $query = CrmScope::trials($user)->with(['lead:id,company_name', 'assignedUser:id,name']);

        if ($graceEnding) {
            $query->whereIn('status', [TrialStatus::Active->value, TrialStatus::EndingSoon->value, TrialStatus::Extended->value, TrialStatus::InGrace->value, TrialStatus::Expired->value])
                ->whereBetween($column, [$from->toDateString().' 00:00:00', $to->toDateString().' 23:59:59']);
        } else {
            $query->whereBetween($column, [$from->toDateString(), $to->toDateString()]);
        }

        return $query
            ->orderBy($column)
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(fn (Trial $trial) => CalendarEvent::make(
                id: ($graceEnding ? 'trial-grace-' : ($starting ? 'trial-start-' : 'trial-')).$trial->id,
                kind: 'trial',
                title: $label.($trial->lead?->company_name ?? 'Trial'),
                at: $trial->{$column},
                href: route('company.crm.trials.show', $trial),
                detail: CalendarEvent::label($trial->status),
                facts: [
                    CalendarEvent::label($trial->status),
                    $trial->assignedUser ? "Owner: {$trial->assignedUser->name}" : null,
                ],
                owner: $trial->assignedUser,
            ));
    }

    /**
     * The day a customer's grace period runs out and access stops, for contracts that are still unpaid.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function graceEnds(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CrmScope::subscriptions($user)
            ->with(['organization:id,name', 'plan:id,name'])
            ->whereIn('status', ['active', 'suspended', 'expired'])
            ->whereNull('canceled_at')
            ->whereBetween('grace_ends_at', [$from, $to])
            ->orderBy('grace_ends_at')
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(fn (CompanySubscription $subscription) => CalendarEvent::make(
                id: "grace-{$subscription->id}",
                kind: 'renewal',
                title: 'Access ends — '.($subscription->organization?->name ?? 'Customer'),
                at: $subscription->grace_ends_at,
                href: $subscription->organization_id
                    ? route('company.customer-success.accounts.show', ['organization' => $subscription->organization_id, 'tab' => 'contract'])
                    : route('company.customer-success.renewals.index'),
                detail: $subscription->plan?->name,
                facts: [$subscription->plan?->name, 'Grace period ends'],
                flag: $subscription->grace_ends_at->isPast() ? 'overdue' : null,
            ));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function renewals(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CrmScope::subscriptions($user)
            ->with(['organization:id,name', 'plan:id,name'])
            ->where('status', 'active')
            ->whereNull('canceled_at')
            ->whereBetween('ends_at', [$from, $to])
            ->orderBy('ends_at')
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(fn (CompanySubscription $subscription) => CalendarEvent::make(
                id: "renewal-{$subscription->id}",
                kind: 'renewal',
                title: 'Renews — '.($subscription->organization?->name ?? 'Customer'),
                at: $subscription->ends_at,
                href: $subscription->organization_id
                    ? route('company.customer-success.accounts.show', ['organization' => $subscription->organization_id, 'tab' => 'contract'])
                    : route('company.customer-success.renewals.index'),
                detail: $subscription->plan?->name,
                facts: [$subscription->plan?->name],
                flag: $subscription->ends_at->isPast() ? 'overdue' : null,
            ));
    }
}
