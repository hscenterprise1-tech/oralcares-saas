<?php

namespace App\Jobs;

use App\Services\CRM\LeadAutomationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The daily pass over old deals: closes early-stage leads that have gone silent (when switched on),
 * gives every lost deal a date to try again, and tells owners about close dates that have passed.
 */
class TidyColdLeadsJob implements ShouldQueue
{
    use Queueable;

    public function handle(LeadAutomationService $automation): void
    {
        $automation->tidyColdLeads();
        $automation->flagPassedCloseDates();
    }
}
