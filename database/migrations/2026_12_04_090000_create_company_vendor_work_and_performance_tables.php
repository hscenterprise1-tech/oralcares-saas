<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('contact_name', 120)->nullable();
            $table->string('email', 180)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('company_recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->nullable()->constrained('company_vendors')->nullOnDelete();
            $table->string('description');
            $table->string('category', 30);
            $table->decimal('amount', 10, 2);
            $table->decimal('tax_amount', 10, 2)->default(0);
            $table->string('frequency', 12);
            $table->date('next_due_on');
            $table->unsignedTinyInteger('anchor_day');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::table('company_expenses', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->constrained('company_vendors')->nullOnDelete();
            $table->decimal('tax_amount', 10, 2)->default(0);
        });

        Schema::create('company_support_replies', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('title', 150);
            $table->string('category', 60)->nullable();
            $table->text('body');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('company_work_items', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('notes', 2000)->nullable();
            $table->foreignId('assignee_id')->constrained('company_employees')->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('priority', 10)->default('normal');
            $table->date('due_on')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('company_employees')->cascadeOnDelete();
            $table->string('title', 200);
            $table->date('due_on')->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('company_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('company_employees')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->string('period', 60);
            $table->unsignedTinyInteger('rating');
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->timestamp('shared_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_reviews');
        Schema::dropIfExists('company_goals');
        Schema::dropIfExists('company_work_items');
        Schema::dropIfExists('company_support_replies');
        Schema::table('company_expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vendor_id');
            $table->dropColumn('tax_amount');
        });
        Schema::dropIfExists('company_recurring_expenses');
        Schema::dropIfExists('company_vendors');
    }
};
