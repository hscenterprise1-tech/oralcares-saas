<?php

namespace App\Services\CRM;

use App\LeadStatus;
use App\Models\Lead;
use App\Models\User;
use App\Services\LeadWorkspaceService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Moves a deal forward by itself when the evidence for the next stage exists.
 *
 * Demo, trial and quotation already move the stage as they are created. This
 * covers the two moves that used to wait for somebody to press a button:
 *
 *   New → Contacted   the first call, WhatsApp, email, meeting or note
 *   Closing → Won     an approved quotation settled in full
 *
 * It only ever goes forward, never touches a closed deal, and never throws —
 * a failure to advance must not undo the call that was logged or the payment
 * that was recorded. Whoever acts is the person who caused the move, so the
 * history reads "moved by Karan", not "moved by the system".
 */
class DealAutopilot
{
    /** Stages a deal can be won from: a quotation exists and is being worked. */
    private const CLOSING = [
        LeadStatus::Negotiation,
        LeadStatus::QuotationSent,
        LeadStatus::QuotationApproved,
        LeadStatus::PaymentReceived,
    ];

    public function __construct(
        private readonly DealStageService $stages,
        private readonly LeadWorkspaceService $workspace,
    ) {}

    /**
     * Advance the deal as far as its evidence allows.
     */
    public function advance(Lead $lead, ?User $actor = null): void
    {
        try {
            $lead->refresh();
            $status = $lead->status instanceof LeadStatus ? $lead->status : LeadStatus::tryFrom((string) $lead->status);
            $actor ??= auth()->user() ?? $lead->assignedUser;

            if ($status === null || $actor === null || in_array($status, [LeadStatus::Won, LeadStatus::Lost], true)) {
                return;
            }

            if (in_array($status, [LeadStatus::New, LeadStatus::Assigned], true)
                && $this->stages->requirementMet($lead, 'contacted')) {
                $this->workspace->transitionStage($lead, LeadStatus::Contacted->value, $actor, 'Contacted — a conversation was logged.');

                return;
            }

            if (in_array($status, self::CLOSING, true) && $this->stages->requirementMet($lead, 'won')) {
                $this->workspace->transitionStage($lead, LeadStatus::Won->value, $actor, 'Won — the quotation was settled in full.');
            }
        } catch (Throwable $e) {
            Log::warning('Deal autopilot could not advance a deal.', ['lead_id' => $lead->id, 'exception' => $e->getMessage()]);
        }
    }
}
