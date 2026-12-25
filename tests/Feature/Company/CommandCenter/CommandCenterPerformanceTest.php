<?php

declare(strict_types=1);

use App\Jobs\RefreshCommandCenterFigures;
use App\Models\CompanyEmployee;
use App\Models\CompanySubscription;
use App\Models\Organization;
use App\Models\User;
use App\Services\CommandCenter\CommandCenterAccess;
use App\Services\CommandCenter\CommandCenterService;
use App\Services\CommandCenter\ExecutiveOverviewService;
use App\Services\CommandCenter\SchedulerHeartbeat;
use App\Services\CompanyRoleService;
use App\Services\Finance\MrrService;
use App\UserType;
use Database\Seeders\CompanyRoleCatalogueSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/*
 * What can be said about speed and about sharing without a production-sized machine. Proved here: the number of queries
 * does not grow with the number of customers; a person opening the page never counts the book (a first read says the
 * figures are being prepared and asks a worker, an old set is shown with its time while a worker counts again, Refresh
 * only asks); one request is in flight per set; a failure is shown and can be retried; and a set is never served to
 * someone whose blocks, contract-value access or customer scope differ. The time a count takes at 100,000 customers is
 * measured separately and reported, not asserted: it depends on the machine.
 */
beforeEach(function () {
    $this->provider = Organization::factory()->provider()->create();
    $this->admin = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id]);
});

function ccQueriesFor(User $user): int
{
    $count = 0;
    DB::listen(function () use (&$count) {
        $count++;
    });
    app(CommandCenterService::class)->build($user, 'month');

    return $count;
}

function ccGrowBook(int $customers): void
{
    foreach (range(1, $customers) as $n) {
        $organization = Organization::factory()->customer()->create();
        CompanySubscription::create(['organization_id' => $organization->id, 'status' => 'active', 'starts_at' => now()->subMonth(), 'ends_at' => now()->addDays(20 + $n), 'mrr' => 1000]);
    }
}

/** Caching on, an empty cache and a queue that only records. */
function ccCaching(): void
{
    config(['command_center.cache_seconds' => 60, 'command_center.stale_seconds' => 900]);
    Cache::flush();
    Queue::fake();
}

/** A viewer the gate admits: the four permissions, nothing else. */
function ccViewer(string ...$more): User
{
    setPermissionsTeamId(0);
    $user = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => test()->provider->id]);

    foreach ([...CommandCenterAccess::REQUIRED_PERMISSIONS, ...$more] as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function ccReadPage(User $user, array $query = []): array
{
    return test()->actingAs($user)->get(route('company.command-center.index', $query))->viewData('page')['props']['commandCenter'];
}

/** @return array{queries: list<string>, page: array<string, mixed>} the page read, and every query that touched the contract table while it was */
function ccReadCounting(User $user, array $query = []): array
{
    $seen = [];
    DB::listen(function ($q) use (&$seen) {
        if (str_contains($q->sql, 'company_subscriptions')) {
            $seen[] = $q->sql;
        }
    });

    return ['queries' => $seen, 'page' => ccReadPage($user, $query)];
}

/** Run every job the fake queue holds, as a worker would, and start a clean fake. */
function ccRunQueued(): int
{
    $jobs = Queue::pushed(RefreshCommandCenterFigures::class);

    foreach ($jobs as $job) {
        $job->handle(app(CommandCenterService::class));
    }

    Queue::fake();

    return $jobs->count();
}

it('asks the database the same number of questions however many customers there are', function () {
    ccGrowBook(3);
    /* The first read also loads the permission cache (two queries); it is not growth, so it is paid before measuring. */
    ccQueriesFor($this->admin);
    $small = ccQueriesFor($this->admin);

    ccGrowBook(25);
    $large = ccQueriesFor($this->admin);

    expect($large)->toBe($small)->and($small)->toBeLessThan(200);
});

/* ═════════════ the page never counts the book ═════════════ */

it('says the figures are being prepared on a first read, asks a worker once, and counts nothing itself', function () {
    ccCaching();
    ccGrowBook(2);

    $read = ccReadCounting($this->admin);
    $page = $read['page'];

    expect($read['queries'])->toBe([])
        ->and($page['figures']['state'])->toBe('preparing')
        ->and($page['figures']['has_figures'])->toBeFalse()
        ->and($page['figures']['computed_at'])->toBeNull()
        ->and($page['figures']['poll_seconds'])->toBeGreaterThan(0)
        ->and($page['overview'])->toBeNull()
        ->and($page['operations'])->toBeNull()
        ->and($page['period']['key'])->toBe('month')
        ->and($page['period']['options'])->toHaveCount(3)
        /* The small blocks are read as they are and never held back. */
        ->and($page['approvals'])->not->toBeNull()
        ->and($page['health'])->not->toBeNull();

    Queue::assertPushed(RefreshCommandCenterFigures::class, 1);
    Queue::assertPushed(RefreshCommandCenterFigures::class, fn (RefreshCommandCenterFigures $job) => $job->userId === $this->admin->id && $job->period === 'month');
});

it('keeps one request in flight per set however many readers ask and however often', function () {
    ccCaching();
    $other = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id]);

    foreach (range(1, 4) as $unused) {
        ccReadPage($this->admin);
        ccReadPage($other);
    }

    Queue::assertPushed(RefreshCommandCenterFigures::class, 1);

    /* Another period is another set. */
    ccReadPage($this->admin, ['period' => 'year']);
    Queue::assertPushed(RefreshCommandCenterFigures::class, 2);
});

