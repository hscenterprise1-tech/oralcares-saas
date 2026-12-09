<?php

use App\Models\Demo;
use App\Models\Lead;
use App\Models\Task;
use App\Services\Security\SecurityAudit;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Facades\DB;

const CUTOVER = '2026-11-01 00:00:00';

/** Do some work the way the application did before: keeping its time in UTC. */
function savedWhileOnUtc(Closure $work): mixed
{
    config(['app.timezone' => 'UTC']);
    date_default_timezone_set('UTC');

    try {
        return $work();
    } finally {
        config(['app.timezone' => 'Asia/Kolkata']);
        date_default_timezone_set('Asia/Kolkata');
    }
}

/** Report maintenance mode without writing the `down` file other test processes would see. */
function takeApplicationDown(): void
{
    app()->instance(MaintenanceMode::class, new class implements MaintenanceMode
    {
        public function activate(array $payload): void {}

        public function deactivate(): void {}

        public function active(): bool
        {
            return true;
        }

        public function data(): array
        {
            return [];
        }
    });
}

function storedValue(string $table, int $id, string $column): ?string
{
    return DB::table($table)->where('id', $id)->value($column);
}

/** A dump that looks finished: big enough, recent, and ending the way mysqldump ends. */
function finishedBackup(): string
{
    $path = tempnam(sys_get_temp_dir(), 'dump');
    file_put_contents($path, str_repeat('-- row data'.PHP_EOL, 200).'-- Dump completed on 2026-12-06 10:00:00'.PHP_EOL);

    return $path;
}

/** @return array<string, mixed> */
function applyOptions(array $extra = []): array
{
    return $extra + ['--cutover' => CUTOVER, '--backup' => finishedBackup(), '--apply' => true];
}

beforeEach(function () {
    [$this->lead, $this->demo, $this->clockTask, $this->typedTask, $this->dayEndTask] = savedWhileOnUtc(function () {
        $lead = Lead::factory()->create();

        return [
            $lead,
            Demo::factory()->create(['lead_id' => $lead->id, 'scheduled_at' => '2026-10-05 15:00:00']),
            Task::factory()->create(['due_at' => '2026-10-05 15:00:27']),
            Task::factory()->create(['due_at' => '2026-10-05 15:00:00']),
            Task::factory()->create(['due_at' => '2026-10-05 23:59:59']),
        ];
    });

    foreach ([$this->clockTask, $this->typedTask, $this->dayEndTask] as $task) {
        DB::table('tasks')->where('id', $task->id)->update(['created_at' => '2026-10-01 08:00:00']);
    }

    DB::table('leads')->where('id', $this->lead->id)->update(['created_at' => '2026-10-01 20:45:10', 'next_followup_at' => null]);
});

it('moves clock readings saved before the cut-over and leaves typed times where they are', function () {
    takeApplicationDown();

    $this->artisan('data:convert-times-to-ist', applyOptions())->assertSuccessful();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-02 02:15:10')
        ->and(storedValue('demos', $this->demo->id, 'scheduled_at'))->toBe('2026-10-05 15:00:00')
        ->and(storedValue('tasks', $this->clockTask->id, 'due_at'))->toBe('2026-10-05 20:30:27')
        ->and(storedValue('tasks', $this->typedTask->id, 'due_at'))->toBe('2026-10-05 15:00:00')
        ->and(storedValue('tasks', $this->dayEndTask->id, 'due_at'))->toBe('2026-10-05 23:59:59');
});

