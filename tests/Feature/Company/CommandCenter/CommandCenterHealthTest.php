<?php

declare(strict_types=1);

use App\Models\BackupRun;
use App\Models\User;
use App\Services\CommandCenter\SchedulerHeartbeat;
use App\Services\CommandCenter\SystemHealthService;
use App\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

/*
 * System Health says only what it can observe, and says "unavailable" — never "healthy" — about what it cannot.
 * Each limit is a named constant on the service; these tests push real rows across them.
 */
beforeEach(function () {
    $this->health = app(SystemHealthService::class);
    Cache::flush();
});

function ccCheck(array $checks, string $key): array
{
    return collect($checks)->firstWhere('key', $key);
}

function ccJobs(int $count, int $availableMinutesAgo = 0): void
{
    $rows = [];
    for ($i = 0; $i < $count; $i++) {
        $rows[] = ['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => now()->subMinutes($availableMinutesAgo)->timestamp, 'created_at' => now()->timestamp];
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        DB::table('jobs')->insert($chunk);
    }
}

function ccFailedJobs(int $count, string $failedAt = 'now'): void
{
    for ($i = 0; $i < $count; $i++) {
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => $failedAt === 'now' ? now() : now()->subDays(3)]);
    }
}

it('reads the queue only on a driver it can see, and says so on any other', function () {
    config(['queue.default' => 'sync']);
    $sync = $this->health->queue();

    expect($sync['status'])->toBe(SystemHealthService::UNAVAILABLE)->and($sync['summary'])->toContain('sync');
});

it('moves the queue from healthy to warning to critical as the backlog crosses its limits', function () {
    config(['queue.default' => 'database']);

    expect($this->health->queue()['status'])->toBe(SystemHealthService::HEALTHY);

    ccJobs(SystemHealthService::QUEUE_WARNING_JOBS);
    expect($this->health->queue()['status'])->toBe(SystemHealthService::WARNING);

    ccJobs(SystemHealthService::QUEUE_CRITICAL_JOBS);
    expect($this->health->queue()['status'])->toBe(SystemHealthService::CRITICAL);
});

it('turns the queue critical on one job that has waited too long, however few are waiting', function () {
    config(['queue.default' => 'database']);
    ccJobs(1, SystemHealthService::QUEUE_CRITICAL_AGE_MINUTES + 1);

    expect($this->health->queue()['status'])->toBe(SystemHealthService::CRITICAL);
});

it('ignores jobs a worker already holds', function () {
    config(['queue.default' => 'database']);
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 1, 'reserved_at' => now()->timestamp, 'available_at' => now()->subHour()->timestamp, 'created_at' => now()->timestamp]);

    expect($this->health->queue()['status'])->toBe(SystemHealthService::HEALTHY);
});

it('counts only the last day of failed jobs toward its limits and keeps the total beside them', function () {
    ccFailedJobs(4, 'old');
    expect($this->health->failedJobs()['status'])->toBe(SystemHealthService::HEALTHY);

    ccFailedJobs(1);
    expect($this->health->failedJobs()['status'])->toBe(SystemHealthService::WARNING);

    ccFailedJobs(SystemHealthService::FAILED_JOBS_CRITICAL);
    $check = $this->health->failedJobs();

    expect($check['status'])->toBe(SystemHealthService::CRITICAL)
        ->and(collect($check['facts'])->firstWhere('label', 'Held in total')['value'])->toBe('15');
});

it('does not call the scheduler healthy until it has been heard from', function () {
    expect($this->health->scheduler()['status'])->toBe(SystemHealthService::UNAVAILABLE);

    SchedulerHeartbeat::beat();
    expect($this->health->scheduler()['status'])->toBe(SystemHealthService::HEALTHY);

    $this->travel(SchedulerHeartbeat::STALE_AFTER_MINUTES + 2)->minutes();
    expect($this->health->scheduler()['status'])->toBe(SystemHealthService::CRITICAL);
});

it('says backups are unavailable where none are scheduled and none have run', function () {
    expect($this->health->backups()['status'])->toBe(SystemHealthService::UNAVAILABLE);

    $this->app['env'] = 'production';
    expect($this->health->backups()['status'])->toBe(SystemHealthService::CRITICAL);
});