it('shows the figures, ready, once a worker has counted them, and counts nothing on later reads', function () {
    ccCaching();
    ccGrowBook(2);
    ccReadPage($this->admin);

    expect(ccRunQueued())->toBe(1);

    $read = ccReadCounting($this->admin);
    $page = $read['page'];

    expect($read['queries'])->toBe([])
        ->and($page['figures']['state'])->toBe('ready')
        ->and($page['figures']['has_figures'])->toBeTrue()
        ->and($page['figures']['computed_at'])->not->toBeNull()
        ->and($page['figures']['poll_seconds'])->toBeNull()
        ->and($page['figures']['refresh'])->toBeNull()
        ->and($page['overview']['organizations']['total'])->toBe(2);

    Queue::assertNothingPushed();
});

it('shows an old set with the time it was counted while a worker counts again, and swaps it when it lands', function () {
    ccCaching();
    ccGrowBook(2);
    ccReadPage($this->admin);
    ccRunQueued();
    $first = ccReadPage($this->admin);
    ccGrowBook(3);

    /* Past the fresh time with no scheduler beating: nobody else will bring it up to date, so a worker is asked. */
    $this->travel(5)->minutes();
    $read = ccReadCounting($this->admin);

    expect($read['queries'])->toBe([])
        ->and($read['page']['figures']['state'])->toBe('refreshing')
        ->and($read['page']['figures']['has_figures'])->toBeTrue()
        ->and($read['page']['figures']['computed_at'])->toBe($first['figures']['computed_at'])
        ->and($read['page']['figures']['stale'])->toBeTrue()
        ->and($read['page']['overview']['organizations']['total'])->toBe(2);

    Queue::assertPushed(RefreshCommandCenterFigures::class, 1);
    ccRunQueued();

    $after = ccReadPage($this->admin);

    expect($after['figures']['state'])->toBe('ready')
        ->and($after['overview']['organizations']['total'])->toBe(5)
        ->and($after['figures']['computed_at'])->not->toBe($first['figures']['computed_at']);
});

it('serves a set past its fresh time as current only while the scheduler is beating', function () {
    ccCaching();
    ccGrowBook(2);
    SchedulerHeartbeat::beat();
    ccReadPage($this->admin);
    ccRunQueued();

    /* Four minutes on, the scheduler still beating: the scheduled warm-up is bringing it up to date, so nothing is asked. */
    $this->travel(4)->minutes();
    SchedulerHeartbeat::beat();
    $beating = ccReadPage($this->admin);

    expect($beating['figures']['state'])->toBe('ready');
    Queue::assertNothingPushed();

    /* The scheduler goes quiet: nobody is bringing the set up to date, so a worker is asked. */
    $this->travel(6)->minutes();

    expect(ccReadPage($this->admin)['figures']['state'])->toBe('refreshing');
    Queue::assertPushed(RefreshCommandCenterFigures::class, 1);
});

