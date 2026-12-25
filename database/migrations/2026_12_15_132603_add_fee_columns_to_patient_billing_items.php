<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which fee a new consultation or registration line used, and the treatment plan (case) it was for. Old lines stay empty. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_billing_items', function (Blueprint $table) {
            $table->unsignedBigInteger('fee_version_id')->nullable();
            $table->string('fee_key', 40)->nullable();
            $table->unsignedBigInteger('fee_case_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('patient_billing_items', function (Blueprint $table) {
            $table->dropColumn(['fee_version_id', 'fee_key', 'fee_case_id']);
        });
    }
};
