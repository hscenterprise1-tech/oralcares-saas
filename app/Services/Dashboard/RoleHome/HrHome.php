<?php

declare(strict_types=1);

namespace App\Services\Dashboard\RoleHome;

use App\AttendanceStatus;
use App\EmploymentStatus;
use App\LeaveRequestStatus;
use App\Models\CompanyAttendanceRecord;
use App\Models\CompanyCandidate;
use App\Models\CompanyChecklistItem;
use App\Models\CompanyEmployee;
use App\Models\CompanyEmployeeDocument;
use App\Models\CompanyJobOpening;
use App\Models\CompanyLeaveRequest;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\PayrollPeriodStatus;
use App\Services\People\AttendanceService;
use App\Support\Company\HomePeriod;
use App\Support\PeopleScope;
use Illuminate\Support\Carbon;

/**
 * The HR home (blueprint 5.3): headcount and who is away (K27), attendance today (K29), leave waiting for a decision,
 * where payroll stands, hiring, and documents about to expire.
 *
 * Leave is read the way the Leave page reads it (scoped to what the reader may see, and the queue only of what waits on
 * them), attendance through the service the Attendance page uses, so each card equals the page it opens.
 */
class HrHome extends RoleHomeDashboard
{
    /** Documents are listed from this many days before they expire. */
    public const EXPIRY_DAYS = 30;

    public function __construct(protected AttendanceService $attendance) {}

