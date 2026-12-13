<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A treatment plan's approval is its own record, apart from the clinical start:
 * when it was presented to the patient, how the patient agreed (and the consent
 * record that is the evidence), and, if it goes elsewhere, who it was referred to.
 * Each treatment on a plan also carries what the doctor decided about it: its
 * priority, how long it is expected to take, remarks, and the diagnosis it answers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('treatment_plans', function (Blueprint $table) {
            $table->timestamp('presented_at')->nullable()->after('accepted_at');
            $table->foreignId('presented_by')->nullable()->after('presented_at')->constrained('clinic_employees')->nullOnDelete();
            $table->foreignId('consent_record_id')->nullable()->after('presented_by')->constrained('consent_records')->nullOnDelete();
            $table->string('consent_method', 20)->nullable()->after('consent_record_id');
            $table->string('consented_by_name', 120)->nullable()->after('consent_method');
            $table->timestamp('referred_at')->nullable()->after('cancelled_at');
            $table->string('referred_to', 150)->nullable()->after('referred_at');
        });

        Schema::table('treatment_records', function (Blueprint $table) {
            $table->string('priority', 12)->nullable()->after('price');
            $table->string('expected_duration', 60)->nullable()->after('priority');
            $table->string('remarks', 500)->nullable()->after('expected_duration');
            $table->foreignId('diagnosis_id')->nullable()->after('remarks')->constrained('clinical_diagnoses')->nullOnDelete();
            $table->timestamp('started_at')->nullable()->after('diagnosis_id');
            $table->foreignId('started_by')->nullable()->after('started_at')->constrained('clinic_employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('treatment_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('started_by');
            $table->dropConstrainedForeignId('diagnosis_id');
            $table->dropColumn(['priority', 'expected_duration', 'remarks', 'started_at']);
        });

        Schema::table('treatment_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('presented_by');
            $table->dropConstrainedForeignId('consent_record_id');
            $table->dropColumn(['presented_at', 'consent_method', 'consented_by_name', 'referred_at', 'referred_to']);
        });
    }
};
