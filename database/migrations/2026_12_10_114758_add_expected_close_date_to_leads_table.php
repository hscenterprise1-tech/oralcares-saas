<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            /* The day the rep expects the deal to be signed; not the day the clinic goes live. */
            $table->date('expected_close_date')->nullable()->after('probability_to_close')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['expected_close_date']);
            $table->dropColumn('expected_close_date');
        });
    }
};
