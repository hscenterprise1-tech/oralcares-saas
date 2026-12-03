<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_settings', function (Blueprint $table) {
            $table->boolean('away_reply_enabled')->default(false);
            $table->text('away_reply_message')->nullable();
            $table->string('business_hours_start', 5)->default('10:00');
            $table->string('business_hours_end', 5)->default('19:00');
            $table->json('business_days')->nullable();
            $table->json('interested_keywords')->nullable();
            $table->json('not_interested_keywords')->nullable();
            $table->boolean('opt_out_reply_enabled')->default(false);
            $table->text('opt_out_reply_message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('marketing_settings', function (Blueprint $table) {
            $table->dropColumn([
                'away_reply_enabled', 'away_reply_message', 'business_hours_start', 'business_hours_end',
                'business_days', 'interested_keywords', 'not_interested_keywords',
                'opt_out_reply_enabled', 'opt_out_reply_message',
            ]);
        });
    }
};
