<?php

namespace App\Models;

use App\Services\Communication\PatientMessaging;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    protected $fillable = [
        'clinic_id',
        'branch_id',
        'recipient_type',
        'recipient_id',
        'channel',
        'priority',
        'status',
        'notification_template_id',
        'metadata',
        'scheduled_at',
        'sent_at',
        'failed_reason',
        'retry_count',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'notification_template_id');
    }

    /**
     * A record an older release marked as sent on a channel that carried nothing, SMS among them. Only WhatsApp reaches a
     * patient, so it is kept as history and never shown as sent.
     */
    public function wasNeverSent(): bool
    {
        return $this->channel !== PatientMessaging::CHANNEL && in_array($this->status, ['sent', 'delivered', 'read'], true);
    }

    /** What a message list says happened: what WhatsApp never attempted was skipped, not failed. */
    public function shownStatus(?ClinicWhatsAppMessage $delivery): string
    {
        return $this->wasNeverSent() || $delivery?->status === ClinicWhatsAppMessage::SKIPPED ? NotificationService::SKIPPED : (string) $this->status;
    }

    public function recipient()
    {
        return $this->morphTo();
    }
}
