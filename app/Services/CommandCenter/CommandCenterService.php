<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use App\Jobs\RefreshCommandCenterFigures;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Services\Dashboard\CompanyDashboardService;
use App\Support\CrmScope;
use App\Support\Finance\ContractValueAccess;
use App\UserType;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Assembles the Command Center for one viewer.
 *
 * It computes nothing itself. Each block comes from the service that owns it,
 * built once per request and handed to the alerts service so an alert quotes the
 * very figures the page shows. A block the viewer may not see arrives as null
 * from its service, and `visible` tells the page which blocks were withheld so
 * it can say so instead of showing a gap.
 *
 * The two blocks that count the whole customer book (overview and operations) are
 * never counted by a person opening the page. They are counted by a queued job
 * ({@see RefreshCommandCenterFigures}) and kept in the cache, and the page says in
 * so many words what state they are in: ready, being refreshed behind figures that
 * are still shown with the time they were counted, being prepared for the first
 * time, waiting for a worker, or failed with a way to try again.
 */
class CommandCenterService
{
    /** Where the scheduled job learns which kept sets are being read. */
    public const WARM_REGISTRY = 'command-center:warm-registry';

    public const READY = 'ready';

    public const REFRESHING = 'refreshing';

    public const PREPARING = 'preparing';

    public const WAITING = 'waiting';

    public const FAILED = 'failed';

    public function __construct(
        protected ExecutiveOverviewService $overview,
        protected ApprovalsInboxService $approvals,
        protected SaasOperationsService $operations,
        protected SystemHealthService $health,
        protected AlertsService $alerts,
        protected ActivityFeedService $activity,
        protected QuickActionsService $quickActions,
        protected CompanyDashboardService $dashboard,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, string $period): array
    {
        $period = $this->period($period);
        $figures = $this->figures($user, $period);
        $blocks = $this->assemble($user, $figures['entry']);
        [$from, $to] = $this->dashboard->window($period);

        return [
            'viewer' => ['name' => $user->name, 'is_master_admin' => $user->isMasterAdmin()],
            'generated_at' => now()->toIso8601String(),
            /* The period is known without counting anything, so the page can offer the choice while the figures are being prepared. */
            'period' => [
                'key' => $period,
                'label' => CompanyDashboardService::PERIODS[$period],
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'options' => collect(CompanyDashboardService::PERIODS)->map(fn (string $label, string $key) => ['value' => $key, 'label' => $label])->values()->all(),
            ],
            /* What state the whole-book figures are in, and when they were counted. */
            'figures' => $figures['meta'],
            'visible' => CommandCenterAccess::visibleBlocks($user),
            'overview' => $blocks['overview'],
            'approvals' => $blocks['approvals'],
            'operations' => $blocks['operations'],
            'health' => $blocks['health'],
            'alerts' => $this->alerts->build($user, $blocks),
            'quick_actions' => $this->quickActions->build($user),
            'activity' => CommandCenterAccess::canSee($user, 'audit') ? $this->activity->build() : null,
            'links' => [
                'dashboard' => Gate::forUser($user)->allows('view executive dashboard') ? route('company.dashboard') : null,
            ],
        ];
    }

    /**
     * The blocks alerts are derived from, with whatever whole-book figures have been counted (null before the first count).
     *
     * @return array{overview: array<string, mixed>|null, approvals: array<string, mixed>, operations: array<string, mixed>|null, health: array<string, mixed>, read_at: string|null}
     */
    public function blocks(User $user, string $period): array
    {
        return $this->assemble($user, $this->latestEntry($user, $this->period($period)));
    }

    /**
     * @param  array<string, mixed>|null  $entry
     * @return array{overview: array<string, mixed>|null, approvals: array<string, mixed>, operations: array<string, mixed>|null, health: array<string, mixed>, read_at: string|null}
     */
    protected function assemble(User $user, ?array $entry): array
    {
        return [
            'overview' => $entry['overview'] ?? null,
            'approvals' => $this->approvals->build($user),
            'operations' => $entry['operations'] ?? null,
            'health' => $this->health->build($user),
            'read_at' => $entry['read_at'] ?? null,
        ];
    }

    /** The period is checked against the three that exist, so a made-up one cannot mint entries. */
    protected function period(string $period): string
    {
        return array_key_exists($period, CompanyDashboardService::PERIODS) ? $period : 'month';
    }

