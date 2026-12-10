<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which payslip an award was paid on.
     *
     * Awards recorded before payroll picked them up may already have been paid
     * by hand, so they are marked as settled outside it and never added to a run.
     */
    public function up(): void
    {
        Schema::table('company_incentives', function (Blueprint $table) {
            $table->foreignId('payroll_entry_id')->nullable()->after('related_lead_id')->constrained('company_payroll_entries')->nullOnDelete();
            $table->boolean('outside_payroll')->default(false)->after('payroll_entry_id');
        });

        DB::table('company_incentives')->update(['outside_payroll' => true]);
    }

    public function down(): void
    {
        Schema::table('company_incentives', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payroll_entry_id');
            $table->dropColumn('outside_payroll');
        });
    }
};
