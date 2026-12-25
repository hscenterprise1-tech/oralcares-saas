<?php

declare(strict_types=1);

namespace App\Services\CommandCenter;

use App\Models\BackupRun;
use App\Models\ClinicProvisioningRun;
use App\Models\User;
use App\ProvisioningRunStatus;
use App\Services\Integrations\IntegrationsService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What the platform can honestly say about itself.
 *
 * Every check reads a fact the application can actually observe — a query that
 * ran, a row that exists, a file system's free space, a timestamp somebody
 * wrote — and returns one of four states:
 *
 *   healthy      the fact was read and is inside its limit
 *   warning      read, and outside the comfortable limit
 *   critical     read, and outside the limit that needs somebody now
 *   unavailable  the fact cannot be read from here, and the check says why
 *
 * Unavailable is a state of its own and never rolls up as healthy. A check that
 * cannot see its subject does not get to vouch for it, so a backup that is not
 * scheduled in this environment, a queue on a driver this page cannot read, or
 * a scheduler that has not yet left a heartbeat all read "unavailable", not
 * "fine". Nothing here pings an outside service or invents a live reading: an
 * email or WhatsApp provider is judged from the delivery outcomes already
 * recorded, and the check says so.
 *
 * The limits are named constants below, one place, so a threshold can be
 * argued with and a test can push a backlog across it.
 */
class SystemHealthService
{
    public const HEALTHY = 'healthy';

    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    public const UNAVAILABLE = 'unavailable';

    /** Waiting jobs: more than this is a backlog worth a look, then one that needs someone. */
    public const QUEUE_WARNING_JOBS = 100;

    public const QUEUE_CRITICAL_JOBS = 1000;

    /** The oldest waiting job, in minutes. */
    public const QUEUE_WARNING_AGE_MINUTES = 5;

    public const QUEUE_CRITICAL_AGE_MINUTES = 30;

    /** Failed jobs in the last day. */
    public const FAILED_JOBS_WARNING = 1;

    public const FAILED_JOBS_CRITICAL = 10;

    /** Disk in use, percent. */
    public const DISK_WARNING_PERCENT = 85;

    public const DISK_CRITICAL_PERCENT = 95;

    /** Time for a trivial query to come back, in milliseconds. */
    public const DATABASE_WARNING_MS = 250;

    public const DATABASE_CRITICAL_MS = 1000;

    /** Hours since the last successful backup. */
    public const BACKUP_WARNING_HOURS = 36;

    public const BACKUP_CRITICAL_HOURS = 72;

    /** Share of recent deliveries that failed, percent. */
    public const DELIVERY_CRITICAL_FAILURE_PERCENT = 20;

