<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether a sent quotation actually reached the client.
     *
     * "Sent" used to mean only that a status changed. `delivery` records what
     * each channel did — sent, failed and why, or skipped — and
     * `client_opened_at` is the first time the client opened the link.
     */
    public function up(): void
    {
        Schema::table('company_quotations', function (Blueprint $table) {
            $table->json('delivery')->nullable()->after('sent_at');
            $table->timestamp('client_opened_at')->nullable()->after('delivery');
        });
    }

    public function down(): void
    {
        Schema::table('company_quotations', function (Blueprint $table) {
            $table->dropColumn(['delivery', 'client_opened_at']);
        });
    }
};
