<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/*
 * The pending migration for the operational alerts lifecycle is held outside database/migrations until it is approved to
 * run, so nothing else can pick it up. This test loads that exact file into the test database and holds the schema to what
 * the design promises: one live alert per reference enforced by the database, an append-only history that cannot be orphaned,
 * and a clean `down()`. (The same file is rehearsed on MySQL; see the impact and rollback report.)
 */
function oaMigration(): object
{
    return require base_path('docs/audit/phase-3-pending-migrations/2026_12_24_100000_create_company_operational_alert_tables.php');
}

function oaAlert(array $values = []): int
{
    return DB::table('company_operational_alerts')->insertGetId($values + [
        'ref' => 'payments.late_bills', 'category' => 'payments', 'severity' => 'warning', 'title' => 'Bills are late',
        'source_block' => 'receivables', 'status' => 'open', 'first_seen_at' => now(), 'last_seen_at' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(function () {
    oaMigration()->up();
});

it('creates both tables with the columns the lifecycle needs', function () {
    expect(Schema::hasTable('company_operational_alerts'))->toBeTrue()
        ->and(Schema::hasTable('company_operational_alert_events'))->toBeTrue()
        ->and(Schema::hasColumns('company_operational_alerts', ['ref', 'category', 'severity', 'title', 'detail', 'source_block', 'subject_type', 'subject_id', 'status', 'cause_since_at', 'first_seen_at', 'last_seen_at', 'acknowledged_by', 'acknowledged_at', 'owner_user_id', 'assigned_by', 'assigned_at', 'resolved_by', 'resolved_at', 'resolution_note', 'hold_until', 'reopen_count', 'live_ref']))->toBeTrue()
        ->and(Schema::hasColumns('company_operational_alert_events', ['alert_id', 'action', 'actor_user_id', 'assignee_user_id', 'note', 'occurred_at']))->toBeTrue();
});

it('lets the database refuse a second live alert for the same reference, and only that', function () {
    oaAlert(['status' => 'open']);

    expect(fn () => oaAlert(['status' => 'open']))->toThrow(QueryException::class)
        ->and(fn () => oaAlert(['status' => 'acknowledged']))->toThrow(QueryException::class);

    /* Another reference is another alert. */
    expect(oaAlert(['ref' => 'system.failed_jobs']))->toBeInt();
});

it('keeps every resolved occurrence, and allows a new live one beside them', function () {
    $first = oaAlert(['status' => 'resolved', 'resolved_at' => now()]);
    $second = oaAlert(['status' => 'resolved', 'resolved_at' => now()]);
    $live = oaAlert(['status' => 'open']);

    expect(DB::table('company_operational_alerts')->where('ref', 'payments.late_bills')->count())->toBe(3)
        ->and(DB::table('company_operational_alerts')->where('id', $first)->value('live_ref'))->toBeNull()
        ->and(DB::table('company_operational_alerts')->where('id', $live)->value('live_ref'))->toBe('payments.late_bills');

    /* Reopening an old occurrence while a live one exists would make two live: refused. */
    expect(fn () => DB::table('company_operational_alerts')->where('id', $second)->update(['status' => 'open']))->toThrow(QueryException::class);

    /* Resolving the live one frees the reference. */
    DB::table('company_operational_alerts')->where('id', $live)->update(['status' => 'resolved']);
    DB::table('company_operational_alerts')->where('id', $second)->update(['status' => 'open']);

    expect(DB::table('company_operational_alerts')->where('id', $second)->value('live_ref'))->toBe('payments.late_bills');
});

it('refuses a history entry for an alert that does not exist, and an alert delete that would orphan its history', function () {
    $event = fn (int $alert) => DB::table('company_operational_alert_events')->insert(['alert_id' => $alert, 'action' => 'detected', 'occurred_at' => now()]);

    expect(fn () => $event(999999))->toThrow(QueryException::class);

    $alert = oaAlert();
    $event($alert);

    expect(fn () => DB::table('company_operational_alerts')->where('id', $alert)->delete())->toThrow(QueryException::class)
        ->and(DB::table('company_operational_alert_events')->where('alert_id', $alert)->count())->toBe(1);
});

it('refuses a value outside the vocabulary of severity, status and action', function () {
    expect(fn () => oaAlert(['severity' => 'catastrophic']))->toThrow(QueryException::class)
        ->and(fn () => oaAlert(['ref' => 'a.b', 'status' => 'snoozed']))->toThrow(QueryException::class);

    $alert = oaAlert(['ref' => 'c.d']);

    expect(fn () => DB::table('company_operational_alert_events')->insert(['alert_id' => $alert, 'action' => 'deleted', 'occurred_at' => now()]))->toThrow(QueryException::class);
});

it('lets an owner be removed without losing the alert', function () {
    $owner = User::factory()->create();
    $alert = oaAlert(['owner_user_id' => $owner->id]);

    DB::table('users')->where('id', $owner->id)->delete();

    expect(DB::table('company_operational_alerts')->where('id', $alert)->exists())->toBeTrue()
        ->and(DB::table('company_operational_alerts')->where('id', $alert)->value('owner_user_id'))->toBeNull();
});

it('drops exactly the two tables it made and nothing else', function () {
    $others = collect(Schema::getTableListing())->reject(fn (string $table) => str_contains($table, 'company_operational_alert'))->sort()->values()->all();

    oaMigration()->down();

    expect(Schema::hasTable('company_operational_alerts'))->toBeFalse()
        ->and(Schema::hasTable('company_operational_alert_events'))->toBeFalse()
        ->and(collect(Schema::getTableListing())->sort()->values()->all())->toBe($others);

    /* And it can be applied again. */
    oaMigration()->up();
    expect(Schema::hasTable('company_operational_alerts'))->toBeTrue();
});
