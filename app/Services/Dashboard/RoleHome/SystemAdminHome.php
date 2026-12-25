<?php

declare(strict_types=1);

namespace App\Services\Dashboard\RoleHome;

use App\Models\CompanyEmployee;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\CommandCenter\ActivityFeedService;
use App\Services\CommandCenter\CommandCenterAccess;
use App\Services\CommandCenter\SystemHealthService;
use App\Services\CompanyRoleService;
use App\Support\Company\CompanyRoleCatalogue;
use App\Support\Company\HomePeriod;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The System Administration home: the platform's own health (application, database, queue, failed jobs, scheduler,
 * storage, backups), the integrations, who has access and who has none, and what was done lately.
 *
 * Each block is read under the permission the page behind it needs. Health and integrations reuse the Command Center's
 * service and its thresholds, so the card and the Command Center agree; accounts are counted from the same tables the
 * Roles page reads. It reports what the application can observe, and it says so where it cannot.
 */
class SystemAdminHome extends RoleHomeDashboard
{
    /** Whoever holds any one of these has an administration home; each block still needs its own. */
    public const ENTRY_PERMISSIONS = ['view-platform', 'view-integrations', 'view-audit-logs', 'roles.manage', 'manage-settings'];

    public function __construct(
        protected SystemHealthService $health,
        protected ActivityFeedService $activity,
    ) {}

    public static function opensFor(User $user): bool
    {
        foreach (self::ENTRY_PERMISSIONS as $permission) {
            if (Gate::forUser($user)->allows($permission)) {
                return true;
            }
        }

        return false;
    }

    public function build(User $user): array
    {
        $stats = [];
        $panels = [];
        $notes = [];

        $report = $this->health->build($user);

        if (! empty($report['checks'])) {
            $checks = collect($report['checks']);
            $needs = $checks->filter(fn (array $check) => $check['status'] !== SystemHealthService::HEALTHY);
            $platform = CommandCenterAccess::canSee($user, 'platform');

            if ($platform) {
                $tone = match ($report['overall']) {
                    SystemHealthService::CRITICAL => 'bad',
                    SystemHealthService::HEALTHY => 'good',
                    default => 'watch',
                };
                $stats[] = $this->stat('health', 'Platform health', ucfirst((string) $report['overall']), ($report['counts'][SystemHealthService::UNAVAILABLE] ?? 0).' check(s) cannot be read from here', null, $tone);

                foreach (['queue' => 'Queue', 'failed_jobs' => 'Failed jobs', 'scheduler' => 'Scheduler', 'backups' => 'Backups'] as $key => $label) {
                    $check = $checks->firstWhere('key', $key);

                    if ($check) {
                        $stats[] = $this->stat('check_'.$key, $label, ucfirst((string) $check['status']), (string) $check['summary'], null, match ($check['status']) {
                            SystemHealthService::CRITICAL => 'bad',
                            SystemHealthService::HEALTHY => 'good',
                            default => 'watch',
                        });
                    }
                }
            }

            $panels[] = $this->panel(
                'attention',
                'Checks that need a look',
                'Every check that is not healthy, with what it found. An unreadable check is listed too: it is not a healthy one.',
                $needs->count(),
                'Every readable check is healthy.',
                $needs->take(self::WORKLIST * 2)->map(fn (array $check) => [
                    'title' => (string) $check['label'],
                    'detail' => (string) $check['summary'],
                    'meta' => ucfirst((string) $check['status']),
                    'href' => str_contains((string) $check['key'], 'whatsapp') || str_contains((string) $check['key'], 'email') ? route('company.integrations.index') : null,
                ])->values()->all(),
                $this->can($user, 'view-integrations') ? route('company.integrations.index') : null,
            );
        }

        if ($this->can($user, 'roles.manage')) {
            $staff = User::query()->where('user_type', UserType::CompanyUser->value);
            $total = (clone $staff)->count();
            $noRole = (clone $staff)->whereDoesntHave('roles')->count();

            $stats[] = $this->stat('staff_accounts', 'Staff accounts', $total, $noRole === 0 ? 'Every account has a role' : "{$noRole} with no role (they can sign in and open nothing)", route('company.people.roles.index'), $noRole > 0 ? 'watch' : 'neutral');
        }

        if ($this->can($user, 'view-audit-logs')) {
            $feed = $this->activity->build();
            $panels[] = $this->panel(
                'activity',
                'Recent activity',
                'The latest company-side changes and security events, newest first.',
                count($feed['entries']),
                'Nothing has been recorded yet.',
                collect($feed['entries'])->take(self::WORKLIST)->map(fn (array $entry) => [
                    'title' => (string) $entry['action'],
                    'detail' => trim($entry['actor'].($entry['detail'] ? ' · '.$entry['detail'] : '')),
                    'meta' => CarbonImmutable::parse($entry['at'])->diffForHumans(),
                    'href' => $entry['entity']['href'] ?? null,
                ])->values()->all(),
                $feed['href'],
            );
        }

        if (! $this->can($user, 'view-platform') && $this->can($user, 'view-integrations')) {
            $notes[] = $this->note('platform', 'Platform health', 'Your role does not include the platform checks (queue, scheduler, backups, storage). Integrations are shown above.');
        }

        $notes[] = $this->note('sessions', 'Active sessions', 'The application does not list or end other people\'s sessions yet, so none are counted here.');

        return [
            'key' => 'admin',
            'title' => 'System administration',
            'intro' => 'How the platform is running, who has access, and what changed lately.',
            'stats' => $stats,
            'panels' => $panels,
            'notes' => $notes,
        ];
    }

