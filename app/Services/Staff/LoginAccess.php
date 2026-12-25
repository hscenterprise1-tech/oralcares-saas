<?php

namespace App\Services\Staff;

use App\ClinicMembershipStatus;
use App\ClinicPasswordTokenPurpose;
use App\ClinicRole;
use App\EmploymentStatus;
use App\Mail\StaffPasswordResetLinkMail;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicEmployeeInvitation;
use App\Models\ClinicMembership;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\Auth\ClinicPasswordTokenService;
use App\Services\Security\SecurityAudit;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Who can sign in to a clinic, and the controls over those sign-ins: resend
 * or revoke an invitation, send a password-reset link, sign someone out of
 * every device.
 *
 * Reading goes through `StaffDirectory::visible`, so a manager limited to
 * some branches sees and acts on only the people at those branches. The
 * clinic's primary owner and the acting person themself are never the target
 * of a reset or a sign-out from here. Every action is audited.
 */
class LoginAccess
{
    /** Filter keys the login list offers, and the sign-in states each one holds. */
    public const FILTERS = [
        'active' => ['active'],
        'pending' => ['pending', 'expired'],
        'inactive' => ['inactive', 'suspended'],
        'no_login' => ['no_login'],
    ];

    private const RESETS_PER_WINDOW = 3;

    private const RESET_WINDOW_SECONDS = 900;

    public function __construct(
        protected StaffDirectory $directory,
        protected StaffInvitationService $invitations,
        protected ClinicPasswordTokenService $tokens,
        protected SecurityAudit $audit,
        protected SignInLocks $locks,
    ) {}

