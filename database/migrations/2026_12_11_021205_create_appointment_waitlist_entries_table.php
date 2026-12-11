<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * People waiting for a time at a branch: for a doctor, a day or a part of
     * the day, or any of them. Booked or removed entries stay as history.
     */
    public function up(): void
    {
        Schema::create('appointment_waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->string('name', 150);
            $table->string('phone', 20);
            $table->foreignId('practitioner_id')->nullable()->constrained('clinic_employees')->nullOnDelete();
            $table->date('wanted_date')->nullable();
            $table->string('wanted_period', 12)->nullable();
            $table->string('note', 200)->nullable();
            $table->string('status', 12)->default('waiting');
            $table->foreignId('appointment_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'branch_id', 'status'], 'waitlist_branch_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_waitlist_entries');
    }
};
