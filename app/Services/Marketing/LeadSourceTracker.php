<?php

namespace App\Services\Marketing;

use App\Models\MarketingLeadSource;
use App\Models\MarketingWhatsAppConversation;

/**
 * Works out where a WhatsApp conversation came from, from its first message.
 *
 * Two signals, both only read while the conversation has no source yet — so a later
 * message that happens to contain a code never rewrites how the chat began:
 *
 *  - A Meta "click to WhatsApp" ad hands over a `referral` (the ad, its headline, a
 *    click id). It is kept on the conversation as it arrived.
 *  - The message contains the sentence one of the organisation's lead sources puts
 *    ready in WhatsApp. Words may be added around it; changing the sentence itself
 *    means the source is not known.
 */
class LeadSourceTracker
{
    /**
     * @param  array<string, mixed>|null  $referral  The `referral` object from Meta's webhook, if the message carried one.
     */
    public function attribute(MarketingWhatsAppConversation $conversation, ?string $body, ?array $referral = null): void
    {
        if ($conversation->lead_source_id !== null || $conversation->referral !== null) {
            return;
        }

        if (! empty($referral)) {
            $conversation->forceFill(['referral' => $this->cleanReferral($referral)])->save();

            return;
        }

        $source = $this->sourceSaidIn((string) $body, $conversation->organization_id);

        if ($source) {
            $conversation->forceFill(['lead_source_id' => $source->id])->save();
        }
    }

    /**
     * The active source whose sentence the message contains, whole words only.
     *
     * Where one source's sentence sits inside another's, the longer one is meant.
     */
    protected function sourceSaidIn(string $body, ?int $organizationId): ?MarketingLeadSource
    {
        $said = MarketingLeadSource::messageKey($body);

        /* A chat on a number tied to no organisation has no sources to match, and must still arrive. */
        if ($said === '' || $organizationId === null) {
            return null;
        }

        return MarketingLeadSource::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->get(['id', 'message_key'])
            ->filter(fn (MarketingLeadSource $source) => (string) $source->message_key !== ''
                && str_contains(" {$said} ", " {$source->message_key} "))
            ->sortByDesc(fn (MarketingLeadSource $source) => mb_strlen((string) $source->message_key))
            ->first();
    }

    /**
     * Only the parts of Meta's referral worth keeping, and nothing the sender typed.
     *
     * @param  array<string, mixed>  $referral
     * @return array<string, string>
     */
    protected function cleanReferral(array $referral): array
    {
        return array_filter([
            'source_type' => (string) ($referral['source_type'] ?? ''),
            'source_id' => (string) ($referral['source_id'] ?? ''),
            'source_url' => (string) ($referral['source_url'] ?? ''),
            'headline' => mb_substr((string) ($referral['headline'] ?? ''), 0, 200),
            'ctwa_clid' => (string) ($referral['ctwa_clid'] ?? ''),
        ], fn ($value) => $value !== '');
    }

    /** The wa.me link that opens a chat with the source's sentence ready to send. */
    public static function link(MarketingLeadSource $source, string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        return "https://wa.me/{$digits}?text=".rawurlencode((string) $source->prefilled_message);
    }
}
