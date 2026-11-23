<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a refund or credit note needs to be accountable.
     *
     * Money coming in carried none of this, because the CRM payment it mirrors
     * already knows who recorded it. A reversal has no such source, so the row
     * itself says who made it, why, and — for a credit note, which is a tax
     * document — the serial number it was issued under.
     */
    public function up(): void
    {
        Schema::table('commercial_payments', function (Blueprint $table) {
            $table->text('reason')->nullable()->after('transaction_reference');
            $table->foreignId('recorded_by')->nullable()->after('reason')->constrained('users')->nullOnDelete();
            $table->string('document_number')->nullable()->unique()->after('receipt_number');
        });
    }

    public function down(): void
    {
        Schema::table('commercial_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropUnique(['document_number']);
            $table->dropColumn(['reason', 'document_number']);
        });
    }
};
