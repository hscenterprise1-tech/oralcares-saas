<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('company_two_factor_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            /* Encrypted by the model cast; never readable from a database dump. */
            $table->text('secret');
            /* Null until the user proves their app works by entering a code. */
            $table->timestamp('confirmed_at')->nullable();
            /* The last 30-second step accepted, so one code cannot be used twice. */
            $table->unsignedBigInteger('last_used_step')->nullable();
            /* SHA-256 digests of the unused recovery codes, never the codes. */
            $table->json('recovery_codes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('company_two_factor_credentials');
    }
};
