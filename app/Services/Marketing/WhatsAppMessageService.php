<?php

namespace App\Services\Marketing;

use App\Jobs\StoreWhatsAppMediaJob;
use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppMessage;
use App\Models\MarketingWhatsAppTemplate;
use Illuminate\Http\UploadedFile;

class WhatsAppMessageService
{
    public function __construct(
        protected WhatsAppManager $whatsappManager,
        protected WhatsAppConversationService $conversationService
    ) {}

    /**
     * Send single outbound reply / message.
     */
    public function sendOutboundMessage(MarketingWhatsAppAccount $account, string $recipientPhone, string $messageBody): array
    {
        $conversation = $this->conversationService->resolveConversation($account, $recipientPhone);
        $provider = $this->whatsappManager->driver($account->provider);

        $result = $provider->sendMessage($account, $recipientPhone, $messageBody);

        if (! $result['success']) {
            return $result;
        }

        $message = MarketingWhatsAppMessage::create([
            'organization_id' => $account->organization_id,
            'whatsapp_account_id' => $account->id,
            'conversation_id' => $conversation->id,
            'contact_id' => $conversation->contact_id,
            'provider_message_id' => $result['provider_message_id'],
            'direction' => 'outbound',
            'message_type' => 'text',
            'body' => $messageBody,
            'status' => 'sent',
            'sent_at' => now(),
            'payload' => $result['payload'] ?? null,
        ]);

        $conversation->update([
            'last_message_at' => now(),
            'last_outbound_at' => now(),
        ]);

        return [
            'success' => true,
            'message' => $message,
        ];
    }

    /**
     * Send an image or a document, with an optional caption.
     *
     * A copy is kept so the inbox can show what was sent.
     */
    public function sendOutboundMedia(MarketingWhatsAppAccount $account, string $recipientPhone, UploadedFile $file, ?string $caption = null): array
    {
        $conversation = $this->conversationService->resolveConversation($account, $recipientPhone);
        $provider = $this->whatsappManager->driver($account->provider);

        $mimeType = (string) $file->getMimeType();
        $filename = $file->getClientOriginalName();

        $result = $provider->sendMedia($account, $recipientPhone, $file->getRealPath(), $mimeType, $filename, $caption);

        if (! $result['success']) {
            return $result;
        }

        $kind = str_starts_with($mimeType, 'image/') ? 'image' : 'document';

        $message = MarketingWhatsAppMessage::create([
            'organization_id' => $account->organization_id,
            'whatsapp_account_id' => $account->id,
            'conversation_id' => $conversation->id,
            'contact_id' => $conversation->contact_id,
            'provider_message_id' => $result['provider_message_id'],
            'direction' => 'outbound',
            'message_type' => $kind,
            'body' => $caption ?? '',
            'status' => 'sent',
            'sent_at' => now(),
            'payload' => $result['payload'] ?? [],
        ]);

        $path = $file->storeAs("whatsapp-media/{$account->organization_id}", $message->id.'.'.($file->guessExtension() ?: 'bin'), 'local');
        $message->update(['payload' => array_merge($message->payload ?? [], [
            'stored_media' => ['path' => $path, 'mime_type' => $mimeType, 'filename' => $filename],
        ])]);

        $conversation->update([
            'last_message_at' => now(),
            'last_outbound_at' => now(),
        ]);

        return ['success' => true, 'message' => $message];
    }

