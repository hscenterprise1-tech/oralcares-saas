<?php

namespace App\Jobs;

use App\Services\CRM\LeadAutomationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pushes owners and managers, and keeps a follow-up task on the list, while a new lead has still not been spoken to.
 */
class ChaseUncontactedLeadsJob implements ShouldQueue
{
    use Queueable;

    public function handle(LeadAutomationService $automation): void
    {
        $automation->chaseUncontacted();
    }
}