it('keeps an old set to show far beyond the stale window, labelled with its time', function () {
    ccCaching();
    ccGrowBook(2);
    ccReadPage($this->admin);
    ccRunQueued();

    $this->travel(26)->hours();
    $page = ccReadPage($this->admin);

    expect($page['figures']['state'])->toBe('refreshing')
        ->and($page['figures']['age_seconds'])->toBeGreaterThan(86400)
        ->and($page['overview']['organizations']['total'])->toBe(2);
});

/* ═════════════ Refresh and Retry only ask ═════════════ */

it('answers Refresh at once by queueing a count, shows nothing counted, and queues it only once', function () {
    ccCaching();
    ccGrowBook(2);
    ccReadPage($this->admin);
    ccRunQueued();

    $queries = [];
    DB::listen(function ($q) use (&$queries) {
        if (str_contains($q->sql, 'company_subscriptions')) {
            $queries[] = $q->sql;
        }
    });

    $this->actingAs($this->admin)->post(route('company.command-center.refresh'), ['period' => 'month'])
        ->assertRedirect()
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'Refresh requested'));
    $this->actingAs($this->admin)->post(route('company.command-center.refresh'), ['period' => 'month'])
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'already on its way'));

    expect($queries)->toBe([]);
    Queue::assertPushed(RefreshCommandCenterFigures::class, 1);

    $page = ccReadPage($this->admin);

    expect($page['figures']['state'])->toBe('refreshing')
        ->and($page['overview']['organizations']['total'])->toBe(2);
});

it('treats the old fresh query as a plain read, never as an order to count', function () {
    ccCaching();
    ccGrowBook(2);
    ccReadPage($this->admin);
    ccRunQueued();
    ccGrowBook(3);

    $page = ccReadPage($this->admin, ['fresh' => 1]);

    expect($page['figures']['state'])->toBe('ready')
        ->and($page['overview']['organizations']['total'])->toBe(2);
    Queue::assertNothingPushed();
});

it('keeps Refresh behind the gate and its own limit', function () {
    ccCaching();
    $nobody = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id]);

    $this->actingAs($nobody)->post(route('company.command-center.refresh'), ['period' => 'month'])->assertForbidden();
    Queue::assertNothingPushed();

    foreach (range(1, 12) as $unused) {
        $this->actingAs($this->admin)->post(route('company.command-center.refresh'), ['period' => 'month']);
    }

    $this->actingAs($this->admin)->post(route('company.command-center.refresh'), ['period' => 'month'])->assertStatus(429);
});

it('says there is nothing to refresh when keeping figures is switched off, and counts on every read', function () {
    config(['command_center.cache_seconds' => 0]);
    Queue::fake();
    ccGrowBook(2);

    $page = ccReadPage($this->admin);
    ccGrowBook(1);

    $this->actingAs($this->admin)->post(route('company.command-center.refresh'), ['period' => 'month'])
        ->assertSessionHas('success', fn (string $message) => str_contains($message, 'nothing to refresh'));

    expect($page['figures']['state'])->toBe('ready')
        ->and($page['overview']['organizations']['total'])->toBe(2)
        ->and(ccReadPage($this->admin)['overview']['organizations']['total'])->toBe(3);
    Queue::assertNothingPushed();
});

/* ═════════════ failure, retry, waiting ═════════════ */

