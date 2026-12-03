<?php

namespace App\Services\Calendar;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What is wrong with the plan: work set on a day the company is closed, given to
 * someone who is away, or two demos wanting the same presenter at once.
 *
 * It reads only the entries already on the reader's calendar, so a warning can
 * never mention a leave or a demo the reader may not see.
 */
class CalendarClashes
{
    /** Entries that need a person working on the day. */
    private const NEEDS_SOMEONE = ['demo', 'task', 'follow_up', 'ticket', 'campaign'];

    private const DEFAULT_DEMO_MINUTES = 60;

    /**
     * @param  Collection<int, array<string, mixed>>  $events
     * @param  list<int>  $weeklyOff  Days of the week (0 = Sunday) marked as off.
     * @return Collection<int, array<string, mixed>>
     */
    public function mark(Collection $events, array $weeklyOff): Collection
    {
        $holidays = $events
            ->filter(fn (array $event) => $event['kind'] === 'holiday' && $event['flag'] !== 'optional')
            ->mapWithKeys(fn (array $event) => [$this->day($event) => $event['title']]);

        /* Only approved leave counts; a request still waiting may be refused. */
        $away = $events
            ->filter(fn (array $event) => $event['kind'] === 'leave' && $event['flag'] === null && $event['owner'])
            ->mapWithKeys(fn (array $event) => [$event['owner']['id'].'|'.$this->day($event) => true]);

        $demos = $events->filter(fn (array $event) => $event['kind'] === 'demo' && ! $event['done'] && $event['owner']);

        return $events->map(function (array $event) use ($holidays, $away, $demos, $weeklyOff) {
            if ($event['done'] || $event['happened'] || ! in_array($event['kind'], self::NEEDS_SOMEONE, true)) {
                return $event;
            }

            $day = $this->day($event);
            $warnings = [];

            if ($holidays->has($day)) {
                $warnings[] = "Company holiday: {$holidays[$day]}";
            } elseif (in_array(CarbonImmutable::parse($day)->dayOfWeek, $weeklyOff, true)) {
                $warnings[] = 'Falls on a weekly off';
            }

            if ($event['owner'] && $away->has($event['owner']['id'].'|'.$day)) {
                $warnings[] = "{$event['owner']['name']} is on leave";
            }

            if ($event['kind'] === 'demo' && $event['owner'] && $demos->contains(fn (array $other) => $this->overlap($event, $other))) {
                $warnings[] = "{$event['owner']['name']} has another demo at this time";
            }

            return [...$event, 'warnings' => $warnings];
        });
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function day(array $event): string
    {
        return substr($event['at'], 0, 10);
    }

    /**
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $second
     */
    private function overlap(array $first, array $second): bool
    {
        if ($first['id'] === $second['id'] || $first['owner']['id'] !== $second['owner']['id']) {
            return false;
        }

        [$a, $b] = [CarbonImmutable::parse($first['at']), CarbonImmutable::parse($second['at'])];

        return $a->lt($b->addMinutes($second['minutes'] ?? self::DEFAULT_DEMO_MINUTES))
            && $b->lt($a->addMinutes($first['minutes'] ?? self::DEFAULT_DEMO_MINUTES));
    }
}
