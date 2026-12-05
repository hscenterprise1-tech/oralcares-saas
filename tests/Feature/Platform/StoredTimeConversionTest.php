<?php

use App\Models\Demo;
use App\Models\Lead;
use App\Models\Task;
use App\Services\Security\SecurityAudit;
use App\Support\StoredTimeConversion;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Facades\DB;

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

    DB::table('leads')->where('id', $this->lead->id)->update(['created_at' => '2026-10-01 20:45:10']);

    // The migrations seeded their rows moments ago, in India time; on a server they date from the UTC days.
    foreach (app(StoredTimeConversion::class)->tablesAlreadyOnIndiaTime() as $table) {
        DB::table($table)->update(['created_at' => '2026-01-01 00:00:00']);
    }
});

it('moves clock readings to India time and leaves typed times where they are', function () {
    takeApplicationDown();

    $this->artisan('data:convert-times-to-ist', ['--apply' => true])->assertSuccessful();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-02 02:15:10')
        ->and(storedValue('demos', $this->demo->id, 'scheduled_at'))->toBe('2026-10-05 15:00:00')
        ->and(storedValue('tasks', $this->clockTask->id, 'due_at'))->toBe('2026-10-05 20:30:27')
        ->and(storedValue('tasks', $this->typedTask->id, 'due_at'))->toBe('2026-10-05 15:00:00')
        ->and(storedValue('tasks', $this->dayEndTask->id, 'due_at'))->toBe('2026-10-05 23:59:59');
});

it('only reports what it would move unless told to apply', function () {
    $this->artisan('data:convert-times-to-ist')->assertSuccessful();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-01 20:45:10');
});

it('never moves the same times twice', function () {
    takeApplicationDown();
    $this->artisan('data:convert-times-to-ist', ['--apply' => true])->assertSuccessful();

    $this->artisan('data:convert-times-to-ist', ['--apply' => true])->assertFailed();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-02 02:15:10');
});

it('changes nothing while the application is still taking requests', function () {
    $this->artisan('data:convert-times-to-ist', ['--apply' => true])->assertFailed();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-01 20:45:10');
});

it('changes nothing once something has been saved in India time', function () {
    takeApplicationDown();
    Lead::factory()->create();

    $this->artisan('data:convert-times-to-ist', ['--apply' => true])
        ->expectsOutputToContain('already saved in India time')
        ->assertFailed();

    expect(storedValue('leads', $this->lead->id, 'created_at'))->toBe('2026-10-01 20:45:10');
});

it('keeps the audit trail verifiable', function () {
    savedWhileOnUtc(fn () => app(SecurityAudit::class)->record('test.before_the_move'));
    takeApplicationDown();

    $this->artisan('security:verify-audit-chain')->assertFailed();
    $this->artisan('data:convert-times-to-ist', ['--apply' => true])->assertSuccessful();
    $this->artisan('security:verify-audit-chain')->assertSuccessful();
});
