<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether a quotation's line prices already contain GST.
     *
     * False for every quotation raised before prices became GST-inclusive, so
     * their figures keep being read the way they were quoted.
     */
    public function up(): void
    {
        Schema::table('company_quotations', function (Blueprint $table) {
            $table->boolean('prices_include_gst')->default(false)->after('gst_rate');
        });
    }

    public function down(): void
    {
        Schema::table('company_quotations', function (Blueprint $table) {
            $table->dropColumn('prices_include_gst');
        });
    }
};