it('shows a failed count in plain words with the old figures, does not retry itself on every read, and retries when asked', function () {
    ccCaching();
    ccGrowBook(2);
    ccReadPage($this->admin);
    ccRunQueued();
    $this->travel(5)->minutes();
    ccReadPage($this->admin);

    $job = Queue::pushed(RefreshCommandCenterFigures::class)->sole();
    $this->mock(ExecutiveOverviewService::class)->shouldReceive('build')->andThrow(new RuntimeException('SQLSTATE secret detail'));

    try {
        $job->handle(app(CommandCenterService::class));
    } catch (Throwable $e) {
        $job->failed($e);
    }

    Queue::fake();
    $page = ccReadPage($this->admin);

    expect($page['figures']['state'])->toBe('failed')
        ->and($page['figures']['has_figures'])->toBeTrue()
        ->and($page['figures']['refresh']['state'])->toBe('failed')
        ->and($page['figures']['refresh']['failed_at'])->not->toBeNull()
        ->and($page['figures']['refresh']['message'])->not->toContain('SQLSTATE')->not->toContain('secret')
        ->and($page['figures']['poll_seconds'])->toBeNull()
        ->and($page['overview']['organizations']['total'])->toBe(2);

    /* Reading again does not queue again: a broken queue is not hammered. */
    ccReadPage($this->admin);
    ccReadPage($this->admin);
    Queue::assertNothingPushed();

    $this->actingAs($this->admin)->post(route('company.command-center.refresh'), ['period' => 'month'])->assertSessionHas('success');
    Queue::assertPushed(RefreshCommandCenterFigures::class, 1);
    expect(ccReadPage($this->admin)['figures']['state'])->toBe('refreshing');
});

it('reports a queue that cannot be reached as a failure the page shows, not as an error page', function () {
    ccCaching();
    $this->mock(Dispatcher::class, fn ($mock) => $mock->shouldReceive('dispatch')->andThrow(new RuntimeException('connection refused')));

    $page = ccReadPage($this->admin);

    expect($page['figures']['state'])->toBe('failed')
        ->and($page['figures']['has_figures'])->toBeFalse()
        ->and($page['figures']['refresh']['message'])->toContain('queue')->not->toContain('refused')
        ->and($page['overview'])->toBeNull();
});

it('says no worker has picked up a request that sits too long, and keeps polling', function () {
    ccCaching();
    ccReadPage($this->admin);

    $this->travel(3)->minutes();
    $page = ccReadPage($this->admin);

    expect($page['figures']['state'])->toBe('waiting')
        ->and($page['figures']['refresh']['state'])->toBe('queued')
        ->and($page['figures']['poll_seconds'])->toBeGreaterThan(0);
    Queue::assertPushed(RefreshCommandCenterFigures::class, 1);
});

it('reads a count whose worker died as failed, and lets Retry start a new one though its request still holds the gate', function () {
    ccCaching();
    ccGrowBook(1);
    ccReadPage($this->admin);
    ccRunQueued();
    $this->travel(5)->minutes();
    $center = app(CommandCenterService::class);
    $key = $center->cacheKey($this->admin, 'month');

    /* A worker took the request, began counting and was killed: nobody ever closed it. */
    Cache::put($key.':refresh', ['state' => 'running', 'requested_at' => now()->getTimestamp(), 'started_at' => now()->getTimestamp()], 86400);
    Cache::put($key.':queued', now()->getTimestamp(), 900);

    expect(ccReadPage($this->admin)['figures']['state'])->toBe('refreshing');

    $this->travel(11)->minutes();
    $page = ccReadPage($this->admin);

    expect($page['figures']['state'])->toBe('failed')
        ->and($page['figures']['refresh']['message'])->toContain('stopped')
        ->and($page['figures']['has_figures'])->toBeTrue();
    Queue::assertNothingPushed();

    $this->actingAs($this->admin)->post(route('company.command-center.refresh'), ['period' => 'month'])->assertSessionHas('success', fn (string $message) => str_contains($message, 'Refresh requested'));
    Queue::assertPushed(RefreshCommandCenterFigures::class, 1);
});

it('lets a retried request through once the first has run out of time in the queue', function () {
    ccCaching();
    config(['command_center.dedupe_seconds' => 120]);
    ccReadPage($this->admin);
    $this->travel(5)->minutes();

    $this->actingAs($this->admin)->post(route('company.command-center.refresh'), ['period' => 'month']);

    Queue::assertPushed(RefreshCommandCenterFigures::class, 2);
});

