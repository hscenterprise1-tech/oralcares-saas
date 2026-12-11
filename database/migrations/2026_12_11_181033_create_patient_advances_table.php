<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Money a patient leaves with the clinic before there is a bill, and money
     * given back out of it. What is used on a bill is a payment on that bill
     * (method `advance`), so the balance is always worked out, never stored.
     */
    public function up(): void
    {
        Schema::create('patient_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('patient_id')->constrained('patients');
            $table->string('kind', 10); // deposit, return
            $table->string('receipt_number', 40);
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 20);
            $table->string('note', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('clinic_employees')->nullOnDelete();
            // Made when the form opened: a double click records once.
            $table->string('request_key', 80)->nullable();
            $table->timestamps();

            $table->unique(['clinic_id', 'request_key']);
            $table->index(['clinic_id', 'patient_id']);
            $table->index(['clinic_id', 'branch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_advances');
    }
};
