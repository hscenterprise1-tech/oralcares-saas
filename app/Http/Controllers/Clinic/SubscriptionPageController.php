<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Services\ClinicContext;
use App\Services\Provisioning\EntitlementResolver;
use App\Services\ResourceLimitService;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The owner's own plan: its name, how long it runs, the logins and branches in
 * use against its limits, and what it includes. Read only — the plan is set by
 * OralCares; a change is asked for through Support.
 */
class SubscriptionPageController extends Controller
{
    public function __construct(
        protected ClinicContext $clinicContext,
        protected ResourceLimitService $limits,
        protected EntitlementResolver $entitlements,
    ) {}

    public function index(): Response
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        abort_unless($this->clinicContext->membership()?->is_primary_owner, 403, 'Only the owner can see the plan.');

        $subscription = $this->limits->getActiveSubscription($clinic);
        $entitlement = $this->entitlements->forClinic($clinic);
        $window = $entitlement['has_subscription'] ? $entitlement['window'] : null;
        $ends = match ($window['state'] ?? null) {
            'trial' => $window['trial_ends_at'],
            'grace' => $window['grace_ends_at'],
            'paid' => $window['ends_at'],
            default => null,
        };
        $day = fn (mixed $instant) => $instant ? CarbonImmutable::parse($instant)->setTimezone(ClinicClock::timezone())->toDateString() : null;

        $doctors = $this->limits->getCurrentDoctorCount($clinic);
        $staffAllowed = $subscription ? $this->limits->getAllowedStaff($subscription) : null;

        return Inertia::render('ClinicPortal/Subscription/Index', [
            'plan' => $subscription === null ? null : [
                'name' => $subscription->plan?->name ?? 'Your plan',
                'state' => $window['state'] ?? null,
                'started_on' => $day($subscription->starts_at),
                'ends_on' => $day($ends),
                'days_left' => $window['days_remaining'] ?? null,
                'monthly' => $subscription->mrr !== null && (float) $subscription->mrr > 0 ? (float) $subscription->mrr : null,
            ],
            'usage' => array_values(array_filter([
                ['label' => 'Doctor logins', 'used' => $doctors, 'allowed' => $subscription ? $this->limits->getAllowedDoctors($subscription) : null],
                $staffAllowed === null ? null : ['label' => 'Staff logins', 'used' => $this->limits->getCurrentStaffCount($clinic), 'allowed' => $staffAllowed],
                ['label' => 'All logins', 'used' => $this->limits->getCurrentUserCount($clinic), 'allowed' => $subscription ? $this->limits->getAllowedUsers($subscription) : null],
                ['label' => 'Branches', 'used' => $this->limits->getCurrentBranchCount($clinic), 'allowed' => $subscription ? $this->limits->getAllowedBranches($subscription) : null],
            ])),
            'includes' => $subscription?->plan?->features()->pluck('name')->sort()->values() ?? [],
            'links' => ['support' => route('clinic.support.index')],
        ]);
    }
}
