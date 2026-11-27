<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place the organisation advertises, with a short code that travels in the first WhatsApp message.
 */
class MarketingLeadSource extends Model
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'name',
        'channel',
        'code',
        'whatsapp_account_id',
        'prefilled_message',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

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
