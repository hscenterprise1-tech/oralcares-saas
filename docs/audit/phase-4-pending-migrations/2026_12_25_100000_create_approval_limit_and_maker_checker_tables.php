<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * PREPARED, NOT RUN, NOT IN database/migrations. It moves there only after the owner approves it (see
 * docs/audit/PHASE-4-APPROVAL-LIMITS-DESIGN.md), and is rehearsed on a restored copy first.
 *
 * Three append-only tables. Nothing here is ever updated or deleted by the application: a limit is replaced by a newer
 * row, a request is closed by decisions, and the history of both stays.
 */
return new class extends Migration
{
    public function up(): void
    {
        /* What a role, a permission or the master admin may approve, per kind, and from when. Money is in paise. */
        Schema::create('approval_limits', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->string('subject_type', 20);
            $table->string('subject', 120);
            $table->unsignedBigInteger('max_amount_minor')->nullable();
            $table->unsignedBigInteger('second_approver_above_minor')->nullable();
            $table->char('currency', 3)->default('INR');
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->foreignId('supersedes_id')->nullable()->constrained('approval_limits')->restrictOnDelete();
            $table->foreignId('set_by')->constrained('users')->restrictOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['kind', 'subject_type', 'subject', 'effective_from'], 'approval_limits_version_unique');
            $table->index(['kind', 'subject_type', 'subject', 'effective_to'], 'approval_limits_lookup');
        });

        /* One row per thing that needs a second person: who made it, what it is worth, which limit applied, how many approvals it needs. */
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 40);
            $table->string('subject_type', 120);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('INR');
            $table->foreignId('maker_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('approvals_required')->default(1);
            $table->unsignedTinyInteger('approvals_given')->default(0);
            $table->timestamp('requested_at');
            $table->timestamp('decided_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'kind']);
            $table->index(['subject_type', 'subject_id']);
        });

        /* Each checker's decision, with the limit that let them make it. One decision per checker per request. */
        Schema::create('approval_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained('approval_requests')->restrictOnDelete();
            $table->foreignId('checker_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 10);
            $table->foreignId('approval_limit_id')->nullable()->constrained('approval_limits')->restrictOnDelete();
            $table->string('comment', 500)->nullable();
            $table->timestamp('decided_at')->useCurrent();

            $table->unique(['approval_request_id', 'checker_id'], 'approval_decisions_one_per_checker');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_decisions');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_limits');
    }
};
