<?php

namespace App\Services\Marketing;

use App\Models\MarketingWhatsAppAccount;
use App\Models\MarketingWhatsAppMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * The two automatic replies an organisation can switch on: a confirmation when
 * someone opts out, and an "we're away" note for messages that arrive outside
 * business hours. Both are plain text sent inside the 24-hour reply window the
 * customer's own message just opened, so no template is needed.
 */
class MarketingAutoReplyService
{
    public const DEFAULT_AWAY = 'Thank you for your message. Our team is away right now and will reply when we are back.';

    public const DEFAULT_OPT_OUT = 'You have been unsubscribed and will not receive more marketing messages from us.';

    /** Monday to Saturday, as Carbon day numbers. */
    public const DEFAULT_DAYS = [1, 2, 3, 4, 5, 6];

    /** One away note per conversation per this many hours, so a chatty customer is not answered over and over. */
    public const AWAY_COOLDOWN_HOURS = 12;

    public function __construct(
        protected MarketingSettingsService $settingsService,
        protected WhatsAppMessageService $messageService,
    ) {}

    public function isWithinBusinessHours(?int $orgId, ?Carbon $at = null): bool
    {
        $settings = $this->settingsService->getSettings($orgId);
        $now = ($at ?? Carbon::now())->copy()->setTimezone($this->settingsService->businessTimezone($orgId));

        $days = $settings->business_days ?: self::DEFAULT_DAYS;

        if (! in_array($now->dayOfWeek, array_map('intval', $days), true)) {
            return false;
        }

        $start = $settings->business_hours_start ?: '10:00';
        $end = $settings->business_hours_end ?: '19:00';
        $time = $now->format('H:i');

        return $time >= $start && $time < $end;
    }

    /**
     * React to a message that has just arrived. Never throws: an automatic
     * reply failing must not fail the webhook that carried the message.
     */
    public function handleInbound(MarketingWhatsAppAccount $account, MarketingWhatsAppMessage $message, bool $optedOut): void
    {
        try {
            $orgId = $account->organization_id;
            $settings = $this->settingsService->getSettings($orgId);
            $phone = $message->conversation?->phone;

            if (! $phone) {
                return;
            }

            if ($optedOut) {
                if ($settings->opt_out_reply_enabled) {
                    $this->messageService->sendOutboundMessage($account, $phone, $settings->opt_out_reply_message ?: self::DEFAULT_OPT_OUT);
                }

                return;
            }

            if (! $settings->away_reply_enabled || $this->isWithinBusinessHours($orgId)) {
                return;
            }

            $text = $settings->away_reply_message ?: self::DEFAULT_AWAY;

            $alreadyTold = MarketingWhatsAppMessage::query()
                ->where('conversation_id', $message->conversation_id)
                ->where('direction', 'outbound')
                ->where('body', $text)
                ->where('created_at', '>=', now()->subHours(self::AWAY_COOLDOWN_HOURS))
                ->exists();

            if (! $alreadyTold) {
                $this->messageService->sendOutboundMessage($account, $phone, $text);
            }
        } catch (\Throwable $e) {
            Log::warning('Marketing automatic reply failed', ['error' => $e->getMessage()]);
        }
    }
}
