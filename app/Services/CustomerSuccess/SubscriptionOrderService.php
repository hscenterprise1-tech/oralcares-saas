<?php

declare(strict_types=1);

namespace App\Services\CustomerSuccess;

use App\Models\CompanyPackageAddon;
use App\Models\CompanyPlan;
use App\Models\CompanyQuotation;
use App\Models\CompanySubscription;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\PaymentMethod;
use App\QuotationStatus;
use App\Services\CommercialLedgerService;
use App\Services\CRM\GstCalculationService;
use App\Services\Finance\MrrService;
use App\Services\Finance\PaymentRecorder;
use App\Services\LeadWorkspaceService;
use App\Services\Provisioning\EntitlementResolver;
use App\Services\ResourceLimitService;
use App\SubscriptionOrderStatus;
use App\SubscriptionOrderType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Changes to a customer's contract, billed first and applied when paid.
 *
 * A request raises an approved quotation on the customer's deal — the same road
 * as the first sale, so GST, numbering and the tax invoice follow — and the
 * change takes effect the moment that quotation is paid in full. Mid-term, the
 * bill covers only the days left on the contract. A smaller plan costs nothing
 * now, so it waits for the next renewal instead.
 */
class SubscriptionOrderService
{
    /** Days a bill stays valid before it has to be raised again. */
    private const BILL_VALID_DAYS = 30;

    public function __construct(
        protected SubscriptionActionService $actions,
        protected LeadWorkspaceService $workspace,
        protected MrrService $mrr,
        protected CommercialLedgerService $ledger,
        protected ResourceLimitService $limits,
        protected EntitlementResolver $entitlements,
        protected GstCalculationService $gst,
    ) {}

    /** What the customer pays a month today: the agreed figure, else the plan's price. */
    public function monthlyOf(CompanySubscription $subscription): float
    {
        return (float) ($subscription->mrr ?? $this->mrr->monthlyValueOf($subscription->plan) ?? 0);
    }

    /** The share of a monthly amount that covers the days left on the contract. */
    public function prorate(float $monthly, CompanySubscription $subscription): float
    {
        $days = $subscription->ends_at ? max(0, (int) ceil(now()->diffInDays($subscription->ends_at, false))) : 0;

        return round($monthly * $days * 12 / 365, 2);
    }

    /**
     * Bill the next term. Paying it moves the end date on.
     */
    public function renewal(CompanySubscription $subscription, int $months, ?User $actor = null): SubscriptionOrder
    {
        if ($months < 1 || $months > 60) {
            throw new InvalidArgumentException('A renewal is for 1 to 60 months.');
        }

        $scheduled = $this->scheduledChange($subscription);
        $monthly = (float) ($scheduled?->new_monthly ?? $this->monthlyOf($subscription));

        if ($monthly <= 0) {
            throw new InvalidArgumentException('This contract has no price yet. Record what it is worth a month first.');
        }

        $plan = $scheduled?->plan ?? $subscription->plan;

        return $this->bill(
            $subscription,
            SubscriptionOrderType::Renewal,
            sprintf('Renewal of %s for %d %s', $plan?->name ?? 'the contract', $months, $months === 1 ? 'month' : 'months'),
            quantity: $months,
            unit: $this->gst->listPriceOfNet($monthly),
            attributes: ['months' => $months, 'new_monthly' => $monthly],
            actor: $actor,
        );
    }

