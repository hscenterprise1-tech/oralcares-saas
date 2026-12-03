<?php

namespace App\Services\Calendar;

use App\EmploymentStatus;
use App\LeaveRequestStatus;
use App\Models\CompanyEmployee;
use App\Models\CompanyHoliday;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyLeaveRequestDay;
use App\Models\User;
use App\Support\PeopleScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * The days that belong to people: company holidays, staff leave and joining
 * anniversaries.
 *
 * A holiday closes the company, so everyone who can open the calendar sees it.
 * Leave follows `PeopleScope` exactly as the leave page does, and the reason
 * somebody gave for it stays on that page.
 */
class PeopleCalendarEvents
{
    /**
     * @return list<string>
     */
    public function kinds(User $user): array
    {
        return array_values(array_filter([
            'holiday',
            Gate::forUser($user)->allows('view-leave') || PeopleScope::employeeFor($user) ? 'leave' : null,
            Gate::forUser($user)->allows('view-employees') ? 'people' : null,
        ]));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function between(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return collect()
            ->merge($this->holidays($user, $from, $to))
            ->merge($this->leave($user, $from, $to))
            ->merge(Gate::forUser($user)->allows('view-employees') ? $this->joinings($from, $to) : []);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function holidays(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $mayOpen = Gate::forUser($user)->allows('view-attendance');

        return CompanyHoliday::query()
            ->whereDate('holiday_date', '>=', $from->toDateString())
            ->whereDate('holiday_date', '<=', $to->toDateString())
            ->orderBy('holiday_date')
            ->limit(CalendarEvent::LIMIT)
            ->get()
            ->map(fn (CompanyHoliday $holiday) => CalendarEvent::make(
                id: "holiday-{$holiday->id}",
                kind: 'holiday',
                title: $holiday->name,
                at: $holiday->holiday_date,
                href: $mayOpen ? route('company.people.working-calendar.index', ['year' => $holiday->holiday_date->year]) : null,
                detail: $holiday->is_optional ? 'Optional holiday' : 'Company holiday',
                facts: [$holiday->is_optional ? 'Optional holiday' : 'Company closed'],
                notes: $holiday->description,
                flag: $holiday->is_optional ? 'optional' : null,
            ));
    }

    /**
     * One entry for each day off, so a week's leave shows on all of its days.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function leave(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $query = CompanyLeaveRequest::query()
            ->with(['employee.user:id,name', 'leaveType:id,name', 'days'])
            ->whereIn('status', [LeaveRequestStatus::Approved->value, LeaveRequestStatus::Pending->value])
            ->whereDate('start_date', '<=', $to->toDateString())
            ->whereDate('end_date', '>=', $from->toDateString())
            ->orderBy('start_date')
            ->limit(CalendarEvent::LIMIT);

        PeopleScope::restrict($query, $user, 'view-leave');

        [$first, $last] = [$from->toDateString(), $to->toDateString()];

        return $query->get()->flatMap(fn (CompanyLeaveRequest $leave) => $leave->days
            ->filter(fn (CompanyLeaveRequestDay $day) => $day->leave_date->toDateString() >= $first && $day->leave_date->toDateString() <= $last)
            ->map(function (CompanyLeaveRequestDay $day) use ($leave) {
                $name = $leave->employee?->user?->name ?? $leave->employee?->employee_code ?? 'Staff member';
                $portion = CalendarEvent::label($day->portion);

                return CalendarEvent::make(
                    id: "leave-{$day->id}",
                    kind: 'leave',
                    title: "{$name} on leave",
                    at: $day->leave_date,
                    href: route('company.people.leave.index'),
                    detail: $leave->leaveType?->name,
                    facts: [
                        $leave->leaveType?->name,
                        $day->hours ? "{$portion} ({$day->hours} hours)" : $portion,
                    ],
                    owner: $leave->employee?->user,
                    flag: $leave->status === LeaveRequestStatus::Pending ? 'waiting' : null,
                );
            }));
    }

    /**
     * The day somebody joins, and the same day in each year after it.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function joinings(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return CompanyEmployee::query()
            ->with('user:id,name')
            ->whereNotNull('joining_date')
            ->whereDate('joining_date', '<=', $to->toDateString())
            ->whereNotIn('employment_status', EmploymentStatus::accessEnding())
            ->get()
            ->flatMap(function (CompanyEmployee $employee) use ($from, $to) {
                $name = $employee->user?->name ?? $employee->employee_code;
                $events = [];

                foreach (range($from->year, $to->year) as $year) {
                    $years = $year - $employee->joining_date->year;

                    if ($years < 0) {
                        continue;
                    }

                    $day = $employee->joining_date->copy()->addYearsNoOverflow($years);

                    if ($day->toDateString() < $from->toDateString() || $day->toDateString() > $to->toDateString()) {
                        continue;
                    }

                    $events[] = CalendarEvent::make(
                        id: "people-{$employee->id}-{$year}",
                        kind: 'people',
                        title: $years === 0 ? "{$name} joins" : "{$name} — {$years} ".($years === 1 ? 'year' : 'years').' with us',
                        at: $day,
                        href: route('company.people.employees.show', $employee),
                        detail: $employee->designation,
                        facts: [$employee->designation, 'Joined '.$employee->joining_date->format('j M Y')],
                        owner: $employee->user,
                    );
                }

                return $events;
            });
    }
}
