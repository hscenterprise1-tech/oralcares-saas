<?php

namespace App\Services\Marketing;

use App\Models\MarketingContact;

/**
 * How far a prospect has come, kept on the contact so "who said yes" is one
 * filter. The statuses only ever move for a reason that is recorded on a
 * message or a deal, and a contact who has become a deal is never pulled back.
 */
class MarketingInterestService
{
    public const NEW = 'new';

    public const CONTACTED = 'contacted';

    public const INTERESTED = 'interested';

    public const NOT_INTERESTED = 'not_interested';

    public const CONVERTED = 'converted';

    public const ALL = [self::NEW, self::CONTACTED, self::INTERESTED, self::NOT_INTERESTED, self::CONVERTED];

    /** A first message went out to someone we had not yet contacted. */
    public function markContacted(?MarketingContact $contact): void
    {
        if ($contact && $contact->interest_status === self::NEW) {
            $this->set($contact, self::CONTACTED);
        }
    }

    /** A deal now exists for this contact. */
    public function markConverted(?MarketingContact $contact): void
    {
        if ($contact && $contact->interest_status !== self::CONVERTED) {
            $this->set($contact, self::CONVERTED);
        }
    }

    /**
     * Read a reply: a tapped quick-reply button, or what they typed.
     *
     * Only a plain yes or plain no moves the status. A long message is left for
     * a person to read — guessing at its meaning would put words in a prospect's
     * mouth, and a wrong "not interested" stops them being followed up.
     */
    public function recordReply(?MarketingContact $contact, ?string $buttonTitle, ?string $text): ?string
    {
        if (! $contact || $contact->interest_status === self::CONVERTED) {
            return null;
        }

        $outcome = $this->classify($buttonTitle ?: $text, $contact->organization_id);

        if ($outcome === null) {
            return null;
        }

        if ($contact->interest_status !== $outcome) {
            $this->set($contact, $outcome);
        }

        return $outcome;
    }

    /**
     * Whether the reply is a plain yes or no. The built-in words always apply;
     * the organisation's own words (set in Marketing Settings) are added on top.
     */
    public function classify(?string $reply, ?int $organizationId = null): ?string
    {
        $reply = mb_strtolower(trim((string) $reply));

        if ($reply === '' || mb_strlen($reply) > 60) {
            return null;
        }

        $own = $organizationId ? $this->ownKeywords($organizationId) : ['no' => [], 'yes' => []];

        if ($this->containsWord($reply, $own['no'])) {
            return self::NOT_INTERESTED;
        }

        if ($this->containsWord($reply, $own['yes'])
            && ! preg_match('/\b(not interested|nahi|nahin|no thanks)\b/u', $reply)) {
            return self::INTERESTED;
        }

        if (preg_match('/\b(not interested|no thanks|no thank you|not now|nahi|nahin|nope|don\'?t want|dont want|remove me)\b/u', $reply)
            || preg_match('/^(no|na|nah|n)\W*$/u', $reply)) {
            return self::NOT_INTERESTED;
        }

        if (preg_match('/\b(interested|yes|yeah|yep|haan|han|haa|ha|ok|okay|sure|demo|call me|more info|details|tell me more|book)\b/u', $reply)) {
            return self::INTERESTED;
        }

        return null;
    }

    /**
     * @return array{yes: list<string>, no: list<string>}
     */
    protected function ownKeywords(int $organizationId): array
    {
        $settings = app(MarketingSettingsService::class)->getSettings($organizationId);

        return [
            'yes' => array_values(array_filter((array) $settings->interested_keywords)),
            'no' => array_values(array_filter((array) $settings->not_interested_keywords)),
        ];
    }

    /**
     * @param  list<string>  $words
     */
    protected function containsWord(string $reply, array $words): bool
    {
        foreach ($words as $word) {
            $word = mb_strtolower(trim($word));

            if ($word !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/u', $reply)) {
                return true;
            }
        }

        return false;
    }

    protected function set(MarketingContact $contact, string $status): void
    {
        $contact->forceFill(['interest_status' => $status, 'interest_changed_at' => now()])->saveQuietly();
    }
}
