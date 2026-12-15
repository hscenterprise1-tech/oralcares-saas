<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An expense can now be turned down, with a reason the claimant can read.
 *
 * `status` is a plain string, so the new `rejected` value needs no column
 * change; only who, when and why are new.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_expenses', function (Blueprint $table) {
            $table->foreignId('rejected_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('rejected_by');
            $table->string('rejection_reason', 500)->nullable()->after('rejected_at');
        });
    }

    public function down(): void
    {
        Schema::table('company_expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn(['rejected_at', 'rejection_reason']);
        });
    }
};
