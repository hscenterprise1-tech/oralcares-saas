<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How much of the medicine is to be given ("10 tablets", "1 bottle"), printed on the prescription.
        Schema::table('prescription_items', function (Blueprint $table) {
            $table->string('quantity', 40)->nullable()->after('duration');
        });

        // An image's own record: when it was taken (not when it was filed), what kind of X-ray it is, and the doctors' remarks.
        // Remarks are a list of dated entries, each with its author: a correction is a new entry, nothing is overwritten.
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->date('taken_on')->nullable();
            $table->string('image_kind', 20)->nullable();
            $table->json('remarks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attached_documents', function (Blueprint $table) {
            $table->dropColumn(['taken_on', 'image_kind', 'remarks']);
        });

        Schema::table('prescription_items', function (Blueprint $table) {
            $table->dropColumn('quantity');
        });
    }
};
