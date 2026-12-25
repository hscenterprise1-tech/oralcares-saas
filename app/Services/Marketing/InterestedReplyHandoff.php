<?php

namespace App\Services\Marketing;

use App\Models\Lead;
use App\Models\MarketingWhatsAppConversation;
use App\Models\User;
use App\Services\Security\SecurityAudit;

/**
 * A plain "yes" on WhatsApp is somebody asking to be sold to, so the deal is opened without waiting for a person to
 * open the chat and press "Hand over to CRM".
 *
 * The same lead service does the work as the button, so a chat that already has a live deal gets no second one and the
 * duplicate check still runs. The deal is opened to whoever has the chat, or else to the marketing lead owner chosen in settings (the CEO until
 * someone is chosen) — the same person the "Interested creates a lead" recipe hands it to. Switched off with CRM_AUTO_DEAL_ON_INTEREST=false.
 */
class InterestedReplyHandoff
{
    public function __construct(
        protected WhatsAppLeadService $leads,
        protected MarketingSettingsService $settings,
        protected SecurityAudit $audit,
    ) {}

    public function handle(?MarketingWhatsAppConversation $conversation, ?string $outcome): ?Lead
    {
        if (! $conversation || $outcome !== MarketingInterestService::INTERESTED || ! config('crm.auto_deal_on_interest', true)) {
            return null;
        }

        $existing = $this->leads->findLeadForConversation($conversation);

        if ($existing && ! in_array($existing->status->value ?? $existing->status, ['won', 'lost'], true)) {
            return null;
        }

        $ownerId = $this->settings->leadOwnerId($conversation->organization_id);
        $actor = $ownerId ? User::find($ownerId) : null;

        if (! $actor) {
            return null;
        }

        $lead = $this->leads->createLeadFromConversation($conversation, ['assigned_user_id' => $conversation->assigned_user_id ?? $actor->id], $actor);

        $this->audit->record('marketing.handoff_lead_auto_created', $lead, ['conversation_id' => $conversation->id, 'lead_id' => $lead->id], ['actor_user_id' => $actor->id]);

        return $lead;
    }
}
