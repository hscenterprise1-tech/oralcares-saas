<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\AppointmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicHoliday;
use App\Services\Appointments\AppointmentSettingsService;
use App\Services\Appointments\ClinicHolidays;
use App\Services\Clinic\BranchAccess;
use App\Services\ClinicContext;
use App\Services\Security\SecurityAudit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The days the clinic is closed. A holiday is for every branch or one, once
 * or every year; booking is refused on it and the calendar shows it closed.
 * Appointments already booked on a day that becomes a holiday are not
 * touched: the page says how many there are so the desk can move them.
 */
class HolidayController extends Controller
{
    private const LIMIT = 200;

    /** The longest closure added in one go. */
    private const RANGE_DAYS = 31;

    public function __construct(
        protected ClinicContext $clinicContext,
        protected ClinicHolidays $holidays,
    ) {}

    /** Holidays are managed inside each branch; old links land on the main one. */
    public function index(): RedirectResponse
    {
        $branch = app(BranchAccess::class)->query()->orderByDesc('branches.is_main')->orderBy('branches.name')->first();

        return $branch
            ? redirect()->route('admin.branches.show', ['branch' => $branch->id, 'section' => 'holidays'])
            : redirect()->route('admin.branches.index');
    }

    /** `branch_id` for one branch, `branch_ids` for several, neither for all of them. */
    public function store(Request $request): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $data = $this->validated($request) + $request->validate([
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:holiday_date', 'before_or_equal:2100-12-31'],
            'branch_ids' => ['sometimes', 'array', 'min:1', 'max:200'],
            'branch_ids.*' => ['integer', 'distinct'],
        ]);
        $targets = isset($data['branch_ids']) ? array_map('intval', $data['branch_ids']) : [isset($data['branch_id']) ? (int) $data['branch_id'] : null];
        foreach ($targets as $branchId) {
            $this->authorizeBranch($branchId);
        }

        $first = CarbonImmutable::parse($data['holiday_date']);
        $last = CarbonImmutable::parse($data['end_date'] ?? $data['holiday_date']);
        if ($first->diffInDays($last) >= self::RANGE_DAYS) {
            return back()->withErrors(['end_date' => 'Add at most '.self::RANGE_DAYS.' days at once.']);
        }

