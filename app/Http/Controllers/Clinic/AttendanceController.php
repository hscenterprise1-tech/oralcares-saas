<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\ClinicAttendance;
use App\Models\ClinicEmployee;
use App\Models\ClinicShift;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\Staff\AttendanceBook;
use App\Services\Staff\StaffDirectory;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Attendance: every staff member checks themselves in and out; whoever approves
 * leave or manages staff (`leave.approve`, `staff.manage`) sees the team they can
 * see, marks days and sets duty hours.
 */
class AttendanceController extends Controller
{
    public function __construct(
        protected ClinicContext $context,
        protected StaffDirectory $directory,
        protected AttendanceBook $book,
    ) {}

    public function index(Request $request): Response
    {
        $manager = $this->manages($request->user());
        $me = $this->context->currentEmployee();
        abort_unless($manager || $me, 403);

        $today = ClinicClock::today();
        $view = $manager && in_array($request->query('view'), ['month', 'roster'], true) ? $request->query('view') : 'day';
        $date = $this->day((string) $request->query('date'), $today);
        $month = $this->day($request->query('month').'-01', $today->startOfMonth(), CarbonImmutable::parse('2000-01-01'))->startOfMonth();
        $team = $manager ? $this->team() : collect();

        return Inertia::render('ClinicPortal/Attendance/Index', [
            'view' => $view,
            'date' => $date->toDateString(),
            'today' => $today->toDateString(),
            'earliest' => $today->subDays(AttendanceBook::CORRECTION_DAYS)->toDateString(),
            'month' => $month->format('Y-m'),
            'me' => $me ? ['name' => $me->name, ...$this->book->day(collect([$me]), $today)[0]] : null,
            'mine' => $me ? $this->book->month(collect([$me]), $today->startOfMonth())[$me->id] : null,
            'people' => $team->map(fn (ClinicEmployee $employee) => [
                'id' => $employee->id,
                'name' => $employee->name,
                'role' => StaffDirectory::typeLabel($employee->staff_type),
                'mark_url' => route('clinic.attendance.mark', $employee->id, false),
                'roster_url' => route('clinic.attendance.roster', $employee->id, false),
            ])->values(),
            'days' => $manager && $view === 'day' ? $this->book->day($team, $date) : [],
            'months' => $manager && $view === 'month' ? (object) $this->book->month($team, $month) : null,
            'rosters' => $manager && $view === 'roster' ? (object) $this->rosterRows($team) : null,
            'shifts' => $manager && $view === 'roster' ? ClinicShift::withoutGlobalScopes()->where('clinic_id', $this->context->clinic()->id)->orderBy('starts_at')->get()->map(fn (ClinicShift $shift) => [
                'id' => $shift->id, 'name' => $shift->name, 'from' => substr((string) $shift->starts_at, 0, 5), 'to' => substr((string) $shift->ends_at, 0, 5),
                'save_url' => route('clinic.attendance.shifts.update', $shift->id, false), 'delete_url' => route('clinic.attendance.shifts.delete', $shift->id, false),
            ])->values() : [],
            'can' => ['manage' => $manager],
            'links' => [
                'new_shift' => route('clinic.attendance.shifts.save', [], false),
                'index' => route('clinic.attendance.index', [], false),
                'check_in' => route('clinic.attendance.check-in', [], false),
                'check_out' => route('clinic.attendance.check-out', [], false),
            ],
        ]);
    }

    public function checkIn(Request $request): RedirectResponse
    {
        $me = $this->context->currentEmployee();
        abort_unless($me, 403);
        $record = $this->book->checkIn($me, $this->context->branch(), $request->user());

        return back()->with('success', 'Checked in at '.$record->check_in_at->format('g:i A').'.');
    }

    public function checkOut(Request $request): RedirectResponse
    {
        $me = $this->context->currentEmployee();
        abort_unless($me, 403);
        $record = $this->book->checkOut($me, $request->user());

        return back()->with('success', 'Checked out at '.$record->check_out_at->format('g:i A').'.');
    }

    public function mark(Request $request, int $employee): RedirectResponse
    {
        $person = $this->staffMember($request->user(), $employee);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['present', 'nullable', Rule::in(ClinicAttendance::STATUSES)],
            'check_in' => ['sometimes', 'nullable', 'date_format:H:i'],
            'check_out' => ['sometimes', 'nullable', 'date_format:H:i'],
            'note' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);
        $this->book->mark($person, $data['date'], $data, $this->context->branch(), $request->user());