    /**
     * One row per visible staff record: sign-in state, roles, branches, last sign-in.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(Clinic $clinic, ?ClinicMembership $viewer): array
    {
        $employees = $this->directory->visible($clinic, $viewer)
            ->with([
                'branches:id,name',
                'primaryBranch:id,name',
                'user:id,email',
                'invitations' => fn ($query) => $query->whereNull('accepted_at')->whereNull('revoked_at')->latest(),
            ])
            ->orderBy('clinic_employees.name')
            ->limit(500)
            ->get();

        $userIds = $employees->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
        $memberships = $userIds === [] ? collect() : ClinicMembership::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $lastLogin = $userIds === [] ? collect() : LoginHistory::query()->whereIn('user_id', $userIds)->where('status', 'success')
            ->groupBy('user_id')->selectRaw('user_id, MAX(login_time) as last_at')->pluck('last_at', 'user_id');
        $roles = $this->rolesByUser($clinic, $userIds);
        $sessions = $this->sessionsByUser($userIds);

        return $employees->map(function (ClinicEmployee $employee) use ($memberships, $lastLogin, $roles, $viewer, $sessions) {
            $membership = $employee->user_id ? $memberships->get($employee->user_id) : null;
            $invitation = $employee->invitations->first();
            $isOwner = (bool) $membership?->is_primary_owner;
            $isSelf = $viewer !== null && $employee->user_id !== null && (int) $employee->user_id === (int) $viewer->user_id;
            $state = $this->state($employee, $membership, $invitation);
            $email = $employee->user?->email;
            $lock = $email !== null ? $this->locks->inspect($email) : null;

            return [
                'id' => $employee->id,
                'name' => $employee->name,
                'employee_code' => $employee->employee_code,
                'staff_type_label' => StaffDirectory::typeLabel($employee->staff_type),
                'email' => $employee->user?->email ?? $employee->email,
                'state' => $state,
                'roles' => $roles->get($employee->user_id, []),
                'primary_branch' => $employee->primaryBranch?->name,
                'branches' => $employee->branches->pluck('name')->values()->all(),
                'has_all_branches' => (bool) $membership?->has_all_branches_access,
                'last_login' => $lastLogin->get($employee->user_id),
                'lock' => $lock,
                'sessions' => $sessions === null ? null : ($sessions[$employee->user_id] ?? ['count' => 0, 'last_active_at' => null]),
                'can_unlock' => $employee->user_id !== null && ! $isSelf && ($lock['locked'] ?? false),
                'invitation_expires_at' => $invitation?->expires_at?->toIso8601String(),
                'is_owner' => $isOwner,
                'is_self' => $isSelf,
                'can_resend' => $employee->user_id === null && ($employee->email !== null || $invitation !== null),
                'can_revoke' => $invitation !== null && ! $invitation->expires_at?->isPast(),
                'can_reset' => $employee->user_id !== null && $state === 'active' && ! $isOwner && ! $isSelf,
                'can_sign_out' => $employee->user_id !== null && ! $isOwner && ! $isSelf,
                'invitation_id' => $invitation?->id,
            ];
        })->values()->all();
    }

    /**
     * Every invitation sent to the people the viewer can see, newest first,
     * with where it stands. The link itself is never part of this.
     *
     * @return array{rows: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function invitations(Clinic $clinic, ?ClinicMembership $viewer): array
    {
        $visible = $this->directory->visible($clinic, $viewer)->pluck('clinic_employees.id');

        $rows = ClinicEmployeeInvitation::query()->where('clinic_id', $clinic->id)->whereIn('clinic_employee_id', $visible)
            ->with(['employee:id,name,user_id,staff_type', 'creator:id,name'])->latest('id')->limit(300)->get()
            ->map(function (ClinicEmployeeInvitation $invitation) {
                $state = match (true) {
                    $invitation->accepted_at !== null => 'accepted',
                    $invitation->revoked_at !== null => 'cancelled',
                    $invitation->expires_at?->isPast() => 'expired',
                    default => 'pending',
                };

                return [
                    'id' => $invitation->id,
                    'employee_id' => $invitation->clinic_employee_id,
                    'name' => $invitation->employee?->name,
                    'staff_type_label' => StaffDirectory::typeLabel($invitation->employee?->staff_type),
                    'email' => $invitation->email,
                    'state' => $state,
                    'sent_by' => $invitation->creator?->name,
                    'sent_at' => $invitation->created_at?->toIso8601String(),
                    'expires_at' => $invitation->expires_at?->toIso8601String(),
                    'accepted_at' => $invitation->accepted_at?->toIso8601String(),
                    'can_resend' => in_array($state, ['pending', 'expired', 'cancelled'], true) && $invitation->employee?->user_id === null,
                    'can_cancel' => $state === 'pending',
                ];
            })->values()->all();

        $counts = ['all' => count($rows)];
        foreach (['pending', 'expired', 'accepted', 'cancelled'] as $state) {
            $counts[$state] = count(array_filter($rows, fn (array $row) => $row['state'] === $state));
        }

        return ['rows' => $rows, 'counts' => $counts];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, int>
     */
    public function counts(array $rows): array
    {
        $counts = ['all' => count($rows)];
        foreach (self::FILTERS as $key => $states) {
            $counts[$key] = count(array_filter($rows, fn (array $row) => in_array($row['state'], $states, true)));
        }
        $counts['locked'] = count(array_filter($rows, fn (array $row) => $row['lock']['locked'] ?? false));

        return $counts;
    }

    /**
     * Sessions still open for each login: how many, and when last used.
     * Null when the app does not keep sessions in the database, which is the
     * only place they can be counted or ended from here.
     *
     * @param  list<int>  $userIds
     * @return array<int, array{count: int, last_active_at: string}>|null
     */
    private function sessionsByUser(array $userIds): ?array
    {
        if (config('session.driver') !== 'database') {
            return null;
        }
        if ($userIds === []) {
            return [];
        }

        $since = now()->subMinutes((int) config('session.lifetime', 120))->timestamp;

        return DB::table(config('session.table', 'sessions'))
            ->whereIn('user_id', $userIds)->where('last_activity', '>=', $since)
            ->groupBy('user_id')->selectRaw('user_id, COUNT(*) as total, MAX(last_activity) as last_at')->get()
            ->mapWithKeys(fn ($row) => [(int) $row->user_id => ['count' => (int) $row->total, 'last_active_at' => Carbon::createFromTimestamp((int) $row->last_at)->toIso8601String()]])
            ->all();
    }

