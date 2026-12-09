<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional floors, additive only. A room may sit on a floor; a doctor may
     * be placed on a floor at a branch without any room. The doctor's floor
     * has its own table: a `clinic_employee_branches` row would limit a doctor
     * who works at every branch to that one.
     */
    public function up(): void
    {
        Schema::table('clinic_rooms', function (Blueprint $table) {
            $table->string('floor', 50)->nullable()->after('type');
        });

        Schema::create('clinic_employee_floors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_employee_id')->constrained('clinic_employees')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('floor', 50);
            $table->timestamps();
            $table->unique(['clinic_employee_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_employee_floors');

        Schema::table('clinic_rooms', function (Blueprint $table) {
            $table->dropColumn('floor');
        });
    }
};
