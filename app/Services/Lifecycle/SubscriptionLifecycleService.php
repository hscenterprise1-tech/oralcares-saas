<?php

namespace App\Services\Lifecycle;

use App\BillingCycle;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\Services\CustomerSuccess\SubscriptionOrderService;
use App\Services\LeadWorkspaceService;
use App\Services\Provisioning\EntitlementResolver;
use App\Services\ResourceLimitService;
use App\Services\SubscriptionService;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Shared\Notification\Services\NotificationEngineService;
use App\SubscriptionOrderStatus;
use App\SubscriptionOrderType;
use App\SubscriptionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Moves every paid subscription to where the calendar says it should be:
 * expire a lapsed term, raise the next term's invoice, warn before the end.
 *
 * Like the trial lifecycle, it asks "what is owed" rather than "is today the
 * day". Each milestone is recorded as a {@see SubscriptionEvent} keyed by the
 * term it belongs to, so a run that happens late fires everything outstanding
 * and a second run the same day does nothing.
 *
 * Access is not decided here. {@see EntitlementResolver::window()} reads the
 * dates; this only brings `status` into line so seat checks, MRR and the
 * renewals list stop counting a lapsed contract as live.
 *
 * Each subscription is processed in its own transaction: one bad row is logged
 * and skipped, it never rolls back the rest of the run.
 */
class SubscriptionLifecycleService
{
    public const INVOICE_LEAD_DAYS = 30;

    /** @var list<int> */
    public const REMINDER_DAYS = [30, 7, 1];

    public const EVENT_EXPIRED = 'expired';

    public const EVENT_QUOTATION_RAISED = 'renewal_quotation_raised';

    public const EVENT_REMINDER = 'renewal_reminder';

    public const EVENT_LIMIT_ALERT = 'limit_alert';

    /** The share of a limit in use at which the account's owner is told. */
    public const LIMIT_ALERT_AT = 0.8;

    public function __construct(
        protected EntitlementResolver $resolver,
        protected SubscriptionService $subscriptions,
        protected LeadWorkspaceService $workspace,
        protected NotificationEngineService $notifications,
        protected SubscriptionOrderService $orders,
        protected ResourceLimitService $limits,
    ) {}

