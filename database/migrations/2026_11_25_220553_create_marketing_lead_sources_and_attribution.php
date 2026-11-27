<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Knowing where a lead came from.
     *
     * A lead source is a place the organisation advertises — an Instagram bio, a poster,
     * a Google ad — given a short code. The link it produces opens WhatsApp with that
     * code in the first message, so when a conversation starts the code says which
     * source brought it, and the lead made from that conversation carries the source
     * with it. Ads that open WhatsApp from Meta carry their own `referral`, stored on
     * the conversation. And a webhook token lets a form or a Facebook lead ad (through
     * Zapier or Make) post a lead straight in.
     */
    public function up(): void
    {
        Schema::create('marketing_lead_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            /* The lead's `source` value this maps to: instagram, poster, google_ads, website, referral, other… */
            $table->string('channel', 40)->default('other');
            $table->string('code', 16);
            $table->foreignId('whatsapp_account_id')->nullable()->constrained('marketing_whatsapp_accounts')->nullOnDelete();
            $table->string('prefilled_message', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'code']);
        });

        Schema::table('marketing_whatsapp_conversations', function (Blueprint $table) {
            $table->foreignId('lead_source_id')->nullable()->after('crm_lead_id')->constrained('marketing_lead_sources')->nullOnDelete();
            /* What Meta says about an ad that opened this chat: headline, ad id, click id. */
            $table->json('referral')->nullable()->after('lead_source_id');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('marketing_lead_source_id')->nullable()->after('marketing_campaign_id')->constrained('marketing_lead_sources')->nullOnDelete();
        });

        Schema::table('marketing_settings', function (Blueprint $table) {
            $table->string('lead_capture_token', 64)->nullable()->unique()->after('message_rates');
        });
    }

    public function down(): void
    {
        Schema::table('marketing_settings', function (Blueprint $table) {
            $table->dropUnique(['lead_capture_token']);
            $table->dropColumn('lead_capture_token');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('marketing_lead_source_id');
        });

        Schema::table('marketing_whatsapp_conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_source_id');
            $table->dropColumn('referral');
        });

        Schema::dropIfExists('marketing_lead_sources');
    }
};
