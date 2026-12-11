<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the lab charges for a case, and the expense that paid it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lab_orders', function (Blueprint $table) {
            $table->decimal('lab_charge', 10, 2)->nullable()->after('laboratory_name');
            $table->foreignId('charge_expense_id')->nullable()->after('lab_charge')->constrained('clinic_expenses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lab_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('charge_expense_id');
            $table->dropColumn('lab_charge');
        });
    }
};
