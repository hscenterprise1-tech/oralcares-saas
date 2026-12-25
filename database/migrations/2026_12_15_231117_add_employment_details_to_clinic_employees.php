<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employment details a clinic keeps on a staff record: its own employee ID,
 * the title they hold, how they are employed and who to call in an emergency.
 *
 * The employee ID is the clinic's own numbering, so it is unique within one
 * clinic and may repeat across clinics. A record without one stores NULL, and
 * NULLs never collide in a unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinic_employees', function (Blueprint $table) {
            $table->string('employee_code', 30)->nullable()->after('name');
            $table->string('designation', 100)->nullable()->after('staff_type');
            $table->string('employment_type', 30)->nullable()->after('designation');
            $table->string('emergency_contact_name', 120)->nullable()->after('notes');
            $table->string('emergency_contact_phone', 50)->nullable()->after('emergency_contact_name');

            $table->unique(['clinic_id', 'employee_code'], 'clinic_employees_clinic_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('clinic_employees', function (Blueprint $table) {
            $table->dropUnique('clinic_employees_clinic_code_unique');
            $table->dropColumn(['employee_code', 'designation', 'employment_type', 'emergency_contact_name', 'emergency_contact_phone']);
        });
    }
};
