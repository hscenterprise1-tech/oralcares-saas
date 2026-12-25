<?php

namespace App\Services;

use App\Events\NotificationFailed;
use App\Events\NotificationQueued;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicWhatsAppMessage;
use App\Models\Notification;
use App\Models\NotificationTemplate;
use App\Services\Communication\PatientMessageEligibility;
use App\Services\Communication\PatientMessaging;
use App\Services\WhatsApp\ClinicWhatsApp;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class NotificationService
{
    /**
     * Not sent, and never will be on its own: no provider carries the
     * channel, or the patient may not be contacted (`failed_reason` says which).
     */
    public const SKIPPED = 'skipped';

    public const NO_PROVIDER_REASON = 'No provider is connected for this channel, so nothing was sent.';

    public const WHATSAPP_OFF_REASON = 'WhatsApp is off for this message.';

    public function __construct(
        protected CommunicationPreferenceService $prefService,
        protected TemplateService $templateService
    ) {}

    /**
     * Queue a new notification.
     */
    public function queueNotification(
        Clinic $clinic,
        ?Branch $branch,
        string $recipientType,
        int $recipientId,
        string $channel,
        string $priority,
        NotificationTemplate $template,
        array $placeholders,
        ?string $scheduledAt = null
    ): Notification {
        // SMS is not part of the pilot: no message is ever queued for it, patient or not.
        if ($channel === 'sms') {
            throw new InvalidArgumentException('SMS is not used: patient messages go on WhatsApp.');
        }
        if (strtolower($recipientType) === 'patient' && $channel !== PatientMessaging::CHANNEL) {
            throw new InvalidArgumentException('Patient messages go on WhatsApp only.');
        }

        $notification = Notification::create([
            'clinic_id' => $clinic->id,
            'branch_id' => $branch?->id,
            'recipient_type' => $recipientType,
            'recipient_id' => $recipientId,
            'channel' => $channel,
            'priority' => $priority,
            'status' => 'pending',
            'notification_template_id' => $template->id,
            'metadata' => [
                'placeholders' => $placeholders,
            ],
            'scheduled_at' => $scheduledAt,
        ]);

        event(new NotificationQueued($notification));

        return $notification;
    }

    /**
     * Deliver the pending notification.
     */
    public function sendNotification(Notification $notification): void
    {
        $notification->update(['status' => 'processing']);

        // Whether the patient may be contacted is decided again now: the
        // record may have been merged or deleted since the
        // message was queued. A lifecycle stop is `skipped` with its reason —
        // never `failed`, which is kept for delivery errors.
        if ($notification->recipient_type === 'patient'
            && ($reason = app(PatientMessageEligibility::class)->blockReasonFor((int) $notification->clinic_id, (int) $notification->recipient_id)) !== null) {
            $notification->update(['status' => self::SKIPPED, 'failed_reason' => $reason]);

            Log::info('Patient message skipped: patient may not be contacted.', [
                'notification_id' => $notification->id,
                'clinic_id' => $notification->clinic_id,
                'event_key' => $notification->event_key,
                'reason' => $reason,
            ]);

            return;
        }

        // A patient is messaged on WhatsApp or not at all, whatever an older row says it was queued for. When the clinic
        // does not use WhatsApp for this message it is skipped with that reason; a clinic that does, but whose sender or
        // template cannot carry it now, records why below.
        if ($notification->recipient_type === 'patient') {
            if ($notification->channel !== PatientMessaging::CHANNEL) {
                $notification->update(['channel' => PatientMessaging::CHANNEL]);
            }
            $clinic = Clinic::query()->find($notification->clinic_id);
            $code = (string) $notification->template()->withoutGlobalScopes()->value('code');
            if (! $clinic || ! app(ClinicWhatsApp::class)->wants($clinic, $code)) {
                $this->skip($notification, self::WHATSAPP_OFF_REASON);

                return;
            }
        }

        // WhatsApp is delivered for real, on the clinic's resolved number
        // (`ClinicWhatsApp`); its send job and delivery callbacks finish the
        // status. A delivery that cannot go fails here with its reason.
        if ($notification->channel === 'whatsapp') {
            $delivery = app(ClinicWhatsApp::class)->deliver($notification);
            if ($delivery->status === ClinicWhatsAppMessage::SKIPPED) {
                // Switched off, or the chosen sender is down: never attempted, so skipped rather than a delivery failure.
                $code = (string) $notification->template()->withoutGlobalScopes()->value('code');
                if (isset($clinic) && $clinic && ! app(ClinicWhatsApp::class)->carries($clinic, $code)) {
                    $notification->update(['status' => self::SKIPPED, 'failed_reason' => $delivery->failure_reason]);

                    return;
                }

                $notification->update(['status' => 'failed', 'failed_reason' => $delivery->failure_reason, 'retry_count' => $notification->retry_count + 1]);
                event(new NotificationFailed($notification));
            }

            return;
        }

        // Anything that is not WhatsApp has no provider, so nothing leaves the platform: it is skipped with its reason,
        // never reported as delivered.
        $this->skip($notification, self::NO_PROVIDER_REASON);
    }

    /** Not sent, with the reason kept. The log carries identifiers only: never the text, which names the patient and their care. */
    private function skip(Notification $notification, string $reason): void
    {
        $notification->update(['status' => self::SKIPPED, 'failed_reason' => $reason]);

        Log::info('Patient message skipped: it cannot be sent.', [
            'notification_id' => $notification->id,
            'clinic_id' => $notification->clinic_id,
            'channel' => $notification->channel,
            'event_key' => $notification->event_key,
        ]);
    }
}