    public function build(User $user): array
    {
        $stats = [];
        $panels = [];
        $notes = [];

        if ($this->can($user, 'view-employees')) {
            $active = CompanyEmployee::query()->where('employment_status', EmploymentStatus::Active->value)->count();
            $stats[] = $this->stat('headcount', 'Active employees', $active, CompanyEmployee::query()->count().' on record', route('company.people.employees.index'));
        }

        if ($this->can($user, 'view-leave')) {
            $away = CompanyLeaveRequest::query()
                ->where('status', LeaveRequestStatus::Approved->value)
                ->whereDate('start_date', '<=', now()->toDateString())
                ->whereDate('end_date', '>=', now()->toDateString());
            PeopleScope::restrict($away, $user, 'view-leave');

            $pending = CompanyLeaveRequest::query()->pending();
            PeopleScope::restrict($pending, $user, 'view-leave');
            $pendingCount = $pending->count();

            $stats[] = $this->stat('on_leave_today', 'On leave today', (int) $away->distinct()->count('employee_id'), 'Approved leave that covers today', route('company.people.leave.index'));
            $stats[] = $this->stat('leave_pending', 'Leave waiting', $pendingCount, $pendingCount === 0 ? 'Nothing is waiting' : 'Requests not yet decided', route('company.people.leave.index'), $pendingCount > 0 ? 'watch' : 'good');

            $queue = CompanyLeaveRequest::query()
                ->with(['employee.user:id,name', 'leaveType:id,name'])
                ->pending()
                ->orderBy('start_date')
                ->get()
                ->filter(fn (CompanyLeaveRequest $leave) => PeopleScope::approvalRouteFor($user, $leave) !== null);

            $panels[] = $this->panel(
                'leave_queue',
                'Leave waiting on you',
                'Requests whose decision is yours, soonest first.',
                $queue->count(),
                'No leave request is waiting on you.',
                $queue->take(self::WORKLIST)->map(fn (CompanyLeaveRequest $leave) => [
                    'title' => $leave->employee?->user?->name ?? 'Employee',
                    'detail' => ($leave->leaveType?->name ?? 'Leave').' · '.$leave->start_date?->format('d M').' to '.$leave->end_date?->format('d M'),
                    'meta' => null,
                    'href' => route('company.people.leave.index'),
                ])->values()->all(),
                route('company.people.leave.index'),
            );
        }

        if ($this->can($user, 'view-attendance')) {
            $today = $this->attendance->dailySummary();
            $present = (int) ($today['counts'][AttendanceStatus::Present->value] ?? 0);

            if ($today['is_working_day'] === false) {
                $stats[] = $this->stat('attendance_today', 'Attendance today', 'Day off', $today['holiday'] ?: 'Weekly off', route('company.people.attendance.index'));
            } else {
                /* Null means nobody has set a working calendar: say so, rather than treating the day as a day off or counting absences. */
                $unset = $today['is_working_day'] === null ? ' · no working calendar is set, so absence is not judged' : '';
                $stats[] = $this->stat('attendance_today', 'Present today', $present, "of {$today['headcount']} employees · {$today['unrecorded']} not recorded yet{$unset}", route('company.people.attendance.index'));
            }
        }

        if ($this->can($user, 'view-payroll')) {
            $period = PayrollPeriod::query()->orderByDesc('period_end')->orderByDesc('id')->first();

            if ($period) {
                $status = $period->status instanceof PayrollPeriodStatus ? $period->status : PayrollPeriodStatus::from((string) $period->status);
                $short = match ($status) {
                    PayrollPeriodStatus::PendingApproval => 'Pending',
                    default => ucfirst($status->value),
                };
                $stats[] = $this->stat('payroll', 'Latest payroll run', $short, $period->label.($status === PayrollPeriodStatus::PendingApproval ? ' · waiting for approval' : ''), route('company.people.payroll.show', $period), $status === PayrollPeriodStatus::PendingApproval ? 'watch' : 'neutral');
            } else {
                $notes[] = $this->note('payroll', 'Payroll', 'No payroll run has been created yet.');
            }
        }

        if ($this->can($user, 'manage-employees')) {
            $openings = CompanyJobOpening::query()->where('status', 'open')->count();
            $inPipeline = CompanyCandidate::query()->whereNotIn('stage', ['hired', 'rejected'])->count();
            $stats[] = $this->stat('hiring', 'Open positions', $openings, "{$inPipeline} candidate".($inPipeline === 1 ? '' : 's').' in the pipeline', route('company.people.hiring.index'));

            $limit = Carbon::today()->addDays(self::EXPIRY_DAYS);
            $expiring = CompanyEmployeeDocument::query()
                ->with('employee.user:id,name')
                ->whereNotNull('expires_on')
                ->whereDate('expires_on', '<=', $limit->toDateString())
                ->orderBy('expires_on');
            $total = (clone $expiring)->count();

            $panels[] = $this->panel(
                'documents',
                'Documents expiring',
                'Expired, or expiring within '.self::EXPIRY_DAYS.' days, soonest first.',
                $total,
                'No document is close to expiring.',
                $expiring->limit(self::WORKLIST)->get()->map(fn (CompanyEmployeeDocument $document) => [
                    'title' => $document->title,
                    'detail' => $document->employee?->user?->name ?? 'Employee',
                    'meta' => $document->expires_on?->isPast() ? 'Expired '.$document->expires_on->format('d M Y') : 'Expires '.$document->expires_on?->format('d M Y'),
                    'href' => $document->employee ? route('company.people.employees.show', $document->employee) : null,
                ])->values()->all(),
            );
        }

        $notes[] = $this->note('probation', 'Probation reviews and offboarding', 'No probation end date or exit checklist is recorded in the application yet, so nothing is counted here.');

        return [
            'key' => 'hr',
            'title' => 'People',
            'intro' => 'Who works here, who is away, what waits for a decision and what is about to lapse.',
            'stats' => $stats,
            'panels' => $panels,
            'notes' => $notes,
        ];
    }