    /**
     * Move to another plan. A dearer one is billed for the days left and starts
     * when paid; a cheaper one is booked for the next renewal.
     */
    public function planChange(CompanySubscription $subscription, CompanyPlan $plan, ?User $actor = null): SubscriptionOrder
    {
        $this->assertRunning($subscription);

        if (! $plan->is_active) {
            throw new InvalidArgumentException('That plan is no longer for sale.');
        }

        if ($plan->id === $subscription->company_plan_id) {
            throw new InvalidArgumentException('The customer is already on this plan.');
        }

        $price = $this->mrr->monthlyValueOf($plan)
            ?? throw new InvalidArgumentException('That plan has no monthly price.');

        $newMonthly = round($price + $this->addonMonthly($subscription), 2);
        $difference = round($newMonthly - $this->monthlyOf($subscription), 2);

        if ($difference > 0) {
            return $this->bill(
                $subscription,
                SubscriptionOrderType::Upgrade,
                sprintf('Upgrade to %s, for the days left until %s', $plan->name, $subscription->ends_at->format('d M Y')),
                quantity: 1,
                unit: $this->prorate($this->gst->listPriceOfNet($difference), $subscription),
                attributes: ['company_plan_id' => $plan->id, 'new_monthly' => $newMonthly],
                actor: $actor,
            );
        }

        $this->assertFits($subscription, $plan);

        return DB::transaction(function () use ($subscription, $plan, $newMonthly, $actor) {
            $this->closeOpen($subscription, [SubscriptionOrderType::Upgrade, SubscriptionOrderType::Downgrade]);

            return SubscriptionOrder::create([
                'company_subscription_id' => $subscription->id,
                'organization_id' => $subscription->organization_id,
                'type' => SubscriptionOrderType::Downgrade,
                'status' => SubscriptionOrderStatus::Scheduled,
                'company_plan_id' => $plan->id,
                'new_monthly' => $newMonthly,
                'amount' => 0,
                'requested_by_id' => $actor?->id,
            ]);
        });
    }

    /**
     * Sell an add-on: billed for the days left, switched on when paid.
     */
    public function addon(CompanySubscription $subscription, CompanyPackageAddon $addon, int $quantity = 1, ?User $actor = null): SubscriptionOrder
    {
        $this->assertRunning($subscription);

        if (! $addon->is_active) {
            throw new InvalidArgumentException('That add-on is no longer for sale.');
        }

        if ($quantity < 1 || $quantity > 1000) {
            throw new InvalidArgumentException('Quantity has to be between 1 and 1000.');
        }

        $type = (string) $addon->entitlement;

        if (str_starts_with($type, 'module:')) {
            $held = $this->entitlements->fromSubscription($subscription, $subscription->organization)['modules'];

            if (in_array(substr($type, strlen('module:')), $held, true)) {
                throw new InvalidArgumentException('That module is already part of this contract.');
            }
        }

        /* A module or a service is had once; only limits come in numbers. */
        if (! isset(CompanyPackageAddon::LIMIT_ENTITLEMENTS[$type])) {
            $quantity = 1;
        }

        return $this->bill(
            $subscription,
            SubscriptionOrderType::Addon,
            sprintf('%s, for the days left until %s', $addon->name, $subscription->ends_at->format('d M Y')),
            quantity: $quantity,
            unit: $this->prorate((float) $addon->price, $subscription),
            attributes: ['company_package_addon_id' => $addon->id, 'quantity' => $quantity],
            actor: $actor,
        );
    }

    /**
     * Follow a renewal quotation raised elsewhere, so paying it renews.
     */
    public function trackRenewal(CompanySubscription $subscription, CompanyQuotation $quotation, int $months): SubscriptionOrder
    {
        /* The bill for an earlier term is withdrawn, unless money has already come in against it. */
        SubscriptionOrder::query()
            ->with('quotation')
            ->where('company_subscription_id', $subscription->id)
            ->where('type', SubscriptionOrderType::Renewal)
            ->open()
            ->get()
            ->each(fn (SubscriptionOrder $earlier) => rescue(fn () => $this->cancel($earlier), report: false));

        $amount = (float) ($quotation->taxable_amount ?? $quotation->subtotal);

        return SubscriptionOrder::create([
            'company_subscription_id' => $subscription->id,
            'organization_id' => $subscription->organization_id,
            'type' => SubscriptionOrderType::Renewal,
            'status' => SubscriptionOrderStatus::AwaitingPayment,
            'months' => $months,
            'new_monthly' => round($amount / max(1, $months), 2),
            'amount' => $amount,
            'company_quotation_id' => $quotation->id,
        ]);
    }

