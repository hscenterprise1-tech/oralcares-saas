<?php

namespace App\Services\Staff;

use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\SecurityAuditLog;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The security trail of one clinic's team, in plain words: who changed whose
 * roles, branches or status, who was invited, signed out, locked or unlocked.
 *
 * It reads the tamper-evident audit log and shows only fixed, harmless facts
 * from each entry (what changed, from what to what, the reason). Nothing the
 * log holds beyond that, and no secret, is ever passed to the page.
 *
 * A manager limited to some branches sees what happened to the people they
 * can see, and what they did themself.
 */
class SecurityActivity
{
    /** Filter key => the event names it holds. A trailing dot matches a whole family. */
    public const GROUPS = [
        'access' => ['access.'],
        'staff' => ['staff.'],
        'invitations' => ['invitation.'],
        'sign_in' => ['auth.password_set', 'auth.password_link_issued', 'auth.locked_out', 'auth.refused'],
    ];

    private const LABELS = [
        'access.roles_changed' => 'Roles changed',
        'access.branches_changed' => 'Branch access changed',
        'access.sessions_revoked' => 'Signed out of every device',
        'access.unlocked' => 'Sign-in unlocked',
        'access.password_link_sent' => 'Password link emailed',
        'access.role_permission_changed' => 'Role permission changed',
        'access.role_reset' => 'Role reset to default',
        'access.member_permission_changed' => 'One person\'s permission changed',
        'access.custom_role_created' => 'Custom role created',
        'access.custom_role_deleted' => 'Custom role deleted',
        'access.custom_role_permission_changed' => 'Custom role permission changed',
        'access.custom_roles_assigned' => 'Custom roles assigned',
        'staff.created' => 'Staff added',
        'staff.updated' => 'Staff details changed',
        'staff.employee.updated' => 'Staff details changed',
        'staff.status_changed' => 'Status changed',
        'staff.branches_updated' => 'Branches changed',
        'staff.photo_updated' => 'Photo changed',
        'invitation.created' => 'Invitation sent',
        'invitation.resent' => 'Invitation sent again',
        'invitation.revoked' => 'Invitation cancelled',
        'invitation.accepted' => 'Invitation accepted',
        'auth.password_set' => 'Password set',
        'auth.password_link_issued' => 'Password link issued',
        'auth.locked_out' => 'Locked after wrong passwords',
        'auth.refused' => 'Sign-in refused',
    ];

    public function __construct(protected StaffDirectory $directory) {}

    /**
     * @return array{rows: list<array<string, mixed>>, groups: array<string, string>}
     */
    public function recent(Clinic $clinic, ?ClinicMembership $viewer, ?string $group, ?string $search, int $limit = 100): array
    {
        $visible = $this->directory->visible($clinic, $viewer)->get(['clinic_employees.id', 'clinic_employees.user_id', 'clinic_employees.name']);
        $employeeIds = $visible->pluck('id')->map(fn ($id) => (int) $id)->all();
        $userIds = $visible->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->all();
        $clinicWide = $this->directory->clinicWide($viewer);

        $allLoginIds = ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        $query = SecurityAuditLog::query()->orderByDesc('id');
        $query->where(function ($q) use ($group) {
            foreach ($this->events($group) as $event) {
                str_ends_with($event, '.') ? $q->orWhere('event', 'like', $event.'%') : $q->orWhere('event', $event);
            }
        });

        $query->where(function ($q) use ($clinic, $clinicWide, $allLoginIds, $employeeIds, $userIds, $viewer) {
            if ($clinicWide) {
                $q->where('clinic_id', $clinic->id)
                    ->orWhere(fn ($own) => $own->where('subject_type', 'User')->whereIn('subject_id', $allLoginIds));

                return;
            }

            $q->where(fn ($people) => $people->where('subject_type', 'ClinicEmployee')->whereIn('subject_id', $employeeIds))
                ->orWhere(fn ($people) => $people->where('subject_type', 'User')->whereIn('subject_id', $userIds))
                ->orWhere(fn ($mine) => $mine->where('clinic_id', $clinic->id)->where('actor_user_id', $viewer?->user_id));
        });

        $logs = $query->limit($search ? 400 : $limit)->get();
        $rows = $this->describe($logs, $clinic);

        if ($search !== null && $search !== '') {
            $needle = Str::lower($search);
            $rows = $rows->filter(fn (array $row) => str_contains(Str::lower(($row['target'] ?? '').' '.($row['actor'] ?? '').' '.$row['label']), $needle))->take($limit);
        }

        return [
            'rows' => $rows->values()->all(),
            'groups' => ['' => 'Everything', 'access' => 'Roles and access', 'staff' => 'Staff changes', 'invitations' => 'Invitations', 'sign_in' => 'Sign-in and passwords'],
        ];
    }

