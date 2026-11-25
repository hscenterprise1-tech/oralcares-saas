<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A private note a team member leaves on a conversation. Never sent to the customer.
 */
class MarketingWhatsAppConversationNote extends Model
{
    protected $table = 'marketing_whatsapp_conversation_notes';

    protected $fillable = ['conversation_id', 'user_id', 'body'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
