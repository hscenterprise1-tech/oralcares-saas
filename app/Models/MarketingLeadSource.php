<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place the organisation advertises, with the sentence its link puts ready in WhatsApp.
 */
class MarketingLeadSource extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'name',
        'channel',
        'whatsapp_account_id',
        'prefilled_message',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        /* Derived, so it can never describe a sentence the source no longer sends. */
        static::saving(fn (self $source) => $source->message_key = self::messageKey((string) $source->prefilled_message));
    }

    /**
     * A message reduced to its words: lower case, no punctuation or emoji, single spaces.
     *
     * What a visitor sends rarely matches to the character — a keyboard changes a
     * comma or a capital — but the words are the same.
     */
    public static function messageKey(string $message): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower($message)));
    }

    /** The channels a source can stand for; the value becomes the lead's `source`. */
    public const CHANNELS = [
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'google_ads' => 'Google ads',
        'poster' => 'Poster or QR code',
        'website' => 'Website',
        'referral' => 'Referral',
        'other' => 'Other',
    ];

    public function whatsappAccount(): BelongsTo
    {
        return $this->belongsTo(MarketingWhatsAppAccount::class, 'whatsapp_account_id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(MarketingWhatsAppConversation::class, 'lead_source_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'marketing_lead_source_id');
    }
}