    /**
     * What the page is shown for the whole-book blocks, and in which state.
     *
     * Nothing here counts the book. A fresh set is served as it stands. An old one is served too, with
     * its time, while a refresh is requested; with no set at all the page is told the figures are being
     * prepared. A refresh that failed stays failed until someone asks again, so a broken queue is not
     * retried on every read.
     *
     * @return array{entry: array<string, mixed>|null, meta: array<string, mixed>}
     */
    protected function figures(User $user, string $period): array
    {
        if ((int) config('command_center.cache_seconds', 0) <= 0) {
            $entry = $this->count($user, $period);

            return ['entry' => $entry, 'meta' => $this->meta(self::READY, $entry, null)];
        }

        $key = $this->cacheKey($user, $period);
        $entry = $this->kept($key);
        $this->noteForWarming($user, $period, $key);
        $status = $this->status($key);

        if ($status === null && $entry !== null && $this->servable($entry)) {
            return ['entry' => $entry, 'meta' => $this->meta(self::READY, $entry, null)];
        }

        if ($status === null) {
            $this->requestRefresh($user, $period);
            $status = $this->status($key);
        }

        $state = match (true) {
            ($status['state'] ?? null) === 'failed' => self::FAILED,
            ($status['state'] ?? null) === 'queued' && now()->getTimestamp() - (int) ($status['requested_at'] ?? 0) > (int) config('command_center.worker_grace_seconds', 120) => self::WAITING,
            $entry !== null => self::REFRESHING,
            default => self::PREPARING,
        };

        return ['entry' => $entry, 'meta' => $this->meta($state, $entry, $status)];
    }

    /**
     * @param  array<string, mixed>|null  $entry
     * @param  array<string, mixed>|null  $status
     * @return array<string, mixed>
     */
    protected function meta(string $state, ?array $entry, ?array $status): array
    {
        $at = fn (mixed $timestamp): ?string => $timestamp ? CarbonImmutable::createFromTimestamp((int) $timestamp)->toIso8601String() : null;
        $age = $entry !== null ? max(0, now()->getTimestamp() - (int) ($entry['computed_at'] ?? now()->getTimestamp())) : null;

        return [
            'state' => $state,
            'has_figures' => $entry !== null,
            'computed_at' => $entry !== null ? ($entry['read_at'] ?? null) : null,
            'age_seconds' => $age,
            'stale' => $age !== null && $age > (int) config('command_center.cache_seconds', 0),
            'refresh' => $status === null ? null : [
                'state' => $status['state'],
                'requested_at' => $at($status['requested_at'] ?? null),
                'started_at' => $at($status['started_at'] ?? null),
                'failed_at' => $at($status['failed_at'] ?? null),
                'message' => $status['message'] ?? null,
            ],
            /* Seconds until the page should ask again; null when there is nothing to wait for. */
            'poll_seconds' => in_array($state, [self::PREPARING, self::REFRESHING, self::WAITING], true) ? max(2, (int) config('command_center.poll_seconds', 4)) : null,
        ];
    }

    /**
     * Count both blocks now, in this process. Used by the queued job, the scheduled command and, when
     * caching is switched off, a page read; never by a person opening the page with caching on.
     *
     * @return array{overview: array<string, mixed>, operations: array<string, mixed>, read_at: string, computed_at: int}
     */
    protected function count(User $user, string $period): array
    {
        return [
            'overview' => $this->overview->build($user, $period),
            'operations' => $this->operations->build($user),
            'read_at' => now()->toIso8601String(),
            'computed_at' => now()->getTimestamp(),
        ];
    }

    /**
     * Count both blocks and keep the result, long enough to be shown (with its time) while the next count runs.
     *
     * @return array{overview: array<string, mixed>, operations: array<string, mixed>, read_at: string, computed_at: int}
     */
    protected function counted(User $user, string $period, string $key): array
    {
        $entry = $this->count($user, $period);
        Cache::put($key, $entry, max(60, (int) config('command_center.retain_seconds', 604800)));
        /* A count that finished closes the request that asked for it, and any failure before it. */
        Cache::forget($key.':refresh');

        return $entry;
    }

    protected function lockFor(string $key): Lock
    {
        return Cache::lock($key.':lock', max(30, (int) config('command_center.lock_seconds', 300)));
    }

    /**
     * The kept set behind a key, or null when none was ever counted (or it was written in a shape this code does not read).
     *
     * @return array<string, mixed>|null
     */
    protected function kept(string $key): ?array
    {
        $entry = Cache::get($key);

        return is_array($entry) && isset($entry['computed_at'], $entry['overview'], $entry['operations']) ? $entry : null;
    }