    /**
     * Money received against an order's bill. A part payment is kept on the
     * bill; the change applies once it is paid in full.
     */
    public function pay(SubscriptionOrder $order, float $amount, string $gateway, ?string $reference = null, ?User $actor = null, ?string $idempotencyKey = null): Payment
    {
        $quotation = $order->quotation;
        $recorder = app(PaymentRecorder::class);

        if ($quotation && $repeat = $recorder->alreadyRecorded($quotation, $idempotencyKey)) {
            return $repeat;
        }

        if ($order->status !== SubscriptionOrderStatus::AwaitingPayment || ! $quotation) {
            throw new InvalidArgumentException('This bill is not waiting for payment.');
        }

        return DB::transaction(function () use ($quotation, $amount, $gateway, $reference, $actor, $recorder, $idempotencyKey) {
            /* A renewal quotation raised overnight is still a draft; taking money for it approves it. */
            if ($quotation->status !== QuotationStatus::Approved) {
                $quotation->forceFill(['status' => QuotationStatus::Approved, 'approved_at' => now()])->save();
            }

            return $recorder->record($quotation, [
                'amount' => $amount,
                'gateway' => $gateway,
                'payment_method' => PaymentMethod::tryFrom($gateway),
                'transaction_id' => $reference,
                'payment_date' => now()->toDateString(),
            ], $actor, $idempotencyKey);
        });
    }

    /**
     * Apply the order a quotation bills, once that quotation is paid in full.
     * Called for every successful payment, so it does nothing for the rest.
     */
    public function settle(CompanyQuotation $quotation): ?SubscriptionOrder
    {
        $waiting = SubscriptionOrder::query()
            ->where('company_quotation_id', $quotation->id)
            ->where('status', SubscriptionOrderStatus::AwaitingPayment)
            ->first();

        /* Paid in full or more: an excess is a thing to correct, not a reason to withhold the renewal. */
        if (! $waiting || ! in_array($this->ledger->reconcile($quotation)['state'], [CommercialLedgerService::PAID, CommercialLedgerService::OVERPAID], true)) {
            return null;
        }

        return DB::transaction(function () use ($waiting) {
            $order = SubscriptionOrder::query()->lockForUpdate()->findOrFail($waiting->id);

            if ($order->status !== SubscriptionOrderStatus::AwaitingPayment) {
                return null;
            }

            $this->apply($order);
            $order->update(['status' => SubscriptionOrderStatus::Applied, 'applied_at' => now()]);

            return $order;
        });
    }

    /**
     * Drop a change that has not happened yet.
     */
    public function cancel(SubscriptionOrder $order): void
    {
        if (! in_array($order->status, SubscriptionOrderStatus::open(), true)) {
            throw new InvalidArgumentException('Only a change that has not happened yet can be cancelled.');
        }

        $quotation = $order->quotation;

        if ($quotation && $this->ledger->reconcile($quotation)['state'] !== CommercialLedgerService::UNPAID) {
            throw new InvalidArgumentException('Money has been received on this bill. Refund it before cancelling.');
        }

        DB::transaction(function () use ($order, $quotation) {
            $quotation?->forceFill(['status' => QuotationStatus::Superseded])->save();
            $order->update(['status' => SubscriptionOrderStatus::Cancelled]);
        });
    }

    /**
     * The customer's deal: the latest one that sold to this organisation.
     */
    public function dealFor(CompanySubscription $subscription): ?Lead
    {
        return Lead::query()
            ->where('customer_organization_id', $subscription->organization_id)
            ->latest('id')
            ->first();
    }

    /** A cheaper plan booked for the next renewal, if there is one. */
    public function scheduledChange(CompanySubscription $subscription): ?SubscriptionOrder
    {
        return SubscriptionOrder::query()
            ->with('plan')
            ->where('company_subscription_id', $subscription->id)
            ->where('status', SubscriptionOrderStatus::Scheduled)
            ->latest('id')
            ->first();
    }

