<?php

namespace App\Services\People;

use App\AttendanceSource;
use App\EmploymentStatus;
use App\LeaveRequestStatus;
use App\Models\CompanyAttendanceRecord;
use App\Models\CompanyEmployee;
use App\Models\CompanyLeaveRequest;
use App\Models\CompanyOfficeHours;
use App\Services\LeadWorkspaceService;
use Illuminate\Support\Facades\Cache;

/**
 * Attendance nobody has to press a button for: in on the first page of a working
 * day, out on sign-out or at the end of the day, and a reminder when neither
 * happened.
 */
class AutoAttendance
{
    /** How long before the office opens a visit already counts as arriving. */
    private const EARLY_MINUTES = 120;

    /** How long after closing an open day is left before it is closed for them. */
    private const CLOSE_AFTER_MINUTES = 180;

    public function __construct(
        private AttendanceService $attendance,
        private WorkingCalendarService $calendar,
        private WorkplaceNotifier $notifier,
        private LeadWorkspaceService $workspace,
    ) {}

    /** A working day for this person: not a weekly off, holiday or approved leave. */
    public function isExpectedToday(CompanyEmployee $employee): bool
    {
        if (in_array($employee->employment_status?->value, EmploymentStatus::accessEnding(), true)) {
            return false;
        }

        $today = $this->attendance->localDate($employee);

        /* `null` is a week nobody has set yet: that is not a day off. */
        if ($this->calendar->isWorkingDay($today) === false) {
            return false;
        }

        $holiday = $this->calendar->holidayOn($today);

        if ($holiday && ! $holiday->is_optional) {
            return false;
        }

        return ! CompanyLeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', LeaveRequestStatus::Approved->value)
            ->whereDate('start_date', '<=', $today->toDateString())
            ->whereDate('end_date', '>=', $today->toDateString())
            ->exists();
    }

    /**
     * Somebody has opened a page. Checks them in, or reopens a day that signing
     * out closed. A visit outside office hours changes nothing.
     *
     * @return array{settled: bool, record: ?CompanyAttendanceRecord} `settled` is
     *                                                                false when a later visit today may still count.
     */
    public function arrive(CompanyEmployee $employee): array
    {
        $hours = CompanyOfficeHours::current();
        $now = now()->setTimezone($employee->resolvedTimezone());

        if ($now->lessThan($hours->startsOn($now)->subMinutes(self::EARLY_MINUTES))) {
            return ['settled' => false, 'record' => null];
        }

        if ($now->greaterThan($hours->endsOn($now))) {
            return ['settled' => true, 'record' => null];
        }

        $record = $this->todaysRecord($employee);

        if ($record) {
            if ($record->checked_out_by === 'logout') {
                $record->forceFill(['check_out_at' => null, 'worked_minutes' => null, 'checked_out_by' => null, 'last_seen_at' => now()])->save();
            }

            return ['settled' => true, 'record' => null];
        }

        if (! $this->isExpectedToday($employee)) {
            return ['settled' => true, 'record' => null];
        }

        $record = $this->attendance->checkIn($employee, $employee->user, source: AttendanceSource::System);
        $record->forceFill(['last_seen_at' => now()])->save();

        return ['settled' => true, 'record' => $record];
    }

    /** Remembered so a day nobody closed can end when they were last here. */
    public function seen(CompanyEmployee $employee): void
    {
        $this->openRecord($employee)?->forceFill(['last_seen_at' => now()])->save();
    }

    public function signedOut(CompanyEmployee $employee): void
    {
        if (! $this->openRecord($employee)) {
            return;
        }

        $this->attendance->checkOut($employee, $employee->user)->forceFill(['checked_out_by' => 'logout'])->save();
    }

    /** Closes days left open, at the last time the person was seen. */
    public function closeOpenDays(): int
    {
        $hours = CompanyOfficeHours::current();
        $closed = 0;

        CompanyAttendanceRecord::query()
            ->with('employee')
            ->whereNotNull('check_in_at')
            ->whereNull('check_out_at')
            ->whereDate('work_date', '>=', now()->subDays(7)->toDateString())
            ->each(function (CompanyAttendanceRecord $record) use ($hours, &$closed) {
                $day = now()->setTimezone($record->timezone ?: config('app.timezone'))->setDateFrom($record->work_date);

                if (now()->lessThan($hours->endsOn($day)->addMinutes(self::CLOSE_AFTER_MINUTES))) {
                    return;
                }

                $left = $record->last_seen_at && $record->last_seen_at->greaterThan($record->check_in_at)
                    ? $record->last_seen_at
                    : $record->check_in_at;

                $record->forceFill([
                    'check_out_at' => $left,
                    'worked_minutes' => (int) round($record->check_in_at->diffInMinutes($left)),
                    'checked_out_by' => 'system',
                ])->save();

                $closed++;
            });

        return $closed;
    }

    /** Tells whoever is expected and has not arrived, once a day each. */
    public function remindMissing(): int
    {
        $hours = CompanyOfficeHours::current();

        if (! $hours->remind_missing) {
            return 0;
        }

        $sent = 0;

        CompanyEmployee::query()
            ->with('user')
            ->where('employment_status', EmploymentStatus::Active->value)
            ->each(function (CompanyEmployee $employee) use ($hours, &$sent) {
                $now = now()->setTimezone($employee->resolvedTimezone());

                if (! $employee->user
                    || $now->lessThan($hours->lateAfter($now))
                    || $now->greaterThan($hours->endsOn($now))
                    || $this->todaysRecord($employee)
                    || ! $this->isExpectedToday($employee)
                    || ! Cache::add('attendance-reminder:'.$employee->id.':'.$now->toDateString(), true, now()->addDay())) {
                    return;
                }

                $by = $hours->startsOn($now)->format('g:i A');

                $this->notifier->send($employee->user, 'You have not checked in', "Office started at {$by}. Open OralCares to check in, or apply for leave.", route('company.people.attendance.index'));
                $this->workspace->sendAttendanceReminder($employee->user, $by);

                $sent++;
            });

        return $sent;
    }

    private function todaysRecord(CompanyEmployee $employee): ?CompanyAttendanceRecord
    {
        return CompanyAttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $this->attendance->localDate($employee)->toDateString())
            ->first();
    }

    private function openRecord(CompanyEmployee $employee): ?CompanyAttendanceRecord
    {
        $record = $this->todaysRecord($employee);

        return $record && $record->check_in_at && ! $record->check_out_at ? $record : null;
    }
}
