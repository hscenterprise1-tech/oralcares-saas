<?php

declare(strict_types=1);

namespace App\Services\Dashboard\RoleHome;

use App\Models\CompanyEmployee;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use App\Support\Company\HomePeriod;
use App\Support\CrmScope;
use App\Support\PeopleScope;
use App\TaskStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * A role's home page: a row of figures, some short worklists and the plain notes for what the application cannot say.
 *
 * Every block carries the permission it is read under. The server builds a block only when the viewer holds it, so a
 * block they may not see is absent from the payload, not hidden by the browser. Each figure is read from the service or
 * query the page behind it uses, so the number on the card is the number on the page it opens.
 *
 * `build()` is what is true right now. The period sections (`flow`, `personal`, `team`) and `queues` are separate so the
 * page can show the first row at once and fill these in after; each returns null when this viewer has none of it.
 *
 * - `flow`: what happened in the chosen period, across the part of the company this viewer may see.
 * - `personal`: the viewer's own work, from records that carry their own user or employee id and nobody else's. Nothing
 *   here reads an id from the request, so there is no way to ask for another person's figures.
 * - `team`: per-person figures, only for someone who manages those people (their direct reports) or holds the permission
 *   that makes the whole group theirs to manage.
 * - `queues`: what is waiting on this person to act.
 */
abstract class RoleHomeDashboard
{
    /** Rows in a worklist: a glance, not the page it links to. */
    protected const WORKLIST = 6;

    /** People listed in a team table. */
    protected const TEAM_ROWS = 8;

    /**
     * @return array{key: string, title: string, intro: string, stats: list<array<string, mixed>>, panels: list<array<string, mixed>>, notes: list<array{key: string, label: string, reason: string}>}
     */
    abstract public function build(User $user): array;

    /** @return array{title: string, intro: string, stats: list<array<string, mixed>>, notes: list<array{key: string, label: string, reason: string}>}|null */
    public function flow(User $user, HomePeriod $period): ?array
    {
        return null;
    }

    /** @return array{title: string, intro: string, stats: list<array<string, mixed>>, notes: list<array{key: string, label: string, reason: string}>}|null */
    public function personal(User $user, HomePeriod $period): ?array
    {
        return null;
    }

    /** @return array{title: string, intro: string, scope: string, columns: list<string>, rows: list<array<string, mixed>>, empty: string}|null */
    public function team(User $user, HomePeriod $period): ?array
    {
        return null;
    }

    /** @return list<array<string, mixed>> */
    public function queues(User $user): array
    {
        return array_values(array_filter([$this->taskQueue($user)]));
    }

    protected function can(User $user, string $permission): bool
    {
        return Gate::forUser($user)->allows($permission);
    }

    /**
     * Whether this viewer's account scope reaches every customer.
     *
     * A count of the whole book is only for someone who may see the whole book; a person-scoped viewer is sent to the
     * pages that are already narrowed to their accounts instead of being handed a figure about customers they cannot open.
     */
    protected function seesWholeBook(User $user): bool
    {
        return CrmScope::level($user) === CrmScope::LEVEL_ALL || CrmScope::seesEveryCustomer($user);
    }

    protected function employeeOf(User $user): ?CompanyEmployee
    {
        return PeopleScope::employeeFor($user);
    }

    /**
     * The people this viewer manages, or null when they manage nobody and hold nothing that makes a group theirs.
     *
     * A person who is someone's manager on record has those direct reports. `$wholeGroup` is the home's own rule for who
     * may see the whole group (the permission that makes it their job); it is asked only when they have no reports, so
     * a manager of a small team still sees that team, not everyone.
     *
     * @return array{scope: string, ids: Collection<int, int>}|null
     */
    protected function teamOf(User $user, bool $wholeGroup, string $wholeLabel): ?array
    {
        $employee = $this->employeeOf($user);
        $reports = $employee?->directReports()->pluck('id') ?? collect();

        if ($reports->isNotEmpty()) {
            return ['scope' => 'Your direct reports', 'ids' => $reports->map(fn ($id) => (int) $id)->values()];
        }

        return $wholeGroup ? ['scope' => $wholeLabel, 'ids' => collect()] : null;
    }

