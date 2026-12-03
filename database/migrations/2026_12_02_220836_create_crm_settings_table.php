<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('stale_lead_days')->nullable();
            $table->boolean('discount_approval_enabled')->default(true);
            $table->decimal('discount_approval_percent', 5, 2)->nullable();
            $table->unsignedSmallInteger('trial_default_days')->nullable();
            $table->unsignedSmallInteger('trial_max_days')->nullable();
            $table->boolean('remind_clients_of_demos')->default(true);
            $table->boolean('send_rep_daily_agenda')->default(true);
            $table->boolean('ask_demo_feedback')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_settings');
    }
};