    /**
     * Clear the sign-in lockout on a login. The manager sees only that it was
     * locked and how many wrong passwords were tried, never the passwords or
     * where they came from.
     *
     * @throws DomainException
     */
    public function unlock(ClinicEmployee $employee, User $actor, ?string $note = null): int
    {
        $user = $employee->user_id === null ? null : User::query()->find($employee->user_id);
        if ($user === null) {
            throw new DomainException('This person has no login yet.');
        }
        if ((int) $user->id === (int) $actor->id) {
            throw new DomainException('You are signed in, so your own login is not locked.');
        }

        $before = $this->locks->inspect($user->email);
        $released = $this->locks->unlock($user->email);

        $this->audit->record('access.unlocked', $employee, [
            'member_user_id' => $user->id,
            'was_locked' => $before['locked'],
            'failed_attempts' => $before['failures'],
            'released' => $released,
            'note' => $note,
        ], ['clinic_id' => $employee->clinic_id, 'actor_user_id' => $actor->id]);

        return $released;
    }

    /**
     * End every session of a login and its remember-me cookie.
     *
     * @return int how many sessions were ended
     */
    public function endSessions(User $user): int
    {
        return DB::transaction(function () use ($user) {
            $user->forceFill(['remember_token' => Str::random(60)])->save();

            return DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        });
    }

    /**
     * After this person's access to the clinic is switched off (suspended,
     * deactivated, resigned): close their open sessions so nothing stays signed
     * in. Their next request would be refused anyway; this removes the session.
     *
     * Someone who also works at another clinic keeps the sessions that belong
     * to that clinic, since a session is not tied to one clinic; the refusal
     * on each request is what holds them out of this one.
     *
     * @return int|null sessions ended, or null when they were left alone
     */
    public function endSessionsAfterSwitchOff(ClinicEmployee $employee, string $reason, ?string $note = null): ?int
    {
        $user = $employee->user_id === null ? null : User::query()->find($employee->user_id);
        if ($user === null) {
            return null;
        }

        $worksElsewhere = ClinicMembership::query()->withoutGlobalScopes()
            ->where('user_id', $user->id)->where('clinic_id', '!=', $employee->clinic_id)
            ->where('status', ClinicMembershipStatus::Active)->exists();

        $ended = $worksElsewhere ? null : $this->endSessions($user);

        $this->audit->record('access.sessions_revoked', $employee, [
            'member_user_id' => $user->id,
            'sessions' => $ended,
            'reason' => $reason,
            'note' => $note,
            'kept_for_other_clinic' => $worksElsewhere,
        ], ['clinic_id' => $employee->clinic_id]);

        return $ended;
    }

    /**
     * active: can sign in now. inactive/suspended: has a login that is switched off.
     * pending: an invitation is out. expired: the last invitation lapsed. no_login: a profile only.
     */
    public function state(ClinicEmployee $employee, ?ClinicMembership $membership, ?ClinicEmployeeInvitation $invitation): string
    {
        if ($employee->user_id !== null) {
            $status = $employee->status?->value;
            if ($status === EmploymentStatus::Suspended->value || $membership?->status === ClinicMembershipStatus::Suspended) {
                return 'suspended';
            }
            if (in_array($status, EmploymentStatus::accessEnding(), true) || $membership?->status !== ClinicMembershipStatus::Active) {
                return 'inactive';
            }

            return 'active';
        }

        if ($invitation !== null) {
            return $invitation->expires_at?->isPast() ? 'expired' : 'pending';
        }

        return 'no_login';
    }

    /**
     * Send a fresh invitation to the address the last one went to, or the
     * staff record's own. The earlier link stops working.
     *
     * @throws DomainException
     */
    public function resend(ClinicEmployee $employee, User $actor): string
    {
        if ($employee->user_id !== null) {
            throw new DomainException('This person already has a login.');
        }

        $email = ClinicEmployeeInvitation::query()->where('clinic_employee_id', $employee->id)->whereNull('accepted_at')->latest('id')->value('email')
            ?? $employee->email;
        if (! $email) {
            throw new DomainException('Add an email address to this person first.');
        }

        if ($error = $this->invitations->roleError($employee)) {
            throw new DomainException($error);
        }

        $asDoctor = ClinicRole::takesDoctorSeat($employee->roles()->pluck('name'));
        if ($error = $this->invitations->seatError($employee->clinic()->withoutGlobalScopes()->firstOrFail(), $asDoctor)) {
            throw new DomainException($error);
        }

        $this->invitations->invite($employee, $email, $actor);
        $this->audit->record('invitation.resent', $employee, [], ['clinic_id' => $employee->clinic_id, 'actor_user_id' => $actor->id]);

        return $email;
    }

