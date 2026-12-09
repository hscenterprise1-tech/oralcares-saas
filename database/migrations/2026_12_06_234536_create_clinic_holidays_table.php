<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Days a clinic is closed: named, optionally repeating every year, for every
     * branch (branch_id null) or one. The older date list in the appointment
     * settings stays valid and is read alongside these.
     */
    public function up(): void
    {
        Schema::create('clinic_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->date('holiday_date');
            $table->boolean('repeats_yearly')->default(false);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'holiday_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_holidays');
    }
};
