<?php

namespace App\Jobs;

use App\Models\Lead;
use App\Services\CRM\LeadAutomationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Acknowledges a brand-new enquiry on WhatsApp.
 *
 * Queued rather than sent inside the request that created the lead: the visitor
 * who filled in a form should not wait on, or fail because of, a message to
 * somebody else.
 */
class SendLeadWelcomeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $leadId) {}

    public function handle(LeadAutomationService $automation): void
    {
        $lead = Lead::query()->with('assignedUser:id,name')->find($this->leadId);

        if ($lead) {
            $automation->welcome($lead);
        }
    }
}