    public function flow(User $user, HomePeriod $period): ?array
    {
        $stats = [];
        $bounds = [$period->start(), $period->end()];
        $days = [$period->from->toDateString(), $period->to->toDateString()];

        if ($this->can($user, 'view-leave')) {
            $requested = CompanyLeaveRequest::query()->where(fn ($query) => $query
                ->whereBetween('submitted_at', $bounds)
                ->orWhere(fn ($legacy) => $legacy->whereNull('submitted_at')->whereBetween('created_at', $bounds)));
            PeopleScope::restrict($requested, $user, 'view-leave');

            $decided = CompanyLeaveRequest::query()->whereIn('status', [LeaveRequestStatus::Approved->value, LeaveRequestStatus::Rejected->value])->whereBetween('decided_at', $bounds);
            PeopleScope::restrict($decided, $user, 'view-leave');
            $approved = (clone $decided)->where('status', LeaveRequestStatus::Approved->value)->count();
            $total = (clone $decided)->count();

            $taken = CompanyLeaveRequest::query()->where('status', LeaveRequestStatus::Approved->value)->whereBetween('start_date', $days);
            PeopleScope::restrict($taken, $user, 'view-leave');

            $stats[] = $this->stat('leave_requested', 'Leave requested', $requested->count(), 'Requests made in the period', route('company.people.leave.index'));
            $stats[] = $this->stat('leave_decided', 'Leave decided', $total, "{$approved} approved · ".($total - $approved).' declined', route('company.people.leave.index'));
            $stats[] = $this->stat('leave_days', 'Leave days approved', (float) $taken->sum('total_days'), 'Approved leave that starts in the period', route('company.people.leave.index'));
        }

        if ($this->can($user, 'view-attendance')) {
            $records = CompanyAttendanceRecord::query()->whereBetween('work_date', $days);
            PeopleScope::restrict($records, $user, 'view-attendance');
            $by = $records->toBase()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
            $present = (int) ($by[AttendanceStatus::Present->value] ?? 0);
            $absent = (int) ($by[AttendanceStatus::Absent->value] ?? 0);
            $stats[] = $this->stat('attendance_days', 'Days present', $present, "{$absent} absent · ".(int) ($by[AttendanceStatus::Partial->value] ?? 0).' part-day', route('company.people.attendance.index'), $absent > 0 ? 'watch' : 'neutral');
        }

        if ($this->can($user, 'view-employees')) {
            $joined = CompanyEmployee::query()->whereBetween('joining_date', $days)->count();
            $stats[] = $this->stat('joiners', 'New joiners', $joined, 'Joining date in the period', route('company.people.employees.index'));
        }

        return $this->section('In the period', 'What happened across the people you may see.', $stats);
    }

    public function personal(User $user, HomePeriod $period): ?array
    {
        $stats = [];
        $notes = [];
        $bounds = [$period->start(), $period->end()];
        $employee = $this->employeeOf($user);

        /* Decisions are counted only for someone who can make them: a holder of the HR right, or somebody's manager. */
        if ($this->can($user, 'approve-leave') || ($employee && $employee->directReports()->exists())) {
            $mine = CompanyLeaveRequest::query()->where('decided_by', $user->id)->whereIn('status', [LeaveRequestStatus::Approved->value, LeaveRequestStatus::Rejected->value])->whereBetween('decided_at', $bounds);
            $approved = (clone $mine)->where('status', LeaveRequestStatus::Approved->value)->count();
            $count = (clone $mine)->count();
            $stats[] = $this->stat('my_leave_decisions', 'Leave you decided', $count, "{$approved} approved · ".($count - $approved).' declined');

            $hours = (clone $mine)->whereNotNull('submitted_at')->get(['submitted_at', 'decided_at'])
                ->map(fn (CompanyLeaveRequest $leave) => (int) round($leave->submitted_at->diffInMinutes($leave->decided_at, false) / 60))
                ->filter(fn (int $hours) => $hours >= 0);
            $middle = $this->median($hours);

            if ($middle !== null) {
                $stats[] = $this->stat('my_decision_time', 'Your median time to decide', $middle < 48 ? "{$middle} h" : round($middle / 24, 1).' days', 'From request to your decision');
            }
        }

        if ($employee) {
            $records = CompanyAttendanceRecord::query()->where('employee_id', $employee->id)->whereBetween('work_date', [$period->from->toDateString(), $period->to->toDateString()]);
            $by = $records->toBase()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
            $stats[] = $this->stat('my_days_present', 'Days you were present', (int) ($by[AttendanceStatus::Present->value] ?? 0), (int) ($by[AttendanceStatus::Absent->value] ?? 0).' absent · '.(int) ($by[AttendanceStatus::OnLeave->value] ?? 0).' on leave', route('company.people.attendance.index'));
        } else {
            $notes[] = $this->note('my_attendance', 'Your attendance', 'No employee record is linked to your login, so your own attendance is not counted.');
        }

        if ($this->can($user, 'manage-employees')) {
            $steps = CompanyChecklistItem::query()->where('done_by', $user->id)->whereBetween('done_at', $bounds)->count();
            $stats[] = $this->stat('my_checklist_steps', 'Joining and exit steps you completed', $steps, 'Ticked off by you in the period');
        }

        return $this->section('Your work', 'Only what you did and what is recorded about you.', $stats, $notes);
    }

