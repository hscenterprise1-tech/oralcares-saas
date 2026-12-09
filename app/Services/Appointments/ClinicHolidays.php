<?php

namespace App\Services\Appointments;

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicHoliday;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Whether a clinic is closed on a day, and why. One answer for the booking
 * check and the calendar, from two places: the dated rows kept here (named,
 * for one branch or all, once or every year) and the older date list in the
 * appointment settings, which closes every branch on those dates.
 *
 * A yearly holiday on 29 February is kept on 28 February in a year that has
 * no 29th, so it is never silently skipped.
 */
class ClinicHolidays
{
    public function __construct(protected AppointmentSettingsService $settings) {}

    /** The holiday's name when the branch is closed on that date, otherwise null. */
    public function on(Clinic $clinic, Branch $branch, CarbonInterface|string $date): ?string
    {
        $day = CarbonImmutable::parse($date)->startOfDay();

        return $this->between($clinic, $branch, $day, $day)[$day->toDateString()] ?? null;
    }

    /**
     * Closed dates in a range, each with its name.
     *
     * @return array<string, string>
     */
    public function between(Clinic $clinic, Branch $branch, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = CarbonImmutable::parse($from)->startOfDay();
        $to = CarbonImmutable::parse($to)->startOfDay();
        $closed = [];

        foreach ($this->settings->resolve($clinic)['holidays'] as $date) {
            if ($date >= $from->toDateString() && $date <= $to->toDateString()) {
                $closed[$date] = 'Holiday';
            }
        }

        $rows = ClinicHoliday::query()->where('clinic_id', $clinic->id)
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id))
            ->where(fn ($query) => $query->where('repeats_yearly', true)->orWhereBetween('holiday_date', [$from->toDateString(), $to->toDateString()]))
            ->get();

        foreach ($rows as $row) {
            foreach ($this->occurrences($row, $from, $to) as $date) {
                $closed[$date] = $row->name;
            }
        }

        return $closed;
    }

    /**
     * The dates a holiday falls on inside a range.
     *
     * @return list<string>
     */
    public function occurrences(ClinicHoliday $holiday, CarbonInterface $from, CarbonInterface $to): array
    {
        $first = CarbonImmutable::parse($holiday->holiday_date);

        if (! $holiday->repeats_yearly) {
            return $first->between($from, $to) ? [$first->toDateString()] : [];
        }

        $dates = [];
        for ($year = $from->year; $year <= $to->year; $year++) {
            if ($year < $first->year) {
                continue;
            }
            $day = $first->month === 2 && $first->day === 29 && ! CarbonImmutable::create($year, 1, 1)->isLeapYear() ? 28 : $first->day;
            $date = CarbonImmutable::create($year, $first->month, $day);
            if ($date->between($from, $to)) {
                $dates[] = $date->toDateString();
            }
        }

        return $dates;
    }
}
