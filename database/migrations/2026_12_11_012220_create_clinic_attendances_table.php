<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row per staff member per day: whether they came, and when. Times are the clinic's local time. */
    public function up(): void
    {
        Schema::create('clinic_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('clinic_employee_id')->constrained('clinic_employees')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->date('work_date');
            $table->string('status', 16);
            $table->dateTime('check_in_at')->nullable();
            $table->dateTime('check_out_at')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['clinic_employee_id', 'work_date']);
            $table->index(['clinic_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_attendances');
    }
};