    public function __construct(protected IntegrationsService $integrations) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user): array
    {
        $checks = [];

        if (CommandCenterAccess::canSee($user, 'platform')) {
            $checks = [
                $this->application(),
                $this->database(),
                $this->queue(),
                $this->failedJobs(),
                $this->scheduler(),
                $this->storage(),
                $this->backups(),
            ];
        }

        if (CommandCenterAccess::canSee($user, 'integrations')) {
            $checks[] = $this->whatsapp();
            $checks[] = $this->email();
        }

        if ($checks === []) {
            return ['checks' => [], 'overall' => null, 'counts' => [], 'incidents' => null, 'checked_at' => now()->toIso8601String()];
        }

        return [
            'checks' => $checks,
            'overall' => $this->overall($checks),
            'counts' => $this->counts($checks),
            'incidents' => CommandCenterAccess::canSee($user, 'platform') ? $this->incidents() : null,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * The worst state among the checks that could be read. Unavailable checks
     * are counted beside it, never folded into it: an unreadable subject is not
     * a healthy one, and it is not a failed one either.
     *
     * @param  list<array<string, mixed>>  $checks
     */
    public function overall(array $checks): string
    {
        $states = array_column($checks, 'status');

        return match (true) {
            in_array(self::CRITICAL, $states, true) => self::CRITICAL,
            in_array(self::WARNING, $states, true) => self::WARNING,
            in_array(self::HEALTHY, $states, true) => self::HEALTHY,
            default => self::UNAVAILABLE,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $checks
     * @return array<string, int>
     */
    protected function counts(array $checks): array
    {
        $states = array_column($checks, 'status');

        return [
            self::HEALTHY => count(array_filter($states, fn ($state) => $state === self::HEALTHY)),
            self::WARNING => count(array_filter($states, fn ($state) => $state === self::WARNING)),
            self::CRITICAL => count(array_filter($states, fn ($state) => $state === self::CRITICAL)),
            self::UNAVAILABLE => count(array_filter($states, fn ($state) => $state === self::UNAVAILABLE)),
        ];
    }

    /** @return array<string, mixed> */
    public function application(): array
    {
        return $this->run('application', 'Application', function () {
            $production = app()->environment('production');
            $debug = (bool) config('app.debug');
            $down = app()->isDownForMaintenance();

            return [
                match (true) {
                    $production && $debug => self::CRITICAL,
                    $down => self::WARNING,
                    default => self::HEALTHY,
                },
                match (true) {
                    $production && $debug => 'Debug mode is on in production, which exposes errors to visitors.',
                    $down => 'The application is in maintenance mode.',
                    default => 'The application is up and answering this request.',
                },
                [
                    ['label' => 'Environment', 'value' => (string) app()->environment()],
                    ['label' => 'Laravel', 'value' => app()->version()],
                    ['label' => 'PHP', 'value' => PHP_VERSION],
                ],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function database(): array
    {
        return $this->run('database', 'Database', function () {
            $started = hrtime(true);
            DB::select('select 1');
            $milliseconds = (int) round((hrtime(true) - $started) / 1_000_000);

            $facts = [
                ['label' => 'Driver', 'value' => (string) DB::connection()->getDriverName()],
                ['label' => 'Query time', 'value' => $milliseconds.' ms'],
            ];

            /* The size is a courtesy: a database that answered is up whether or not it will say how big it is. */
            try {
                if (DB::connection()->getDriverName() === 'mysql') {
                    $bytes = (int) DB::scalar('select coalesce(sum(data_length + index_length), 0) from information_schema.tables where table_schema = database()');
                    $facts[] = ['label' => 'Size on disk', 'value' => $this->bytes($bytes)];
                }
            } catch (Throwable) {
                /* Left out rather than guessed. */
            }

            return [
                match (true) {
                    $milliseconds >= self::DATABASE_CRITICAL_MS => self::CRITICAL,
                    $milliseconds >= self::DATABASE_WARNING_MS => self::WARNING,
                    default => self::HEALTHY,
                },
                "A simple query came back in {$milliseconds} ms.",
                $facts,
            ];
        }, onFailure: fn (Throwable $e) => [self::CRITICAL, 'The database did not answer a simple query.', []]);
    }

    /** @return array<string, mixed> */
    public function queue(): array
    {
        return $this->run('queue', 'Queue backlog', function () {
            $connection = (string) config('queue.default');

            if ($connection !== 'database') {
                return [self::UNAVAILABLE, "The queue runs on the {$connection} driver, whose backlog this page cannot read.", [['label' => 'Driver', 'value' => $connection]]];
            }

            $waiting = (int) DB::table('jobs')->whereNull('reserved_at')->count();
            $oldest = DB::table('jobs')->whereNull('reserved_at')->min('available_at');
            $age = $oldest !== null ? (int) floor(max(now()->timestamp - (int) $oldest, 0) / 60) : 0;

            return [
                match (true) {
                    $waiting >= self::QUEUE_CRITICAL_JOBS || $age >= self::QUEUE_CRITICAL_AGE_MINUTES => self::CRITICAL,
                    $waiting >= self::QUEUE_WARNING_JOBS || $age >= self::QUEUE_WARNING_AGE_MINUTES => self::WARNING,
                    default => self::HEALTHY,
                },
                $waiting === 0 ? 'No jobs are waiting.' : "{$waiting} job(s) waiting; the oldest has waited {$age} minute(s).",
                [
                    ['label' => 'Waiting', 'value' => (string) $waiting],
                    ['label' => 'Oldest wait', 'value' => $age.' min'],
                    ['label' => 'Driver', 'value' => $connection],
                ],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function failedJobs(): array
    {
        return $this->run('failed_jobs', 'Failed jobs', function () {
            $day = (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
            $total = (int) DB::table('failed_jobs')->count();

            return [
                match (true) {
                    $day >= self::FAILED_JOBS_CRITICAL => self::CRITICAL,
                    $day >= self::FAILED_JOBS_WARNING => self::WARNING,
                    default => self::HEALTHY,
                },
                $day === 0 ? 'No job has failed in the last 24 hours.' : "{$day} job(s) failed in the last 24 hours.",
                [
                    ['label' => 'Last 24 hours', 'value' => (string) $day],
                    ['label' => 'Held in total', 'value' => (string) $total],
                ],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function scheduler(): array
    {
        return $this->run('scheduler', 'Scheduler', function () {
            $last = SchedulerHeartbeat::lastBeat();

            if ($last === null) {
                return [self::UNAVAILABLE, 'No heartbeat has been recorded yet. The scheduler writes one every minute once it is running; until then its state is unknown.', []];
            }

            $minutes = (int) floor($last->diffInSeconds(now(), true) / 60);

            return [
                $minutes > SchedulerHeartbeat::STALE_AFTER_MINUTES ? self::CRITICAL : self::HEALTHY,
                $minutes > SchedulerHeartbeat::STALE_AFTER_MINUTES
                    ? "The scheduler last ran {$minutes} minutes ago, so scheduled work has stopped."
                    : 'The scheduler ran within the last few minutes.',
                [['label' => 'Last run', 'value' => $last->toIso8601String()]],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function storage(): array
    {
        return $this->run('storage', 'Storage', function () {
            $path = storage_path();
            $free = @disk_free_space($path);
            $total = @disk_total_space($path);

            if ($free === false || $total === false || $total <= 0) {
                return [self::UNAVAILABLE, 'The disk holding application storage did not report its size.', []];
            }

            $used = (int) round(($total - $free) / $total * 100);

            return [
                match (true) {
                    $used >= self::DISK_CRITICAL_PERCENT => self::CRITICAL,
                    $used >= self::DISK_WARNING_PERCENT => self::WARNING,
                    default => self::HEALTHY,
                },
                "{$used}% of the disk holding application storage is in use.",
                [
                    ['label' => 'Used', 'value' => $used.'%'],
                    ['label' => 'Free', 'value' => $this->bytes((int) $free)],
                    ['label' => 'Total', 'value' => $this->bytes((int) $total)],
                ],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function backups(): array
    {
        return $this->run('backups', 'Database backups', function () {
            $scheduled = app()->environment(['production', 'staging']);
            $latest = BackupRun::query()->latest('id')->first();
            $lastGood = BackupRun::query()->where('status', BackupRun::SUCCEEDED)->latest('finished_at')->first();

            if (! $latest) {
                return $scheduled
                    ? [self::CRITICAL, 'No backup has ever been recorded, and backups are scheduled in this environment.', []]
                    : [self::UNAVAILABLE, 'Backups are scheduled only in production and staging, and none has been recorded here.', []];
            }

            $hours = $lastGood?->finished_at ? (int) floor($lastGood->finished_at->diffInHours(now(), true)) : null;
            $verification = $lastGood?->verification_status;

            $status = match (true) {
                $latest->status === BackupRun::FAILED => self::CRITICAL,
                $lastGood === null => self::CRITICAL,
                $verification === 'failed' => self::CRITICAL,
                $hours !== null && $hours >= self::BACKUP_CRITICAL_HOURS => self::CRITICAL,
                $hours !== null && $hours >= self::BACKUP_WARNING_HOURS => self::WARNING,
                /* A copy nobody has restored is a hope, not a backup. */
                $verification === null => self::WARNING,
                default => self::HEALTHY,
            };

            return [
                $status,
                match (true) {
                    $lastGood === null => 'No backup has completed successfully.',
                    $latest->status === BackupRun::FAILED => 'The latest backup failed.',
                    $verification === 'failed' => 'The latest backup could not be restored in verification.',
                    $verification === null => "The last good backup finished {$hours} hour(s) ago and has not been verified by a restore.",
                    default => "The last good backup finished {$hours} hour(s) ago and passed verification.",
                },
                [
                    ['label' => 'Last good backup', 'value' => $lastGood?->finished_at?->toIso8601String() ?? 'None'],
                    ['label' => 'Verification', 'value' => $verification ?? 'Not yet verified'],
                    ['label' => 'Latest run', 'value' => (string) $latest->status],
                ],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function whatsapp(): array
    {
        return $this->run('whatsapp', 'WhatsApp provider', function () {
            $connections = $this->integrations->connections();

            if ($connections === []) {
                return [self::UNAVAILABLE, 'No WhatsApp connection is configured, so there is nothing to check.', []];
            }

            $down = array_filter($connections, fn (array $c) => $c['status'] !== 'connected');
            $quiet = array_filter($connections, fn (array $c) => $c['status'] === 'connected' && $c['quiet']);

            return [
                match (true) {
                    count($down) === count($connections) => self::CRITICAL,
                    $down !== [] || $quiet !== [] => self::WARNING,
                    default => self::HEALTHY,
                },
                match (true) {
                    count($down) === count($connections) => 'No WhatsApp connection is connected.',
                    $down !== [] => count($down).' of '.count($connections).' connection(s) are not connected.',
                    $quiet !== [] => count($quiet).' connected number(s) have received nothing from the provider in over a day.',
                    default => 'Every configured connection is connected and receiving.',
                },
                [
                    ['label' => 'Connections', 'value' => (string) count($connections)],
                    ['label' => 'Connected', 'value' => (string) (count($connections) - count($down))],
                    ['label' => 'Judged from', 'value' => 'Connection status and provider webhooks received'],
                ],
            ];
        });
    }

    /** @return array<string, mixed> */
    public function email(): array
    {
        return $this->run('email', 'Email provider', function () {
            $mailer = (string) config('mail.default');
            $production = app()->environment('production');

            if (in_array($mailer, ['log', 'array'], true)) {
                return [
                    $production ? self::CRITICAL : self::UNAVAILABLE,
                    "Mail is set to the {$mailer} driver, so nothing is delivered to anyone.",
                    [['label' => 'Mailer', 'value' => $mailer]],
                ];
            }

            $rows = DB::table('ent_notification_logs')
                ->where('channel', 'email')
                ->where('created_at', '>=', now()->subDay())
                ->selectRaw('status, COUNT(*) AS n')
                ->groupBy('status')
                ->pluck('n', 'status');

            $failed = (int) ($rows['failed'] ?? 0);
            $delivered = (int) ($rows['sent'] ?? 0) + (int) ($rows['delivered'] ?? 0);
            $total = (int) $rows->sum();

            $facts = [
                ['label' => 'Mailer', 'value' => $mailer],
                ['label' => 'Delivered, 24 hours', 'value' => (string) $delivered],
                ['label' => 'Failed, 24 hours', 'value' => (string) $failed],
                ['label' => 'Judged from', 'value' => 'Recorded delivery outcomes; the provider is not pinged'],
            ];

            if ($total === 0) {
                return [self::UNAVAILABLE, 'No email was sent in the last 24 hours, so there is no outcome to judge the provider by.', $facts];
            }

            return [
                match (true) {
                    $failed > 0 && $failed / $total * 100 >= self::DELIVERY_CRITICAL_FAILURE_PERCENT => self::CRITICAL,
                    $failed > 0 => self::WARNING,
                    default => self::HEALTHY,
                },
                $failed === 0 ? "{$delivered} email(s) delivered in the last 24 hours, none failed." : "{$failed} of {$total} email(s) failed in the last 24 hours.",
                $facts,
            ];
        });
    }

    /**
     * Failures in the last day, counted from the records that hold them.
     *
     * Log files are not parsed: a count of "errors" taken from text would be a
     * guess, so the page says plainly that error aggregation is not provided.
     *
     * @return array<string, mixed>
     */
    public function incidents(): array
    {
        $count = function (Closure $query): ?int {
            try {
                return (int) $query();
            } catch (Throwable) {
                return null;
            }
        };

        return [
            'window' => 'Last 24 hours',
            'failed_jobs' => $count(fn () => DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count()),
            'provisioning_failures' => $count(fn () => ClinicProvisioningRun::query()->where('status', ProvisioningRunStatus::Failed->value)->where('updated_at', '>=', now()->subDay())->count()),
            'failed_deliveries' => $count(fn () => DB::table('ent_notification_logs')->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count()),
            'refused_actions' => $count(fn () => DB::table('security_audit_logs')->whereIn('event', ['auth.refused', 'owner_mode.action_refused'])->where('occurred_at', '>=', now()->subDay())->count()),
            'not_provided' => 'Application error logs are not aggregated here, so a count of exceptions is not shown.',
        ];
    }

    /** A size in the unit a person reads. Done by hand: the framework helper needs the intl extension, and a health page must not depend on one. */
    protected function bytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float) max($bytes, 0);
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        $figure = number_format($size, $unit === 0 ? 0 : 1, '.', '');

        /* Zeros are trimmed only after a decimal point: "100" must stay "100", "50.0" becomes "50". */
        if (str_contains($figure, '.')) {
            $figure = rtrim(rtrim($figure, '0'), '.');
        }

        return $figure.' '.$units[$unit];
    }

    /**
     * Run one probe so that it can fail without taking the page with it.
     *
     * @param  Closure(): array{0: string, 1: string, 2: list<array{label: string, value: string}>}  $probe
     * @param  (Closure(Throwable): array{0: string, 1: string, 2: list<array{label: string, value: string}>})|null  $onFailure
     * @return array<string, mixed>
     */
    protected function run(string $key, string $label, Closure $probe, ?Closure $onFailure = null): array
    {
        try {
            [$status, $summary, $facts] = $probe();
        } catch (Throwable $e) {
            [$status, $summary, $facts] = $onFailure
                ? $onFailure($e)
                : [self::UNAVAILABLE, 'This check could not be completed.', []];
        }

        return [
            'key' => $key,
            'label' => $label,
            'status' => $status,
            'summary' => $summary,
            'facts' => $facts,
            'checked_at' => CarbonImmutable::now()->toIso8601String(),
        ];
    }
}