/* ═════════════ the job itself ═════════════ */

it('closes a request without counting when a newer count already exists, or when the person has gone or lost the page', function () {
    ccCaching();
    ccGrowBook(1);
    ccReadPage($this->admin);
    $job = Queue::pushed(RefreshCommandCenterFigures::class)->sole();
    $center = app(CommandCenterService::class);

    /* Another count lands after the request was made. */
    $this->travel(2)->seconds();
    $center->warm(['month'], $this->admin, true, true);

    $queries = [];
    DB::listen(function ($q) use (&$queries) {
        if (str_contains($q->sql, 'company_subscriptions')) {
            $queries[] = $q->sql;
        }
    });

    expect($center->refresh($job->userId, $job->period, $job->cacheKey, $job->requestedAt))->toBe('fresh')
        ->and($queries)->toBe([]);

    $gone = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id]);
    $key = $center->cacheKey($gone, 'month');
    $gone->delete();

    expect($center->refresh($gone->id, 'month', $key, now()->getTimestamp()))->toBe('dropped');
});

it('counts under the set lock, so two workers never count the same set at once', function () {
    ccCaching();
    ccReadPage($this->admin);
    $job = Queue::pushed(RefreshCommandCenterFigures::class)->sole();
    $center = app(CommandCenterService::class);
    $lock = Cache::lock($center->cacheKey($this->admin, 'month').':lock', 60);
    expect($lock->get())->toBeTrue();

    expect($center->refresh($job->userId, $job->period, $job->cacheKey, $job->requestedAt))->toBe('busy');

    $lock->release();
    expect($center->refresh($job->userId, $job->period, $job->cacheKey, $job->requestedAt))->toBe('counted');
});

