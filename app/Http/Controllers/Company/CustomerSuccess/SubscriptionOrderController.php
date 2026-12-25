<?php

namespace App\Http\Controllers\Company\CustomerSuccess;

use App\ActivityType;
use App\Http\Controllers\Controller;
use App\Models\CompanyPackageAddon;
use App\Models\CompanyPlan;
use App\Models\CompanySubscription;
use App\Models\SubscriptionOrder;
use App\Services\CustomerSuccess\SubscriptionOrderService;
use App\SubscriptionOrderStatus;
use App\Support\CrmScope;
use App\Support\Specialty\PlanSpecialty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * A customer's renewals, plan changes and add-ons: billed here, applied by
 * {@see SubscriptionOrderService} the moment the bill is paid.
 */
class SubscriptionOrderController extends Controller
{
    public function __construct(protected SubscriptionOrderService $orders) {}

    public function store(Request $request, CompanySubscription $subscription): RedirectResponse
    {
        $this->assertReachable($request, $subscription);

        $validated = $request->validate([
            'type' => ['required', Rule::in(['renewal', 'plan', 'addon'])],
            'months' => ['required_if:type,renewal', 'nullable', 'integer', 'between:1,60'],
            'company_plan_id' => ['required_if:type,plan', 'nullable', 'integer', 'exists:company_plans,id'],
            'company_package_addon_id' => ['required_if:type,addon', 'nullable', 'integer', 'exists:company_package_addons,id'],
            'quantity' => ['nullable', 'integer', 'between:1,1000'],
        ]);

        if ($validated['type'] === 'plan') {
            $this->assertSameSpecialty($subscription, CompanyPlan::findOrFail($validated['company_plan_id']));
        }

        $order = $this->attempt(fn () => match ($validated['type']) {
            'renewal' => $this->orders->renewal($subscription, (int) $validated['months'], $request->user()),
            'plan' => $this->orders->planChange($subscription, CompanyPlan::findOrFail($validated['company_plan_id']), $request->user()),
            'addon' => $this->orders->addon($subscription, CompanyPackageAddon::findOrFail($validated['company_package_addon_id']), (int) ($validated['quantity'] ?? 1), $request->user()),
        });

        $message = $order->status === SubscriptionOrderStatus::Scheduled
            ? 'Booked. The new plan starts at the next renewal.'
            : sprintf('Bill %s raised for ₹%s with tax. It starts the moment it is paid.', $order->quotation->quotation_number, number_format((float) $order->quotation->grand_total, 2));

        $this->log($request, $subscription, $order->type->label().': '.$message);

        return back()->with('success', $message);
    }

    /**
     * One renewal bill for each contract chosen. A contract that cannot be
     * billed is named rather than stopping the others.
     */
    public function billRenewals(Request $request): RedirectResponse
    {
        Gate::authorize('cs.contracts.manage');

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
            'months' => ['required', 'integer', 'between:1,60'],
        ]);

        $subscriptions = CompanySubscription::query()
            ->with(['plan', 'organization'])
            ->whereIn('id', $validated['ids'])
            ->whereIn('organization_id', CrmScope::customerAccounts($request->user())->select('organizations.id'))
            ->get();

        $raised = 0;
        $skipped = [];

        foreach ($subscriptions as $subscription) {
            try {
                $this->orders->renewal($subscription, (int) $validated['months'], $request->user());
                $raised++;
            } catch (InvalidArgumentException $e) {
                $skipped[] = ($subscription->organization?->name ?? 'Contract '.$subscription->id).': '.$e->getMessage();
            }
        }

        if ($raised === 0) {
            throw ValidationException::withMessages(['order' => implode(' ', $skipped) ?: 'None of those contracts can be billed.']);
        }

        $message = $raised.($raised === 1 ? ' renewal bill raised.' : ' renewal bills raised.');

        return back()->with('success', $skipped === [] ? $message : $message.' Not billed: '.implode(' ', $skipped));
    }

    /** Money received against a bill. */
    public function pay(Request $request, SubscriptionOrder $order): RedirectResponse
    {
        $this->assertReachable($request, $order->subscription);
        abort_if($order->quotation === null, 404);
        Gate::authorize('recordPayment', $order->quotation);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'gateway' => ['required', 'string', 'max:60'],
            'transaction_id' => ['nullable', 'string', 'max:120'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ]);

        $this->attempt(fn () => $this->orders->pay($order, (float) $validated['amount'], $validated['gateway'], $validated['transaction_id'] ?? null, $request->user(), $validated['idempotency_key'] ?? null));

        $message = $order->refresh()->status === SubscriptionOrderStatus::Applied
            ? 'Payment recorded. '.$order->type->label().' is now active.'
            : 'Payment recorded. The change starts once the bill is paid in full.';

        $this->log($request, $order->subscription, $message);

        return back()->with('success', $message);
    }

    public function destroy(Request $request, SubscriptionOrder $order): RedirectResponse
    {
        $this->assertReachable($request, $order->subscription);

        $this->attempt(fn () => $this->orders->cancel($order));
        $this->log($request, $order->subscription, $order->type->label().' cancelled.');

        return back()->with('success', $order->type->label().' cancelled.');
    }

    /**
     * A contract is reachable only through a customer this reader may change.
     */
    private function assertReachable(Request $request, CompanySubscription $subscription): void
    {
        Gate::authorize('cs.contracts.manage');

        abort_unless(
            CrmScope::customerAccounts($request->user())->where('organizations.id', $subscription->organization_id)->exists(),
            404,
        );
    }

    /** A Dental customer is not moved onto the Physio package, nor the reverse; a general package fits either. */
    private function assertSameSpecialty(CompanySubscription $subscription, CompanyPlan $plan): void
    {
        if (! app(PlanSpecialty::class)->fitsPlan($plan, $subscription->plan)) {
            throw ValidationException::withMessages(['company_plan_id' => "\"{$plan->name}\" is for a different specialty than this customer's plan."]);
        }
    }

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $action
     * @return TResult
     */
    private function attempt(callable $action): mixed
    {
        try {
            return $action();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }
    }

    private function log(Request $request, CompanySubscription $subscription, string $description): void
    {
        $subscription->organization?->activities()->create([
            'user_id' => $request->user()?->id,
            'type' => ActivityType::SystemUpdate,
            'description' => $description,
        ]);
    }
}
