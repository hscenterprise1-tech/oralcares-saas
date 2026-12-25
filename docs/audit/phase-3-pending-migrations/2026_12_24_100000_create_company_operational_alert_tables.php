<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * PENDING — NOT IN database/migrations ON PURPOSE. Nothing has run this file on any database.
 *
 * Phase 3, Command Center: the operational alerts lifecycle (design approved; execution awaits a separate approval).
 * See docs/audit/PHASE-3-ALERTS-MIGRATION-IMPACT-AND-ROLLBACK-REPORT.md for the impact, the rehearsal and the rollback.
 *
 * Additive only: two new tables, no change to any existing table or row, no data written. `down()` drops the two tables.
 *
 * To run, after approval and a verified backup, and never as a bare `php artisan migrate`:
 *   1. copy this file into database/migrations/ (same name),
 *   2. php artisan migrate --path=database/migrations/2026_12_24_100000_create_company_operational_alert_tables.php --force
 * No seeder is involved.
 */
return new class extends Migration
{
    public function up(): void
    {
        /* One row per occurrence of an alert: it opens, may be acknowledged, and is resolved. */
        Schema::create('company_operational_alerts', function (Blueprint $table) {
            $table->id();
            /* The derivation's stable reference, e.g. payments.late_bills or provisioning.run:123. */
            $table->string('ref', 120);
            $table->string('category', 40);
            $table->enum('severity', ['critical', 'warning', 'info']);
            $table->string('title', 190);
            /* The figures quoted at the time. No personal or clinical data. */
            $table->string('detail', 500)->nullable();
            /* The block whose permission gates seeing it (CommandCenterAccess::BLOCKS). */
            $table->string('source_block', 30);
            $table->string('subject_type', 64)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->enum('status', ['open', 'acknowledged', 'resolved'])->default('open');
            /* When the cause began; replaces the seven-day rule for conditions that have a start. */
            $table->dateTime('cause_since_at')->nullable();
            $table->dateTime('first_seen_at');
            /* Bumped each time the reconciler still finds the cause. */
            $table->dateTime('last_seen_at');
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->dateTime('assigned_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->string('resolution_note', 1000)->nullable();
            /* A resolution holds until then for standing conditions; null = while the same cause. */
            $table->dateTime('hold_until')->nullable();
            $table->unsignedSmallInteger('reopen_count')->default(0);
            $table->timestamps();

            /*
             * Deduplication the database enforces: at most one live occurrence per reference. MySQL has no partial unique
             * index, so the reference is exposed through a stored generated column that is NULL once resolved; a unique
             * index over it allows any number of resolved rows and exactly one that is not.
             */
            $table->string('live_ref', 120)->nullable()->storedAs("CASE WHEN status = 'resolved' THEN NULL ELSE ref END");
            $table->unique('live_ref', 'company_alerts_one_live_per_ref');

            $table->index(['status', 'severity', 'last_seen_at'], 'company_alerts_queue');
            $table->index(['owner_user_id', 'status'], 'company_alerts_owner');
            $table->index(['ref', 'resolved_at'], 'company_alerts_ref');
            $table->index(['subject_type', 'subject_id'], 'company_alerts_subject');
        });

        /* Append-only history: nothing is updated or deleted (the model refuses, as for the audit log). */
        Schema::create('company_operational_alert_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->constrained('company_operational_alerts')->restrictOnDelete();
            $table->enum('action', ['detected', 'acknowledged', 'assigned', 'resolved', 'reopened', 'auto_cleared']);
            /* Null means the system. */
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedBigInteger('assignee_user_id')->nullable();
            $table->string('note', 1000)->nullable();
            $table->dateTime('occurred_at');

            $table->index(['alert_id', 'id'], 'company_alert_events_alert');
            $table->index('occurred_at', 'company_alert_events_time');
        });
    }

    public function down(): void
    {
        /* Events first: they point at alerts. */
        Schema::dropIfExists('company_operational_alert_events');
        Schema::dropIfExists('company_operational_alerts');
    }
};
