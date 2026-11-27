<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ready-made replies for the inbox.
     *
     * A rep answers the same dozen questions all day — opening hours, pricing, "send me
     * the demo link". Each is a saved reply with a short title, a body, and the
     * variables it can fill in ({{name}}, {{rep}}). `user_id` null means the whole team
     * shares it; otherwise it is that person's own.
     */
    public function up(): void
    {
        Schema::create('marketing_canned_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 80);
            $table->text('body');
            $table->unsignedInteger('uses')->default(0);
            $table->timestamps();

            $table->index(['organization_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_canned_replies');
    }
};
