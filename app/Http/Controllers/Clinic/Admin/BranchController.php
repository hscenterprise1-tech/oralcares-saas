<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\BranchStatus;
use App\Exceptions\ResourceLimitExceededException;
use App\Http\Controllers\Concerns\LinksInfrastructurePages;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ClinicDepartment;
use App\Models\ClinicEmployee;
use App\Models\ClinicHoliday;
use App\Models\ClinicOperatingHour;
use App\Models\ClinicRoom;
use App\Services\Appointments\AppointmentSettingsService;
use App\Services\Appointments\ClinicHolidays;
use App\Services\Clinic\BranchAccess;
use App\Services\Clinic\BranchLayout;
use App\Services\ClinicContext;
use App\Services\QueueRoutingService;
use App\Services\Reception\PatientFlowConfigService;
use App\Services\ResourceLimitService;
use App\Services\ResourceService;
use App\Services\RetainedClinicalHistory;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use App\VisitPriority;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    use LinksInfrastructurePages;

    private const PER_PAGE = 24;

    public function __construct(
        protected ClinicContext $context,
        protected BranchAccess $access,
        protected BranchLayout $layout,
    ) {}

    /**
     * The branches this member may manage, searched and filtered, a page at a time.
     */
    public function index(Request $request, ResourceLimitService $limits): Response
    {
        $clinic = $this->context->clinic();
        $search = trim((string) $request->query('search', ''));
        $status = BranchStatus::tryFrom((string) $request->query('status', ''));

        $page = $this->access->query()
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
                $query->where(fn ($match) => $match->where('branches.name', 'like', $like)->orWhere('branches.slug', 'like', $like)->orWhere('branches.city', 'like', $like));
            })
            ->when($status, fn ($query) => $query->where('branches.status', $status))
            ->with('operatingHours')
            ->orderByDesc('branches.is_main')
            ->orderBy('branches.name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $summary = $this->summaries($page->getCollection());
        $subscription = $limits->getActiveSubscription($clinic);

        return Inertia::render('ClinicPortal/Admin/Branches', [
            'links' => $this->links(),
            'branches' => $page->getCollection()->map(fn (Branch $branch) => [...$this->transform($branch), ...$summary[$branch->id]])->values(),
            'pagination' => ['total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem(), 'prev' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
            'filters' => ['search' => $search, 'status' => $status?->value ?? ''],
            'branchStatuses' => BranchStatus::cases(),
            // Surfaced up front rather than only on a failed create — the
            // admin should see they're approaching the cap, not just hit it.
            'branchLimit' => [
                'current' => $limits->getCurrentBranchCount($clinic),
                'allowed' => $subscription ? $limits->getAllowedBranches($subscription) : null,
            ],
            'canManageAll' => $this->access->clinicWide(),
            'totals' => $this->totals(),
            'staffOptions' => $this->staffOptions(),
        ]);
    }

    /**
     * One branch: who works there, its floors and rooms, hours and closed days.
     */
    public function show(int $branch, QueueRoutingService $routing, PatientFlowConfigService $flow, ClinicHolidays $holidays, AppointmentSettingsService $appointments): Response
    {
        $branch = $this->access->find($branch);
        $clinic = $this->context->clinic();
        $branch->load('operatingHours');

        $people = ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', 'active')
            ->where(fn ($query) => $query
                ->whereHas('branches', fn ($placed) => $placed->withoutGlobalScopes()->where('branches.id', $branch->id))
                ->orWhereDoesntHave('branches', fn ($placed) => $placed->withoutGlobalScopes()))
            ->withExists(['practitionerProfile as is_doctor' => fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('name')
            ->get(['id', 'name', 'staff_type', 'primary_branch_id', 'user_id']);

        $from = ClinicClock::today();
        $closed = $holidays->between($clinic, $branch, $from, $from->addYear());
        ksort($closed);

        $clinicWide = $this->access->clinicWide();
        $nesting = ClinicRoom::supportsNesting();
        $chairDoctors = DB::table('clinic_employee_rooms as er')->join('clinic_rooms as r', 'r.id', '=', 'er.clinic_room_id')
            ->where('r.branch_id', $branch->id)->get(['er.clinic_room_id', 'er.clinic_employee_id'])->groupBy('clinic_room_id');
        $calendar = $appointments->resolve($clinic);

        // Upcoming holidays as rows, so each can be removed where it is listed.
        $holidayRows = ClinicHoliday::query()->where('clinic_id', $clinic->id)
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id))
            ->get()
            ->map(fn (ClinicHoliday $holiday) => [
                'id' => $holiday->id,
                'name' => $holiday->name,
                'date' => $holidays->occurrences($holiday, $from, $from->addYears(2))[0] ?? null,
                'repeats_yearly' => $holiday->repeats_yearly,
                'all_branches' => $holiday->branch_id === null,
                'editable' => $holiday->branch_id !== null || $clinicWide,
            ])
            ->whereNotNull('date')->sortBy('date')->values();

        return Inertia::render('ClinicPortal/Admin/BranchShow', [
            'links' => $this->links() + [
                'self' => route('admin.branches.show', $branch),
                'floors' => route('admin.branches.floors.store', $branch),
                'special_hours' => route('admin.branches.special-hours', $branch),
                'hours' => route('admin.branches.hours', $branch),
                'queue' => route('admin.branches.queue', $branch),
                'layout' => route('admin.layout.update'),
                'rooms_store' => route('admin.rooms.store'),
                'departments_store' => route('admin.departments.store'),
                'departments' => route('admin.departments.index'),
                'holiday_store' => route('admin.holidays.store'),
                'holiday_delete' => route('admin.holidays.destroy', ['holiday' => '__ID__']),
                'holiday_calendar' => route('admin.holidays.calendar'),
                'staff' => request()->user()->hasClinicPermission('staff.manage') ? route('admin.employees.index') : null,
            ],
            'branch' => [...$this->transform($branch), ...$this->summaries(new Collection([$branch]))[$branch->id]],
            'people' => $people->map(fn (ClinicEmployee $person) => [
                'id' => $person->id,
                'name' => $person->name,
                'role' => $person->staff_type,
                'is_doctor' => (bool) $person->is_doctor,
                'is_primary' => (int) $person->primary_branch_id === $branch->id,
                'has_login' => $person->user_id !== null,
            ])->values(),
            'rooms' => ClinicRoom::query()->where('branch_id', $branch->id)->orderBy('floor')->orderBy('name')->get()->map(fn (ClinicRoom $room) => [
                'id' => $room->id,
                'name' => $room->name,
                'key' => $room->key,
                'type' => $room->type,
                'floor' => $room->floor,
                'is_active' => $room->is_active,
                'parent_id' => $nesting ? $room->parent_id : null,
                'doctors' => $people->whereIn('id', $chairDoctors->get($room->id, collect())->pluck('clinic_employee_id'))->pluck('name')->values(),
            ]),
            'nesting' => $nesting,
            'doctorPlaces' => $routing->floorsOffered($clinic) ? $this->doctorPlaces($branch, $people->where('is_doctor', true)) : [],
            'floorsEnabled' => $flow->floorsEnabled($clinic),
            'departments' => ClinicDepartment::query()->where('clinic_id', $clinic->id)->orderBy('name')->get(['id', 'name', 'is_active'])->map(fn (ClinicDepartment $department) => [
                'id' => $department->id,
                'name' => $department->name,
                'is_active' => (bool) $department->is_active,
                'people' => $people->whereIn('id', DB::table('clinic_employee_departments')->where('clinic_department_id', $department->id)->pluck('clinic_employee_id'))->pluck('name')->values(),
            ]),
            'breaks' => (object) collect(range(0, 6))->mapWithKeys(fn (int $day) => [$day => $this->layout->breakOn($this->layout->breaks($branch->id), $calendar, $day)])->all(),
            'queueSettings' => [
                'own' => $this->layout->checkInOverride($branch->id) !== [],
                'clinic' => $flow->checkIn($clinic),
                'effective' => $flow->checkIn($clinic, $branch),
                'priorities' => array_map(fn (VisitPriority $priority) => ['value' => $priority->value, 'label' => $priority->label()], VisitPriority::cases()),
            ],
            'holidayRows' => $holidayRows,
            'calendarDays' => collect($calendar['holidays'])->filter(fn (string $date) => $date >= $from->toDateString())->values(),
            'branchOptions' => $this->access->query()->orderBy('branches.name')->get(['branches.id', 'branches.name'])->map(fn (Branch $option) => ['id' => $option->id, 'name' => $option->name, 'url' => route('admin.branches.show', $option->id)]),
            'floors' => $this->layout->floors([$branch->id])[$branch->id],
            'floorsOffered' => $routing->floorsOffered($clinic),
            'roomsEnabled' => $flow->roomsEnabled($clinic),
            'specialHours' => collect($this->layout->specialHours($branch->id))->where('date', '>=', $from->toDateString())->values(),
            'holidays' => collect($closed)->map(fn (string $name, string $date) => ['date' => $date, 'name' => $name])->values()->take(20),
            'staffOptions' => $this->staffOptions(),
            'today' => $from->toDateString(),
            'canManageAll' => $this->access->clinicWide(),
        ]);
    }

    /**
     * The floor and room set for each doctor of the branch. Both are optional.
     *
     * @param  BaseCollection<int, ClinicEmployee>  $doctors
     * @return list<array{id: int, name: string, floor: string|null, room_id: int|null, url: string}>
     */
    private function doctorPlaces(Branch $branch, BaseCollection $doctors): array
    {
        $floors = DB::table('clinic_employee_floors')->where('branch_id', $branch->id)->pluck('floor', 'clinic_employee_id');
        $rooms = DB::table('clinic_employee_rooms as er')->join('clinic_rooms as r', 'r.id', '=', 'er.clinic_room_id')
            ->where('r.branch_id', $branch->id)->where('r.is_active', true)->orderBy('r.name')->orderBy('r.id')
            ->get(['er.clinic_employee_id', 'r.id'])->unique('clinic_employee_id')->pluck('id', 'clinic_employee_id');

        return $doctors->map(fn (ClinicEmployee $doctor) => [
            'id' => $doctor->id,
            'name' => $doctor->name,
            'floor' => $floors->get($doctor->id),
            'room_id' => $rooms->has($doctor->id) ? (int) $rooms->get($doctor->id) : null,
            'url' => route('admin.rooms.placement', $doctor->id),
        ])->values()->all();
    }

    public function store(Request $request, ResourceLimitService $limits, ResourceService $resources): RedirectResponse
    {
        $this->access->authorizeClinicWide();
        $clinic = $this->context->clinic();

        $validated = $this->validateBranch($request);
        $operatingHours = $validated['operating_hours'] ?? [];
        $contact = array_intersect_key($validated, array_flip(['manager_employee_id', 'email']));
        $logo = $request->file('logo');
        unset($validated['operating_hours'], $validated['logo'], $validated['manager_employee_id'], $validated['email']);

        $validated['clinic_id'] = $clinic->id;

        try {
            $branch = DB::transaction(function () use ($request, $limits, $clinic, $validated, $contact, $operatingHours, $resources): Branch {
                $limits->assertBranchAvailable($clinic);

                // If this branch is set as main, unset any other main branch —
                // scoped to this clinic, never another tenant's.
                if ($request->boolean('is_main')) {
                    Branch::withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('is_main', true)->update(['is_main' => false]);
                }

                $branch = Branch::create($validated);
                $this->layout->saveContact($branch, $contact);
                $this->syncOperatingHours($branch, $operatingHours, $resources);

                return $branch;
            });
        } catch (ResourceLimitExceededException $e) {
            return back()->with('error', $e->getMessage());
        }

        // The logo needs the branch's own id for its storage path, so it's
        // stored right after create rather than folded into $validated.
        if ($logo) {
            $branch->update(['logo_path' => $logo->store("clinics/{$clinic->id}/branches/{$branch->id}", 'public')]);
        }

        app(SecurityAudit::class)->record('clinic.branch_created', $branch, ['name' => $branch->name]);

        return redirect()->route('admin.branches.index')->with('success', 'Branch created successfully.');
    }

    public function update(Request $request, int $branch, ResourceService $resources): RedirectResponse
    {
        $branch = $this->access->find($branch);
        $clinic = $this->context->clinic();

        $validated = $this->validateBranch($request, $branch);
        $operatingHours = $validated['operating_hours'] ?? [];
        $contact = array_intersect_key($validated, array_flip(['manager_employee_id', 'email']));
        unset($validated['operating_hours'], $validated['manager_employee_id'], $validated['email']);

        $makesMain = $request->boolean('is_main') && ! $branch->is_main;
        $dropsMain = $request->has('is_main') && ! $request->boolean('is_main') && $branch->is_main;

        if ($makesMain || $validated['status'] !== $branch->status->value) {
            $this->access->authorizeClinicWide();
        }

        if ($dropsMain) {
            throw ValidationException::withMessages(['is_main' => 'A clinic always has a main branch. Make another branch the main one instead.']);
        }

        if (($branch->is_main || $makesMain) && $validated['status'] !== BranchStatus::Active->value) {
            throw ValidationException::withMessages(['status' => 'The main branch must stay active.']);
        }

        $oldLogo = null;
        if ($request->hasFile('logo')) {
            $oldLogo = $branch->logo_path;
            $validated['logo_path'] = $request->file('logo')->store("clinics/{$clinic->id}/branches/{$branch->id}", 'public');
        }
        unset($validated['logo']);

        // A name the owner changed is a name they chose; the form resends an unchanged one, which changes nothing.
        if ($validated['name'] !== $branch->name) {
            $validated['name_is_default'] = false;
        }

        DB::transaction(function () use ($branch, $clinic, $makesMain, $validated, $contact, $operatingHours, $resources) {
            if ($makesMain) {
                Branch::withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('id', '!=', $branch->id)->update(['is_main' => false]);
            }

            $branch->update($validated);
            $this->layout->saveContact($branch, $contact);
            $this->syncOperatingHours($branch, $operatingHours, $resources);
        });

        if ($oldLogo) {
            Storage::disk('public')->delete($oldLogo);
        }

        app(SecurityAudit::class)->record('clinic.branch_updated', $branch, ['name' => $branch->name, 'status' => $branch->status->value]);

        return back(fallback: route('admin.branches.index'))->with('success', 'Branch updated successfully.');
    }

    public function destroy(int $branch, RetainedClinicalHistory $retained): RedirectResponse
    {
        $branch = $this->access->find($branch);
        $this->access->authorizeClinicWide();

        if ($branch->is_main) {
            return back()->with('error', 'Cannot delete the main branch. Please set another branch as main first.');
        }

        // A branch that has served patients keeps its records; it is
        // deactivated, never deleted (see RetainedClinicalHistory).
        $history = $retained->forBranch($branch);
        if ($history !== []) {
            return back()->with('error', "{$branch->name} has ".implode(', ', $history).' on record and cannot be deleted. Set it to inactive instead.');
        }

        // Someone placed at no branch works at all of them, so removing a
        // person's only branch would widen where they can work.
        $onlyHere = DB::table('clinic_employee_branches')->where('branch_id', $branch->id)
            ->whereNotIn('clinic_employee_id', DB::table('clinic_employee_branches')->select('clinic_employee_id')->where('branch_id', '!=', $branch->id))
            ->count();
        if ($onlyHere > 0) {
            return back()->with('error', "{$branch->name} is the only branch of {$onlyHere} staff. Move them under Staff first.");
        }

        app(SecurityAudit::class)->record('clinic.branch_deleted', $branch, ['name' => $branch->name]);
        $branch->delete();

        return redirect()->route('admin.branches.index')->with('success', 'Branch deleted successfully.');
    }

    /**
     * Doctors, staff, floors, rooms and chairs of each branch, and its manager,
     * in a fixed number of queries. Someone placed at no branch works at all.
     *
     * @param  Collection<int, Branch>  $branches
     * @return array<int, array<string, mixed>>
     */
    private function summaries(Collection $branches): array
    {
        $ids = $branches->modelKeys();
        $clinicId = $this->context->clinic()->id;

        $people = ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $clinicId)->where('status', 'active')
            ->withExists(['practitionerProfile as is_doctor' => fn ($query) => $query->withoutGlobalScopes()])
            ->get(['id', 'name']);
        $placements = DB::table('clinic_employee_branches')->whereIn('clinic_employee_id', $people->modelKeys())
            ->get(['clinic_employee_id', 'branch_id'])->groupBy('clinic_employee_id');
        $rooms = ClinicRoom::query()->whereIn('branch_id', $ids)->where('is_active', true)
            ->selectRaw('branch_id, type, count(*) as total')->groupBy('branch_id', 'type')->toBase()->get()->groupBy('branch_id');
        $floors = $this->layout->floors($ids);

        $summaries = [];
        foreach ($ids as $id) {
            $here = $people->filter(fn (ClinicEmployee $person) => ! $placements->has($person->id) || $placements->get($person->id)->contains('branch_id', $id));
            $contact = $this->layout->contact($id);
            $byType = $rooms->get($id, collect());

            $summaries[$id] = [
                'doctors_count' => $here->where('is_doctor', true)->count(),
                'staff_count' => $here->where('is_doctor', false)->count(),
                'floors_count' => collect($floors[$id])->where('active', true)->count(),
                'rooms_count' => (int) $byType->where('type', '!=', 'chair')->sum('total'),
                'chairs_count' => (int) $byType->where('type', 'chair')->sum('total'),
                'manager_employee_id' => $contact['manager_employee_id'],
                'manager_name' => $people->firstWhere('id', $contact['manager_employee_id'])?->name,
                'email' => $contact['email'],
            ];
        }

        return $summaries;
    }

    /**
     * Across every branch this member manages, not just the page shown.
     *
     * @return array{active: int, doctors: int, staff: int, chairs: int}
     */
    private function totals(): array
    {
        $ids = $this->access->ids();
        $people = ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $this->context->clinic()->id)->where('status', 'active')
            ->when(! $this->access->clinicWide(), fn ($query) => $query->where(fn ($mine) => $mine
                ->whereHas('branches', fn ($placed) => $placed->withoutGlobalScopes()->whereIn('branches.id', $ids))
                ->orWhereDoesntHave('branches', fn ($placed) => $placed->withoutGlobalScopes())));
        $doctors = (clone $people)->whereHas('practitionerProfile', fn ($query) => $query->withoutGlobalScopes())->count();

        return [
            'active' => $this->access->query()->where('branches.status', BranchStatus::Active)->count(),
            'doctors' => $doctors,
            'staff' => $people->count() - $doctors,
            'chairs' => ClinicRoom::query()->whereIn('branch_id', $ids)->where('is_active', true)->where('type', 'chair')->count(),
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function staffOptions(): array
    {
        return ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $this->context->clinic()->id)->where('status', 'active')
            ->orderBy('name')->get(['id', 'name'])->map(fn (ClinicEmployee $person) => ['id' => $person->id, 'name' => $person->name])->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateBranch(Request $request, ?Branch $branch = null): array
    {
        $clinic = $this->context->clinic();

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('branches')->ignore($branch?->id)->where(
                fn ($query) => $query->where('clinic_id', $clinic->id)
            )],
            'status' => ['required', Rule::enum(BranchStatus::class)],
            'is_main' => ['boolean'],

            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'pincode' => ['nullable', 'digits:6'],

            'phone' => ['nullable', 'string', 'max:20'],
            'whatsapp_number' => ['nullable', 'string', 'max:20'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'manager_employee_id' => ['sometimes', 'nullable', 'integer', Rule::exists('clinic_employees', 'id')->where('clinic_id', $clinic->id)],

            // A planning target, not a live count of `resources` rows.
            'resource_capacity' => ['nullable', 'integer', 'min:0'],

            'gstin' => ['nullable', 'string', 'max:15'],
            'clinical_establishment_registration_number' => ['nullable', 'string', 'max:255'],

            // Overrides the clinic's own name/logo when this branch is
            // active — see `Branch::getLogoUrlAttribute()` and
            // `HandleInertiaRequests::clinicContext()` for the fallback.
            'display_name' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],

            'operating_hours' => ['nullable', 'array', 'max:7'],
            'operating_hours.*.day_of_week' => ['required_with:operating_hours', 'integer', 'between:0,6', 'distinct'],
            'operating_hours.*.open_time' => ['required_with:operating_hours', 'date_format:H:i'],
            'operating_hours.*.close_time' => ['required_with:operating_hours', 'date_format:H:i', function (string $attribute, mixed $value, Closure $fail) use ($request) {
                $day = $request->input('operating_hours.'.explode('.', $attribute)[1], []);
                if (! filter_var($day['is_closed'] ?? false, FILTER_VALIDATE_BOOL) && $value <= ($day['open_time'] ?? '')) {
                    $fail('Closing time must be after opening time.');
                }
            }],
            'operating_hours.*.is_closed' => ['boolean'],
        ], ['pincode.digits' => 'A PIN code has 6 digits.', 'slug.unique' => 'Another branch already uses this code.']);
    }

    /**
     * @param  array<int, array{day_of_week: int, open_time: string, close_time: string, is_closed: bool}>  $days
     */
    protected function syncOperatingHours(Branch $branch, array $days, ResourceService $resources): void
    {
        foreach ($days as $day) {
            $resources->setOperatingHours(
                $branch,
                (int) $day['day_of_week'],
                $day['open_time'],
                $day['close_time'],
                (bool) ($day['is_closed'] ?? false)
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function transform(Branch $branch): array
    {
        return [
            'id' => $branch->id,
            'clinic_id' => $branch->clinic_id,
            'organization_id' => $branch->organization_id,
            'name' => $branch->name,
            'slug' => $branch->slug,
            'status' => $branch->status->value,
            'is_main' => $branch->is_main,
            'address_line1' => $branch->address_line1,
            'address_line2' => $branch->address_line2,
            'city' => $branch->city,
            'state' => $branch->state,
            'pincode' => $branch->pincode,
            'phone' => $branch->phone,
            'whatsapp_number' => $branch->whatsapp_number,
            'resource_capacity' => $branch->resource_capacity,
            'gstin' => $branch->gstin,
            'clinical_establishment_registration_number' => $branch->clinical_establishment_registration_number,
            'display_name' => $branch->display_name,
            'logo_url' => $branch->logo_url,
            'operating_hours' => $branch->operatingHours->map(fn ($hour) => [
                'day_of_week' => $hour->day_of_week,
                'open_time' => Carbon::parse($hour->open_time)->format('H:i'),
                'close_time' => Carbon::parse($hour->close_time)->format('H:i'),
                'is_closed' => $hour->is_closed,
            ])->values(),
            'today_hours_label' => $this->todayHoursLabel($branch->operatingHours),
            'today_state' => $this->todayState($branch),
            'show_url' => route('admin.branches.show', $branch),
            'created_at' => $branch->created_at,
            'updated_at' => $branch->updated_at,
        ];
    }

    /** Whether the branch opens today: a holiday wins over the weekly hours. */
    private function todayState(Branch $branch): string
    {
        if ($branch->clinic && app(ClinicHolidays::class)->on($branch->clinic, $branch, ClinicClock::today())) {
            return 'holiday';
        }
        $today = $branch->operatingHours->firstWhere('day_of_week', (int) ClinicClock::now()->format('w'));

        return $today ? ($today->is_closed ? 'closed' : 'open') : 'unset';
    }

    /**
     * @param  Collection<int, ClinicOperatingHour>  $hours
     */
    protected function todayHoursLabel(Collection $hours): string
    {
        // Same convention `ScheduleValidationService` reads bookings
        // against: PHP's `date('w')`, 0 = Sunday, on the clinic's own clock.
        $today = $hours->firstWhere('day_of_week', (int) ClinicClock::now()->format('w'));

        if (! $today) {
            return 'Hours not set';
        }

        if ($today->is_closed) {
            return 'Closed today';
        }

        return Carbon::parse($today->open_time)->format('g:i A').' – '.Carbon::parse($today->close_time)->format('g:i A');
    }
}
