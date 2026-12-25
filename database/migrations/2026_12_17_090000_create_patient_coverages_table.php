<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A doctor covering another doctor's patient for a limited time. A new
     * table only: no existing table or row is changed.
     */
    public function up(): void
    {
        Schema::create('patient_coverages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('original_doctor_id')->nullable()->constrained('clinic_employees')->nullOnDelete();
            $table->foreignId('covering_doctor_id')->constrained('clinic_employees')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            $table->string('reason', 255);
            $table->json('permissions');
            $table->string('status', 20)->default('active');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'covering_doctor_id', 'status', 'expires_at'], 'patient_coverages_reach_idx');
            $table->index(['patient_id', 'status'], 'patient_coverages_patient_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_coverages');
    }
};