    /**
     * @return array{expired: int, quoted: int, no_deal: int, reminded: int, limit_alerts: int, failed: int}
     */
    public function sync(bool $dryRun = false): array
    {
        $result = ['expired' => 0, 'quoted' => 0, 'no_deal' => 0, 'reminded' => 0, 'limit_alerts' => 0, 'failed' => 0];

        CompanySubscription::query()
            ->where('status', SubscriptionStatus::Active)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', now()->addDays(self::INVOICE_LEAD_DAYS))
            ->orderBy('id')
            ->chunkById(200, function ($chunk) use (&$result, $dryRun) {
                foreach ($chunk as $subscription) {
                    try {
                        $this->process($subscription, $result, $dryRun);
                    } catch (Throwable $e) {
                        $result['failed']++;

                        Log::warning('Subscription lifecycle step failed', [
                            'subscription_id' => $subscription->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        $this->alertNearLimits($result, $dryRun);

        return $result;
    }

    /**
     * Tell the account's owner when a paid clinic has nearly filled its users,
     * doctors or branches, once a term for each, so the extra can be offered
     * before they are refused it.
     *
     * @param  array<string, int>  $result
     */
    protected function alertNearLimits(array &$result, bool $dryRun): void
    {
        CompanySubscription::query()
            ->with(['clinic', 'organization'])
            ->where('status', SubscriptionStatus::Active)
            ->whereNotNull('clinic_id')
            ->whereNull('trial_ends_at')
            ->where('ends_at', '>', now())
            ->chunkById(200, function ($chunk) use (&$result, $dryRun) {
                foreach ($chunk as $subscription) {
                    try {
                        $result['limit_alerts'] += $this->alertSubscription($subscription, $dryRun);
                    } catch (Throwable $e) {
                        $result['failed']++;

                        Log::warning('Limit alert failed', ['subscription_id' => $subscription->id, 'error' => $e->getMessage()]);
                    }
                }
            });
    }

    protected function alertSubscription(CompanySubscription $subscription, bool $dryRun): int
    {
        $clinic = $subscription->clinic;

        if (! $clinic) {
            return 0;
        }

        $term = $subscription->ends_at->toDateString();
        $sent = 0;

        $usage = [
            'users' => [$this->limits->getCurrentUserCount($clinic), $this->limits->getAllowedUsers($subscription)],
            'doctors' => [$this->limits->getCurrentDoctorCount($clinic), $this->limits->getAllowedDoctors($subscription)],
            'branches' => [$this->limits->getCurrentBranchCount($clinic), $this->limits->getAllowedBranches($subscription)],
        ];

        foreach ($usage as $resource => [$used, $allowed]) {
            /* A limit of one is full from the first day, so it says nothing. */
            if ($allowed <= 1 || $used < $allowed * self::LIMIT_ALERT_AT) {
                continue;
            }

            $told = SubscriptionEvent::query()
                ->where('company_subscription_id', $subscription->id)
                ->where('event', self::EVENT_LIMIT_ALERT)
                ->where('changes->term_ends_at', $term)
                ->where('changes->resource', $resource)
                ->exists();

            if ($told) {
                continue;
            }

            if (! $dryRun) {
                $this->record($subscription, self::EVENT_LIMIT_ALERT, ['term_ends_at' => $term, 'resource' => $resource, 'used' => $used, 'allowed' => $allowed]);
                $this->notifyOwner(
                    $subscription,
                    'Plan nearly full',
                    "{$this->label($subscription)} uses {$used} of {$allowed} {$resource}. Offer an add-on or a bigger plan.",
                    NotificationPriority::HIGH,
                );
            }

            $sent++;
        }

        return $sent;
    }

    /**
     * @param  array{expired: int, quoted: int, no_deal: int, reminded: int, failed: int}  $result
     */
    protected function process(CompanySubscription $subscription, array &$result, bool $dryRun): void
    {
        $state = $this->resolver->window($subscription)['state'];

        if ($state === 'lapsed') {
            if (! $dryRun) {
                $this->expire($subscription);
            }
            $result['expired']++;

            return;
        }

        /* Trial and grace have no paid term to renew, and a cancelled contract is not expected to. */
        if ($state !== 'paid' || $subscription->canceled_at) {
            return;
        }

        $term = $subscription->ends_at->toDateString();

        /* A renewal somebody has already billed by hand is not billed a second time. */
        if (! $this->recorded($subscription, self::EVENT_QUOTATION_RAISED, $term) && $subscription->plan && ! $this->renewalWaiting($subscription)) {
            $lead = $this->orders->dealFor($subscription);

            if (! $lead) {
                /* Not recorded, so it is tried again once someone links the deal. */
                $result['no_deal']++;
            } else {
                if (! $dryRun) {
                    $this->raiseQuotation($subscription, $lead, $term);
                }
                $result['quoted']++;
            }
        }

        $due = $this->dueReminder($subscription);

        if ($due !== null && ! $this->recorded($subscription, self::EVENT_REMINDER, $term, $due)) {
            if (! $dryRun) {
                $this->remind($subscription, $term, $due);
            }
            $result['reminded']++;
        }
    }

    protected function expire(CompanySubscription $subscription): void
    {
        DB::transaction(function () use ($subscription) {
            $this->subscriptions->transitionStatus($subscription, SubscriptionStatus::Expired);

            $this->record($subscription, self::EVENT_EXPIRED, [
                'status' => ['from' => SubscriptionStatus::Active->value, 'to' => SubscriptionStatus::Expired->value],
                'term_ends_at' => $subscription->ends_at?->toDateString(),
            ]);
        });

        $this->notifyOwner(
            $subscription,
            'Subscription expired',
            "{$this->label($subscription)}'s subscription ended on {$subscription->ends_at->format('d M Y')} and was not renewed.",
            NotificationPriority::CRITICAL,
        );
    }

    /** A renewal a person billed and nobody has paid yet. */
    protected function renewalWaiting(CompanySubscription $subscription): bool
    {
        return $subscription->orders()->open()->where('type', SubscriptionOrderType::Renewal)->whereNotNull('requested_by_id')->exists();
    }

    /**
     * How long the customer's current term was bought for: their last paid
     * renewal, else the package quotation they paid to start. Null when neither
     * is on record.
     */
    protected function lastTerm(CompanySubscription $subscription, Lead $lead): ?BillingCycle
    {
        $renewed = $subscription->orders()
            ->where('type', SubscriptionOrderType::Renewal)
            ->where('status', SubscriptionOrderStatus::Applied)
            ->latest('applied_at')
            ->value('months');

        if ($renewed) {
            return collect(BillingCycle::cases())
                ->filter(fn (BillingCycle $cycle) => $cycle->months() <= (int) $renewed)
                ->sortByDesc(fn (BillingCycle $cycle) => $cycle->months())
                ->first();
        }

        return $lead->quotations()->whereNotNull('company_plan_id')->whereHas('invoice')->latest('id')->first()?->billing_cycle;
    }

    /**
     * Raise the next term as a draft quotation for the deal's owner to send.
     *
     * Priced from the plan and the add-ons active now, snapshotted onto the
     * quotation lines; GST, numbering and approval are the quotation's own.
     * Nothing here invoices: the ledger raises the tax invoice when the
     * quotation is paid, which is the only way an invoice comes into being.
     */
    protected function raiseQuotation(CompanySubscription $subscription, Lead $lead, string $term): void
    {
        /* A smaller plan booked for this renewal is the one billed. */
        $plan = $this->orders->scheduledChange($subscription)?->plan ?? $subscription->plan;
        $cycle = $this->lastTerm($subscription, $lead) ?? $plan->billingCycle();
        $months = $cycle->months();

        /*
         * An active plan is expanded into its own base line by the quotation
         * itself. A retired one is skipped there, which would leave a quotation
         * with no plan on it, so it is written out here instead.
         */
        $items = $plan->is_active ? [] : [[
            'title' => $plan->name,
            'description' => $plan->description,
            'item_type' => 'package_base',
            'quantity' => 1,
            'unit_price' => round((float) $plan->price * $months / $plan->billingCycle()->months(), 2),
            'discount' => 0.00,
        ]];

        foreach ($subscription->addons()->where('is_active', true)->get() as $addon) {
            if ($addon->isOneTime()) {
                continue;
            }

            $items[] = [
                'title' => $addon->label(),
                'description' => null,
                'item_type' => 'addon',
                'quantity' => max(1, (int) $addon->quantity),
                'unit_price' => round((float) $addon->price * $months, 2),
                'discount' => 0.00,
            ];
        }

        $quotation = DB::transaction(function () use ($subscription, $lead, $plan, $cycle, $term, $items) {
            $quotation = $this->workspace->createQuotation($lead, [
                'standalone' => true,
                'company_plan_id' => $plan->is_active ? $plan->id : null,
                'billing_cycle' => $cycle->value,
                'valid_until' => $subscription->ends_at,
                'notes' => "Renewal for the term ending {$subscription->ends_at->format('d M Y')}.",
            ], $items, $lead->assignedUser);

            $this->record($subscription, self::EVENT_QUOTATION_RAISED, [
                'term_ends_at' => $term,
                'quotation_id' => $quotation->id,
                'quotation_number' => $quotation->quotation_number,
            ]);
            $this->orders->trackRenewal($subscription, $quotation, $cycle->months());

            return $quotation;
        });

        $this->notifyOwner(
            $subscription,
            'Renewal quotation ready',
            "{$this->label($subscription)}: draft renewal quotation {$quotation->quotation_number} is ready to send.",
            NotificationPriority::HIGH,
        );
    }

    protected function remind(CompanySubscription $subscription, string $term, int $days): void
    {
        DB::transaction(function () use ($subscription, $term, $days) {
            $this->record($subscription, self::EVENT_REMINDER, ['term_ends_at' => $term, 'days' => $days]);
        });

        $this->notifyOwner(
            $subscription,
            'Renewal due soon',
            "{$this->label($subscription)} renews on {$subscription->ends_at->format('d M Y')}.",
            $days <= 1 ? NotificationPriority::CRITICAL : NotificationPriority::HIGH,
        );
    }

    /**
     * The most urgent milestone the term has already crossed: with 6 days left
     * that is 7, so a run that skipped the 7-day mark still sends it once.
     */
    protected function dueReminder(CompanySubscription $subscription): ?int
    {
        $daysLeft = (int) now()->startOfDay()->diffInDays($subscription->ends_at->copy()->startOfDay(), false);

        $crossed = array_filter(self::REMINDER_DAYS, fn (int $days) => $daysLeft <= $days);

        return $crossed === [] ? null : min($crossed);
    }

    protected function recorded(CompanySubscription $subscription, string $event, string $term, ?int $days = null): bool
    {
        return SubscriptionEvent::query()
            ->where('company_subscription_id', $subscription->id)
            ->where('event', $event)
            ->where('changes->term_ends_at', $term)
            ->when($days !== null, fn ($query) => $query->where('changes->days', $days))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function record(CompanySubscription $subscription, string $event, array $changes): void
    {
        SubscriptionEvent::create([
            'company_subscription_id' => $subscription->id,
            'organization_id' => $subscription->organization_id,
            'event' => $event,
            'changes' => $changes,
            'reason' => 'Automatic lifecycle run',
        ]);
    }

    protected function label(CompanySubscription $subscription): string
    {
        return $subscription->organization?->name ?? $subscription->clinic?->name ?? "Subscription #{$subscription->id}";
    }

    protected function notifyOwner(CompanySubscription $subscription, string $title, string $message, NotificationPriority $priority): void
    {
        $user = User::find($subscription->organization?->assigned_user_id);

        if (! $user) {
            return;
        }

        try {
            $this->notifications->send($user, new SendNotificationDTO(
                title: $title,
                message: $message,
                category: NotificationCategory::SUBSCRIPTION,
                priority: $priority,
                actions: [],
                metadata: ['subscription_id' => $subscription->id],
            ));
        } catch (Throwable $e) {
            Log::warning('Subscription lifecycle notification failed', ['subscription_id' => $subscription->id, 'error' => $e->getMessage()]);
        }
    }
}