    /**
     * Orders as a page shows them: what was asked for, what is still owed and
     * whether this reader may take the money.
     *
     * @param  Collection<int, SubscriptionOrder>  $orders
     * @return list<array<string, mixed>>
     */
    public function summaries(Collection $orders, ?User $user): array
    {
        $orders->loadMissing(['plan', 'addon', 'quotation']);
        $money = $this->ledger->reconcileMany($orders->pluck('quotation')->filter()->values());

        return $orders->map(function (SubscriptionOrder $order) use ($money, $user) {
            $quotation = $order->quotation;
            $waiting = $order->status === SubscriptionOrderStatus::AwaitingPayment;

            return [
                'id' => $order->id,
                'subscription_id' => $order->company_subscription_id,
                'type' => $order->type->value,
                'status' => $order->status->value,
                'title' => match ($order->type) {
                    SubscriptionOrderType::Renewal => 'Renewal for '.$order->months.($order->months === 1 ? ' month' : ' months'),
                    SubscriptionOrderType::Upgrade => 'Upgrade to '.($order->plan?->name ?? 'a new plan'),
                    SubscriptionOrderType::Downgrade => 'Change to '.($order->plan?->name ?? 'a new plan').' at renewal',
                    SubscriptionOrderType::Addon => ($order->addon?->name ?? 'Add-on').($order->quantity > 1 ? ' × '.$order->quantity : ''),
                },
                'total' => $quotation ? (float) $quotation->grand_total : null,
                'balance' => $quotation ? (float) ($money[$quotation->id]['balance'] ?? $quotation->grand_total) : null,
                'quotation_number' => $quotation?->quotation_number,
                'raised_on' => $order->created_at?->format('d M Y'),
                'can_pay' => $waiting && $quotation !== null && (bool) $user?->can('recordPayment', $quotation),
            ];
        })->values()->all();
    }

    private function apply(SubscriptionOrder $order): void
    {
        $subscription = $order->subscription()->with(['plan', 'organization', 'clinic'])->firstOrFail();
        $actor = $order->requested_by_id ? User::find($order->requested_by_id) : null;

        if ($order->type === SubscriptionOrderType::Upgrade) {
            $this->actions->changePlan($subscription, CompanyPlan::findOrFail($order->company_plan_id), $actor, [
                'adopt_plan_limits' => true,
                'mrr' => (float) $order->new_monthly,
            ]);

            return;
        }

        if ($order->type === SubscriptionOrderType::Addon) {
            /* The add-on is added to what is paid today, so a contract with no figure starts from its plan's. */
            if ($subscription->mrr === null) {
                $subscription->mrr = $this->monthlyOf($subscription);
            }

            $this->actions->addAddon($subscription, CompanyPackageAddon::findOrFail($order->company_package_addon_id), $order->quantity, $actor, addToMrr: true);

            return;
        }

        $scheduled = $this->scheduledChange($subscription);

        if ($scheduled?->plan && $scheduled->company_plan_id !== $subscription->company_plan_id) {
            $subscription = $this->actions->changePlan($subscription, $scheduled->plan, $actor, ['adopt_plan_limits' => true]);
        }

        $scheduled?->update(['status' => SubscriptionOrderStatus::Applied, 'applied_at' => now()]);

        $this->actions->renew($subscription, (int) $order->months, $actor, ['mrr' => (float) $order->new_monthly]);
    }

