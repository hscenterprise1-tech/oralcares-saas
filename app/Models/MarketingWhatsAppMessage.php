<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketingWhatsAppMessage extends Model
{
    use HasFactory;

    protected $table = 'marketing_whatsapp_messages';

    protected $fillable = [
        'organization_id',
        'whatsapp_account_id',
        'conversation_id',
        'contact_id',
        'provider_message_id',
        'direction',
        'message_type',
        'body',
        'template_name',
        'status',
        'sent_at',
        'delivered_at',
        'read_at',
        'failed_at',
        'failure_reason',
        'payload',
    ];

    protected $appends = ['media'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /**
     * The attachment on this message, shaped for the inbox, or null for plain text.
     *
     * `available` is false while an inbound file is still being fetched.
     *
     * @return array{kind: string, filename: string|null, mime_type: string|null, available: bool, url: string|null}|null
     */
    public function getMediaAttribute(): ?array
    {
        if (! in_array($this->message_type, ['image', 'document', 'audio', 'video', 'sticker'], true)) {
            return null;
        }

        $payload = $this->payload ?? [];
        $stored = $payload['stored_media'] ?? null;
        $available = ! empty($stored['path']);

        return [
            'kind' => $this->message_type,
            'filename' => $stored['filename'] ?? ($payload[$this->message_type]['filename'] ?? null),
            'mime_type' => $stored['mime_type'] ?? ($payload[$this->message_type]['mime_type'] ?? null),
            'available' => $available,
            'url' => $available
                ? route('company.marketing.conversations.media', [$this->conversation_id, $this->id])
                : null,
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(MarketingWhatsAppConversation::class, 'conversation_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(MarketingContact::class, 'contact_id');
    }

    public function whatsappAccount(): BelongsTo
    {
        return $this->belongsTo(MarketingWhatsAppAccount::class, 'whatsapp_account_id');
    }
}
