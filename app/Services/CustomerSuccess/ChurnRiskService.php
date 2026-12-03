<?php

declare(strict_types=1);

namespace App\Services\CustomerSuccess;

use App\CustomerChurnRisk;
use App\Models\Organization;

/**
 * Whether a customer is about to be lost.
 *
 * Only the contract says so on its own: it has ended, or it is in the grace
 * period after its end date. Everything else is not a sign of leaving. A clinic
 * that bought five logins and uses one has what it paid for; one nobody has
 * telephoned has not complained; one still being set up is on the Setup list.
 * Reading those as risk marked nearly every customer, which told nobody
 * anything.
 *
 * Somebody who has heard that a customer may leave marks it by hand, and that
 * mark outranks anything worked out here.
 *
 * This never writes. {@see AccountSnapshotService} decides whether the derived
 * value is used, and honours a person's mark over it.
 */
class ChurnRiskService
{
    /**
     * The risk the contract itself shows.
     *
     * @param  array{window_state?: string|null}  $signals
     * @return array{risk: CustomerChurnRisk, reasons: list<string>}
     */
    public function derive(array $signals): array
    {
        return match ($signals['window_state'] ?? null) {
            'lapsed' => ['risk' => CustomerChurnRisk::High, 'reasons' => ['Subscription has lapsed']],
            'grace' => ['risk' => CustomerChurnRisk::Medium, 'reasons' => ['Subscription is in its grace period']],
            default => ['risk' => CustomerChurnRisk::Low, 'reasons' => []],
        };
    }

    /**
     * Whether a human has pinned this account's churn risk by hand.
     *
     * An override is permanent until somebody clears it. A risk a rep set after
     * speaking to the customer is worth more than anything this class can infer,
     * and silently replacing it overnight is how people stop trusting the field.
     */
    public function isOverridden(Organization $organization): bool
    {
        return $organization->churn_risk_overridden_at !== null;
    }
}