    /** @return array<string, mixed>|null */
    protected function latestEntry(User $user, string $period): ?array
    {
        if ((int) config('command_center.cache_seconds', 0) <= 0) {
            return $this->count($user, $period);
        }

        return $this->kept($this->cacheKey($user, $period));
    }

    /**
     * What a kept set's refresh is doing: queued, running or failed; null when nothing is pending.
     *
     * @return array{state: string, requested_at?: int, started_at?: int, failed_at?: int, message?: string}|null
     */
    protected function status(string $key): ?array
    {
        $status = Cache::get($key.':refresh');

        if (! is_array($status) || ! isset($status['state'])) {
            return null;
        }

        /* A count that has been "running" for far longer than a worker may hold the set's lock died with its worker: say so. */
        $started = (int) ($status['started_at'] ?? 0);

        if ($status['state'] === 'running' && $started > 0 && now()->getTimestamp() - $started > 2 * max(30, (int) config('command_center.lock_seconds', 300))) {
            return ['state' => 'failed', 'failed_at' => $started + max(30, (int) config('command_center.lock_seconds', 300)), 'message' => 'The count did not finish; the worker that was running it stopped. Try again.', 'abandoned' => true];
        }

        return $status;
    }

    /**
     * A kept set that is young enough to be shown as current.
     *
     * Fresh always. Older than that, only while the scheduler is demonstrably running (its heartbeat
     * is recent), because then `command-center:warm` is bringing the set up to date; with no scheduler
     * nobody would, so the set counts as current for `cache_seconds` and no longer.
     *
     * @param  array<string, mixed>  $entry
     */
    protected function servable(array $entry): bool
    {
        $window = (int) config('command_center.cache_seconds', 0);
        $beat = SchedulerHeartbeat::lastBeat();

        if ($beat !== null && now()->getTimestamp() - $beat->getTimestamp() < SchedulerHeartbeat::STALE_AFTER_MINUTES * 60) {
            $window = max($window, (int) config('command_center.stale_seconds', 0));
        }

        return now()->getTimestamp() - (int) $entry['computed_at'] <= $window;
    }

    /**
     * Ask for the whole-book figures of one viewer's set to be counted by a worker.
     *
     * One request is in flight per set at a time: the gate is the set's own key (period, the viewer's
     * effective customer scope and the blocks they may see), so everyone who shares a set shares one job,
     * and a viewer with a narrower scope has a job of their own. Asking again while one is queued or
     * running changes nothing. A queue that cannot be reached is reported as a failure the page shows.
     *
     * @return 'queued'|'already'|'disabled'|'failed'
     */
    public function requestRefresh(User $user, string $period, bool $retry = false): string
    {
        if ((int) config('command_center.cache_seconds', 0) <= 0) {
            return 'disabled';
        }

        $period = $this->period($period);
        $key = $this->cacheKey($user, $period);

        if ($retry && ($this->status($key)['state'] ?? null) === 'failed') {
            /* A failure closes its own request; a count whose worker died never did, so its gate is freed here as well. */
            Cache::forget($key.':refresh');
            Cache::forget($key.':queued');
        }

        if (! Cache::add($key.':queued', now()->getTimestamp(), max(60, (int) config('command_center.dedupe_seconds', 900)))) {
            return 'already';
        }

        $requestedAt = now()->getTimestamp();
        Cache::put($key.':refresh', ['state' => 'queued', 'requested_at' => $requestedAt], 86400);

        try {
            RefreshCommandCenterFigures::dispatch($user->id, $period, $key, $requestedAt);
        } catch (Throwable $e) {
            report($e);
            $this->markFailed($key, 'The background queue could not be reached, so the figures were not requested.');

            return 'failed';
        }

        return 'queued';
    }

    /**
     * Run a requested refresh. Called by the queued job in a worker.
     *
     * Skipped, and the request closed, when the person has gone or lost the page, when their set has moved,
     * or when another count has already produced a set newer than the request. Counted under the set's
     * lock, so two workers never count the same set at once.
     */
    public function refresh(int $userId, string $period, string $key, int $requestedAt): string
    {
        return $this->inCompanyTeam(fn (): string => $this->refreshInTeam($userId, $period, $key, $requestedAt));
    }

