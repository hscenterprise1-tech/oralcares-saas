<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The cash that was already in the drawer when the day started. */
    public function up(): void
    {
        Schema::table('daily_cash_closings', function (Blueprint $table) {
            $table->decimal('opening_cash', 12, 2)->default(0)->after('payments_count');
        });
    }

    public function down(): void
    {
        Schema::table('daily_cash_closings', function (Blueprint $table) {
            $table->dropColumn('opening_cash');
        });
    }
};