it('counts for a viewer whose access comes from a role even though a worker starts with no permission team', function () {
    ccCaching();
    setPermissionsTeamId(0);
    $this->seed(CompanyRoleCatalogueSeeder::class);
    $ceo = User::factory()->create(['organization_id' => $this->provider->id, 'user_type' => UserType::CompanyUser]);
    CompanyEmployee::factory()->create(['user_id' => $ceo->id]);
    app(CompanyRoleService::class)->assign($ceo, Role::findByName('CEO', 'web'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    ccGrowBook(2);

    ccReadPage($ceo);
    $job = Queue::pushed(RefreshCommandCenterFigures::class)->sole();

    /* A queue worker and the scheduler never pass through the middleware that puts a request into the company's team. */
    setPermissionsTeamId(null);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $result = app(CommandCenterService::class)->refresh($job->userId, $job->period, $job->cacheKey, $job->requestedAt);
    $teamAfter = getPermissionsTeamId();

    setPermissionsTeamId(0);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($result)->toBe('counted')
        ->and($teamAfter)->toBeNull()
        ->and(ccReadPage($ceo)['overview']['organizations']['total'])->toBe(2);

    /* And the scheduled warm-up, which is also outside any request, keeps the same viewer's sets. */
    $this->travel(5)->minutes();
    setPermissionsTeamId(null);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $done = app(CommandCenterService::class)->warm(['month'], $ceo, true, true);
    setPermissionsTeamId(0);

    expect($done[0]['status'])->toBe('counted');
});

it('says a request that can never be met has failed, instead of closing it quietly and being asked again forever', function () {
    ccCaching();
    ccReadPage($this->admin);
    $job = Queue::pushed(RefreshCommandCenterFigures::class)->sole();
    $center = app(CommandCenterService::class);

    expect($center->refresh($job->userId, $job->period, 'command-center:month:book:not-this-set', $job->requestedAt))->toBe('dropped');

    $mismatched = $center->cacheKey($this->admin, 'month');
    $center->refresh($job->userId, 'month', $mismatched.'-moved', $job->requestedAt);
    Queue::fake();

    expect(Cache::get($mismatched.'-moved:refresh')['state'])->toBe('failed');
});

it('queues on the reports queue, carries identifiers and never figures, and can be pointed elsewhere', function () {
    ccCaching();
    ccReadPage($this->admin);
    $job = Queue::pushed(RefreshCommandCenterFigures::class)->sole();

    expect($job->queue)->toBe(config('queue.queues.reports'))
        ->and(array_keys(get_object_vars($job)))->not->toContain('overview')
        ->and($job->timeout)->toBeLessThan((int) config('queue.max_job_timeout'))
        ->and($job->tries)->toBe(2);

    config(['command_center.queue' => 'maintenance']);

    expect((new RefreshCommandCenterFigures(1, 'month', 'k', 1))->queue)->toBe('maintenance');
});

/* ═════════════ nobody is served a set built for someone who may see more ═════════════ */

it('keeps one set for everyone who shares blocks, contract-value access and customer scope, and a separate one for any difference', function () {
    ccCaching();
    $center = app(CommandCenterService::class);
    $other = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id]);

    $a = ccViewer('view-all-customers');
    $b = ccViewer('view-all-customers');
    $withValue = ccViewer('view-all-customers', 'manage-organizations');
    $moreBlocks = ccViewer('view-all-customers', 'view-organizations');
    $narrow = ccViewer();
    $narrowToo = ccViewer();
    $key = fn (User $user, string $period = 'month') => $center->cacheKey($user, $period);

    /* Same everything: shared (this is what lets one count serve many). */
    expect($key($other))->toBe($key($this->admin))
        ->and($key($b))->toBe($key($a))
        /* One difference each: contract-value access, a block, a narrower customer scope, the period. */
        ->and($key($withValue))->not->toBe($key($a))
        ->and($key($moreBlocks))->not->toBe($key($a))
        ->and($key($narrow))->not->toBe($key($a))
        ->and($key($a, 'year'))->not->toBe($key($a))
        /* A narrow scope is never shared, not even with someone of the same permissions. */
        ->and($key($narrowToo))->not->toBe($key($narrow))
        ->and($key($narrow))->toContain('user-'.$narrow->id)
        ->and($key($a))->toContain(':book:')->not->toContain((string) $a->id.':')
        ->and(collect([$this->admin, $a, $withValue, $moreBlocks, $narrow, $narrowToo])->map($key)->unique())->toHaveCount(6);
});

it('never shows a viewer the set counted for someone whose scope, blocks or value access differ', function () {
    ccCaching();
    ccGrowBook(3);
    $everything = $this->admin;
    $narrow = ccViewer();
    $withValue = ccViewer('view-all-customers', 'manage-organizations');
    $plain = ccViewer('view-all-customers');

    ccReadPage($everything);
    ccRunQueued();
    expect(ccReadPage($everything)['overview']['organizations']['total'])->toBe(3);

    /* Each of the others finds nothing kept for them: their own set is asked for, never the master admin's. */
    foreach ([$narrow, $withValue, $plain] as $viewer) {
        $page = ccReadPage($viewer);

        expect($page['figures']['state'])->toBe('preparing')
            ->and($page['overview'])->toBeNull()
            ->and($page['operations'])->toBeNull();
    }

    Queue::assertPushed(RefreshCommandCenterFigures::class, 3);
    ccRunQueued();

    $narrowPage = ccReadPage($narrow);
    $valuePage = ccReadPage($withValue);
    $plainPage = ccReadPage($plain);

    /* What they are shown is counted as them: blocks they cannot open stay empty, contract value only where allowed. */
    expect($narrowPage['overview']['organizations'])->toBeNull()
        ->and($narrowPage['overview']['subscriptions'])->toBeNull()
        ->and($narrowPage['operations']['customer_health'])->toBeNull()
        ->and($valuePage['overview']['products'])->toBeNull()
        ->and(ccReadPage($everything)['overview']['organizations']['total'])->toBe(3);
});

