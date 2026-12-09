<?php

namespace App\Services\People;

use App\DemoStatus;
use App\LeadStatus;
use App\Models\CompanyEmployee;
use App\Models\CompanyGoal;
use App\Models\CompanySupportTicket;
use App\Models\CompanyWorkItem;
use App\Models\Demo;
use App\Models\Lead;
use Carbon\CarbonImmutable;

/**
 * How far a counted goal has got, read from the work itself every time it is
 * shown, so nobody has to type a percentage and a reversed record counts back.
 */
class GoalProgressService
{
    /** @var array<string, string> what can be counted, as the form names it */
    public const METRICS = [
        'deals_won' => 'Deals won',
        'sales_value' => 'Booked ARR (₹ a year)',
        'demos_done' => 'Demos completed',
        'tasks_done' => 'Tasks finished',
        'tickets_resolved' => 'Support tickets resolved',
    ];

    /**
     * What has been done between the goal's first day and its due date, both in
     * India's calendar. Null for a goal that is tracked by hand.
     */
    public function achieved(CompanyGoal $goal): ?float
    {
        $employee = $goal->employee;

        if ($goal->metric === null || $employee === null) {
            return null;
        }

        $day = fn ($date) => CarbonImmutable::parse($date->toDateString(), CompanyEmployee::DEFAULT_TIMEZONE);
        $window = [
            $day($goal->starts_on ?? $goal->created_at)->startOfDay()->setTimezone(config('app.timezone')),
            $goal->due_on !== null ? $day($goal->due_on)->endOfDay()->setTimezone(config('app.timezone')) : CarbonImmutable::now()->endOfDay(),
        ];

        $won = fn () => Lead::query()->where('assigned_user_id', $employee->user_id)
            ->where('status', LeadStatus::Won)->whereBetween('stage_entered_at', $window);

        return (float) match ($goal->metric) {
            'deals_won' => $won()->count(),
            'sales_value' => $won()->sum(Lead::annualValueExpression()),
            'demos_done' => Demo::query()->where('presenter_id', $employee->user_id)
                ->where('status', DemoStatus::Completed)->whereBetween('scheduled_at', $window)->count(),
            'tasks_done' => CompanyWorkItem::query()->where('assignee_id', $employee->id)
                ->whereBetween('done_at', $window)->count(),
            'tickets_resolved' => CompanySupportTicket::query()->where('assigned_to', $employee->id)
                ->whereBetween('resolved_at', $window)->count(),
            default => 0,
        };
    }

    /** The percentage to show: counted where the goal says what to count, otherwise as entered. */
    public function percent(CompanyGoal $goal, ?float $achieved): int
    {
        if ($achieved === null || ! $goal->target) {
            return $goal->progress;
        }

        return (int) min(100, floor($achieved / $goal->target * 100));
    }
}
