<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive only: every existing row keeps null in all of these.
     *
     * `reference_key` is the normalised bank reference of a live payment, so the
     * database itself refuses the same one twice. Voiding a payment clears it.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('reference_key')->nullable()->unique();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 500)->nullable();
        });

        /* The ledger row a void cancels. Unique, so one row cannot be cancelled twice. */
        Schema::table('commercial_payments', function (Blueprint $table) {
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('commercial_payments');
        });
    }

    public function down(): void
    {
        Schema::table('commercial_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reverses_id');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voided_by');
            $table->dropUnique(['reference_key']);
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn(['reference_key', 'idempotency_key', 'voided_at', 'void_reason']);
        });
    }
};
