<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A sitting is a clinical record of its own: the doctor who did it, the materials used and what the next sitting is for
 * (the work still to do, what the patient is told, when they are due back). A treatment of several sittings is closed by
 * the doctor, not by its last sitting: the final notes, the outcome, the instructions for after, the follow-up date and
 * the doctor's sign-off are kept on the treatment for good.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('treatment_record_sittings', function (Blueprint $table) {
            $table->foreignId('doctor_id')->nullable()->after('encounter_id')->constrained('clinic_employees')->nullOnDelete();
            $table->string('materials', 300)->nullable()->after('note');
            $table->string('next_plan', 500)->nullable()->after('materials');
            $table->string('next_instructions', 500)->nullable()->after('next_plan');
            $table->date('next_visit_on')->nullable()->after('next_instructions');
        });

        Schema::table('treatment_records', function (Blueprint $table) {
            $table->foreignId('completed_by')->nullable()->after('completed_at')->constrained('clinic_employees')->nullOnDelete();
            $table->string('outcome', 20)->nullable()->after('completed_by');
            $table->text('final_notes')->nullable()->after('outcome');
            $table->text('post_instructions')->nullable()->after('final_notes');
            $table->date('follow_up_on')->nullable()->after('post_instructions');
            $table->timestamp('signed_off_at')->nullable()->after('follow_up_on');
        });
    }

    public function down(): void
    {
        Schema::table('treatment_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('completed_by');
            $table->dropColumn(['outcome', 'final_notes', 'post_instructions', 'follow_up_on', 'signed_off_at']);
        });

        Schema::table('treatment_record_sittings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('doctor_id');
            $table->dropColumn(['materials', 'next_plan', 'next_instructions', 'next_visit_on']);
        });
    }
};
