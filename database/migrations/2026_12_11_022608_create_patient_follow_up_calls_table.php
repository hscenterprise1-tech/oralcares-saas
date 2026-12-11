<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Each call the desk made about a follow-up, and how it went. */
    public function up(): void
    {
        Schema::create('patient_follow_up_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('follow_up_id')->constrained('patient_follow_ups')->cascadeOnDelete();
            $table->string('outcome', 16);
            $table->string('note', 300)->nullable();
            $table->foreignId('called_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_follow_up_calls');
    }
};
