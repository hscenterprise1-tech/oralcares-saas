<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visit fees (registration, consultation by visit kind, emergency) as
 * immutable versions. A row is closed by setting `effective_to`, never
 * edited or deleted. `branch_id` and `doctor_id` (a clinic employee) narrow
 * the scope; both null is the clinic-wide fee. Enabled with amount 0 is a
 * free fee; disabled is not charged; no row is "not set". Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_fee_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('doctor_id')->nullable();
            $table->string('fee_key', 40);
            $table->boolean('is_enabled')->default(true);
            $table->decimal('amount', 12, 2);
            $table->timestamp('effective_from');
            $table->timestamp('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign(['branch_id', 'clinic_id'], 'cfv_branch_same_clinic_fk')->references(['id', 'clinic_id'])->on('branches')->restrictOnDelete();
            $table->index(['clinic_id', 'fee_key', 'branch_id', 'doctor_id', 'effective_from'], 'cfv_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_fee_versions');
    }
};
