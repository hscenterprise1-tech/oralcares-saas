<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Which patients of a clinic are one family. One row per pair, read from both sides. */
    public function up(): void
    {
        Schema::create('patient_family_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('relative_patient_id')->constrained('patients')->cascadeOnDelete();
            // What the relative is to the patient.
            $table->string('relation', 10);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['patient_id', 'relative_patient_id']);
            $table->index(['clinic_id', 'relative_patient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_family_links');
    }
};
