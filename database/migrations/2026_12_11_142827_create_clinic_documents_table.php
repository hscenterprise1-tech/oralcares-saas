<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The clinic's own papers: licences, agreements, blank forms. Patient and staff files have their own tables. */
    public function up(): void
    {
        Schema::create('clinic_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('category', 20);
            $table->string('file_path');
            $table->string('file_name');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->default(0);
            $table->string('file_sha256', 64)->nullable();
            $table->date('expires_on')->nullable();
            $table->boolean('staff_visible')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['clinic_id', 'category']);
            $table->index(['clinic_id', 'expires_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_documents');
    }
};
