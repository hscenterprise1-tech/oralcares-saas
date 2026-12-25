<?php

namespace App\Services\Staff;

use App\AppointmentStatus;
use App\ClinicPermission;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\ClinicalProcedure;
use App\Models\ClinicalSpecialty;
use App\Models\ClinicEmployee;
use App\Models\Leave;
use App\Models\Practitioner;
use App\Models\PractitionerQualification;
use App\Models\SecurityAuditLog;
use App\Models\StaffDocumentType;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\Patient\ClinicSpecialties;
use App\Services\Physio\PhysioCareSummary;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicClock;
use App\Support\Specialty\PracticeAreas;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * How a staff record reads on the staff list and on its profile page.
 *
 * The profile carries every section at once (each query bounded), so tabs
 * switch without a round trip. Sensitive files are never part of it: only
 * document metadata, with downloads going through an authorised route.
 */
class StaffProfileView
{
    public function __construct(
        protected StaffDirectory $directory,
        protected StaffDocumentChecklist $checklist,
        protected PractitionerScheduleEditor $schedules,
        protected LeaveWorkflow $leaves,
        protected ClinicAccess $access,
    ) {}

    /**
     * @return list<array{value: string, label: string, clinical: bool}>
     */
    public function staffTypeOptions(): array
    {
        $clinic = app(ClinicContext::class)->clinic();
        $hidePhysio = $clinic !== null && app(ClinicSpecialties::class)->active($clinic, PhysioCareSummary::SPECIALTY) === null;

        return collect(StaffDirectory::staffTypes())
            ->reject(fn (array $meta, string $key) => $hidePhysio && in_array($key, StaffDirectory::PHYSIO_ONLY_TYPES, true))
            ->map(fn (array $meta, string $key) => ['value' => $key, 'label' => $meta['label'], 'clinical' => (bool) $meta['clinical']])
            ->values()->all();
    }

    /**
     * A staff list row: no contact details beyond what the list needs.
     *
     * @return array<string, mixed>
     */
    public function row(ClinicEmployee $employee, ?string $lastActivity): array
    {
        $profile = $employee->relationLoaded('practitionerProfile') ? $employee->practitionerProfile : null;
        $invitation = $employee->relationLoaded('invitations') ? $employee->invitations->first() : null;

        return [
            'id' => $employee->id,
            'name' => $employee->name,
            'employee_code' => $employee->employee_code,
            'designation' => $employee->designation,
            'photo_url' => $employee->photo_path ? route('admin.employees.photo', $employee) : null,
            'roles' => $employee->relationLoaded('roles') ? $employee->roles->pluck('name')->values() : [],
            'staff_type' => $employee->staff_type,
            'staff_type_label' => StaffDirectory::typeLabel($employee->staff_type) ?? ($profile ? ($profile->profession ?: 'Practitioner') : null),
            'primary_branch' => $employee->primaryBranch?->name ?? ($employee->relationLoaded('branches') && $employee->branches->count() === 1 ? $employee->branches->first()->name : null),
            'branch_count' => $employee->relationLoaded('branches') ? $employee->branches->count() : 0,
            'status' => $employee->status?->value,
            'tab' => StaffDirectory::tabOf($employee->status),
            'is_practitioner' => $profile !== null,
            'specialty' => $profile ? ($profile->primarySpecialty?->name ?? $profile->specialty) : null,
            'headline' => $profile ? $this->headline($profile) : null,
            'has_login' => $employee->user_id !== null,
            'invitation_pending' => $invitation !== null,
            'last_activity' => $lastActivity,
        ];
    }

    /**
     * "MDS (Orthodontics)": the highest qualification on record.
     */
    public function headline(Practitioner $profile): ?string
    {
        $rank = ['doctorate' => 0, 'fellowship' => 1, 'master' => 2, 'diploma' => 3, 'bachelor' => 4, 'certification' => 5, 'other' => 6];
        $records = $profile->relationLoaded('qualificationRecords') ? $profile->qualificationRecords : $profile->qualificationRecords()->get();
        $top = $records->sortBy(fn (PractitionerQualification $q) => [$rank[$q->degree_type] ?? 9, $q->position])->first();

        return $top?->label() ?? ($profile->qualifications ?: null);
    }

