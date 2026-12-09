<?php

namespace App\Services\CRM;

use App\ActivityType;
use App\Models\Demo;
use App\Services\LeadWorkspaceService;
use App\Services\Marketing\PhoneNormalizer;
use App\Shared\Notification\Enums\NotificationPriority;

/**
 * The client's answer to "how was the demo?", from the button they tapped.
 *
 * The buttons on the WhatsApp message carry a payload naming the demo and the
 * answer, so a tap arrives already attached to the right record. Three things
 * guard it: only the three known answers are accepted, only the person the demo
 * was with can answer for it (the sender's number must be the lead's), and the
 * first answer stands — tapping the button again, or a forwarded message,
 * changes nothing.
 */
class DemoFeedbackService
{
    public const PREFIX = 'demo_feedback';

    /** Answer key => what the rep reads. */
    public const ANSWERS = [
        'excellent' => 'Excellent',
        'good' => 'Good',
        'needs_improvement' => 'Needs improvement',
    ];

    public function __construct(protected LeadWorkspaceService $workspace) {}

    /**
     * The payload a button carries for one answer on one demo.
     */
    public static function payloadFor(Demo $demo, string $answer): string
    {
        return self::PREFIX.":{$demo->id}:{$answer}";
    }

    /**
     * Map a button's label to the answer it stands for, or null for a label that is not one of ours.
     */
    public static function answerForLabel(string $label): ?string
    {
        $key = str($label)->lower()->replaceMatches('/[^a-z]+/', '_')->trim('_')->toString();

        return array_key_exists($key, self::ANSWERS) ? $key : null;
    }

    /**
     * Record a tap. True only when it was a new, valid answer.
     */
    public function recordFromButton(?string $payload, ?string $senderPhone): bool
    {
        if (! $payload || ! str_starts_with($payload, self::PREFIX.':')) {
            return false;
        }

        [, $demoId, $answer] = array_pad(explode(':', $payload, 3), 3, null);

        if (! ctype_digit((string) $demoId) || ! array_key_exists((string) $answer, self::ANSWERS)) {
            return false;
        }

        $demo = Demo::query()->with('lead')->find((int) $demoId);
        $lead = $demo?->lead;

        if (! $demo || ! $lead || $demo->client_rating !== null) {
            return false;
        }

        $sender = PhoneNormalizer::normalize((string) $senderPhone);
        $owner = $lead->normalized_phone ?: PhoneNormalizer::normalize((string) $lead->phone);

        if ($sender === '' || $owner === '' || $sender !== $owner) {
            return false;
        }

        $demo->forceFill(['client_rating' => $answer, 'client_rated_at' => now()])->save();

        $label = self::ANSWERS[$answer];

        $lead->activities()->create([
            'user_id' => null,
            'type' => ActivityType::WhatsApp,
            'description' => "The client rated the demo: {$label}.",
            'properties' => ['demo_id' => $demo->id, 'rating' => $answer],
        ]);

        if ($lead->assigned_user_id) {
            $this->workspace->notifyUser(
                $lead->assigned_user_id,
                $answer === 'needs_improvement' ? 'A client was not happy with the demo' : 'Demo feedback received',
                "{$lead->company_name} rated the demo: {$label}.",
                $answer === 'needs_improvement' ? NotificationPriority::HIGH : NotificationPriority::NORMAL,
                ['type' => 'demo_feedback', 'demo_id' => $demo->id, 'lead_id' => $lead->id],
            );
        }

        if ($answer === 'needs_improvement') {
            rescue(fn () => app(DealAlerts::class)->demoRatedLow($lead, $demo));
        }

        return true;
    }
}
