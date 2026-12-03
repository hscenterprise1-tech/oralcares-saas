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
        Schema::table('sales_targets', function (Blueprint $table) {
            /* A flat bonus paid once the revenue target is reached. */
            $table->decimal('incentive_bonus', 14, 2)->nullable()->after('target_revenue');
            /* A share of every rupee the rep closes in the month. */
            $table->decimal('incentive_commission_percent', 5, 2)->nullable()->after('incentive_bonus');
            /* An extra share of every rupee closed above the target. */
            $table->decimal('incentive_accelerator_percent', 5, 2)->nullable()->after('incentive_commission_percent');
            $table->timestamp('incentive_paid_at')->nullable()->after('incentive_accelerator_percent');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_targets', function (Blueprint $table) {
            $table->dropColumn(['incentive_bonus', 'incentive_commission_percent', 'incentive_accelerator_percent', 'incentive_paid_at']);
        });
    }
};
