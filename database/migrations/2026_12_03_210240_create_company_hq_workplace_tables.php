<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a company keeps about its own people beyond pay and leave: their papers,
 * the equipment they hold, notices to everyone, joining and exit checklists,
 * and the people being hired.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_employee_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('company_employees')->cascadeOnDelete();
            $table->string('title');
            $table->string('category', 40);
            $table->string('file_path');
            $table->string('file_name');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->date('expires_on')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('company_assets', function (Blueprint $table) {
            $table->id();
            $table->string('asset_code')->unique();
            $table->string('name');
            $table->string('category', 40);
            $table->string('serial_number')->nullable();
            $table->date('purchased_on')->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->string('status', 20)->default('available')->index();
            $table->foreignId('employee_id')->nullable()->constrained('company_employees')->nullOnDelete();
            $table->date('assigned_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('company_asset_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('company_assets')->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('company_employees')->nullOnDelete();
            $table->string('action', 30);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('company_announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->boolean('pinned')->default(false);
            $table->date('expires_on')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('company_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('company_employees')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('title');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'kind']);
        });

        Schema::create('company_job_openings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('department_id')->nullable()->constrained('company_departments')->nullOnDelete();
            $table->unsignedSmallInteger('positions')->default(1);
            $table->string('status', 10)->default('open')->index();
            $table->string('description', 2000)->nullable();
            $table->timestamps();
        });

        Schema::create('company_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_opening_id')->constrained('company_job_openings')->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('stage', 20)->default('applied')->index();
            $table->date('next_step_on')->nullable();
            $table->string('notes', 2000)->nullable();
            $table->timestamps();
        });

        Schema::table('company_expenses', function (Blueprint $table) {
            $table->string('receipt_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_expenses', function (Blueprint $table) {
            $table->dropColumn('receipt_path');
        });

        Schema::dropIfExists('company_candidates');
        Schema::dropIfExists('company_job_openings');
        Schema::dropIfExists('company_checklist_items');
        Schema::dropIfExists('company_announcements');
        Schema::dropIfExists('company_asset_events');
        Schema::dropIfExists('company_assets');
        Schema::dropIfExists('company_employee_documents');
    }
};
