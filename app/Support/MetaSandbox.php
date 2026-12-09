<?php

namespace App\Support;

/**
 * Whether the Meta providers may answer for themselves instead of calling Meta.
 *
 * The sandbox reports "sent", "approved" and "connected" without any of it being true, so it takes
 * both an explicit switch (`META_SANDBOX=true`) and a development or test environment. Staging and
 * production always talk to Meta, whatever the switch says.
 */
class MetaSandbox
{
    public static function enabled(): bool
    {
        return (bool) config('services.meta_sandbox') && app()->environment(['local', 'testing']);
    }
}
