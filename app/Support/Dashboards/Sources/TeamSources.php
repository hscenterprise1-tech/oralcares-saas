<?php

namespace App\Support\Dashboards\Sources;

use App\ClinicPermission;
use App\Models\ClinicEmployee;
use App\Models\ClinicPayrollPeriod;
use App\Models\Leave;
use App\Services\Staff\AttendanceBook;
use App\Services\Staff\StaffDirectory;
use App\Support\Dashboards\Block;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The team: who is in, who is on leave, and what is to be paid. */
class TeamSources extends Source
{
    /** @var Collection<int, ClinicEmployee>|null */
    private ?Collection $team = null;

    /** @var array<int, array<string, mixed>>|null */
    private ?array $day = null;

    /** Whether this member sees the team, not only themselves (as Attendance decides). */
    private function managesTeam(): bool
    {
        return $this->may([ClinicPermission::LeaveApprove, ClinicPermission::StaffManage]);
    }

    /** @return Collection<int, ClinicEmployee> */
    private function team(): Collection
    {
        return $this->team ??= app(StaffDirectory::class)->visible($this->clinic(), $this->context->membership())
            ->whereIn('status', ['active', 'verified'])->orderBy('name')->limit(200)
            ->get(['clinic_employees.id', 'clinic_employees.clinic_id', 'clinic_employees.name', 'clinic_employees.staff_type']);
    }

    /** @return array<int, array<string, mixed>> employee id => today's attendance */
    private function todaysRegister(): array
    {
        return $this->day ??= collect(app(AttendanceBook::class)->day($this->team(), $this->today()))->keyBy('employee_id')->all();
    }

    private function counted(string $state): int
    {
        return collect($this->todaysRegister())->where('state', $state)->count();
    }

    public function teamStats(): ?array
    {
        if (! $this->managesTeam()) {
            return null;
        }
        $attendance = $this->link('clinic.attendance.index');

        return Block::stats('Team today', 'users', 'green', [
            // The staff list is for whoever manages staff; anyone else reading the team goes to attendance.
            Block::kpi('employees', 'Total employees', $this->team()->count(), 'users', 'blue', $this->may([ClinicPermission::StaffManage]) ? $this->link('admin.employees.index') : $attendance),
            Block::kpi('present', 'Present today', $this->counted('present') + $this->counted('half_day'), 'check', 'green', $attendance),
            Block::kpi('absent', 'Absent today', $this->counted('absent'), 'alert', 'rose', $attendance),
            Block::kpi('on_leave', 'On leave', $this->counted('leave'), 'calendar', 'violet', $this->link('clinic.leave.index')),
        ], $attendance);
    }

    public function payrollStats(): array
    {
        $period = $this->latestPeriod();
        $entries = $period ? DB::table('clinic_payroll_entries')->where('payroll_period_id', $period->id)->get(['net', 'paid_at']) : collect();
        $label = $period ? CarbonImmutable::parse($period->period_start)->format('M Y') : 'No payroll yet';
        $unpaid = $entries->whereNull('paid_at');
        $page = $this->link('clinic.payroll.index');

        return Block::stats('Payroll summary', 'wallet', 'teal', [
            Block::kpi('payroll', 'Monthly payroll', round((float) $entries->sum('net'), 2), 'wallet', 'teal', $page, $label, true),
            Block::kpi('pending_salaries', 'Pending salaries', round((float) $unpaid->sum('net'), 2), 'hand-coins', 'amber', $page, $unpaid->count().' not paid', true),
        ], $page);
    }

