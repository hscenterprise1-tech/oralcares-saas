<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Money the clinic paid a supplier. What is still owed is worked out as the
     * goods received from them less these, never stored.
     */
    public function up(): void
    {
        Schema::create('inventory_vendor_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('inventory_vendors')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->string('payment_method', 20);
            $table->string('note', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['clinic_id', 'vendor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_vendor_payments');
    }
};