        return back()->with('success', $data['status'] === null ? "{$person->name}: mark removed." : "{$person->name} marked ".str_replace('_', ' ', $data['status']).'.');
    }

    public function roster(Request $request, int $employee): RedirectResponse
    {
        $person = $this->staffMember($request->user(), $employee);
        $data = $request->validate([
            'days' => ['nullable', 'array', 'max:7'],
            'days.*' => ['integer', 'between:0,6'],
            'from' => ['nullable', 'date_format:H:i'],
            'to' => ['nullable', 'date_format:H:i'],
            'shift_id' => ['nullable', 'integer'],
        ]);
        $shift = isset($data['shift_id']) ? ClinicShift::withoutGlobalScopes()->where('clinic_id', $this->context->clinic()->id)->findOrFail($data['shift_id']) : null;
        $this->book->setRoster($person, $data['days'] ?? [], $data['from'] ?? null, $data['to'] ?? null, $request->user(), $shift);

        return back()->with('success', "Duty hours saved for {$person->name}.");
    }

    public function saveShift(Request $request, ?int $shift = null): RedirectResponse
    {
        abort_unless($this->manages($request->user()), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'from' => ['required', 'date_format:H:i'],
            'to' => ['required', 'date_format:H:i'],
        ]);
        $existing = $shift ? $this->shift($shift) : null;
        $saved = $this->book->saveShift($this->context->clinic()->id, trim($data['name']), $data['from'], $data['to'], $request->user(), $existing);

        return back()->with('success', "Shift {$saved->name} saved.");
    }

    public function deleteShift(Request $request, int $shift): RedirectResponse
    {
        abort_unless($this->manages($request->user()), 403);
        $found = $this->shift($shift);
        $this->book->deleteShift($found, $request->user());

        return back()->with('success', "Shift {$found->name} removed.");
    }

    private function shift(int $id): ClinicShift
    {
        return ClinicShift::withoutGlobalScopes()->where('clinic_id', $this->context->clinic()->id)->findOrFail($id);
    }

    private function manages(User $user): bool
    {
        return $user->hasClinicPermission(ClinicPermission::LeaveApprove) || $user->hasClinicPermission(ClinicPermission::StaffManage);
    }

    private function staffMember(User $user, int $id): ClinicEmployee
    {
        abort_unless($this->manages($user), 403);
        $employee = ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $this->context->clinic()->id)->findOrFail($id);
        abort_unless($this->directory->canSee($employee, $this->context->clinic(), $this->context->membership()), 403);

        return $employee;
    }

    /** @return Collection<int, ClinicEmployee> */
    private function team(): Collection
    {
        return $this->directory->visible($this->context->clinic(), $this->context->membership())
            ->whereIn('status', ['active', 'verified'])
            ->orderBy('name')->limit(200)
            ->get(['clinic_employees.id', 'clinic_employees.clinic_id', 'clinic_employees.name', 'clinic_employees.staff_type']);
    }

    /**
     * @param  Collection<int, ClinicEmployee>  $team
     * @return array<int, array{days: list<int>, from: string, to: string}>
     */
    private function rosterRows(Collection $team): array
    {
        return $this->book->rosters($team->pluck('id')->all())->map(fn (Collection $rows) => [
            'days' => $rows->pluck('day_of_week')->values()->all(),
            'from' => substr((string) $rows->first()->starts_at, 0, 5),
            'to' => substr((string) $rows->first()->ends_at, 0, 5),
            'shift_id' => $rows->first()->clinic_shift_id,
        ])->all();
    }

    /** A "Y-m-d" from the address bar, kept between `$earliest` and `$latest`; anything else gives `$latest`. */
    private function day(string $value, CarbonImmutable $latest, ?CarbonImmutable $earliest = null): CarbonImmutable
    {
        $earliest ??= $latest->subDays(AttendanceBook::CORRECTION_DAYS);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return $latest;
        }

        return $value > $latest->toDateString() || $value < $earliest->toDateString() ? $latest : CarbonImmutable::parse($value);
    }
}
