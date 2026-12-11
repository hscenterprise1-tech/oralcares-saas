<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A claim sent to an insurer for one bill, and what came of it. */
    public function up(): void
    {
        Schema::create('patient_insurance_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('patient_id')->constrained('patients');
            $table->foreignId('patient_billing_id')->constrained('patient_billings');
            $table->string('insurer', 120);
            $table->string('policy_number', 60)->nullable();
            $table->string('claim_number', 60)->nullable();
            $table->decimal('claimed_amount', 12, 2);
            $table->decimal('approved_amount', 12, 2)->nullable();
            $table->string('status', 10)->default('sent'); // sent, approved, rejected, paid
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'status']);
            $table->index(['clinic_id', 'patient_billing_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_insurance_claims');
    }
};