    /**
     * Send an approved WhatsApp template message (required for business-initiated sends).
     *
     * @param  array<int, array<string, mixed>>  $components
     */
    public function sendOutboundTemplateMessage(
        MarketingWhatsAppAccount $account,
        string $recipientPhone,
        string $templateName,
        string $language,
        array $components,
        string $idempotencyKey
    ): array {
        // Idempotency guard: if this exact automation step already sent, don't send twice.
        $existing = MarketingWhatsAppMessage::where('whatsapp_account_id', $account->id)
            ->whereJsonContains('payload->idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return ['success' => true, 'message' => $existing, 'message_id' => $existing->id];
        }

        $conversation = $this->conversationService->resolveConversation($account, $recipientPhone);
        $provider = $this->whatsappManager->driver($account->provider);

        $result = $provider->sendTemplateMessage($account, $recipientPhone, $templateName, $language, $components);

        if (! $result['success']) {
            return $result;
        }

        $renderedBody = collect($components)
            ->firstWhere('type', 'body')['parameters'] ?? [];
        $parameters = collect($renderedBody)->pluck('text')->values()->all();

        /*
         * What the customer actually read, not the list of values that filled it.
         * The log is only useful if "what did we send them" is answered in the
         * words they received, so the approved template's text is put together
         * with this contact's values.
         */
        $template = MarketingWhatsAppTemplate::query()
            ->where('whatsapp_account_id', $account->id)
            ->where('name', $templateName)
            ->where('language', $language)
            ->first();

        $bodyPreview = $template?->body
            ? preg_replace_callback('/\{\{\s*(\d+)\s*\}\}/', fn ($m) => $parameters[(int) $m[1] - 1] ?? $m[0], $template->body)
            : (implode(' · ', $parameters) ?: "Template: {$templateName}");

        $message = MarketingWhatsAppMessage::create([
            'organization_id' => $account->organization_id,
            'whatsapp_account_id' => $account->id,
            'conversation_id' => $conversation->id,
            'contact_id' => $conversation->contact_id,
            'provider_message_id' => $result['provider_message_id'],
            'direction' => 'outbound',
            'message_type' => 'template',
            'template_name' => $templateName,
            'body' => $bodyPreview,
            'status' => 'sent',
            'sent_at' => now(),
            'payload' => array_merge($result['payload'] ?? [], [
                'template_name' => $templateName,
                'idempotency_key' => $idempotencyKey,
            ]),
        ]);

        $conversation->update([
            'last_message_at' => now(),
            'last_outbound_at' => now(),
        ]);

        app(MarketingInterestService::class)->markContacted($conversation->contact);

        return [
            'success' => true,
            'message' => $message,
            'message_id' => $message->id,
        ];
    }

    /**
     * Store incoming inbound message from webhook payload.
     */
    public function storeInboundMessage(MarketingWhatsAppAccount $account, array $event): MarketingWhatsAppMessage
    {
        $phone = $event['phone'] ?? '';
        $conversation = $this->conversationService->resolveConversation($account, $phone);

        // Composite lookup for provider message ID per account (Correction #4)
        $message = MarketingWhatsAppMessage::updateOrCreate(
            [
                'whatsapp_account_id' => $account->id,
                'provider_message_id' => $event['provider_message_id'],
            ],
            [
                'organization_id' => $account->organization_id,
                'conversation_id' => $conversation->id,
                'contact_id' => $conversation->contact_id,
                'direction' => 'inbound',
                'message_type' => $event['message_type'] ?? 'text',
                'body' => $event['body'] ?? '',
                'status' => 'received', // Inbound status (Correction #3)
                'sent_at' => now(),
                'payload' => $event['raw'] ?? null,
            ]
        );

        if (! empty($event['media']['id']) && empty($message->payload['stored_media']['path'])) {
            StoreWhatsAppMediaJob::dispatch($message->id);
        }

        $conversation->increment('unread_count');
        $conversation->update([
            'last_message_at' => now(),
            'last_inbound_at' => now(),
            /* A customer writing again reopens a conversation somebody closed. */
            'status' => 'open',
        ]);

        /* Where did this chat come from — a click-to-WhatsApp ad, or a tracking code in the first message? */
        app(LeadSourceTracker::class)->attribute($conversation, $event['body'] ?? null, $event['referral'] ?? null);

        return $message;
    }

    /**
     * Update outbound message status adhering to strict state machine rules (Correction #3).
     * Flow: queued -> sent -> delivered -> read OR sent/delivered -> failed. Cannot transition to failed after read!
     */
    public function updateMessageStatus(MarketingWhatsAppAccount $account, string $providerMsgId, string $status, ?string $failureReason = null): bool
    {
        // Composite lookup by account & provider message ID (Correction #4)
        $message = MarketingWhatsAppMessage::where('whatsapp_account_id', $account->id)
            ->where('provider_message_id', $providerMsgId)
            ->first();

        if (! $message) {
            return false;
        }

        // State Machine Rule: Disallow transitioning to 'failed' if already marked 'read'
        if ($status === 'failed' && $message->status === 'read') {
            return false;
        }

        $updates = ['status' => $status];
        if ($status === 'delivered') {
            $updates['delivered_at'] = now();
        } elseif ($status === 'read') {
            $updates['read_at'] = now();
        } elseif ($status === 'failed') {
            $updates['failed_at'] = now();
            $updates['failure_reason'] = $failureReason ?? 'Failed to deliver';
        }

        $message->update($updates);

        return true;
    }
}
