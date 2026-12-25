<?php

namespace App\Jobs;

use App\Models\ClinicOwnerInvitation;
use App\OwnerInvitationStatus;
use App\Services\Onboarding\OwnerInvitationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Most owners who do not set up have simply missed the first message.
 *
 * Two days after the setup link went out, if the owner has not even opened it, it is sent once more, with a fresh
 * link. Once only: an invitation that has been sent twice is left to the follow-up a person gets on day three.
 */
class ResendMissedOwnerInvitationJob implements ShouldQueue
{
    use Queueable;

    public const AFTER_DAYS = 2;

    public function handle(OwnerInvitationService $invitations): void
    {
        $resent = 0;

        ClinicOwnerInvitation::withoutGlobalScopes()
            ->where('status', OwnerInvitationStatus::Sent->value)
            ->where('send_count', 1)
            ->whereNull('opened_at')
            ->whereNull('accepted_at')
            ->where('sent_at', '<=', now()->subDays(self::AFTER_DAYS))
            ->where('expires_at', '>', now())
            ->chunkById(100, function ($due) use ($invitations, &$resent) {
                foreach ($due as $invitation) {
                    try {
                        $invitations->send($invitation);
                        $resent++;
                    } catch (Throwable $e) {
                        Log::warning('Owner invitation could not be sent again.', ['invitation_id' => $invitation->id, 'reason' => $e->getMessage()]);
                    }
                }
            });

        if ($resent > 0) {
            Log::info('Owner invitations sent again.', ['count' => $resent]);
        }
    }
}
