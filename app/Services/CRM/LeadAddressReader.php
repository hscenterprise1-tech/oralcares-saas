<?php

namespace App\Services\CRM;

use App\ActivityType;
use App\LeadStatus;
use App\Models\Lead;
use App\Models\MarketingWhatsAppConversation;
use App\Services\GeoLocationService;
use Illuminate\Support\Str;

/**
 * Reads a clinic address out of a WhatsApp reply and fills it into the deal.
 *
 * Deliberately cautious: a message only counts as an address when it carries a
 * 6-digit pincode and something that reads like a place, and only fields that
 * are still empty are filled. What a person typed is never replaced by a guess.
 */
class LeadAddressReader
{
    private const PINCODE = '/(?<!\d)([1-9]\d{2})[ \-]?(\d{3})(?!\d)/';

    private const PLACE_WORDS = '/\b(address|pin ?code|road|rd|street|nagar|colony|sector|near|opp|opposite|floor|shop|plot|marg|chowk|market|society|complex|building|bhawan|tower|plaza|lane|gali|vihar|puram|enclave|circle|hospital|clinic)\b/iu';

    public function __construct(
        protected GeoLocationService $geo,
        protected CrmSettingsService $settings,
    ) {}

    /**
     * Fill the deal behind this conversation from an inbound message. Returns whether anything was filled.
     */
    public function readReply(MarketingWhatsAppConversation $conversation, ?string $body): bool
    {
        $text = trim((string) $body);

        if (! preg_match(self::PINCODE, $text, $match)) {
            return false;
        }

        $lead = $this->leadFor($conversation);

        if (! $lead || $lead->has_complete_address || ! $this->settings->readsWhatsappAddresses($lead->organization_id)) {
            return false;
        }

        $pincode = $match[1].$match[2];
        $place = $this->geo->resolvePincode($pincode);
        $city = $place['city']['name'] ?? $place['district']['name'] ?? null;
        $state = $place['state']['name'] ?? null;

        $street = $this->street($text, array_filter([$city, $state]));
        $namesThePlace = ($city && Str::contains($text, $city, ignoreCase: true))
            || ($state && Str::contains($text, $state, ignoreCase: true));
        $looksLikeAnAddress = $namesThePlace || preg_match(self::PLACE_WORDS, $text);

        /* A six-figure number on its own is as likely to be a price as a pincode. */
        $onlyThePincode = trim((string) preg_replace(self::PINCODE, '', $text), " \t\n\r.,-:") === '';

        if (! $looksLikeAnAddress && ! ($onlyThePincode && $place)) {
            return false;
        }

        $found = array_filter([
            'address' => $onlyThePincode ? null : $street,
            'postal_code' => $pincode,
            'city' => $city,
            'state' => $state,
            'country' => $place['country']['name'] ?? null,
        ]);

        $fill = array_filter($found, fn (string $value, string $field) => blank($lead->{$field}), ARRAY_FILTER_USE_BOTH);

        /* A different city already on the deal: the pincode's state belongs to another place, so it is not mixed in. */
        $otherCity = $city && filled($lead->city) && strcasecmp(trim($lead->city), $city) !== 0;

        if ($otherCity) {
            unset($fill['state'], $fill['country']);
        }

        if ($fill === []) {
            return false;
        }

        $lead->update($fill);

        $lead->activities()->create([
            'user_id' => null,
            'type' => ActivityType::SystemUpdate,
            'description' => match (true) {
                $otherCity => "WhatsApp reply has a {$city} pincode but the deal says {$lead->city} — please check the address",
                $lead->has_complete_address => 'Address filled from the WhatsApp reply — please check it',
                default => 'Part of the address was read from the WhatsApp reply — please complete it',
            },
            'properties' => ['automation' => 'address_read', 'automated' => true, 'filled' => $fill],
        ]);

        return true;
    }

    /**
     * The reply as one address line, without the "my address is" in front of it, or the city, state and
     * pincode at the end that have fields of their own.
     *
     * @param  array<int, string>  $places
     */
    private function street(string $text, array $places): string
    {
        $line = (string) preg_replace('/\s*[\r\n]+\s*/', ', ', $text);
        $line = (string) preg_replace('/^.{0,30}?\baddress\b\s*(is|hai|he)?\s*[:\-]?\s*/iu', '', $line);
        $line = (string) preg_replace('/,(\s*,)+/', ',', $line);

        $trailing = implode('|', [
            '(?:pin ?code\s*:?\s*)?[1-9]\d{2}[ \-]?\d{3}',
            ...array_map(fn (string $place) => preg_quote($place, '/'), $places),
            'India',
        ]);
        $line = (string) preg_replace('/(?:[\s,.\-]+(?:'.$trailing.'))+[\s,.]*$/iu', '', $line);

        return Str::limit(trim($line, " \t,.-:"), 250, '');
    }

    private function leadFor(MarketingWhatsAppConversation $conversation): ?Lead
    {
        $open = Lead::withoutOrganizationScope()
            ->where('organization_id', $conversation->organization_id)
            ->whereNotIn('status', [LeadStatus::Won->value, LeadStatus::Lost->value]);

        if ($conversation->crm_lead_id) {
            return $open->find($conversation->crm_lead_id);
        }

        $digits = (string) preg_replace('/\D+/', '', (string) $conversation->normalized_phone);

        if (strlen($digits) < 10) {
            return null;
        }

        $tail = '%'.substr($digits, -10);

        /* Not every intake path stores the normalised number, so the typed one is compared too. */
        return $open->where(fn ($query) => $query->where('normalized_phone', 'like', $tail)
            ->orWhereRaw("REPLACE(REPLACE(phone, ' ', ''), '-', '') like ?", [$tail]))
            ->latest('id')
            ->first();
    }
}
