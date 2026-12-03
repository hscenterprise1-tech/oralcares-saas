<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_settings', function (Blueprint $table) {
            $table->boolean('welcome_new_leads')->default(true);
            $table->boolean('chase_uncontacted_leads')->default(true);
            $table->boolean('nudge_quotations')->default(true);
            $table->boolean('send_manager_digest')->default(true);
            /* Closes deals on its own, so it starts off and is switched on deliberately. */
            $table->boolean('archive_cold_leads')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('crm_settings', function (Blueprint $table) {
            $table->dropColumn(['welcome_new_leads', 'chase_uncontacted_leads', 'nudge_quotations', 'send_manager_digest', 'archive_cold_leads']);
        });
    }
};
