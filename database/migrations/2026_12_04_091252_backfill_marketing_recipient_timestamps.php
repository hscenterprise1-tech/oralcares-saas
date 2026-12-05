<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A message that was answered was read, and one that was read was delivered.
     * WhatsApp does not always report each step, so older rows carry a status
     * whose earlier timestamps were never written, and the screens that count
     * timestamps disagreed with the ones that count statuses.
     */
    public function up(): void
    {
        $recipients = fn () => DB::table('marketing_campaign_recipients');

        $recipients()->where('status', 'replied')->whereNull('replied_at')
            ->update(['replied_at' => DB::raw('updated_at')]);

        $recipients()->whereIn('status', ['read', 'replied'])->whereNull('read_at')
            ->update(['read_at' => DB::raw('COALESCE(replied_at, updated_at)')]);

        $recipients()->whereIn('status', ['delivered', 'read', 'replied'])->whereNull('delivered_at')
            ->update(['delivered_at' => DB::raw('COALESCE(read_at, updated_at)')]);
    }

    /** The filled-in times cannot be told apart from reported ones, so they stay. */
    public function down(): void {}
};