    public function team(User $user, HomePeriod $period): ?array
    {
        $team = $this->teamOf($user, $this->can($user, 'approve-leave'), 'Everyone on record');

        if ($team === null) {
            return null;
        }

        $people = CompanyEmployee::query()->with('user:id,name')->where('employment_status', EmploymentStatus::Active->value);

        if ($team['ids']->isNotEmpty()) {
            $people->whereIn('id', $team['ids']->all());
        }

        $people = $people->get();
        $ids = $people->pluck('id');
        $days = [$period->from->toDateString(), $period->to->toDateString()];

        $attendance = CompanyAttendanceRecord::query()->whereIn('employee_id', $ids)->whereBetween('work_date', $days)
            ->toBase()->selectRaw('employee_id, status, COUNT(*) AS n')->groupBy('employee_id', 'status')->get()
            ->groupBy('employee_id')->map(fn ($rows) => $rows->pluck('n', 'status'));
        $leaveDays = CompanyLeaveRequest::query()->whereIn('employee_id', $ids)->where('status', LeaveRequestStatus::Approved->value)->whereBetween('start_date', $days)
            ->toBase()->selectRaw('employee_id, SUM(total_days) AS d')->groupBy('employee_id')->pluck('d', 'employee_id');
        $waiting = CompanyLeaveRequest::query()->whereIn('employee_id', $ids)->pending()
            ->toBase()->selectRaw('employee_id, COUNT(*) AS n')->groupBy('employee_id')->pluck('n', 'employee_id');

        $rows = $people->map(function (CompanyEmployee $person) use ($attendance, $leaveDays, $waiting) {
            $status = $attendance[$person->id] ?? collect();

            return [
                'title' => $person->user?->name ?? $person->employee_code,
                'detail' => $person->designation,
                'href' => route('company.people.employees.show', $person),
                'absent' => (int) ($status[AttendanceStatus::Absent->value] ?? 0),
                'values' => [(int) ($status[AttendanceStatus::Present->value] ?? 0), (int) ($status[AttendanceStatus::Absent->value] ?? 0), (float) ($leaveDays[$person->id] ?? 0), (int) ($waiting[$person->id] ?? 0)],
            ];
        })->sortBy([['absent', 'desc'], ['title', 'asc']])->take(self::TEAM_ROWS)->map(fn (array $row) => collect($row)->except('absent')->all())->values()->all();

        return $this->teamTable(
            'People you manage',
            $team['ids']->isEmpty() ? 'The people with the most absences in the period come first.' : 'Your direct reports, those with the most absences first.',
            $team['scope'],
            ['Present', 'Absent', 'Leave days', 'Leave waiting'],
            $rows,
            'There is nobody to list.',
        );
    }

    public function queues(User $user): array
    {
        $queues = parent::queues($user);

        if ($this->can($user, 'manage-employees')) {
            $open = CompanyChecklistItem::query()->with('employee.user:id,name')->whereNull('done_at')->orderBy('employee_id')->orderBy('position');

            $queues[] = $this->panel(
                'checklist',
                'Joining and exit steps still open',
                'Steps nobody has ticked off yet, by person.',
                (clone $open)->count(),
                'Every joining and exit step is done.',
                $open->limit(self::WORKLIST)->get()->map(fn (CompanyChecklistItem $item) => [
                    'title' => $item->title,
                    'detail' => $item->employee?->user?->name ?? 'Employee',
                    'meta' => $item->kind === 'exit' ? 'Exit' : 'Joining',
                    'href' => $item->employee ? route('company.people.employees.show', $item->employee) : null,
                ])->values()->all(),
            );
        }

        return $queues;
    }
}