it('does not hand a set to someone who gains a permission, and asks for theirs instead', function () {
    ccCaching();
    ccGrowBook(2);
    $viewer = ccViewer();

    ccReadPage($viewer);
    ccRunQueued();
    $before = ccReadPage($viewer);
    expect($before['figures']['state'])->toBe('ready')->and($before['overview']['organizations'])->toBeNull();

    setPermissionsTeamId(0);
    $viewer->givePermissionTo(Permission::findOrCreate('view-organizations', 'web'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $after = ccReadPage($viewer->fresh());
    expect($after['figures']['state'])->toBe('preparing')->and($after['overview'])->toBeNull();

    ccRunQueued();
    expect(ccReadPage($viewer->fresh())['overview']['organizations']['total'])->toBe(2);
});

it('cannot be made to mint cache entries with an invented period', function () {
    ccCaching();
    $center = app(CommandCenterService::class);

    expect($center->cacheKey($this->admin, 'decade'))->toBe($center->cacheKey($this->admin, 'month'))
        ->and($center->cacheKey($this->admin, 'year'))->not->toBe($center->cacheKey($this->admin, 'month'));

    $this->actingAs($this->admin)->get(route('company.command-center.index', ['period' => 'nonsense-'.str_repeat('x', 40)]))->assertOk();
    $this->actingAs($this->admin)->post(route('company.command-center.refresh'), ['period' => 'nonsense-'.str_repeat('x', 12)])->assertRedirect();

    Queue::assertPushed(RefreshCommandCenterFigures::class, 1);
    Queue::assertPushed(RefreshCommandCenterFigures::class, fn (RefreshCommandCenterFigures $job) => $job->period === 'month');
    expect(Cache::has($center->cacheKey($this->admin, 'month').':refresh'))->toBeTrue();
});

/* ═════════════ the scheduled warm-up ═════════════ */

it('asks workers to count a set that was read, for all three periods, once, and never counts in the scheduler', function () {
    ccCaching();
    ccReadPage($this->admin);
    ccRunQueued();
    $this->travel(5)->minutes();

    $queries = [];
    DB::listen(function ($q) use (&$queries) {
        if (str_contains($q->sql, 'company_subscriptions')) {
            $queries[] = $q->sql;
        }
    });

    $this->artisan('command-center:warm')->expectsOutputToContain('queued')->assertSuccessful();

    expect($queries)->toBe([]);
    Queue::assertPushed(RefreshCommandCenterFigures::class, 3);
    Queue::assertPushed(RefreshCommandCenterFigures::class, fn (RefreshCommandCenterFigures $job) => $job->period === 'quarter');

    /* Run again before any worker has taken them: nothing is queued twice. */
    $this->artisan('command-center:warm')->assertSuccessful();
    Queue::assertPushed(RefreshCommandCenterFigures::class, 3);

    expect(ccRunQueued())->toBe(3);

    foreach (['month', 'quarter', 'year'] as $period) {
        expect(ccReadPage($this->admin, ['period' => $period])['figures']['state'])->toBe('ready');
    }
});

it('counts in the process when told to, one set at a time, which is how a deploy primes the cache', function () {
    ccCaching();
    ccGrowBook(2);
    $center = app(CommandCenterService::class);

    $this->artisan('command-center:warm', ['--viewer' => $this->admin->id, '--now' => true])->expectsOutputToContain('counted')->assertSuccessful();

    foreach (['month', 'quarter', 'year'] as $period) {
        expect(Cache::has($center->cacheKey($this->admin, $period)))->toBeTrue();
    }

    Queue::assertNothingPushed();

    $read = ccReadCounting($this->admin, ['period' => 'year']);
    expect($read['queries'])->toBe([])->and($read['page']['figures']['state'])->toBe('ready')->and($read['page']['overview']['organizations']['total'])->toBe(2);
});

it('leaves a set alone that is still fresh, and says so', function () {
    ccCaching();
    ccReadPage($this->admin);
    ccRunQueued();

    $this->artisan('command-center:warm', ['--period' => ['month']])->expectsOutputToContain('fresh')->assertSuccessful();
    Queue::assertNothingPushed();

    /* The other two periods were never counted, so the same run does ask for them. */
    $this->artisan('command-center:warm')->assertSuccessful();
    Queue::assertPushed(RefreshCommandCenterFigures::class, 2);
});

it('does not count a set that another process is counting, when told to count here', function () {
    ccCaching();
    ccReadPage($this->admin);
    $center = app(CommandCenterService::class);
    $lock = Cache::lock($center->cacheKey($this->admin, 'month').':lock', 60);
    expect($lock->get())->toBeTrue();

    $done = $center->warm(['month'], null, true, true);
    $lock->release();

    expect($done)->toHaveCount(1)->and($done[0]['status'])->toBe('busy');
});

it('drops a viewer who has gone from the job, and refuses a bad option', function () {
    ccCaching();
    $gone = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id]);
    ccReadPage($gone);
    $gone->delete();

    $done = app(CommandCenterService::class)->warm();

    expect($done)->toHaveCount(1)->and($done[0]['status'])->toBe('dropped');

    $this->artisan('command-center:warm', ['--period' => ['decade']])->assertFailed();
    $this->artisan('command-center:warm', ['--viewer' => 999999])->assertFailed();
});