    /**
     * @return list<string>
     */
    private function events(?string $group): array
    {
        return $group !== null && isset(self::GROUPS[$group]) ? self::GROUPS[$group] : array_merge(...array_values(self::GROUPS));
    }

    /**
     * @param  Collection<int, SecurityAuditLog>  $logs
     * @return Collection<int, array<string, mixed>>
     */
    private function describe(Collection $logs, Clinic $clinic): Collection
    {
        $actors = User::query()->whereIn('id', $logs->pluck('actor_user_id')->filter()->unique())->pluck('name', 'id');
        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->pluck('name', 'id');
        $employees = ClinicEmployee::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereIn('id', $logs->where('subject_type', 'ClinicEmployee')->pluck('subject_id')->unique())->pluck('name', 'id');
        $users = User::query()->whereIn('id', $logs->where('subject_type', 'User')->pluck('subject_id')->unique())->pluck('name', 'id');

        return $logs->map(function (SecurityAuditLog $log) use ($actors, $branches, $employees, $users) {
            $context = (array) $log->context;

            return [
                'id' => $log->id,
                'event' => $log->event,
                'label' => self::LABELS[$log->event] ?? Str::headline(Str::after($log->event, '.')),
                'actor' => $log->actor_user_id ? ($actors[$log->actor_user_id] ?? 'Someone') : 'The system',
                'target' => match ($log->subject_type) {
                    'ClinicEmployee' => $employees[$log->subject_id] ?? null,
                    'User' => $users[$log->subject_id] ?? null,
                    default => null,
                },
                'branch' => $branches[$log->branch_id ?? $context['branch_id'] ?? 0] ?? null,
                'detail' => $this->withReason($this->detail($log->event, $context, $branches), $log->event, $context),
                'at' => $log->occurred_at?->toIso8601String(),
            ];
        });
    }

    /**
     * The manager's typed reason, when there is one. A status change keeps it
     * under `reason`; the entries that already carry a code there keep the text
     * under `note`.
     *
     * @param  array<string, mixed>  $context
     */
    private function withReason(?string $detail, string $event, array $context): ?string
    {
        $text = $event === 'staff.status_changed' ? ($context['reason'] ?? null) : ($context['note'] ?? null);
        if (! is_string($text) || trim($text) === '') {
            return $detail;
        }

        return trim(($detail !== null ? $detail.'. ' : '').'Reason: '.trim($text));
    }

    /**
     * One short sentence from the harmless parts of an entry, or null.
     *
     * @param  array<string, mixed>  $context
     * @param  Collection<int|string, string>  $branches
     */
    private function detail(string $event, array $context, Collection $branches): ?string
    {
        $list = fn ($value) => is_array($value) ? (count($value) ? implode(', ', $value) : 'none') : null;

        return match (true) {
            $event === 'access.roles_changed' => 'From '.($list($context['from'] ?? null) ?? 'none').' to '.($list($context['to'] ?? null) ?? 'none'),
            $event === 'staff.status_changed' => ucfirst(str_replace('_', ' ', (string) ($context['from'] ?? '?'))).' to '.str_replace('_', ' ', (string) ($context['to'] ?? '?')),
            $event === 'access.sessions_revoked' => $this->sessionsDetail($context),
            $event === 'access.unlocked' => isset($context['failed_attempts']) ? $context['failed_attempts'].' wrong passwords had been tried' : null,
            $event === 'auth.locked_out' => 'Locked for '.($context['locked_for_seconds'] ?? 60).' seconds after '.($context['attempts'] ?? 5).' wrong passwords',
            $event === 'auth.refused' => isset($context['reason']) ? ucfirst(str_replace('_', ' ', (string) $context['reason'])) : null,
            $event === 'auth.password_set' => isset($context['sessions_ended']) && (int) $context['sessions_ended'] > 0 ? 'Other devices were signed out' : null,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function sessionsDetail(array $context): string
    {
        $reason = match ($context['reason'] ?? 'manager_request') {
            'manager_request' => 'Asked by a manager',
            default => str_starts_with((string) $context['reason'], 'status_') ? 'Access switched off ('.str_replace('_', ' ', substr((string) $context['reason'], 7)).')' : ucfirst(str_replace('_', ' ', (string) $context['reason'])),
        };
        $count = $context['sessions'] ?? null;

        return $reason.($count === null ? '' : ', '.$count.' '.((int) $count === 1 ? 'session' : 'sessions').' ended');
    }
}