    /**
     * Everything the profile page shows.
     *
     * @return array<string, mixed>
     */
    public function profile(ClinicContext $context, ClinicEmployee $employee, User $viewer, string $tab): array
    {
        $clinic = $context->clinic();
        $employee->load([
            'user:id,email',
            'branches:id,name',
            'primaryBranch:id,name',
            'departments:id,name',
            'roles',
            'services:id',
            'practitionerProfile' => fn ($q) => $q->withoutGlobalScopes()->with(['qualificationRecords', 'primarySpecialty:id,name,practice_area_key', 'specialties' => fn ($s) => $s->withoutGlobalScopes()]),
            'invitations' => fn ($query) => $query->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->latest(),
        ]);

        $profile = $employee->practitionerProfile;
        $today = ClinicClock::today();
        $reachable = $this->directory->branches($clinic, $context->membership());
        $reachableIds = $reachable->pluck('id')->map(fn ($id) => (int) $id)->all();
        $branchScope = $this->directory->clinicWide($context->membership()) ? null : $reachableIds;
        $lastActivity = $employee->user_id ? $this->directory->lastActivity($clinic, [(int) $employee->user_id])->get($employee->user_id) : null;

        $can = [
            'edit' => $viewer->hasClinicPermission(ClinicPermission::StaffManage),
            'practitioner' => $viewer->hasClinicPermission(ClinicPermission::PractitionerManage),
            'consultationFee' => $this->directory->clinicWide($context->membership()),
            'verify' => $viewer->hasClinicPermission(ClinicPermission::StaffDocumentsVerify),
            'roles' => $viewer->hasClinicPermission(ClinicPermission::RolesManage),
            'approveLeave' => $viewer->hasClinicPermission(ClinicPermission::LeaveApprove),
            'appointments' => $viewer->hasClinicPermission(ClinicPermission::AppointmentView),
        ];

        $leaves = Leave::query()
            ->where('clinic_id', $clinic->id)
            ->where('employee_id', $employee->id)
            ->with(['decider:id,name'])
            ->orderByDesc('start_date')
            ->limit(30)
            ->get();
        $affected = $this->leaves->affectedCounts($leaves, $branchScope);

        $upcoming = Appointment::withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)
            ->where('practitioner_id', $employee->id)
            ->when($branchScope !== null, fn ($q) => $q->whereIn('branch_id', $branchScope))
            ->where('scheduled_at', '>=', $today)
            ->whereIn('status', array_map(fn (AppointmentStatus $status) => $status->value, AppointmentStatus::checkable()))
            ->with(['patient:id,first_name,last_name,name', 'service:id,name', 'branch:id,name'])
            ->orderBy('scheduled_at')
            ->limit(12)
            ->get();