it('leaves a clock reading saved after the cut-over alone, because India time wrote it', function () {
    $later = Lead::factory()->create();
    DB::table('leads')->where('id', $later->id)->update(['created_at' => '2026-11-02 10:00:00', 'next_followup_at' => null]);
    takeApplicationDown();

    $this->artisan('data:convert-times-to-ist', applyOptions())->assertSuccessful();

    expect(storedValue('leads', $later->id, 'created_at'))->toBe('2026-11-02 10:00:00')
        ->and(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-02 02:15:10');
});

it('only reports what it would move unless told to apply', function () {
    $this->artisan('data:convert-times-to-ist', ['--cutover' => CUTOVER])
        ->expectsOutputToContain('Dry run')
        ->assertSuccessful();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-01 20:45:10');
});

it('shows real values and what they would become', function () {
    $this->artisan('data:convert-times-to-ist', ['--cutover' => CUTOVER])
        ->expectsOutputToContain('2026-10-01 20:45:10 becomes 2026-10-02 02:15:10')
        ->assertSuccessful();
});

it('will not guess the cut-over', function () {
    $this->artisan('data:convert-times-to-ist')->assertFailed();
    $this->artisan('data:convert-times-to-ist', ['--cutover' => 'yesterday'])->assertFailed();
    $this->artisan('data:convert-times-to-ist', ['--cutover' => now('UTC')->addDay()->format('Y-m-d H:i:s')])->assertFailed();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-01 20:45:10');
});

it('never moves the same times twice', function () {
    takeApplicationDown();
    $this->artisan('data:convert-times-to-ist', applyOptions())->assertSuccessful();

    $this->artisan('data:convert-times-to-ist', applyOptions())->assertFailed();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-02 02:15:10');
});

it('changes nothing while the application is still taking requests', function () {
    $this->artisan('data:convert-times-to-ist', applyOptions())->assertFailed();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-01 20:45:10');
});

it('changes nothing without a finished, recent backup', function (?Closure $backup) {
    takeApplicationDown();
    $options = ['--cutover' => CUTOVER, '--apply' => true];

    if ($backup) {
        $options['--backup'] = $backup();
    }

    $this->artisan('data:convert-times-to-ist', $options)->assertFailed();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-01 20:45:10');
})->with([
    'none given' => [null],
    'missing file' => [fn () => sys_get_temp_dir().'/no-such-dump.sql'],
    'cut short' => [function () {
        $path = tempnam(sys_get_temp_dir(), 'dump');
        file_put_contents($path, str_repeat('-- row data'.PHP_EOL, 200));

        return $path;
    }],
    'a day old or more' => [function () {
        $path = finishedBackup();
        touch($path, now()->subDays(2)->getTimestamp());

        return $path;
    }],
]);

describe('values the data cannot classify', function () {
    beforeEach(function () {
        $this->unsure = Task::factory()->create(['due_at' => '2026-12-20 10:00:27']);
        DB::table('tasks')->where('id', $this->unsure->id)->update(['created_at' => '2026-10-01 08:00:00']);
        takeApplicationDown();
    });

    it('reports them and refuses to apply until a reading is chosen', function () {
        $this->artisan('data:convert-times-to-ist', ['--cutover' => CUTOVER])
            ->expectsOutputToContain('cannot say')
            ->assertSuccessful();

        $this->artisan('data:convert-times-to-ist', applyOptions())->assertFailed();

        expect(storedValue('tasks', $this->unsure->id, 'due_at'))->toBe('2026-12-20 10:00:27')
            ->and(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-01 20:45:10');
    });

    it('keeps them when told to', function () {
        $this->artisan('data:convert-times-to-ist', applyOptions(['--ambiguous' => 'keep']))->assertSuccessful();

        expect(storedValue('tasks', $this->unsure->id, 'due_at'))->toBe('2026-12-20 10:00:27')
            ->and(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-02 02:15:10');
    });

    it('moves them when told to', function () {
        $this->artisan('data:convert-times-to-ist', applyOptions(['--ambiguous' => 'shift']))->assertSuccessful();

        expect(storedValue('tasks', $this->unsure->id, 'due_at'))->toBe('2026-12-20 15:30:27');
    });

    it('rejects any other choice', function () {
        $this->artisan('data:convert-times-to-ist', applyOptions(['--ambiguous' => 'maybe']))->assertFailed();

        expect(storedValue('tasks', $this->unsure->id, 'due_at'))->toBe('2026-12-20 10:00:27');
    });
});

it('keeps the audit trail verifiable', function () {
    savedWhileOnUtc(fn () => app(SecurityAudit::class)->record('test.before_the_move'));
    takeApplicationDown();

    $this->artisan('security:verify-audit-chain')->assertFailed();
    // The row was written moments ago on UTC, so the cut-over is "now": everything saved so far is UTC.
    $this->artisan('data:convert-times-to-ist', applyOptions(['--cutover' => now('UTC')->format('Y-m-d H:i:s'), '--ambiguous' => 'keep']))->assertSuccessful();
    $this->artisan('security:verify-audit-chain')->assertSuccessful();
});
