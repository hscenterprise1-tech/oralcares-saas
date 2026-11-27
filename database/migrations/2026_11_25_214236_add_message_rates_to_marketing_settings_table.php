<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What one delivered WhatsApp template message costs this organisation, by category.
     *
     * Meta bills per delivered template message and the rate depends on the category
     * and the recipient's country, and Meta revises it. The estimate on the campaign
     * pages is built from these figures, so the organisation can keep them in line
     * with its own invoice instead of the product guessing.
     */
    public function up(): void
    {
        Schema::table('marketing_settings', function (Blueprint $table) {
            $table->json('message_rates')->nullable()->after('max_consecutive_failures');
        });
    }

    public function down(): void
    {
        Schema::table('marketing_settings', function (Blueprint $table) {
            $table->dropColumn('message_rates');
        });
    }
};
