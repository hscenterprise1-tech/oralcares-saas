<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\AppointmentStatus;
use App\Http\Controllers\Concerns\LinksSettingsPages;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicHoliday;
use App\Services\Appointments\AppointmentSettingsService;
use App\Services\Appointments\ClinicHolidays;
use App\Services\ClinicContext;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The days the clinic is closed. A holiday is for every branch or one, once
 * or every year; booking is refused on it and the calendar shows it closed.
 * Appointments already booked on a day that becomes a holiday are not
 * touched: the page says how many there are so the desk can move them.
 */
class HolidayController extends Controller
{
    use LinksSettingsPages;

    private const LIMIT = 200;

    public function __construct(
        protected ClinicContext $clinicContext,
        protected ClinicHolidays $holidays,
    ) {}

    public function index(AppointmentSettingsService $settings): Response
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $today = ClinicClock::today();
        $branches = Branch::query()->where('clinic_id', $clinic->id)->orderBy('name')->get(['id', 'name']);

        $rows = ClinicHoliday::query()->where('clinic_id', $clinic->id)->get()->map(function (ClinicHoliday $holiday) use ($clinic, $today, $branches) {
            $dates = $this->holidays->occurrences($holiday, $today, $today->addYears(2));
            $next = $dates[0] ?? null;

            return [
                'id' => $holiday->id,
                'name' => $holiday->name,
                'date' => $holiday->holiday_date->toDateString(),
                'next' => $next,
                'past' => $next === null,
                'repeats_yearly' => $holiday->repeats_yearly,
                'branch_id' => $holiday->branch_id,
                'branch' => $holiday->branch_id ? $branches->firstWhere('id', $holiday->branch_id)?->name : null,
                'booked' => $next ? $this->bookedOn($clinic, $next, $holiday->branch_id) : 0,
            ];
        })->sortBy(fn (array $row) => ($row['past'] ? '9' : '0').($row['next'] ?? $row['date']))->values();

        return Inertia::render('ClinicPortal/Settings/Holidays', [
            'settings_links' => $this->settingsLinks($clinic),
            'holidays' => $rows,
            'legacy' => collect($settings->resolve($clinic)['holidays'])->filter(fn (string $date) => $date >= $today->toDateString())->values(),
            'branches' => $branches,
            'today' => $today->toDateString(),
            'limit' => self::LIMIT,
            'links' => [
                'store' => route('admin.holidays.store', [], false),
                'destroy' => route('admin.holidays.destroy', ['holiday' => '__ID__'], false),
                'settings' => route('admin.settings.index', [], false),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'holiday_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:2100-12-31'],
            'repeats_yearly' => ['sometimes', 'boolean'],
            'branch_id' => ['nullable', 'integer'],
        ]);

        $branchId = $data['branch_id'] ?? null;
        if ($branchId !== null) {
            Branch::query()->where('clinic_id', $clinic->id)->findOrFail($branchId);
        }

        if (ClinicHoliday::query()->where('clinic_id', $clinic->id)->count() >= self::LIMIT) {
            return back()->withErrors(['holiday_date' => 'This clinic already has '.self::LIMIT.' holidays. Remove ones that have passed first.']);
        }

        $exists = ClinicHoliday::query()->where('clinic_id', $clinic->id)->whereDate('holiday_date', $data['holiday_date'])
            ->where('branch_id', $branchId)->exists();
        if ($exists) {
            return back()->withErrors(['holiday_date' => 'That day is already a holiday for this branch selection.']);
        }

        $holiday = ClinicHoliday::create([
            'clinic_id' => $clinic->id,
            'branch_id' => $branchId,
            'name' => trim($data['name']),
            'holiday_date' => $data['holiday_date'],
            'repeats_yearly' => (bool) ($data['repeats_yearly'] ?? false),
            'created_by_user_id' => $request->user()->id,
        ]);
        app(SecurityAudit::class)->record('clinic.holiday_added', $holiday, ['date' => $data['holiday_date'], 'branch_id' => $branchId, 'repeats_yearly' => $holiday->repeats_yearly]);

        $booked = $this->bookedOn($clinic, $data['holiday_date'], $branchId);

        return back()->with('success', $booked > 0
            ? "Holiday added. {$booked} appointment".($booked === 1 ? ' is' : 's are').' already booked that day and were not changed: move them from the calendar.'
            : 'Holiday added.');
    }

    public function destroy(int $holiday): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $record = ClinicHoliday::query()->where('clinic_id', $clinic->id)->findOrFail($holiday);
        app(SecurityAudit::class)->record('clinic.holiday_removed', $record, ['date' => $record->holiday_date->toDateString(), 'branch_id' => $record->branch_id]);
        $record->delete();

        return back()->with('success', 'Holiday removed.');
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