    /**
     * Raise the bill for a change and hold the change until it is paid.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function bill(
        CompanySubscription $subscription,
        SubscriptionOrderType $type,
        string $title,
        int $quantity,
        float $unit,
        array $attributes,
        ?User $actor,
    ): SubscriptionOrder {
        if ($unit <= 0) {
            throw new InvalidArgumentException('There is nothing to charge for the days left. Renew the contract first.');
        }

        $deal = $this->dealFor($subscription)
            ?? throw new InvalidArgumentException('This customer has no deal on record, so there is nothing to bill against.');

        return DB::transaction(function () use ($subscription, $type, $title, $quantity, $unit, $attributes, $actor, $deal) {
            /* One renewal and one plan change wait at a time; a newer request replaces the older. */
            match ($type) {
                SubscriptionOrderType::Renewal => $this->closeOpen($subscription, [SubscriptionOrderType::Renewal]),
                SubscriptionOrderType::Upgrade => $this->closeOpen($subscription, [SubscriptionOrderType::Upgrade, SubscriptionOrderType::Downgrade]),
                default => null,
            };

            $quotation = $this->workspace->createQuotation($deal, [
                'standalone' => true,
                'valid_until' => now()->addDays(self::BILL_VALID_DAYS),
                'notes' => $title.'.',
            ], [[
                'title' => $title,
                'item_type' => $type === SubscriptionOrderType::Addon ? 'addon' : 'custom',
                'company_package_addon_id' => $attributes['company_package_addon_id'] ?? null,
                'quantity' => $quantity,
                'unit_price' => $unit,
            ]], $actor ?? $deal->assignedUser);

            /* Priced from the catalogue with no discount, so there is nothing for anyone to approve. */
            $quotation->forceFill(['status' => QuotationStatus::Approved, 'approved_at' => now()])->save();

            return SubscriptionOrder::create($attributes + [
                'company_subscription_id' => $subscription->id,
                'organization_id' => $subscription->organization_id,
                'type' => $type,
                'status' => SubscriptionOrderStatus::AwaitingPayment,
                /* Before GST, like every other figure revenue is counted in. */
                'amount' => (float) $quotation->taxable_amount,
                'company_quotation_id' => $quotation->id,
                'requested_by_id' => $actor?->id,
            ]);
        });
    }

    /**
     * @param  list<SubscriptionOrderType>  $types
     */
    private function closeOpen(CompanySubscription $subscription, array $types): void
    {
        SubscriptionOrder::query()
            ->with('quotation')
            ->where('company_subscription_id', $subscription->id)
            ->whereIn('type', $types)
            ->open()
            ->get()
            ->each(fn (SubscriptionOrder $order) => $this->cancel($order));
    }

    private function assertRunning(CompanySubscription $subscription): void
    {
        if ($subscription->canceled_at || ! $subscription->ends_at || $subscription->ends_at->isPast()) {
            throw new InvalidArgumentException('The contract has ended. Renew it first.');
        }

        if ($subscription->trial_ends_at) {
            throw new InvalidArgumentException('This is still a trial. Win the deal to turn it into a paid contract.');
        }
    }

    /** A smaller plan is only booked when the clinic already fits inside it. */
    private function assertFits(CompanySubscription $subscription, CompanyPlan $plan): void
    {
        $clinic = $subscription->clinic;

        if (! $clinic) {
            return;
        }

        $extra = fn (string $type): int => (int) $subscription->addons()->where('addon_type', $type)->where('is_active', true)->sum('quantity');

        $checks = [
            'users' => [(int) $plan->max_users + $extra('additional_users'), $this->limits->getCurrentUserCount($clinic)],
            'doctors' => [(int) $plan->max_doctors + $extra('additional_doctors'), $this->limits->getCurrentDoctorCount($clinic)],
            'branches' => [(int) $plan->max_branches + $extra('extra_branch'), $this->limits->getCurrentBranchCount($clinic)],
        ];

        foreach ($checks as $noun => [$allowed, $used]) {
            if ($used > $allowed) {
                throw new InvalidArgumentException("The clinic uses {$used} {$noun}; {$plan->name} allows {$allowed}. Reduce their use first.");
            }
        }
    }

    private function addonMonthly(CompanySubscription $subscription): float
    {
        return $this->gst->netOfListPrice((float) $subscription->addons()->where('is_active', true)->get()->sum(fn ($addon) => (float) $addon->price * (int) $addon->quantity));
    }
}