it('judges backups by the last good copy, whether it was verified and whether the latest run failed', function () {
    $good = fn (array $extra = []) => BackupRun::create(array_merge(['status' => BackupRun::SUCCEEDED, 'disk' => 'local', 'path' => 'b.sql.gz', 'started_at' => now()->subHour(), 'finished_at' => now()->subHour(), 'verification_status' => 'passed'], $extra));

    $run = $good();
    expect($this->health->backups()['status'])->toBe(SystemHealthService::HEALTHY);

    $run->update(['verification_status' => null]);
    expect($this->health->backups()['status'])->toBe(SystemHealthService::WARNING);

    $run->update(['verification_status' => 'failed']);
    expect($this->health->backups()['status'])->toBe(SystemHealthService::CRITICAL);

    $run->update(['verification_status' => 'passed', 'finished_at' => now()->subHours(SystemHealthService::BACKUP_CRITICAL_HOURS + 1)]);
    expect($this->health->backups()['status'])->toBe(SystemHealthService::CRITICAL);

    $run->update(['finished_at' => now()->subHours(SystemHealthService::BACKUP_WARNING_HOURS + 1)]);
    expect($this->health->backups()['status'])->toBe(SystemHealthService::WARNING);

    $run->update(['finished_at' => now()->subHour()]);
    BackupRun::create(['status' => BackupRun::FAILED, 'disk' => 'local', 'path' => 'x', 'started_at' => now(), 'error' => 'disk full']);
    expect($this->health->backups()['status'])->toBe(SystemHealthService::CRITICAL);
});

it('reports a database that answered with how fast it answered', function () {
    $check = $this->health->database();

    expect($check['status'])->toBeIn([SystemHealthService::HEALTHY, SystemHealthService::WARNING])
        ->and(collect($check['facts'])->pluck('label')->all())->toContain('Query time', 'Driver');
});

it('flags debug mode in production and nothing in testing', function () {
    expect($this->health->application()['status'])->toBe(SystemHealthService::HEALTHY);

    $this->app['env'] = 'production';
    config(['app.debug' => true]);
    expect($this->health->application()['status'])->toBe(SystemHealthService::CRITICAL);
});

it('refuses to vouch for an email provider it cannot judge', function () {
    config(['mail.default' => 'log']);
    expect($this->health->email()['status'])->toBe(SystemHealthService::UNAVAILABLE);

    $this->app['env'] = 'production';
    expect($this->health->email()['status'])->toBe(SystemHealthService::CRITICAL);

    config(['mail.default' => 'smtp']);
    $this->app['env'] = 'testing';
    expect($this->health->email()['status'])->toBe(SystemHealthService::UNAVAILABLE);
});

it('judges email by recorded delivery outcomes', function () {
    config(['mail.default' => 'smtp']);
    $log = fn (string $status, int $n) => collect(range(1, $n))->each(fn () => DB::table('ent_notification_logs')->insert(['notification_id' => 1, 'channel' => 'email', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]));

    $log('sent', 9);
    expect($this->health->email()['status'])->toBe(SystemHealthService::HEALTHY);

    $log('failed', 1);
    expect($this->health->email()['status'])->toBe(SystemHealthService::WARNING);

    $log('failed', 5);
    expect($this->health->email()['status'])->toBe(SystemHealthService::CRITICAL);
});

it('rolls up to the worst state it could read and never counts unavailable as healthy', function () {
    $check = fn (string $status) => ['key' => $status, 'status' => $status];

    expect($this->health->overall([$check('unavailable'), $check('unavailable')]))->toBe('unavailable')
        ->and($this->health->overall([$check('unavailable'), $check('healthy')]))->toBe('healthy')
        ->and($this->health->overall([$check('healthy'), $check('warning')]))->toBe('warning')
        ->and($this->health->overall([$check('warning'), $check('critical'), $check('unavailable')]))->toBe('critical');
});

it('keeps one failing probe from taking the page with it', function () {
    Schema::drop('failed_jobs');

    $check = $this->health->failedJobs();

    expect($check['status'])->toBe(SystemHealthService::UNAVAILABLE)->and($check['summary'])->toContain('could not be completed');
});

it('gives a viewer only the checks their permissions open', function () {
    $platformOnly = User::factory()->create(['user_type' => UserType::CompanyUser]);
    setPermissionsTeamId(0);
    $platformOnly->givePermissionTo(Permission::findOrCreate('view-platform', 'web'));

    $keys = collect($this->health->build($platformOnly)['checks'])->pluck('key')->all();

    expect($keys)->toContain('database', 'queue', 'backups')->not->toContain('whatsapp', 'email');
});

it('words sizes without the intl extension, which a health page must not depend on', function () {
    $format = new ReflectionMethod($this->health, 'bytes');

    expect($format->invoke($this->health, 0))->toBe('0 B')
        ->and($format->invoke($this->health, 1536))->toBe('1.5 KB')
        ->and($format->invoke($this->health, 1073741824))->toBe('1 GB')
        ->and($format->invoke($this->health, 52428800))->toBe('50 MB')
        ->and($format->invoke($this->health, 100))->toBe('100 B');
});

it('reads storage and the database as real states, never as a failed probe', function () {
    expect($this->health->storage()['status'])->not->toBe(SystemHealthService::UNAVAILABLE)
        ->and($this->health->database()['status'])->not->toBe(SystemHealthService::CRITICAL);
});