    /**
     * Run a piece of work as the company: the permission team company roles are held in.
     *
     * A web request sits in that team already; a queue worker or the scheduler does not, and a viewer whose
     * access comes from a role would then read as holding nothing, so their set would be keyed, and counted,
     * as someone with less. The previous team is put back afterwards.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function inCompanyTeam(callable $callback): mixed
    {
        $previous = getPermissionsTeamId();
        setPermissionsTeamId(CompanyRoleService::TEAM);

        try {
            return $callback();
        } finally {
            setPermissionsTeamId($previous);
        }
    }

    protected function refreshInTeam(int $userId, string $period, string $key, int $requestedAt): string
    {
        $user = User::query()->find($userId);

        /* Said out loud, not closed quietly: a request that can never be met must not look like one still being worked on. */
        if ($user === null || ! CommandCenterAccess::allows($user) || $this->cacheKey($user, $period) !== $key) {
            $this->markFailed($key, 'These figures could not be counted for this account. Reload the page and try again.');

            return 'dropped';
        }

        $kept = $this->kept($key);

        if ($kept !== null && (int) $kept['computed_at'] >= $requestedAt) {
            $this->close($key);

            return 'fresh';
        }

        $lock = $this->lockFor($key);

        /* Someone is counting it right now; that count is as good as this one. */
        if (! $lock->get()) {
            Cache::forget($key.':queued');

            return 'busy';
        }

        Cache::put($key.':refresh', ['state' => 'running', 'requested_at' => $requestedAt, 'started_at' => now()->getTimestamp()], 86400);

        try {
            $this->counted($user, $period, $key);
        } finally {
            $lock->release();
            Cache::forget($key.':queued');
        }

