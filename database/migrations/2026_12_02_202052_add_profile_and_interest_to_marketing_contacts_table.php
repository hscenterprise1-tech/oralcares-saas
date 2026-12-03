<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A prospect is more than a name and a number: who they are, where, how to
     * reach them another way, and how far they have come. Interest is kept on
     * the contact itself so "who said yes" is one filter, not a trawl through
     * conversations.
     */
    public function up(): void
    {
        Schema::table('marketing_contacts', function (Blueprint $table) {
            $table->string('email')->nullable()->after('organization');
            $table->string('designation', 120)->nullable()->after('email');
            $table->string('contact_type', 40)->nullable()->after('designation');
            $table->string('website')->nullable()->after('contact_type');
            $table->string('address', 500)->nullable()->after('area');
            $table->string('pincode', 10)->nullable()->after('address');
            $table->string('source', 120)->nullable()->after('pincode');
            $table->text('notes')->nullable()->after('source');
            $table->string('interest_status', 20)->default('new')->after('marketing_status')->index();
            $table->timestamp('interest_changed_at')->nullable()->after('interest_status');
        });
    }

    public function down(): void
    {
        Schema::table('marketing_contacts', function (Blueprint $table) {
            $table->dropIndex(['interest_status']);
            $table->dropColumn(['email', 'designation', 'contact_type', 'website', 'address', 'pincode', 'source', 'notes', 'interest_status', 'interest_changed_at']);
        });
    }
};
