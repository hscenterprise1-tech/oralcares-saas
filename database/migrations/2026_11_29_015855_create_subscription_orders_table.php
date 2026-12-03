<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A change to a customer's contract that waits for its money: a renewal,
     * a bigger plan or an add-on is billed first and applied when paid.
     */
    public function up(): void
    {
        Schema::create('subscription_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('status', 20);
            $table->foreignId('company_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('company_package_addon_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('months')->nullable();
            /* What the customer pays a month once this is applied; null keeps the figure on the contract. */
            $table->decimal('new_monthly', 15, 2)->nullable();
            /* What this bill charges, before tax. */
            $table->decimal('amount', 15, 2)->default(0);
            $table->foreignId('company_quotation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['company_subscription_id', 'status']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_orders');
    }
};
