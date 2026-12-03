<?php

namespace App\Jobs;

use App\Services\CRM\LeadAutomationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Closes early-stage leads that have gone silent (when switched on) and gives every lost deal a date to try again.
 */
class TidyColdLeadsJob implements ShouldQueue
{
    use Queueable;

    public function handle(LeadAutomationService $automation): void
    {
        $automation->tidyColdLeads();
    }
}
