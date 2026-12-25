<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who reviewed a day's closing and who reopened it. Every change is also in the
 * security audit; these say where the closing stands now.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_cash_closings', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->after('closed_at')->constrained('clinic_employees')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->foreignId('reopened_by')->nullable()->after('reviewed_at')->constrained('clinic_employees')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable()->after('reopened_by');
        });
    }

    public function down(): void
    {
        Schema::table('daily_cash_closings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('reopened_by');
            $table->dropColumn(['reviewed_at', 'reopened_at']);
        });
    }
};
