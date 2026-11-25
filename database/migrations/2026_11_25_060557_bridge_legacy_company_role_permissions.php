<?php

use App\Support\LegacyPermissionBridge;
use Illuminate\Database\Migrations\Migration;

/**
 * Let roles built from the dotted permission keys use the portal they were made for.
 *
 * CEO, Finance Manager, Support Manager, Operations Manager and HR Manager hold
 * keys such as `finance.view` and `support.view`; the navigation and routes ask
 * for `view-finance` and `view-support`, so those roles saw an empty menu and
 * were refused by every page. This grants each role the read-only `view-*`
 * names its legacy keys stand for (see LegacyPermissionBridge::MAP).
 *
 * It only ever ADDS, and only view permissions. No role loses anything and no
 * user is touched, so it is safe on a database where nobody has these roles and
 * a no-op on a fresh one.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(LegacyPermissionBridge::class)->applyToAll();
    }

    /**
     * Not reversible by design: the bridge cannot tell which `view-*` grants it
     * added from ones an administrator made by hand, and removing the latter
     * would take access away.
     */
    public function down(): void {}
};