    /**
     * Email the person a one-time link to choose a new password. The link
     * goes to their own address and is never shown to the manager.
     *
     * @throws DomainException
     */
    public function sendPasswordReset(ClinicEmployee $employee, User $actor): void
    {
        $user = $this->loginOf($employee, $actor, 'reset');
        $state = $this->state($employee, $this->membershipOf($employee), null);
        if ($state !== 'active') {
            throw new DomainException('Their login is switched off. Reactivate them first.');
        }

        $key = 'staff-password-link|'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::RESETS_PER_WINDOW)) {
            throw new DomainException('A link was sent a few minutes ago. Ask them to check their email, or try again shortly.');
        }
        RateLimiter::hit($key, self::RESET_WINDOW_SECONDS);

        $clinic = $employee->clinic()->withoutGlobalScopes()->firstOrFail();
        $url = route('clinic.password.reset', ['token' => $this->tokens->issue($user, ClinicPasswordTokenPurpose::Reset)]);
        Mail::to($user->email)->send(new StaffPasswordResetLinkMail($user, $url, $clinic->branding_name ?? $clinic->name, $actor->name));

        $this->audit->record('access.password_link_sent', $employee, ['member_user_id' => $user->id], ['clinic_id' => $employee->clinic_id, 'actor_user_id' => $actor->id]);
    }

    /**
     * End every session this login has, on every device, and clear any
     * remember-me cookie. A person signed in at two clinics is signed out of
     * both: a session belongs to the login, not to a clinic. To end access
     * to this clinic only, suspend them instead.
     *
     * @return int how many sessions were ended
     *
     * @throws DomainException
     */
    public function signOutEverywhere(ClinicEmployee $employee, User $actor, ?string $note = null): int
    {
        $user = $this->loginOf($employee, $actor, 'sign out');

        $ended = $this->endSessions($user);

        $this->audit->record('access.sessions_revoked', $employee, ['member_user_id' => $user->id, 'sessions' => $ended, 'reason' => 'manager_request', 'note' => $note], ['clinic_id' => $employee->clinic_id, 'actor_user_id' => $actor->id]);

        return $ended;
    }

    private function membershipOf(ClinicEmployee $employee): ?ClinicMembership
    {
        return ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $employee->clinic_id)->where('user_id', $employee->user_id)->first();
    }

    /**
     * @throws DomainException
     */
    private function loginOf(ClinicEmployee $employee, User $actor, string $verb): User
    {
        if ($employee->user_id === null) {
            throw new DomainException('This person has no login yet.');
        }
        if ((int) $employee->user_id === (int) $actor->id) {
            throw new DomainException("You cannot {$verb} your own login from here.");
        }
        if ($this->membershipOf($employee)?->is_primary_owner) {
            throw new DomainException("The clinic owner's login cannot be changed from here.");
        }

        return User::query()->findOrFail($employee->user_id);
    }

    /**
     * Role names each login holds at this clinic's branches.
     *
     * @param  list<int>  $userIds
     * @return Collection<int, list<string>>
     */
    private function rolesByUser(Clinic $clinic, array $userIds): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        return DB::table(config('permission.table_names.model_has_roles').' as assignments')
            ->join(config('permission.table_names.roles').' as roles', 'roles.id', '=', 'assignments.role_id')
            ->where('assignments.model_type', (new User)->getMorphClass())
            ->whereIn('assignments.model_id', $userIds)
            ->whereIn('assignments.branch_id', DB::table('branches')->where('clinic_id', $clinic->id)->select('id'))
            ->select('assignments.model_id', 'roles.name')->distinct()->get()
            ->groupBy('model_id')
            ->map(fn (Collection $rows) => $rows->pluck('name')->sort()->values()->all());
    }
}
