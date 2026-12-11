<?php

namespace App\Services\Staff;

use App\Models\Clinic;
use App\Models\Leave;
use App\Support\ClinicClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * How much leave each person has left this year.
 *
 * The clinic says how many days of a kind a person gets in a year
 * (`staff_config.leave_days`); approved leave of that kind inside the year is
 * taken off it. A kind with no number set has no limit and no balance. Going
 * over is shown, never blocked: the owner decides.
 */
class LeaveBalance
{
    /**
     * @return array<string, int> leave type => days a year
     */
    public function allowance(Clinic $clinic): array
    {
        $days = (array) ($clinic->staff_config['leave_days'] ?? []);

        return collect(config('clinic_staff.leave_types'))
            ->keys()
            ->filter(fn (string $type) => (int) ($days[$type] ?? 0) > 0)
            ->mapWithKeys(fn (string $type) => [$type => (int) $days[$type]])
            ->all();
    }

    /**
     * @param  array<string, int|string|null>  $days
     */
    public function saveAllowance(Clinic $clinic, array $days): void
    {
        $clinic->update(['staff_config' => array_merge((array) $clinic->staff_config, [
            'leave_days' => array_filter(array_map('intval', $days)),
        ])]);
    }

    /**
     * @param  Collection<int, int>  $employeeIds
     * @return array<int, list<array{type: string, label: string, allowed: int, used: int, left: int}>>
     */
    public function forEmployees(Clinic $clinic, Collection $employeeIds): array
    {
        $allowance = $this->allowance($clinic);
        if ($allowance === [] || $employeeIds->isEmpty()) {
            return [];
        }

        $from = ClinicClock::today()->startOfYear()->toDateString();
        $to = ClinicClock::today()->endOfYear()->toDateString();
        $used = [];

        Leave::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('leave_type', array_keys($allowance))
            ->where('status', Leave::APPROVED)
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->get(['employee_id', 'leave_type', 'start_date', 'end_date'])
            ->each(function (Leave $leave) use (&$used, $from, $to) {
                // Only the days that fall inside this year.
                $start = max($leave->start_date->toDateString(), $from);
                $end = min($leave->end_date->toDateString(), $to);
                $days = (int) Carbon::parse($start)->diffInDays(Carbon::parse($end)) + 1;
                $used[$leave->employee_id][$leave->leave_type] = ($used[$leave->employee_id][$leave->leave_type] ?? 0) + $days;
            });

        return $employeeIds->mapWithKeys(fn (int $id) => [$id => collect($allowance)->map(fn (int $allowed, string $type) => [
            'type' => $type,
            'label' => config("clinic_staff.leave_types.{$type}"),
            'allowed' => $allowed,
            'used' => $used[$id][$type] ?? 0,
            'left' => $allowed - ($used[$id][$type] ?? 0),
        ])->values()->all()])->all();
    }
}
