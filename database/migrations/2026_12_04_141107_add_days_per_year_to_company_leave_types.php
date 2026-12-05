<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Days of this leave everybody is granted each year. Empty means HR grants by hand. */
    public function up(): void
    {
        Schema::table('company_leave_types', function (Blueprint $table) {
            $table->decimal('days_per_year', 5, 1)->nullable()->after('is_paid');
        });
    }

    public function down(): void
    {
        Schema::table('company_leave_types', function (Blueprint $table) {
            $table->dropColumn('days_per_year');
        });
    }
};
