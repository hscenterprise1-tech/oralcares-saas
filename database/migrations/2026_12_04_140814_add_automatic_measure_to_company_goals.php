<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A goal may name what to count, so its progress follows the work itself. */
    public function up(): void
    {
        Schema::table('company_goals', function (Blueprint $table) {
            $table->string('metric', 30)->nullable()->after('title');
            $table->unsignedBigInteger('target')->nullable()->after('metric');
            $table->date('starts_on')->nullable()->after('target');
        });
    }

    public function down(): void
    {
        Schema::table('company_goals', function (Blueprint $table) {
            $table->dropColumn(['metric', 'target', 'starts_on']);
        });
    }
};
