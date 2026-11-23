<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the client said about the demo, in their own tap.
     *
     * `feedback` on a demo is what the rep types; this is the client's own
     * answer to the WhatsApp message sent after the demo.
     */
    public function up(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->string('client_rating', 30)->nullable()->after('feedback');
            $table->timestamp('client_rated_at')->nullable()->after('client_rating');
        });
    }

    public function down(): void
    {
        Schema::table('demos', function (Blueprint $table) {
            $table->dropColumn(['client_rating', 'client_rated_at']);
        });
    }
};