        return 'counted';
    }

    /** The job has run out of attempts: say so, in words the page can show, and open the gate for a retry. */
    public function refreshFailed(string $key, Throwable $e): void
    {
        report($e);
        $this->markFailed($key, 'Counting the figures failed. The details are in the application log.');
    }

    protected function markFailed(string $key, string $message): void
    {
        Cache::put($key.':refresh', ['state' => 'failed', 'failed_at' => now()->getTimestamp(), 'message' => $message], 86400);
        Cache::forget($key.':queued');
    }

    /** Nothing is pending for the set any more. */
    protected function close(string $key): void
    {
        Cache::forget($key.':refresh');
        Cache::forget($key.':queued');
    }

    /**
     * One entry per period, per set of visible blocks and per customer scope. Public so a test can name the entry it expects.
     *
     * What the two blocks hold depends on the viewer only through three things: which blocks they
     * may see, whether they may read contract values, and how much of the customer book their
     * account scope reaches. Everyone who shares all three shares the entry — which is what lets
     * a set counted ahead of time serve whoever opens the page. A viewer who sees a narrower
     * book than everyone else (a person-scoped one) gets an entry of their own.
     */
    public function cacheKey(User $user, string $period): string
    {
        return sprintf('command-center:%s:%s:%s', $this->period($period), $this->bookScope($user), sha1(json_encode(CommandCenterAccess::visibleBlocks($user)).(int) ContractValueAccess::canSee($user)));
    }

    /** "book" when the viewer's scope reaches every customer account, otherwise the viewer's own. */
    protected function bookScope(User $user): string
    {
        return CrmScope::level($user) === CrmScope::LEVEL_ALL || CrmScope::seesEveryCustomer($user) ? 'book' : 'user-'.$user->id;
    }

    /**
     * Remember that this entry is being read, and by whom, so the scheduled job knows what to keep counted.
     *
     * Best effort: a lost write only means the job learns of the entry on the next read.
     */
    protected function noteForWarming(User $user, string $period, string $key): void
    {
        $registry = Cache::get(self::WARM_REGISTRY, []);
        $registry = is_array($registry) ? $registry : [];
        $seen = (int) ($registry[$key]['seen_at'] ?? 0);

        if (now()->getTimestamp() - $seen < 600 && ($registry[$key]['user_id'] ?? null) === $user->id) {
            return;
        }

        $registry[$key] = ['user_id' => $user->id, 'period' => $period, 'seen_at' => now()->getTimestamp()];
        /* Not read for a day: not worth keeping counted. */
        $registry = array_filter($registry, fn (array $item) => now()->getTimestamp() - (int) $item['seen_at'] < 86400);
        Cache::put(self::WARM_REGISTRY, $registry, 172800);
    }

    /**
     * Keep the sets counted: every set a viewer scope has read in the last day, for all three periods.
     *
     * All three, not only the one that was read, because the first press of "This year" must not be the
     * moment the whole book is counted. With nothing read yet it starts from the people the page is
     * for — one reader per distinct set of blocks and scope among those the gate admits — so a fresh
     * install is warm before anyone opens it.
     *
     * By default this only asks workers to count (a queued job per set that needs one, none for a set
     * that is young or already requested), so the scheduler is never held up by a count. With `$inline`
     * it counts in this process, one set at a time, which is how a deploy primes the cache. Returns what
     * was done so the command can say so.
     *
     * @param  list<string>|null  $periods  only these periods (names from the Dashboard's three)
     * @return list<array{period: string, scope: string, status: string, seconds: float}>
     */
    public function warm(?array $periods = null, ?User $viewer = null, bool $force = false, bool $inline = false): array
    {
        if ((int) config('command_center.cache_seconds', 0) <= 0) {
            return [];
        }

        return $this->inCompanyTeam(fn (): array => $this->warmInTeam($periods, $viewer, $force, $inline));
    }

    /**
     * @param  list<string>|null  $periods
     * @return list<array{period: string, scope: string, status: string, seconds: float}>
     */
    protected function warmInTeam(?array $periods, ?User $viewer, bool $force, bool $inline): array
    {
        $wanted = $periods ?: array_keys(CompanyDashboardService::PERIODS);
        $targets = [];
        $done = [];
        $add = function (User $user) use (&$targets, $wanted): void {
            foreach ($wanted as $period) {
                $targets[$this->cacheKey($user, $period)] ??= ['user_id' => $user->id, 'period' => $period];
            }
        };

        if ($viewer !== null) {
            $add($viewer);
        } else {
            $registry = Cache::get(self::WARM_REGISTRY, []);

            foreach (is_array($registry) ? $registry : [] as $key => $item) {
                $reader = User::query()->find($item['user_id']);

                if ($reader === null) {
                    $done[] = ['period' => $item['period'], 'scope' => $key, 'status' => 'dropped', 'seconds' => 0.0];

                    continue;
                }

                $add($reader);
            }

            if ($registry === [] || ! is_array($registry)) {
                foreach ($this->admittedViewers() as $reader) {
                    $add($reader);
                }
            }
        }

        foreach ($targets as $key => $item) {
            $user = User::query()->find($item['user_id']);

            /* Someone who has gone, or lost the page, or whose entry has moved, is no longer worth counting for. */
            if ($user === null || ! CommandCenterAccess::allows($user) || $this->cacheKey($user, $item['period']) !== $key) {
                $done[] = ['period' => $item['period'], 'scope' => $key, 'status' => 'dropped', 'seconds' => 0.0];

                continue;
            }

            $entry = $this->kept($key);
            $age = $entry !== null ? now()->getTimestamp() - (int) $entry['computed_at'] : PHP_INT_MAX;

            if (! $force && $age < max(1, (int) config('command_center.cache_seconds', 60) / 2)) {
                $done[] = ['period' => $item['period'], 'scope' => $key, 'status' => 'fresh', 'seconds' => 0.0];

                continue;
            }

            if (! $inline) {
                $done[] = ['period' => $item['period'], 'scope' => $key, 'status' => $this->requestRefresh($user, $item['period'], retry: true) === 'queued' ? 'queued' : 'busy', 'seconds' => 0.0];

                continue;
            }

            $lock = $this->lockFor($key);

            /* Someone is counting it right now; that count is as good as this one. */
            if (! $lock->get()) {
                $done[] = ['period' => $item['period'], 'scope' => $key, 'status' => 'busy', 'seconds' => 0.0];

                continue;
            }

            $started = microtime(true);

            try {
                $this->counted($user, $item['period'], $key);
            } finally {
                $lock->release();
            }

            $done[] = ['period' => $item['period'], 'scope' => $key, 'status' => 'counted', 'seconds' => round(microtime(true) - $started, 2)];
        }

        return $done;
    }

    /**
     * The people the page is for, one per distinct set of blocks and scope.
     *
     * @return Collection<int, User>
     */
    protected function admittedViewers(): Collection
    {
        return User::query()
            ->whereIn('user_type', [UserType::MasterAdmin->value, UserType::CompanyUser->value])
            ->orderBy('id')
            ->limit(500)
            ->get()
            ->filter(fn (User $candidate) => CommandCenterAccess::allows($candidate))
            ->values();
    }

    /** The current alert behind a reference, or null when it is gone or the viewer cannot see it. */
    public function alertFor(User $user, string $ref): ?array
    {
        return $this->alerts->find($this->blocks($user, 'month'), $ref);
    }
}
