<?php

namespace App\Services\Staff;

use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\Practitioner;
use App\Models\SecurityAuditLog;
use App\Models\StaffDocument;
use App\Models\User;
use App\Services\ResourceLimitService;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The numbers behind the team dashboard and the doctor directory.
 *
 * Everything starts from `StaffDirectory::visible`, so a manager limited to
 * some branches is counted and listed against those branches only. Seat use
 * comes from `ResourceLimitService`, the one place the plan's limits are
 * counted, so this screen can never disagree with what sign-in enforces.
 */
class TeamOverview
{
    /** Recent changes shown on the dashboard. */
    private const RECENT = 8;

    /** Audit events about people and their access. */
    private const EVENT_PREFIXES = ['staff.', 'invitation.', 'access.'];

    public function __construct(
        protected StaffDirectory $directory,
        protected ResourceLimitService $limits,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function dashboard(Clinic $clinic, ?ClinicMembership $viewer): array
    {
        $visible = $this->directory->visible($clinic, $viewer);
        $ids = (clone $visible)->pluck('clinic_employees.id');
        $today = ClinicClock::today();
        $soon = $today->addDays((int) config('clinic_staff.expiring_soon_days', 30));

        $byStatus = (clone $visible)->selectRaw('clinic_employees.status as status, COUNT(*) as total')->groupBy('clinic_employees.status')->pluck('total', 'status');
        $tabs = collect(StaffDirectory::TABS)->map(fn (array $statuses) => collect($statuses)->sum(fn ($status) => (int) ($byStatus[$status->value] ?? 0)));

        $byType = (clone $visible)->whereIn('clinic_employees.status', collect(StaffDirectory::TABS['active'])->map->value->all())
            ->selectRaw("COALESCE(clinic_employees.staff_type, 'other') as type, COUNT(*) as total")->groupBy('type')->pluck('total', 'type');

        $withLogin = (clone $visible)->whereNotNull('clinic_employees.user_id')->count();
        $pendingInvitations = DB::table('clinic_employee_invitations')
            ->where('clinic_id', $clinic->id)->whereIn('clinic_employee_id', $ids)
            ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count();
        $noBranch = (clone $visible)->whereDoesntHave('branches')
            ->whereIn('clinic_employees.status', collect(StaffDirectory::TABS['active'])->map->value->all())->count();

        $registrations = Practitioner::withoutGlobalScopes()->whereIn('clinic_employee_id', $ids)->where('is_active', true)->whereNotNull('registration_expires_at');
        $expired = (clone $registrations)->whereDate('registration_expires_at', '<', $today->toDateString())->count();
        $expiring = (clone $registrations)->whereDate('registration_expires_at', '>=', $today->toDateString())->whereDate('registration_expires_at', '<=', $soon->toDateString())->count();

        $documents = StaffDocument::withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereIn('clinic_employee_id', $ids)
            ->where('status', '!=', StaffDocument::REPLACED);
        $awaitingReview = (clone $documents)->where('status', StaffDocument::PENDING)->count();
        $documentsExpired = (clone $documents)->whereNotNull('expires_on')->whereDate('expires_on', '<', $today->toDateString())->count();

        return [
            'counts' => [
                'total' => $tabs->sum(),
                'tabs' => $tabs->all(),
                'with_login' => $withLogin,
                'profile_only' => max(0, $tabs->sum() - $withLogin),
                'pending_invitations' => $pendingInvitations,
                'no_branch' => $noBranch,
            ],
            'by_type' => collect($byType)->map(fn ($total, $type) => ['type' => $type, 'label' => StaffDirectory::typeLabel($type) ?? ucfirst((string) $type), 'total' => (int) $total])->sortByDesc('total')->values()->all(),
            'seats' => $this->seats($clinic),
            'attention' => [
                'registrations_expired' => $expired,
                'registrations_expiring' => $expiring,
                'documents_awaiting_review' => $awaitingReview,
                'documents_expired' => $documentsExpired,
            ],
            'recent' => $this->recent($clinic),
        ];
    }

    /**
     * Doctor and other practitioner rows, with what the directory filters on.
     *
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>}
     */
    public function doctors(Clinic $clinic, ?ClinicMembership $viewer): array
    {
        $today = ClinicClock::today();
        $soon = $today->addDays((int) config('clinic_staff.expiring_soon_days', 30));
        $showFee = $this->directory->clinicWide($viewer);

        $employees = $this->directory->visible($clinic, $viewer)
            ->whereHas('practitionerProfile', fn (Builder $q) => $q->withoutGlobalScopes())
            ->with([
                'branches:id,name',
                'primaryBranch:id,name',
                'practitionerProfile' => fn ($q) => $q->withoutGlobalScopes()->with(['primarySpecialty:id,name', 'qualificationRecords']),
                'invitations' => fn ($q) => $q->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now()),
            ])
            ->withCount(['services'])
            ->orderBy('clinic_employees.name')
            ->limit(300)
            ->get();

        $scheduled = DB::table('practitioner_schedules')->where('clinic_id', $clinic->id)->whereIn('clinic_employee_id', $employees->pluck('id'))
            ->distinct()->pluck('clinic_employee_id')->flip();

        $rows = $employees->map(function (ClinicEmployee $employee) use ($scheduled, $today, $soon, $showFee) {
            $profile = $employee->practitionerProfile;
            $expires = $profile->registration_expires_at;

            return [
                'id' => $employee->id,
                'name' => $employee->name,
                'employee_code' => $employee->employee_code,
                'status' => $employee->status?->value,
                'staff_type_label' => StaffDirectory::typeLabel($employee->staff_type) ?? ($profile->profession ?: 'Practitioner'),
                'specialty' => $profile->primarySpecialty?->name ?? $profile->specialty,
                'headline' => app(StaffProfileView::class)->headline($profile),
                'registration_number' => $profile->registration_number,
                'registration_state' => ! $expires ? 'none' : ($expires->lt($today) ? 'expired' : ($expires->lte($soon) ? 'expiring_soon' : 'valid')),
                'registration_expires_at' => $expires?->toDateString(),
                'consultation_fee' => $showFee && $profile->consultation_fee !== null ? (float) $profile->consultation_fee : null,
                'has_fee' => $profile->consultation_fee !== null,
                'has_schedule' => $scheduled->has($employee->id),
                'services_count' => (int) $employee->services_count,
                'primary_branch' => $employee->primaryBranch?->name,
                'branches' => $employee->branches->pluck('name')->values()->all(),
                'has_login' => $employee->user_id !== null,
                'invitation_pending' => $employee->invitations->isNotEmpty(),
                'is_active' => (bool) $profile->is_active,
            ];
        })->values()->all();

        $active = array_filter($rows, fn (array $row) => $row['is_active'] && in_array($row['status'], ['active', 'verified'], true));

        return [
            'rows' => $rows,
            'summary' => [
                'total' => count($active),
                'with_login' => count(array_filter($active, fn (array $row) => $row['has_login'])),
                'registration_attention' => count(array_filter($active, fn (array $row) => in_array($row['registration_state'], ['expired', 'expiring_soon'], true))),
                'no_schedule' => count(array_filter($active, fn (array $row) => ! $row['has_schedule'])),
                'no_fee' => count(array_filter($active, fn (array $row) => ! $row['has_fee'])),
            ],
        ];
    }

