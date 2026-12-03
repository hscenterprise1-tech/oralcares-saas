<?php

namespace App\Jobs;

use App\Services\CRM\LeadAutomationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The sales managers' morning summary; Mondays add the week before.
 */
class SendManagerDigestJob implements ShouldQueue
{
    use Queueable;

    public function handle(LeadAutomationService $automation): void
    {
        $automation->sendManagerDigest();
    }
}
