<?php

namespace App\Services\Calendar;

use App\Models\CompanySubscription;
use App\Models\Demo;
use App\Models\Task;
use App\Models\Trial;
use App\Models\User;
use App\Support\CrmScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * One calendar over the things that have a date: demos, tasks and follow-ups,
 * trial endings and subscription renewals.
 *
 * It reads each source through the same scope the rest of the portal uses, so a
 * rep sees their own work and a manager sees the team's, never more than the
 * page they would open anyway. Renewals and trials appear only to people who
 * may see those lists. Nothing here is stored: it is a view over rows that
 * already exist, which is why it cannot drift from them.
 */
class CompanyCalendarService
{
    /** Per source, so one busy month cannot crowd out the rest. */
    private const LIMIT = 300;

    /**
     * @return array{events: list<array<string, mixed>>, truncated: bool}
     */
    public function events(User $user, CarbonInterface $from, CarbonInterface $to): array
    {
        $events = collect()
            ->merge($this->demos($user, $from, $to))
            ->merge($this->tasks($user, $from, $to))
            ->merge(Gate::forUser($user)->allows('view-trials') ? $this->trials($user, $from, $to) : [])
            ->merge(Gate::forUser($user)->allows('view-renewals') ? $this->renewals($user, $from, $to) : []);

        return [
            'events' => $events->sortBy('at')->values()->all(),
            'truncated' => $events->groupBy('kind')->contains(fn (Collection $group) => $group->count() >= self::LIMIT),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function demos(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CrmScope::demos($user)
            ->with('lead:id,company_name')
            ->whereBetween('scheduled_at', [$from, $to])
            ->orderBy('scheduled_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Demo $demo) => [
                'id' => "demo-{$demo->id}",
                'kind' => 'demo',
                'title' => 'Demo — '.($demo->lead?->company_name ?? 'Lead'),
                'detail' => $this->label($demo->status),
                'at' => $demo->scheduled_at->toIso8601String(),
                'all_day' => false,
                'href' => route('company.crm.demos.show', $demo),
                'done' => in_array($this->value($demo->status), ['completed', 'cancelled', 'no_show'], true),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function tasks(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CrmScope::tasks($user)
            ->whereBetween('due_at', [$from, $to])
            ->where('status', '!=', 'cancelled')
            ->orderBy('due_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Task $task) => [
                'id' => "task-{$task->id}",
                'kind' => $this->value($task->type) === 'follow_up' ? 'follow_up' : 'task',
                'title' => $task->title,
                'detail' => $this->label($task->priority),
                'at' => $task->due_at->toIso8601String(),
                'all_day' => false,
                'href' => route('company.crm.my-workspace'),
                'done' => $this->value($task->status) === 'completed',
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function trials(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CrmScope::trials($user)
            ->with('lead:id,company_name')
            ->whereBetween('end_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('end_date')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (Trial $trial) => [
                'id' => "trial-{$trial->id}",
                'kind' => 'trial',
                'title' => 'Trial ends — '.($trial->lead?->company_name ?? 'Trial'),
                'detail' => $this->label($trial->status),
                'at' => $trial->end_date->startOfDay()->toIso8601String(),
                'all_day' => true,
                'href' => route('company.crm.trials.show', $trial),
                'done' => false,
            ]);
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
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (CompanySubscription $subscription) => [
                'id' => "renewal-{$subscription->id}",
                'kind' => 'renewal',
                'title' => 'Renews — '.($subscription->organization?->name ?? 'Customer'),
                'detail' => $subscription->plan?->name,
                'at' => $subscription->ends_at->startOfDay()->toIso8601String(),
                'all_day' => true,
                'href' => $subscription->organization_id
                    ? route('company.customer-success.accounts.show', ['organization' => $subscription->organization_id, 'tab' => 'contract'])
                    : route('company.customer-success.renewals.index'),
                'done' => false,
            ]);
    }

    private function value(mixed $enum): string
    {
        return $enum instanceof \BackedEnum ? (string) $enum->value : (string) $enum;
    }

    private function label(mixed $enum): ?string
    {
        $value = $this->value($enum);

        return $value === '' ? null : str($value)->replace('_', ' ')->headline()->toString();
    }
}