it('says nothing was counted when nothing has been read and nobody is admitted to the page', function () {
    ccCaching();
    $this->admin->delete();

    $this->artisan('command-center:warm')->expectsOutputToContain('Nothing to count')->assertSuccessful();
});

it('starts a fresh install warm, from the people the gate admits, one reader per distinct set', function () {
    ccCaching();
    $other = User::factory()->create(['user_type' => UserType::MasterAdmin, 'organization_id' => $this->provider->id]);
    $limited = ccViewer();
    $nobody = User::factory()->create(['user_type' => UserType::CompanyUser, 'organization_id' => $this->provider->id]);

    $done = app(CommandCenterService::class)->warm();
    $queued = collect($done)->where('status', 'queued');

    /* Two distinct sets (everything visible, and the four-permission viewer's narrower one) × three periods; the second master admin shares the first's, the third user is not admitted. */
    expect($queued)->toHaveCount(6)
        ->and($queued->pluck('scope')->unique())->toHaveCount(6);
    Queue::assertPushed(RefreshCommandCenterFigures::class, 6);
    expect($other->id)->not->toBe($nobody->id)->and($limited->id)->not->toBe($other->id);
});

it('is scheduled by the scheduler, on its own name, and does not hold the scheduler up', function () {
    $events = collect(app(Schedule::class)->events());
    $warm = $events->first(fn ($event) => $event->description === 'command-center-warm');

    expect($events->map(fn ($event) => $event->description)->all())->toContain('command-center-warm')
        ->and($warm->withoutOverlapping)->toBeTrue();
});

it('reads the recurring-revenue position from the database exactly as it did from the models', function () {
    $a = Organization::factory()->customer()->create();
    $b = Organization::factory()->customer()->create();
    $c = Organization::factory()->customer()->create();
    $day = ['starts_at' => now()->subMonth(), 'ends_at' => now()->addMonths(2)];

    /* Two active contracts on one customer count it once; a contract with no recorded value adds nothing and is "unrecorded". */
    CompanySubscription::create($day + ['organization_id' => $a->id, 'status' => 'active', 'mrr' => 1000.50]);
    CompanySubscription::create($day + ['organization_id' => $a->id, 'status' => 'active', 'mrr' => 250]);
    CompanySubscription::create($day + ['organization_id' => $b->id, 'status' => 'active', 'mrr' => null]);
    CompanySubscription::create($day + ['organization_id' => $c->id, 'status' => 'expired', 'mrr' => 9999]);

    $position = app(MrrService::class)->currentPosition();

    expect($position['mrr'])->toBe(1250.5)
        ->and($position['active_subscriptions'])->toBe(3)
        ->and($position['active_clinics'])->toBe(2)
        ->and($position['arpu'])->toBe(625.25)
        ->and($position['unrecorded'])->toBe(1);
});