        // One row a day and branch, so each can be changed or removed on its own.
        $rows = [];
        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            foreach ($targets as $branchId) {
                if (! $this->taken($clinic, $day->toDateString(), $branchId)) {
                    $rows[] = [$day->toDateString(), $branchId];
                }
            }
        }
        if ($rows === []) {
            return back()->withErrors(['holiday_date' => 'That day is already a holiday for this branch selection.']);
        }
        if (ClinicHoliday::query()->where('clinic_id', $clinic->id)->count() + count($rows) > self::LIMIT) {
            return back()->withErrors(['holiday_date' => 'This clinic can keep '.self::LIMIT.' holidays. Remove ones that have passed first.']);
        }

        DB::transaction(function () use ($clinic, $data, $rows, $request) {
            foreach ($rows as [$date, $branchId]) {
                $holiday = ClinicHoliday::create([
                    'clinic_id' => $clinic->id,
                    'branch_id' => $branchId,
                    'name' => trim($data['name']),
                    'holiday_date' => $date,
                    'repeats_yearly' => (bool) ($data['repeats_yearly'] ?? false),
                    'created_by_user_id' => $request->user()->id,
                ]);
                app(SecurityAudit::class)->record('clinic.holiday_added', $holiday, ['date' => $date, 'branch_id' => $branchId, 'repeats_yearly' => $holiday->repeats_yearly]);
            }
        });

        $booked = array_sum(array_map(fn (array $row) => $this->bookedOn($clinic, $row[0], $row[1]), $rows));
        $days = count(array_unique(array_column($rows, 0)));

        return back()->with('success', $this->savedMessage($days === 1 ? 'Holiday added.' : $days.' holidays added.', $booked));
    }

    /** Closed days once typed into the calendar's settings become ordinary holidays for every branch. */
    public function importCalendarDays(Request $request, AppointmentSettingsService $settings): RedirectResponse
    {
        app(BranchAccess::class)->authorizeClinicWide();
        $clinic = $this->clinicContext->clinic();
        $current = $settings->resolve($clinic);

        DB::transaction(function () use ($clinic, $current, $settings, $request) {
            foreach ($current['holidays'] as $date) {
                if (! $this->taken($clinic, $date, null)) {
                    ClinicHoliday::create(['clinic_id' => $clinic->id, 'branch_id' => null, 'name' => 'Holiday', 'holiday_date' => $date, 'repeats_yearly' => false, 'created_by_user_id' => $request->user()->id]);
                }
            }
            $settings->update($clinic, [...$current, 'holidays' => []], $request->user());
        });

        return back()->with('success', 'Calendar holidays moved here.');
    }

    public function update(Request $request, int $holiday): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $record = ClinicHoliday::query()->where('clinic_id', $clinic->id)->findOrFail($holiday);
        $this->authorizeBranch($record->branch_id);

        $data = $this->validated($request);
        $branchId = $data['branch_id'] ?? null;
        $this->authorizeBranch($branchId);

        if ($this->taken($clinic, $data['holiday_date'], $branchId, $record->id)) {
            return back()->withErrors(['holiday_date' => 'That day is already a holiday for this branch selection.']);
        }

        $record->update([
            'name' => trim($data['name']),
            'holiday_date' => $data['holiday_date'],
            'repeats_yearly' => (bool) ($data['repeats_yearly'] ?? false),
            'branch_id' => $branchId,
        ]);
        app(SecurityAudit::class)->record('clinic.holiday_changed', $record, ['date' => $data['holiday_date'], 'branch_id' => $branchId]);

        return back()->with('success', $this->savedMessage('Holiday saved.', $this->bookedOn($clinic, $data['holiday_date'], $branchId)));
    }

    public function destroy(int $holiday): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $record = ClinicHoliday::query()->where('clinic_id', $clinic->id)->findOrFail($holiday);
        $this->authorizeBranch($record->branch_id);
        app(SecurityAudit::class)->record('clinic.holiday_removed', $record, ['date' => $record->holiday_date->toDateString(), 'branch_id' => $record->branch_id]);
        $record->delete();

        return back()->with('success', 'Holiday removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'holiday_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:2100-12-31'],
            'repeats_yearly' => ['sometimes', 'boolean'],
            'branch_id' => ['nullable', 'integer'],
        ]);
    }

    private function mayChange(?int $branchId): bool
    {
        $access = app(BranchAccess::class);

        return $branchId === null ? $access->clinicWide() : in_array($branchId, $access->ids(), true);
    }

    /** A holiday for all branches needs clinic-wide access; one branch needs access to it. */
    private function authorizeBranch(?int $branchId): void
    {
        if ($branchId !== null) {
            Branch::query()->where('clinic_id', $this->clinicContext->clinic()->id)->findOrFail($branchId);
        }

        abort_unless($this->mayChange($branchId), 403, 'You do not have access to this branch.');
    }

    private function taken(Clinic $clinic, string $date, ?int $branchId, ?int $except = null): bool
    {
        return ClinicHoliday::query()->where('clinic_id', $clinic->id)->whereDate('holiday_date', $date)
            ->where('branch_id', $branchId)->when($except, fn ($query) => $query->whereKeyNot($except))->exists();
    }

    private function savedMessage(string $message, int $booked): string
    {
        return $booked > 0
            ? "{$message} {$booked} appointment".($booked === 1 ? ' is' : 's are').' already booked and '.($booked === 1 ? 'was' : 'were').' not changed: move them from the calendar.'
            : $message;
    }

    /** Live appointments already on a day, at one branch or all. */
    private function bookedOn(Clinic $clinic, string $date, ?int $branchId): int
    {
        return Appointment::withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->whereBetween('scheduled_at', [$date.' 00:00:00', $date.' 23:59:59'])
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value, AppointmentStatus::Completed->value])
            ->count();
    }
}
