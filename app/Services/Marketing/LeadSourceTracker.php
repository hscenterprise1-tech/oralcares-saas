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
 *  - A tracking code in the text ("… #IG24") matches one of the organisation's lead
 *    sources, whose link put the code there.
 */
class LeadSourceTracker
{
    /** A code is a hash followed by letters and digits, found anywhere in the message. */
    private const CODE_PATTERN = '/#([A-Za-z0-9]{3,16})\b/';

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

        if ($body === null || ! preg_match_all(self::CODE_PATTERN, $body, $matches)) {
            return;
        }

        $source = MarketingLeadSource::query()
            ->where('organization_id', $conversation->organization_id)
            ->where('is_active', true)
            ->whereIn('code', array_map('strtoupper', $matches[1]))
            ->first();

        if ($source) {
            $conversation->forceFill(['lead_source_id' => $source->id])->save();
        }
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

    /** The wa.me link that opens a chat with the source's code already in the message. */
    public static function link(MarketingLeadSource $source, string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        $text = trim(($source->prefilled_message ?: 'Hi').' #'.$source->code);

        return "https://wa.me/{$digits}?text=".rawurlencode($text);
    }
}