        return [
            'tab' => $tab,
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->name,
                'email' => $employee->email,
                'phone' => $employee->phone,
                'status' => $employee->status?->value,
                'status_tab' => StaffDirectory::tabOf($employee->status),
                'status_changed_at' => $employee->status_changed_at?->toIso8601String(),
                'staff_type' => $employee->staff_type,
                'staff_type_label' => StaffDirectory::typeLabel($employee->staff_type) ?? ($profile ? ($profile->profession ?: 'Practitioner') : null),
                'employee_code' => $employee->employee_code,
                'designation' => $employee->designation,
                'employment_type' => $employee->employment_type,
                'employment_type_label' => $employee->employment_type ? config("clinic_staff.employment_types.{$employee->employment_type}") : null,
                'emergency_contact_name' => $employee->emergency_contact_name,
                'emergency_contact_phone' => $employee->emergency_contact_phone,
                'photo_url' => $employee->photo_path ? route('admin.employees.photo', $employee) : null,
                'date_of_birth' => $employee->date_of_birth?->toDateString(),
                'gender' => $employee->gender,
                'joining_date' => $employee->joining_date?->toDateString(),
                'notes' => $employee->notes,
                'primary_branch' => $employee->primaryBranch ? ['id' => $employee->primaryBranch->id, 'name' => $employee->primaryBranch->name] : null,
                'branches' => $employee->branches->map(fn (Branch $branch) => [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'is_active' => (bool) ($branch->pivot->is_active ?? true),
                    'is_primary' => $branch->id === $employee->primary_branch_id,
                    'editable' => in_array((int) $branch->id, $reachableIds, true),
                ])->values(),
                'departments' => $employee->departments->pluck('name')->values(),
                'roles' => $employee->roles->pluck('name')->values(),
                'has_login' => $employee->user_id !== null,
                'login_email' => $employee->user?->email,
                'invitation' => ($invite = $employee->invitations->first()) ? ['email' => $invite->email, 'expires_at' => $invite->expires_at?->toIso8601String()] : null,
                'created_at' => $employee->created_at?->toIso8601String(),
                'last_activity' => $lastActivity,
                'is_self' => $employee->user_id !== null && (int) $employee->user_id === (int) $viewer->id,
            ],
            'practitioner' => $profile ? $this->practitioner($profile, $today) : null,
            'services' => $profile ? [
                'catalogue' => ClinicalProcedure::withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('is_active', true)->orderBy('category')->orderBy('name')->limit(300)->get(['id', 'name', 'category', 'default_duration_minutes'])
                    ->map(fn (ClinicalProcedure $service) => ['id' => $service->id, 'name' => $service->name, 'category' => $service->category, 'duration_minutes' => $service->default_duration_minutes])->values(),
                'selected' => $employee->services->pluck('id')->map(fn ($id) => (int) $id)->values(),
            ] : null,
            'schedule' => $profile ? [
                'weekly' => (object) $this->schedules->weekly($employee),
            ] : null,
            'leave' => $leaves->map(fn (Leave $leave) => [
                'id' => $leave->id,
                'type' => $leave->leave_type,
                'type_label' => config("clinic_staff.leave_types.{$leave->leave_type}", ucfirst((string) $leave->leave_type)),
                'status' => $leave->status,
                'start_date' => $leave->start_date->toDateString(),
                'end_date' => $leave->end_date->toDateString(),
                'reason' => $leave->reason,
                'note' => $leave->note,
                'decision_note' => $leave->decision_note,
                'decided_by' => $leave->decider?->name,
                'affected' => $affected[$leave->id] ?? 0,
            ])->values(),
            'appointments' => $upcoming->map(fn (Appointment $appointment) => [
                'id' => $appointment->id,
                'start' => $appointment->scheduled_at->format('Y-m-d\TH:i:s'),
                'patient' => $appointment->patient?->full_name ?? $appointment->prospect_name ?? 'New patient',
                'service' => $appointment->service?->name,
                'branch' => $appointment->branch?->name,
                'status' => $appointment->status->value,
            ])->values(),
            'documents' => $this->checklist->forEmployee($clinic, $employee),
            'documentTypes' => StaffDocumentType::withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('is_active', true)->orderBy('position')->get(['id', 'name', 'audience', 'has_expiry'])
                ->filter(fn (StaffDocumentType $type) => $type->audience === 'all' || ($type->audience === 'practitioner') === ($profile !== null))
                ->values(),
            'activity' => $this->activity($clinic->id, $employee),
            'options' => [
                'branches' => $reachable->map(fn (Branch $branch) => ['id' => $branch->id, 'name' => $branch->name])->values(),
                'staffTypes' => $this->staffTypeOptions(),
                'degreeTypes' => config('clinic_staff.degree_types'),
                'registrationTypes' => config('clinic_staff.registration_types'),
                'leaveTypes' => config('clinic_staff.leave_types'),
                'specialties' => $profile ? $this->specialtyOptions($clinic->organization_id, $context) : [],
                'upload' => ['mimes' => StaffDocumentService::MIMES, 'max_kb' => StaffDocumentService::MAX_KB],
            ],
            'can' => $can,
            'branchRoles' => app(BranchRoles::class)->forEmployee($employee, $clinic, $context->membership()),
            'links' => [
                'branchRoles' => route('admin.branch-access.update', $employee),
                'index' => route('admin.employees.index'),
                'edit' => route('admin.employees.edit', $employee),
                'self' => route('admin.employees.show', $employee),
                'invite' => route('admin.invitations.store'),
                'logins' => route('admin.logins.index'),
                'leave' => route('clinic.leave.index'),
                'appointments' => route('clinic.appointments.index'),
                'documentSettings' => route('admin.staff-documents.settings'),
            ],
        ];
    }

    /**
     * A staff member's own record for "My profile": who they are, their registration, qualifications, the services they
     * offer and the hours they work, read-only. No documents, pay, activity or other staff, and no photo route (that
     * one belongs to staff managers); changes stay with the clinic admin.
     *
     * @return array<string, mixed>
     */
    public function own(ClinicEmployee $employee): array
    {
        $employee->load([
            'branches:id,name',
            'primaryBranch:id,name',
            'services:id',
            'practitionerProfile' => fn ($q) => $q->withoutGlobalScopes()->with(['qualificationRecords', 'primarySpecialty:id,name,practice_area_key', 'specialties' => fn ($s) => $s->withoutGlobalScopes()]),
        ]);
        $profile = $employee->practitionerProfile;
        $branchNames = $employee->branches->pluck('name', 'id');
        $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];

        return [
            'employee' => [
                'name' => $employee->name,
                'email' => $employee->email,
                'phone' => $employee->phone,
                'staff_type_label' => StaffDirectory::typeLabel($employee->staff_type) ?? ($profile ? ($profile->profession ?: 'Practitioner') : null),
                'joining_date' => $employee->joining_date?->toDateString(),
                'primary_branch' => $employee->primaryBranch?->name ?? $employee->branches->first()?->name,
                'branches' => $employee->branches->pluck('name')->values(),
            ],
            'practitioner' => $profile ? Arr::except($this->practitioner($profile, ClinicClock::today()), ['id', 'consultation_fee', 'is_active']) : null,
            'services' => $profile
                ? ClinicalProcedure::withoutGlobalScopes()->where('clinic_id', $employee->clinic_id)->whereIn('id', $employee->services->pluck('id'))->orderBy('category')->orderBy('name')->limit(100)->get(['name', 'category'])
                    ->map(fn (ClinicalProcedure $service) => ['name' => $service->name, 'category' => $service->category])->values()->all()
                : [],
            'schedule' => $profile
                ? collect($this->schedules->weekly($employee))->map(fn (array $weekdays, int|string $branchId) => [
                    'branch' => $branchNames->get((int) $branchId, 'Branch'),
                    'days' => collect($days)->map(fn (string $label, int $weekday) => [
                        'day' => $label,
                        'shifts' => collect($weekdays[$weekday] ?? [])->map(fn (array $shift) => "{$shift['start']} to {$shift['end']}")->values()->all(),
                    ])->values()->all(),
                ])->values()->all()
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function practitioner(Practitioner $profile, $today): array
    {
        $expires = $profile->registration_expires_at;
        $areas = app(PracticeAreas::class);

        return [
            'id' => $profile->id,
            'profession' => $profile->profession,
            'headline' => $this->headline($profile),
            'credentials' => $profile->credentials(),
            // What choosing this practitioner resolves to at the desk: module · area.
            'practice' => collect($profile->practiceAreaKeys())->map(fn (string $key) => [
                'key' => $key,
                'label' => $areas->get($key)['label'],
                'module' => $areas->moduleLabel($areas->get($key)['module']),
            ])->values()->all(),
            'primary_specialty' => $profile->primarySpecialty ? ['id' => $profile->primarySpecialty->id, 'name' => $profile->primarySpecialty->name, 'area' => $profile->primarySpecialty->practice_area_key] : ($profile->specialty ? ['id' => null, 'name' => $profile->specialty, 'area' => $areas->match($profile->specialty)] : null),
            'additional_specialties' => $profile->specialties->map(fn (ClinicalSpecialty $specialty) => ['id' => $specialty->id, 'name' => $specialty->name, 'area' => $specialty->practice_area_key])->values(),
            'experience_years' => $profile->experience_years,
            'consultation_fee' => $profile->consultation_fee !== null ? (float) $profile->consultation_fee : null,
            'bio' => $profile->bio,
            'is_active' => (bool) $profile->is_active,
            'registration' => [
                'number' => $profile->registration_number,
                'authority' => $profile->registration_authority,
                'state' => $profile->registration_state,
                'type' => $profile->registration_type,
                'date' => $profile->registration_date?->toDateString(),
                'expires_at' => $expires?->toDateString(),
                'expiry_state' => ! $expires ? null : ($expires->lt($today) ? 'expired' : ($expires->lte($today->addDays((int) config('clinic_staff.expiring_soon_days', 30))) ? 'expiring_soon' : 'valid')),
            ],
            'qualifications' => $profile->qualificationRecords->map(fn (PractitionerQualification $q) => [
                'id' => $q->id,
                'label' => $q->label(),
                'qualification' => $q->qualification,
                'degree_type' => $q->degree_type,
                'specialization' => $q->specialization,
                'institution' => $q->institution,
                'year' => $q->year,
                'country' => $q->country,
                'state' => $q->state,
                'staff_document_id' => $q->staff_document_id,
                'verification_status' => $q->verification_status,
            ])->values(),
        ];
    }

    /**
     * The organisation's specialty catalogue, plus suggestions from the
     * global catalogue for the clinic's field that it does not have yet.
     *
     * @return list<array{id: int|null, key: string|null, name: string}>
     */
    private function specialtyOptions(int $organizationId, ClinicContext $context): array
    {
        $areas = app(PracticeAreas::class);
        $own = ClinicalSpecialty::withoutGlobalScopes()->where('organization_id', $organizationId)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'practice_area_key']);
        // A row recorded before areas existed ("Orthodontics") stands for its area.
        $areaOf = fn (ClinicalSpecialty $specialty) => $areas->get($specialty->practice_area_key) ? $specialty->practice_area_key : $areas->match($specialty->name);

        // The practice areas of every module the clinic practises, grouped by module.
        $modules = collect($this->access->specialties())->map(fn (string $specialty) => $areas->moduleOfSpecialty($specialty))->filter()->unique();
        $areaOptions = $modules->flatMap(fn (string $module) => collect($areas->ofModule($module))->map(fn (array $area, string $key) => [
            'id' => $own->first(fn (ClinicalSpecialty $specialty) => $areaOf($specialty) === $key)?->id,
            'key' => null,
            'area' => $key,
            'name' => $area['label'],
            'group' => $areas->moduleLabel($module),
        ])->values());

        $custom = $own->filter(fn (ClinicalSpecialty $specialty) => $areaOf($specialty) === null);
        $categories = collect($this->access->specialties())
            ->flatMap(fn (string $specialty) => config("clinic_staff.specialty_categories.{$specialty}", []))
            ->unique()->values()->all();

        $suggested = $categories === [] ? collect() : DB::table('healthcare_specialty_masters')
            ->whereIn('category', $categories)
            ->where('is_active', true)
            ->orderBy('position')
            ->limit(60)
            ->get(['key', 'name'])
            ->reject(fn ($master) => $areas->match($master->name) !== null
                || $own->contains(fn (ClinicalSpecialty $specialty) => strcasecmp($specialty->name, $master->name) === 0));

        return [
            ...$areaOptions->all(),
            ...$custom->map(fn (ClinicalSpecialty $specialty) => ['id' => $specialty->id, 'key' => null, 'area' => null, 'name' => $specialty->name, 'group' => 'Other specialties'])->values()->all(),
            ...$suggested->map(fn ($master) => ['id' => null, 'key' => $master->key, 'area' => null, 'name' => $master->name, 'group' => 'Other specialties'])->values()->all(),
        ];
    }

    /**
     * Recent audit events about this staff member, newest first.
     *
     * @return list<array{event: string, at: string|null, actor: string|null}>
     */
    private function activity(int $clinicId, ClinicEmployee $employee): array
    {
        $logs = SecurityAuditLog::query()
            ->where('clinic_id', $clinicId)
            ->where(fn ($q) => $q
                ->where(fn ($subject) => $subject->where('subject_type', 'ClinicEmployee')->where('subject_id', $employee->id))
                ->when($employee->user_id, fn ($actor) => $actor->orWhere('actor_user_id', $employee->user_id)))
            ->orderByDesc('id')
            ->limit(20)
            ->get(['event', 'occurred_at', 'actor_user_id']);

        $names = User::query()->whereIn('id', $logs->pluck('actor_user_id')->filter())->pluck('name', 'id');

        return $logs->map(fn (SecurityAuditLog $log) => [
            'event' => $log->event,
            'at' => $log->occurred_at?->toIso8601String(),
            'actor' => $log->actor_user_id ? ($names[$log->actor_user_id] ?? null) : null,
        ])->values()->all();
    }
}