    /** The member's own open tasks; nothing when there are none. */
    public function myTasks(): ?array
    {
        $employee = $this->context->currentEmployee();
        if (! $employee) {
            return null;
        }
        $rows = DB::table('clinic_tasks')->where('clinic_id', $this->clinic()->id)->where('assigned_employee_id', $employee->id)
            ->where('status', 'open')->orderBy('due_on')->limit(8)->get(['id', 'title', 'due_on']);
        if ($rows->isEmpty()) {
            return null;
        }

        return Block::list('my_tasks', 'My tasks', 'clipboard', 'violet', $rows->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $row->title,
            'secondary' => $row->due_on ? 'Due '.date('j M', strtotime((string) $row->due_on)) : null,
            'href' => $this->link('clinic.tasks.index'),
        ])->all(), 'No task is waiting for you.', $this->link('clinic.tasks.index'));
    }

    private function latestPeriod(): ?ClinicPayrollPeriod
    {
        return ClinicPayrollPeriod::query()->where('clinic_id', $this->clinic()->id)->orderByDesc('period_start')->first();
    }

    /** @return array<string, mixed>|null */
    public function attendance(): ?array
    {
        if (! $this->managesTeam()) {
            return null;
        }
        $attendance = $this->todaysRegister();
        $labels = ['present' => ['Present', 'green'], 'half_day' => ['Half day', 'amber'], 'absent' => ['Absent', 'rose'], 'leave' => ['On leave', 'violet'], 'day_off' => ['Day off', 'slate'], 'not_marked' => ['Not marked', 'slate']];

        return Block::list('attendance', 'Staff attendance today', 'users', 'green', $this->team()->take(12)->map(function (ClinicEmployee $employee) use ($attendance, $labels) {
            $row = $attendance[$employee->id] ?? null;
            [$badge, $tone] = $labels[$row['state'] ?? 'not_marked'] ?? $labels['not_marked'];

            return [
                'id' => $employee->id,
                'primary' => $employee->name,
                'secondary' => implode(' · ', array_filter([StaffDirectory::typeLabel($employee->staff_type), ($row['check_in'] ?? null) ? 'In '.$row['check_in'] : null, ($row['late'] ?? false) ? 'Late' : null])),
                'badge' => $badge,
                'tone' => $tone,
                'href' => $this->link('clinic.attendance.index'),
            ];
        })->values()->all(), 'No staff to show.', $this->link('clinic.attendance.index'), $this->team()->count());
    }

    /** @return array<string, mixed>|null */
    public function attendanceOverview(): ?array
    {
        if (! $this->managesTeam()) {
            return null;
        }

        return Block::bars('attendance_overview', 'Attendance overview today', 'chart', 'blue', $this->team()->isEmpty() ? [] : [
            ['label' => 'Present', 'value' => $this->counted('present')],
            ['label' => 'Half day', 'value' => $this->counted('half_day')],
            ['label' => 'Absent', 'value' => $this->counted('absent')],
            ['label' => 'On leave', 'value' => $this->counted('leave')],
            ['label' => 'Day off', 'value' => $this->counted('day_off')],
            ['label' => 'Not marked', 'value' => $this->counted('not_marked')],
        ], 'No staff to show.');
    }

    /** @return array<string, mixed>|null */
    public function leaveRequests(): ?array
    {
        if (! $this->may([ClinicPermission::LeaveApprove])) {
            return null;
        }
        $rows = DB::table('leaves')->leftJoin('clinic_employees', 'clinic_employees.id', '=', 'leaves.employee_id')
            ->where('leaves.clinic_id', $this->clinic()->id)->where('leaves.status', Leave::REQUESTED)->orderBy('leaves.start_date')->limit(8)
            ->get(['leaves.id', 'leaves.leave_type', 'leaves.start_date', 'leaves.end_date', 'clinic_employees.name']);

        return Block::list('leave_requests', 'Pending leave requests', 'calendar', 'amber', $rows->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $row->name ?? 'Staff member',
            'secondary' => ucfirst(str_replace('_', ' ', (string) $row->leave_type)).' · '.CarbonImmutable::parse($row->start_date)->format('j M').' – '.CarbonImmutable::parse($row->end_date)->format('j M'),
            'badge' => 'Decide',
            'tone' => 'amber',
            'href' => $this->link('clinic.leave.index'),
        ])->all(), 'No leave request is waiting.', $this->link('clinic.leave.index'));
    }

    /** Salaries of the latest payroll month not yet paid. @return array<string, mixed>|null */
    public function salaries(): ?array
    {
        if (! $this->may([ClinicPermission::PayrollView])) {
            return null;
        }
        $period = $this->latestPeriod();
        $rows = $period ? DB::table('clinic_payroll_entries')->leftJoin('clinic_employees', 'clinic_employees.id', '=', 'clinic_payroll_entries.clinic_employee_id')
            ->where('payroll_period_id', $period->id)->whereNull('paid_at')->orderByDesc('net')->limit(10)
            ->get(['clinic_payroll_entries.id', 'clinic_payroll_entries.net', 'clinic_employees.name']) : collect();

        return Block::list('salaries', 'Upcoming salary payments', 'wallet', 'teal', $rows->map(fn (object $row) => [
            'id' => $row->id,
            'primary' => $row->name ?? 'Staff member',
            'secondary' => $period ? CarbonImmutable::parse($period->period_start)->format('F Y') : null,
            'value' => (float) $row->net,
            'money' => true,
            'href' => $this->link('clinic.payroll.index'),
        ])->all(), 'No salary is waiting to be paid.', $this->link('clinic.payroll.index'));
    }
}
