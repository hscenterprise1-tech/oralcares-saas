<?php

namespace App\Services\Staff;

use App\ClinicPermission;
use App\ClinicRole;
use App\Models\Clinic;
use App\Models\ClinicCustomRole;
use App\Models\ClinicMemberPermissionOverride;
use App\Models\ClinicMembership;
use App\Models\SecurityAuditLog;
use App\Models\User;
use DomainException;

/**
 * Who changed what anyone at this clinic may do, in plain words, read from the
 * security trail, and putting one change back.
 *
 * Undo is a new change made through the same writers (`ClinicRolePermissions`,
 * `ClinicCustomAccess`), so it is audited like any other; the trail itself is
 * never edited. A change can be undone only while what it set is still in place:
 * undoing must never overwrite something decided since. Deleting a role,
 * resetting a role and changing someone's standard roles are shown but not
 * undone here.
 */
class AccessHistory
{
    public const LIMIT = 100;

    private const EVENTS = [
        'access.role_permission_changed', 'access.role_reset', 'access.roles_changed',
        'access.custom_role_created', 'access.custom_role_permission_changed', 'access.custom_role_deleted',
        'access.custom_roles_assigned', 'access.member_permission_changed',
    ];

    public function __construct(
        protected ClinicRolePermissions $rolePermissions,
        protected ClinicCustomAccess $customAccess,
    ) {}

    /**
     * The newest changes first.
     *
     * @return list<array{id: int, at: string, by: string, text: string, can_undo: bool}>
     */
    public function entries(Clinic $clinic): array
    {
        $logs = SecurityAuditLog::query()->where('clinic_id', $clinic->id)->whereIn('event', self::EVENTS)
            ->with('actor:id,name')->latest('id')->limit(self::LIMIT)->get();
        $members = User::query()->whereIn('id', $logs->map(fn (SecurityAuditLog $log) => $log->context['member_user_id'] ?? null)->filter()->unique())->pluck('name', 'id');

        return $logs->map(fn (SecurityAuditLog $log) => [
            'id' => $log->id,
            'at' => $log->occurred_at->toIso8601String(),
            'by' => $log->actor?->name ?? 'The system',
            'text' => $this->sentence($log->event, $log->context ?? [], $members[$log->context['member_user_id'] ?? 0] ?? 'someone'),
            'can_undo' => $this->undoStep($clinic, $log) !== null,
        ])->all();
    }

    /**
     * Put one change back.
     *
     * @throws DomainException
     */
    public function undo(Clinic $clinic, int $logId, User $by): void
    {
        $log = SecurityAuditLog::query()->where('clinic_id', $clinic->id)->whereIn('event', self::EVENTS)->findOrFail($logId);
        $step = $this->undoStep($clinic, $log);
        if ($step === null) {
            throw new DomainException('This cannot be undone: it has been changed again since, or it is not a kind of change that can be undone.');
        }

        $step($by);
    }

    /**
     * How to put this change back, or null when it cannot be (or no longer should be).
     *
     * @return (callable(User): void)|null
     */
    private function undoStep(Clinic $clinic, SecurityAuditLog $log): ?callable
    {
        $context = $log->context ?? [];
        $permission = ClinicPermission::tryFrom((string) ($context['permission'] ?? ''));

        switch ($log->event) {
            case 'access.role_permission_changed':
                $role = ClinicRole::tryFrom((string) ($context['role'] ?? ''));
                if (! $role || ! $permission || $this->rolePermissions->effective($clinic, $role->value, $permission->value) !== (bool) $context['to']) {
                    return null;
                }

                return fn (User $by) => $this->rolePermissions->set($clinic, $role, $permission, (bool) $context['from'], $by);

            case 'access.custom_role_permission_changed':
                $role = ClinicCustomRole::query()->where('clinic_id', $clinic->id)->find($context['role_id'] ?? 0);
                if (! $role || ! $permission || $role->permissions()->where('permission', $permission->value)->exists() !== (bool) $context['to']) {
                    return null;
                }

                return fn (User $by) => $this->customAccess->setPermission($role, $permission, ! $context['to'], $by);

            case 'access.member_permission_changed':
                $member = $this->member($clinic, $context);
                if (! $member || ! $permission) {
                    return null;
                }
                $current = ClinicMemberPermissionOverride::query()->where('clinic_membership_id', $member->id)->where('permission', $permission->value)->value('granted');
                if (($current === null ? null : (bool) $current) !== ($context['to'] ?? null)) {
                    return null;
                }

                return fn (User $by) => $this->customAccess->setOverride($member, $permission, $context['from'] ?? null, $by);

            case 'access.custom_roles_assigned':
                $member = $this->member($clinic, $context);
                if (! $member || $member->customRoles()->pluck('clinic_custom_roles.name')->sort()->values()->all() !== ($context['to'] ?? [])) {
                    return null;
                }
                $before = ClinicCustomRole::query()->where('clinic_id', $clinic->id)->whereIn('name', $context['from'] ?? [])->pluck('id')->all();
                // A role deleted since cannot be given back.
                if (count($before) !== count($context['from'] ?? [])) {
                    return null;
                }

                return fn (User $by) => $this->customAccess->assign($member, $before, $by);

            default:
                return null;
        }
    }

    /** @param  array<string, mixed>  $context */
    private function member(Clinic $clinic, array $context): ?ClinicMembership
    {
        return ClinicMembership::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('user_id', $context['member_user_id'] ?? 0)->where('is_primary_owner', false)->first();
    }

    /** @param  array<string, mixed>  $context */
    private function sentence(string $event, array $context, string $member): string
    {
        $permission = $this->label((string) ($context['permission'] ?? ''));
        $list = fn (mixed $names) => empty($names) ? 'none' : implode(', ', (array) $names);

        return match ($event) {
            'access.role_permission_changed' => ($context['to'] ? 'Gave' : 'Took away')." \"{$permission}\" ".($context['to'] ? 'to' : 'from')." the {$context['role']} role",
            'access.role_reset' => "Put the {$context['role']} role back to the standard",
            'access.roles_changed' => "Changed {$member}'s standard roles from {$list($context['from'] ?? [])} to {$list($context['to'] ?? [])}",
            'access.custom_role_created' => "Made the role {$context['name']}",
            'access.custom_role_permission_changed' => ($context['to'] ? 'Gave' : 'Took away')." \"{$permission}\" ".($context['to'] ? 'to' : 'from')." the {$context['role']} role",
            'access.custom_role_deleted' => "Deleted the role {$context['name']}",
            'access.custom_roles_assigned' => "Changed {$member}'s own roles from {$list($context['from'] ?? [])} to {$list($context['to'] ?? [])}",
            'access.member_permission_changed' => match ($context['to'] ?? null) {
                true => "Always allowed \"{$permission}\" for {$member}",
                false => "Always denied \"{$permission}\" for {$member}",
                default => "Set \"{$permission}\" for {$member} back to following their roles",
            },
            default => 'Changed access',
        };
    }

    private function label(string $permission): string
    {
        foreach (ClinicRolePermissions::AREAS as $area) {
            if (isset($area['items'][$permission])) {
                return $area['items'][$permission][0];
            }
        }

        return $permission;
    }
}