    /**
     * Your own open tasks, for someone who can open My Work (the page they live on).
     *
     * @return array<string, mixed>|null
     */
    protected function taskQueue(User $user): ?array
    {
        if (! Gate::forUser($user)->allows('viewAny', Lead::class)) {
            return null;
        }

        $tasks = Task::query()
            ->where('assigned_user_id', $user->id)
            ->where('status', TaskStatus::Pending)
            ->orderByRaw('due_at is null')
            ->orderBy('due_at');

        return $this->panel(
            'my_tasks',
            'Your tasks',
            'Tasks assigned to you that are not done, soonest due first.',
            (clone $tasks)->count(),
            'You have no open task.',
            $tasks->limit(self::WORKLIST)->get()->map(fn (Task $task) => [
                'title' => $task->title,
                'detail' => $task->description ? mb_strimwidth((string) $task->description, 0, 80, '…') : null,
                'meta' => $task->due_at ? ($task->due_at->isBefore(now()->startOfDay()) ? 'Overdue · ' : '').$task->due_at->format('d M') : 'No due date',
                'href' => route('company.crm.my-workspace'),
            ])->values()->all(),
            route('company.crm.my-workspace'),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $stats
     * @param  list<array{key: string, label: string, reason: string}>  $notes
     * @return array{title: string, intro: string, stats: list<array<string, mixed>>, notes: list<array{key: string, label: string, reason: string}>}|null
     */
    protected function section(string $title, string $intro, array $stats, array $notes = []): ?array
    {
        return $stats === [] && $notes === [] ? null : ['title' => $title, 'intro' => $intro, 'stats' => $stats, 'notes' => $notes];
    }

    /**
     * @param  list<string>  $columns
     * @param  list<array{title: string, detail?: ?string, href?: ?string, values: list<int|string>}>  $rows
     * @return array{title: string, intro: string, scope: string, columns: list<string>, rows: list<array<string, mixed>>, empty: string}
     */
    protected function teamTable(string $title, string $intro, string $scope, array $columns, array $rows, string $empty): array
    {
        return ['title' => $title, 'intro' => $intro, 'scope' => $scope, 'columns' => $columns, 'rows' => $rows, 'empty' => $empty];
    }

    /**
     * @param  'good'|'watch'|'bad'|'neutral'  $tone
     * @return array<string, mixed>
     */
    protected function stat(string $key, string $label, int|float|string $value, ?string $hint = null, ?string $href = null, string $tone = 'neutral'): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'hint' => $hint, 'href' => $href, 'tone' => $tone];
    }

    /**
     * @param  list<array{title: string, detail?: ?string, meta?: ?string, href?: ?string}>  $rows
     * @return array<string, mixed>
     */
    protected function panel(string $key, string $title, string $description, int $count, string $empty, array $rows, ?string $href = null): array
    {
        return ['key' => $key, 'title' => $title, 'description' => $description, 'count' => $count, 'empty' => $empty, 'rows' => $rows, 'href' => $href];
    }

    /** @return array{key: string, label: string, reason: string} */
    protected function note(string $key, string $label, string $reason): array
    {
        return ['key' => $key, 'label' => $label, 'reason' => $reason];
    }

    /** The middle value of a list of whole numbers, or null for an empty list. */
    protected function median(Collection $values): ?int
    {
        $sorted = $values->sort()->values();

        if ($sorted->isEmpty()) {
            return null;
        }

        $middle = intdiv($sorted->count(), 2);

        return $sorted->count() % 2 === 1 ? (int) $sorted[$middle] : (int) round(($sorted[$middle - 1] + $sorted[$middle]) / 2);
    }

    protected function duration(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' min';
        }

        $hours = intdiv($minutes, 60);

        return $hours < 48 ? $hours.' h '.($minutes % 60).' min' : round($hours / 24, 1).' days';
    }
}
