<?php

namespace App\Services\Staff;

use App\Models\Branch;
use App\Models\ClinicAttendance;
use App\Models\ClinicDutyHour;
use App\Models\ClinicEmployee;
use App\Models\ClinicShift;
use App\Models\Leave;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who came to work.
 *
 * A staff member checks themselves in and out; a manager may mark any recent day
 * for them (present, half day, absent, or clear it). Approved leave and the weekly
 * duty roster are read from their own records, so a day shows as leave or a day
 * off without anyone marking it. A day nobody marked is never counted as absent.
 */
class AttendanceBook
{
    /** A check-in this many minutes after the duty starts counts as late. */
    public const LATE_AFTER_MINUTES = 15;

    /** How far back a manager may mark or correct a day. */
    public const CORRECTION_DAYS = 62;

    public function __construct(protected SecurityAudit $audit) {}

    public function recordOn(ClinicEmployee $employee, string $date): ?ClinicAttendance
    {
        return ClinicAttendance::query()->withoutGlobalScopes()
            ->where('clinic_employee_id', $employee->id)->where('work_date', $date)->first();
    }

    public function checkIn(ClinicEmployee $employee, ?Branch $branch, User $by): ClinicAttendance
    {
        $now = ClinicClock::now();
        $record = $this->recordOn($employee, $now->toDateString());
        if ($record?->check_in_at !== null) {
            throw ValidationException::withMessages(['attendance' => 'You have already checked in today.']);
        }

        return ClinicAttendance::query()->withoutGlobalScopes()->updateOrCreate(
            ['clinic_employee_id' => $employee->id, 'work_date' => $now->toDateString()],
            ['clinic_id' => $employee->clinic_id, 'branch_id' => $branch?->id, 'status' => ClinicAttendance::PRESENT, 'check_in_at' => $now, 'recorded_by' => $by->id],
        );
    }

    public function checkOut(ClinicEmployee $employee, User $by): ClinicAttendance
    {
        $now = ClinicClock::now();
        $record = $this->recordOn($employee, $now->toDateString());
        if ($record?->check_in_at === null) {
            throw ValidationException::withMessages(['attendance' => 'Check in first.']);
        }
        if ($record->check_out_at !== null) {
            throw ValidationException::withMessages(['attendance' => 'You have already checked out today.']);
        }
        $record->update(['check_out_at' => $now, 'recorded_by' => $by->id]);

        return $record;
    }

    /**
     * A manager's entry for one day. A null status clears the day. A time left out keeps the one already recorded.
     *
     * @param  array{status: ?string, check_in?: ?string, check_out?: ?string, note?: ?string}  $data  times as "HH:MM"
     */
    public function mark(ClinicEmployee $employee, string $date, array $data, ?Branch $branch, User $by): ?ClinicAttendance
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        $today = ClinicClock::today();
        if ($day->toDateString() > $today->toDateString()) {
            throw ValidationException::withMessages(['date' => 'Attendance cannot be marked for a day that has not come.']);
        }
        if ($day->toDateString() < $today->subDays(self::CORRECTION_DAYS)->toDateString()) {
            throw ValidationException::withMessages(['date' => 'That day is too far back to change.']);
        }

        $record = $this->recordOn($employee, $day->toDateString());
        $status = $data['status'] ?? null;
        if ($status === null) {
            $record?->delete();
            $this->audit->record('attendance.cleared', $employee, ['date' => $day->toDateString()], ['clinic_id' => $employee->clinic_id]);

            return null;
        }

        $time = fn (string $field, string $column) => array_key_exists($field, $data)
            ? (filled($data[$field]) ? $day->setTimeFromTimeString($data[$field]) : null)
            : $record?->{$column};
        $checkIn = $status === ClinicAttendance::ABSENT ? null : $time('check_in', 'check_in_at');
        $checkOut = $status === ClinicAttendance::ABSENT ? null : $time('check_out', 'check_out_at');
        foreach (['check_in' => $checkIn, 'check_out' => $checkOut] as $field => $at) {
            if (array_key_exists($field, $data) && $at?->greaterThan(ClinicClock::now())) {
                throw ValidationException::withMessages([$field => 'That time has not come yet.']);
            }
        }
        if ($checkOut !== null && ($checkIn === null || $checkOut->lessThanOrEqualTo($checkIn))) {
            throw ValidationException::withMessages(['check_out' => 'The leaving time must be after the arrival time.']);
        }

        $saved = ClinicAttendance::query()->withoutGlobalScopes()->updateOrCreate(
            ['clinic_employee_id' => $employee->id, 'work_date' => $day->toDateString()],
            [
                'clinic_id' => $employee->clinic_id,
                'branch_id' => $record?->branch_id ?? $branch?->id,
                'status' => $status,
                'check_in_at' => $checkIn,
                'check_out_at' => $checkOut,
                'note' => array_key_exists('note', $data) ? $data['note'] : $record?->note,
                'recorded_by' => $by->id,
            ],
        );
        $this->audit->record('attendance.marked', $saved, ['employee_id' => $employee->id, 'date' => $day->toDateString(), 'status' => $status], ['clinic_id' => $employee->clinic_id]);

