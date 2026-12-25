<?php

namespace App\Jobs;

use App\Models\ClinicOwnerInvitation;
use App\Models\Organization;
use App\Models\Task;
use App\OwnerInvitationStatus;
use App\TaskPriority;
use App\TaskStatus;
use App\TaskType;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * A customer who paid and never set their password is a customer who is not using what they bought.
 *
 * Three days after the setup link went out, if the owner has not accepted it, whoever looks after the account gets a
 * follow-up: call them, resend, or find out why. One open follow-up per customer, so a daily run never piles them up.
 */
class NudgeStalledOwnerSetupJob implements ShouldQueue
{
    use Queueable;

    public const AFTER_DAYS = 3;

    public const TITLE = 'Owner has not set up yet: call them or resend the setup link';

    public function handle(): void
    {
        $raised = 0;

        ClinicOwnerInvitation::withoutGlobalScopes()
            ->whereIn('status', [OwnerInvitationStatus::Sent->value, OwnerInvitationStatus::Opened->value, OwnerInvitationStatus::Expired->value])
            ->whereNull('accepted_at')
            ->where('sent_at', '<=', now()->subDays(self::AFTER_DAYS))
            ->with(['clinic' => fn ($query) => $query->withoutGlobalScopes()])
            ->chunkById(200, function ($invitations) use (&$raised) {
                foreach ($invitations as $invitation) {
                    $organization = $invitation->clinic ? Organization::find($invitation->clinic->organization_id) : null;

                    if (! $organization || ! $organization->assigned_user_id) {
                        continue;
                    }

                    $open = Task::query()
                        ->where('taskable_type', $organization->getMorphClass())
                        ->where('taskable_id', $organization->id)
                        ->where('title', self::TITLE)
                        ->where('status', TaskStatus::Pending->value)
                        ->exists();

                    if ($open) {
                        continue;
                    }

                    Task::create([
                        'title' => self::TITLE,
                        'type' => TaskType::FollowUp,
                        'status' => TaskStatus::Pending,
                        'priority' => TaskPriority::High,
                        'due_at' => now()->setTime(18, 0),
                        'assigned_user_id' => $organization->assigned_user_id,
                        'creator_id' => $organization->assigned_user_id,
                        'organization_id' => $organization->id,
                        'taskable_type' => $organization->getMorphClass(),
                        'taskable_id' => $organization->id,
                    ]);

                    $raised++;
                }
            });

        if ($raised > 0) {
            Log::info('Follow-ups raised for owners who have not set up.', ['count' => $raised]);
        }
    }
}
