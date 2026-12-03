<?php

namespace App\Jobs;

use App\Services\CRM\LeadAutomationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Reminds the client, and gives the owner a task, when a sent quotation has had no answer for a few days.
 */
class NudgeUnansweredQuotationsJob implements ShouldQueue
{
    use Queueable;

    public function handle(LeadAutomationService $automation): void
    {
        $automation->nudgeQuotations();
    }
}
