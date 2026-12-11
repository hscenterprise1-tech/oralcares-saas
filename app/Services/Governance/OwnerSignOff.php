<?php

namespace App\Services\Governance;

use App\ClinicMembershipStatus;
use App\Models\Clinic;
use App\Models\ClinicMembership;
use App\Models\User;
use App\Services\Patient\ClinicWorkAlerts;
use App\Shared\Notification\DTO\NotificationActionDTO;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Enums\NotificationPriority;

/**
 * Things staff may ask for but only the owner may allow: a big discount, a
 * purchase order. This says who the owner is and rings their bell.
 */
class OwnerSignOff
{
    public function __construct(protected ClinicWorkAlerts $alerts) {}

    public function isOwner(Clinic $clinic, User $user): bool
    {
        return $this->owners($clinic)->where('user_id', $user->id)->exists();
    }

    public function ask(Clinic $clinic, string $key, string $title, string $message): void
    {
        foreach (User::query()->whereIn('id', $this->owners($clinic)->select('user_id'))->get() as $owner) {
            rescue(fn () => $this->alerts->notify($owner, $clinic, "{$key}:{$owner->id}", new SendNotificationDTO(
                title: $title,
                message: $message,
                category: NotificationCategory::INFORMATION,
                priority: NotificationPriority::HIGH,
                clinicId: $clinic->id,
                actions: [new NotificationActionDTO('Open approvals', route('clinic.approvals.index'))],
            )));
        }
    }

    private function owners(Clinic $clinic)
    {
        return ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->where('is_primary_owner', true)->where('status', ClinicMembershipStatus::Active);
    }
}