    /** Events that are about who may sign in. */
    private const SIGN_IN_PROBLEMS = ['auth.failed', 'auth.locked_out', 'auth.lockout', 'auth.refused'];

    /** Events that are about who holds which role. */
    private const ROLE_EVENTS = ['company.role_assigned', 'company.role_removed', 'company.role_change_refused'];

    public function flow(User $user, HomePeriod $period): ?array
    {
        $stats = [];
        $bounds = [$period->start(), $period->end()];

        if ($this->can($user, 'view-audit-logs')) {
            $events = $this->companyEvents($bounds);
            $stats[] = $this->stat('events_recorded', 'Events recorded', (clone $events)->count(), 'Company-side changes and security events', route('company.audit.index'));
            $problems = (clone $events)->whereIn('security_audit_logs.event', self::SIGN_IN_PROBLEMS)->count();
            $stats[] = $this->stat('sign_in_problems', 'Sign-in problems', $problems, 'Failed, refused or locked-out attempts', route('company.audit.index'), $problems > 0 ? 'watch' : 'good');
            $stats[] = $this->stat('role_changes', 'Role changes', (clone $events)->whereIn('security_audit_logs.event', self::ROLE_EVENTS)->count(), 'Roles given, taken away or refused', route('company.audit.index'));
        }

        if ($this->can($user, 'view-platform')) {
            $failed = (int) DB::table('failed_jobs')->whereBetween('failed_at', $bounds)->count();
            $stats[] = $this->stat('jobs_failed', 'Jobs that failed', $failed, 'Background jobs that gave up in the period', null, $failed > 0 ? 'watch' : 'good');
        }

        if ($this->can($user, 'roles.manage')) {
            $stats[] = $this->stat('accounts_created', 'Staff accounts created', User::query()->where('user_type', UserType::CompanyUser->value)->whereBetween('created_at', $bounds)->count(), 'New logins in the period', route('company.people.roles.index'));
        }

        return $this->section('In the period', 'Counts only: no address, device or detail of any event is shown here.', $stats);
    }

    public function personal(User $user, HomePeriod $period): ?array
    {
        $bounds = [$period->start(), $period->end()];
        $mine = SecurityAuditLog::query()->where('actor_user_id', $user->id)->whereBetween('occurred_at', $bounds);
        $signIns = (clone $mine)->where('event', 'auth.login')->count();
        $changes = (clone $mine)->where('event', 'not like', 'auth.%')->where('event', 'not like', 'session.%')->where('event', 'not like', 'two_factor.%')->count();

        return $this->section('Your work', 'Only events recorded against your own login.', [
            $this->stat('my_changes', 'Changes you made', $changes, 'Recorded against you in the period'),
            $this->stat('my_sign_ins', 'Your sign-ins', $signIns, 'Successful sign-ins by you'),
        ]);
    }

    public function team(User $user, HomePeriod $period): ?array
    {
        if (! $this->can($user, 'view-audit-logs')) {
            return null;
        }

        $team = $this->teamOf($user, $this->can($user, 'roles.manage'), 'Everyone with company access');

        if ($team === null) {
            return null;
        }

        $bounds = [$period->start(), $period->end()];
        $events = $this->companyEvents($bounds)->whereNotNull('security_audit_logs.actor_user_id');

        if ($team['ids']->isNotEmpty()) {
            $events->whereIn('security_audit_logs.actor_user_id', CompanyEmployee::query()->whereIn('id', $team['ids']->all())->pluck('user_id')->all());
        }

        $by = $events->toBase()
            ->selectRaw("security_audit_logs.actor_user_id AS actor, SUM(CASE WHEN security_audit_logs.event = 'auth.login' THEN 1 ELSE 0 END) AS sign_ins, SUM(CASE WHEN security_audit_logs.event NOT LIKE 'auth.%' AND security_audit_logs.event NOT LIKE 'session.%' AND security_audit_logs.event NOT LIKE 'two_factor.%' THEN 1 ELSE 0 END) AS changes")
            ->groupBy('security_audit_logs.actor_user_id')->get();
        $names = User::query()->whereIn('id', $by->pluck('actor'))->pluck('name', 'id');

        $rows = $by->sortBy([['changes', 'desc']])->take(self::TEAM_ROWS)->map(fn ($row) => [
            'title' => (string) ($names[$row->actor] ?? 'Staff member'),
            'detail' => null,
            'href' => null,
            'values' => [(int) $row->changes, (int) $row->sign_ins],
        ])->values()->all();

        return $this->teamTable('Who changed things', 'The most changes in the period first. Counts only.', $team['scope'], ['Changes', 'Sign-ins'], $rows, 'Nobody has a recorded event in this period.');
    }