        return $saved;
    }

    /**
     * Each person's day: what was marked, else leave, else a day off by their roster, else not marked.
     *
     * @param  Collection<int, ClinicEmployee>  $employees
     * @return list<array{employee_id: int, state: string, late: bool, check_in: ?string, check_out: ?string, minutes: ?int, note: ?string, duty: ?array{from: string, to: string}}>
     */
    public function day(Collection $employees, CarbonImmutable $date): array
    {
        $ids = $employees->pluck('id')->all();
        $records = ClinicAttendance::query()->withoutGlobalScopes()->whereIn('clinic_employee_id', $ids)
            ->where('work_date', $date->toDateString())->get()->keyBy('clinic_employee_id');
        $leaveDays = $this->leaveDays($ids, $date, $date);
        $rosters = $this->rosters($ids);

        return $employees->map(function (ClinicEmployee $employee) use ($date, $records, $leaveDays, $rosters) {
            $record = $records->get($employee->id);
            $roster = $rosters->get($employee->id, collect());
            $duty = $roster->firstWhere('day_of_week', $date->dayOfWeek);

            return [
                'employee_id' => $employee->id,
                'state' => match (true) {
                    $record !== null => $record->status,
                    isset($leaveDays[$employee->id]) => 'leave',
                    $roster->isNotEmpty() && $duty === null => 'day_off',
                    default => 'not_marked',
                },
                'late' => $record !== null && $this->isLate($record, $duty),
                'check_in' => $record?->check_in_at?->format('H:i'),
                'check_out' => $record?->check_out_at?->format('H:i'),
                'minutes' => $record?->minutesWorked(),
                'note' => $record?->note,
                'duty' => $duty ? ['from' => substr((string) $duty->starts_at, 0, 5), 'to' => substr((string) $duty->ends_at, 0, 5)] : null,
            ];
        })->values()->all();
    }

    /**
     * Each person's month so far.
     *
     * @param  Collection<int, ClinicEmployee>  $employees
     * @return array<int, array{present: int, half_day: int, absent: int, leave: int, late: int, hours: float}>
     */
    public function month(Collection $employees, CarbonImmutable $month): array
    {
        $ids = $employees->pluck('id')->all();
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();
        $records = ClinicAttendance::query()->withoutGlobalScopes()->whereIn('clinic_employee_id', $ids)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])->get()->groupBy('clinic_employee_id');
        $leaveDays = $this->leaveDays($ids, $start, $end);
        $rosters = $this->rosters($ids);

        return $employees->mapWithKeys(function (ClinicEmployee $employee) use ($records, $leaveDays, $rosters) {
            $mine = $records->get($employee->id, collect());
            $roster = $rosters->get($employee->id, collect());
            $marked = $mine->pluck('work_date')->flip();

            return [$employee->id => [
                'present' => $mine->where('status', ClinicAttendance::PRESENT)->count(),
                'half_day' => $mine->where('status', ClinicAttendance::HALF_DAY)->count(),
                'absent' => $mine->where('status', ClinicAttendance::ABSENT)->count(),
                'leave' => collect(array_keys($leaveDays[$employee->id] ?? []))->reject(fn (string $day) => $marked->has($day))->count(),
                'late' => $mine->filter(fn (ClinicAttendance $record) => $this->isLate($record, $roster->firstWhere('day_of_week', CarbonImmutable::parse($record->work_date)->dayOfWeek)))->count(),
                'hours' => round($mine->sum(fn (ClinicAttendance $record) => $record->minutesWorked() ?? 0) / 60, 1),
            ]];
        })->all();
    }

    /**
     * What payroll needs for a period. `absent` and `half` leave out any day covered by approved leave:
     * leave decides the pay for that day, not the attendance mark. `paid_leave` counts the days of
     * approved leave, other than unpaid, on which they did not come.
     *
     * @return array{marked: int, worked: float, absent: int, half: int, paid_leave: int, hours: float}
     */
    public function forPay(int $employeeId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $records = ClinicAttendance::query()->withoutGlobalScopes()->where('clinic_employee_id', $employeeId)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])->get();
        $leave = $this->leaveDays([$employeeId], $start, $end)[$employeeId] ?? [];
        $notOnLeave = $records->reject(fn (ClinicAttendance $record) => isset($leave[$record->work_date]));
        $came = $records->whereIn('status', [ClinicAttendance::PRESENT, ClinicAttendance::HALF_DAY]);

        return [
            'marked' => $records->count(),
            'worked' => $came->where('status', ClinicAttendance::PRESENT)->count() + $came->where('status', ClinicAttendance::HALF_DAY)->count() * 0.5,
            'absent' => $notOnLeave->where('status', ClinicAttendance::ABSENT)->count(),
            'half' => $notOnLeave->where('status', ClinicAttendance::HALF_DAY)->count(),
            'paid_leave' => collect($leave)->reject(fn (string $type) => $type === 'unpaid')->except($came->pluck('work_date')->all())->count(),
            'hours' => round($records->sum(fn (ClinicAttendance $record) => $record->minutesWorked() ?? 0) / 60, 2),
        ];
    }

    /**
     * The same duty hours on each chosen weekday (0 = Sunday); no days clears the roster.
     *
     * @param  list<int>  $days
     */
    public function setRoster(ClinicEmployee $employee, array $days, ?string $from, ?string $to, User $by, ?ClinicShift $shift = null): void
    {
        if ($shift !== null) {
            $from = substr((string) $shift->starts_at, 0, 5);
            $to = substr((string) $shift->ends_at, 0, 5);
        }
        $days = array_values(array_unique(array_map('intval', $days)));
        if ($days !== [] && (! $from || ! $to || $to <= $from)) {
            throw ValidationException::withMessages(['to' => 'The duty must end after it starts.']);
        }

        DB::transaction(function () use ($employee, $days, $from, $to, $shift) {
            ClinicDutyHour::query()->withoutGlobalScopes()->where('clinic_employee_id', $employee->id)->delete();
            foreach ($days as $day) {
                ClinicDutyHour::query()->withoutGlobalScopes()->create([
                    'clinic_id' => $employee->clinic_id, 'clinic_employee_id' => $employee->id, 'clinic_shift_id' => $shift?->id,
                    'day_of_week' => $day, 'starts_at' => $from.':00', 'ends_at' => $to.':00',
                ]);
            }
        });
        $this->audit->record('attendance.roster_set', $employee, ['days' => count($days), 'changed_by' => $by->id], ['clinic_id' => $employee->clinic_id]);
    }

    /**
     * Add a shift (no `$shift`) or change one; the duty hours that follow it move with it.
     */
    public function saveShift(int $clinicId, string $name, string $from, string $to, User $by, ?ClinicShift $shift = null): ClinicShift
    {
        if ($to <= $from) {
            throw ValidationException::withMessages(['to' => 'The shift must end after it starts.']);
        }
        if (ClinicShift::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->where('name', $name)->when($shift, fn ($q) => $q->whereKeyNot($shift->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'A shift with this name already exists.']);
        }

        return DB::transaction(function () use ($clinicId, $name, $from, $to, $by, $shift) {
            $shift ??= new ClinicShift(['clinic_id' => $clinicId]);
            $shift->fill(['name' => $name, 'starts_at' => $from.':00', 'ends_at' => $to.':00'])->save();
            ClinicDutyHour::query()->withoutGlobalScopes()->where('clinic_shift_id', $shift->id)->update(['starts_at' => $from.':00', 'ends_at' => $to.':00']);
            $this->audit->record('attendance.shift_saved', $shift, ['changed_by' => $by->id], ['clinic_id' => $clinicId]);

            return $shift;
        });
    }

    /** Remove a shift; people on it keep the hours it gave them, now as their own. */
    public function deleteShift(ClinicShift $shift, User $by): void
    {
        $this->audit->record('attendance.shift_deleted', $shift, ['changed_by' => $by->id], ['clinic_id' => $shift->clinic_id]);
        $shift->delete();
    }

    /**
     * @param  list<int>  $employeeIds
     * @return Collection<int, Collection<int, ClinicDutyHour>>
     */
    public function rosters(array $employeeIds): Collection
    {
        return ClinicDutyHour::query()->withoutGlobalScopes()->whereIn('clinic_employee_id', $employeeIds)
            ->orderBy('day_of_week')->get()->groupBy('clinic_employee_id');
    }

    private function isLate(ClinicAttendance $record, ?ClinicDutyHour $duty): bool
    {
        if ($record->check_in_at === null || $duty === null) {
            return false;
        }

        return $record->check_in_at->greaterThan($record->check_in_at->copy()->setTimeFromTimeString((string) $duty->starts_at)->addMinutes(self::LATE_AFTER_MINUTES));
    }

    /**
     * The days of approved leave inside the range, per employee, with the kind of leave.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array<string, string>> employee id => ["Y-m-d" => leave type]
     */
    private function leaveDays(array $employeeIds, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $days = [];
        Leave::query()->withoutGlobalScopes()->whereIn('employee_id', $employeeIds)->where('status', Leave::APPROVED)
            ->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $start->toDateString())
            ->get(['employee_id', 'leave_type', 'start_date', 'end_date'])
            ->each(function (Leave $leave) use (&$days, $start, $end) {
                $from = max($leave->start_date->toDateString(), $start->toDateString());
                $to = min($leave->end_date->toDateString(), $end->toDateString());
                for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
                    $days[$leave->employee_id][$day->toDateString()] = (string) $leave->leave_type;
                }
            });

        return $days;
    }
}
