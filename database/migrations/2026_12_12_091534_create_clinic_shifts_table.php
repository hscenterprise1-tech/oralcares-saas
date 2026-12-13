<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A clinic's named shifts ("Morning 09:00-14:00"); a duty-hour row may point at one. Deleting a shift keeps the hours it set. */
    public function up(): void
    {
        Schema::create('clinic_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->string('name', 60);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->timestamps();

            $table->unique(['clinic_id', 'name']);
        });

        Schema::table('clinic_duty_hours', function (Blueprint $table) {
            $table->foreignId('clinic_shift_id')->nullable()->after('clinic_employee_id')->constrained('clinic_shifts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('clinic_duty_hours', function (Blueprint $table) {
            $table->dropConstrainedForeignId('clinic_shift_id');
        });
        Schema::dropIfExists('clinic_shifts');
    }
};