    /**
     * What the plan allows and what is used, or null when the clinic has no
     * subscription to read limits from.
     *
     * @return array<string, array{used: int, allowed: int|null}>|null
     */
    public function seats(Clinic $clinic): ?array
    {
        $subscription = $this->limits->getActiveSubscription($clinic);
        if (! $subscription) {
            return null;
        }

        return [
            'doctors' => ['used' => $this->limits->getCurrentDoctorCount($clinic), 'allowed' => $this->limits->getAllowedDoctors($subscription)],
            'staff' => ['used' => $this->limits->getCurrentStaffCount($clinic), 'allowed' => $this->limits->getAllowedStaff($subscription)],
            'users' => ['used' => $this->limits->getCurrentUserCount($clinic), 'allowed' => $this->limits->getAllowedUsers($subscription)],
        ];
    }

    /**
     * The latest changes to people and their access in this clinic, with who made them.
     *
     * @return list<array{event: string, at: string|null, actor: string|null}>
     */
    private function recent(Clinic $clinic): array
    {
        $logs = SecurityAuditLog::query()
            ->where('clinic_id', $clinic->id)
            ->where(fn (Builder $q) => collect(self::EVENT_PREFIXES)->each(fn (string $prefix) => $q->orWhere('event', 'like', $prefix.'%')))
            ->orderByDesc('id')->limit(self::RECENT)->get(['event', 'occurred_at', 'actor_user_id']);

        $names = User::query()->whereIn('id', $logs->pluck('actor_user_id')->filter())->pluck('name', 'id');

        return $logs->map(fn (SecurityAuditLog $log) => [
            'event' => $log->event,
            'at' => $log->occurred_at?->toIso8601String(),
            'actor' => $log->actor_user_id ? ($names[$log->actor_user_id] ?? null) : null,
        ])->all();
    }
}