    public function queues(User $user): array
    {
        $queues = parent::queues($user);

        if ($this->can($user, 'roles.manage')) {
            $noRole = User::query()->where('user_type', UserType::CompanyUser->value)->whereDoesntHave('roles')->orderBy('name');
            $queues[] = $this->panel(
                'no_role',
                'Accounts with no role',
                'They can sign in and open nothing until someone gives them a role.',
                (clone $noRole)->count(),
                'Every staff account has a role.',
                $noRole->limit(self::WORKLIST)->get(['id', 'name', 'created_at'])->map(fn (User $account) => ['title' => $account->name, 'detail' => null, 'meta' => 'Created '.$account->created_at?->format('d M Y'), 'href' => route('company.people.roles.index')])->values()->all(),
                route('company.people.roles.index'),
            );

            $legacy = $this->legacyHolders();
            $queues[] = $this->panel(
                'legacy_roles',
                'Retired or clinic-side roles still held',
                'Nobody can be given these any more. Each holder keeps what the role grants until someone gives them a current role.',
                $legacy->count(),
                'No staff account holds a retired or clinic-side role.',
                $legacy->take(self::WORKLIST)->map(fn ($row) => ['title' => (string) $row->name, 'detail' => (string) $row->role, 'meta' => null, 'href' => route('company.people.roles.index')])->values()->all(),
                route('company.people.roles.index'),
            );

            $drift = app(CompanyRoleService::class)->catalogueDrift();
            $queues[] = $this->panel(
                'catalogue_drift',
                'Roles that differ from the approved catalogue',
                'A role in this database that does not match what the catalogue approved. The command company:sync-role-catalogue lists the same and, with --apply, adds what is missing.',
                count($drift),
                'Every catalogue role matches the database.',
                collect($drift)->take(self::WORKLIST)->map(fn (array $row) => [
                    'title' => (string) $row['role'],
                    'detail' => $row['missing'] === [] ? null : 'Missing: '.implode(', ', $row['missing']),
                    'meta' => $row['extra'] === [] ? null : count($row['extra']).' not in the catalogue',
                    'href' => route('company.people.roles.index'),
                ])->values()->all(),
                route('company.people.roles.index'),
            );
        }

        return $queues;
    }

    /**
     * Company-side events in the period: the same families the activity feed shows, without a clinic in context, by
     * company staff or the system.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $bounds
     */
    private function companyEvents(array $bounds): Builder
    {
        return SecurityAuditLog::query()
            ->leftJoin('users', 'users.id', '=', 'security_audit_logs.actor_user_id')
            ->whereBetween('security_audit_logs.occurred_at', $bounds)
            ->whereNull('security_audit_logs.clinic_id')
            ->where(function ($query) {
                foreach (ActivityFeedService::EVENT_FAMILIES as $family) {
                    $query->orWhere('security_audit_logs.event', 'like', $family.'%');
                }
            })
            ->where(fn ($query) => $query->whereNull('security_audit_logs.actor_user_id')->orWhereIn('users.user_type', [UserType::MasterAdmin->value, UserType::CompanyUser->value]));
    }

    /**
     * Staff accounts that hold a role the company no longer gives, or one that belongs to a customer clinic.
     *
     * @return Collection<int, object{name: string, role: string}>
     */
    private function legacyHolders(): Collection
    {
        $roles = app(CompanyRoleService::class);

        return DB::table(config('permission.table_names.model_has_roles').' as assignments')
            ->join($roles->table().' as roles', 'roles.id', '=', 'assignments.role_id')
            ->join('users', 'users.id', '=', 'assignments.model_id')
            ->where('assignments.model_type', User::class)
            ->where('assignments.'.config('permission.column_names.team_foreign_key'), CompanyRoleService::TEAM)
            ->where('users.user_type', UserType::CompanyUser->value)
            ->whereIn('roles.name', [...CompanyRoleCatalogue::RETIRED, ...$roles->clinicRoleNames()])
            ->orderBy('users.name')
            ->get(['users.name as name', 'roles.name as role']);
    }
}
