<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * One name for a lead typed in by hand.
     *
     * Two spellings, `manual` and `manual_entry`, had both been written. Only
     * `manual_entry` is in the list a person chooses from, so the other rows
     * showed up in reports as a source nobody could pick. Moving them over keeps
     * every lead and loses nothing but the duplicate label.
     */
    public function up(): void
    {
        DB::table('leads')->where('source', 'manual')->update(['source' => 'manual_entry']);
    }

    public function down(): void
    {
        /* Which rows were `manual` is not recorded, and `manual_entry` is the valid name, so there is nothing to put back. */
    }
};
