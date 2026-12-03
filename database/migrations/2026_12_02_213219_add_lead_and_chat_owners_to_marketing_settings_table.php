<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_settings', function (Blueprint $table) {
            // Who a lead goes to when somebody says "Interested" and no rep has the chat. Null = the CRM's own routing.
            $table->foreignId('lead_owner_user_id')->nullable()->after('default_whatsapp_account_id')->constrained('users')->nullOnDelete();
            // Who a brand-new chat is given to. Null = it waits, unclaimed, for someone to pick it up.
            $table->foreignId('new_chat_owner_user_id')->nullable()->after('lead_owner_user_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('marketing_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('new_chat_owner_user_id');
            $table->dropConstrainedForeignId('lead_owner_user_id');
        });
    }
};
