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
        Schema::table('marketing_contacts', function (Blueprint $table) {
            $table->string('consent_source', 160)->nullable();
            $table->timestamp('consent_recorded_at')->nullable();
            $table->unsignedBigInteger('consent_recorded_by')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('marketing_contacts', function (Blueprint $table) {
            $table->dropColumn(['consent_source', 'consent_recorded_at', 'consent_recorded_by']);
        });
    }
};
