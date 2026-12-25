<?php

namespace App\Http\Controllers\Company\CustomerSuccess;

use App\Http\Controllers\Controller;
use App\Models\CompanyPlan;
use App\Models\SubscriptionOrder;
use App\Models\User;
use App\Services\CommercialRenewalService;
use App\Services\CRM\GstCalculationService;
use App\Services\CustomerSuccess\SubscriptionOrderService;
use App\Services\Finance\MrrService;
use App\Services\LeadWorkspaceService;
use App\Support\CrmScope;
use App\Support\Specialty\PlanSpecialty;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RenewalController extends Controller
{
    public function __construct(
        protected CommercialRenewalService $renewalService,
        protected LeadWorkspaceService $leadService
    ) {}

    /**
     * Cross-Account Renewals Queue Workspace.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('cs.renewals.view');

        $filters = $request->only(['search', 'horizon', 'window', 'status', 'owner_id', 'account_id', 'sort', 'direction', 'page', 'per_page']);
        $payload = $this->renewalService->getRenewalsPayload($request->user(), $filters);

        // Scoped owners for filter dropdown: users assigned to scoped customer accounts
        $baseScoped = CrmScope::customerAccounts($request->user());
        $eligibleOwners = User::query()
            ->whereIn('id', (clone $baseScoped)->whereNotNull('assigned_user_id')->select('assigned_user_id'))
            ->select('id', 'name', 'email')
            ->orderBy('name')
            ->get();

        return Inertia::render('Company/CustomerSuccess/Renewals/Index', array_merge($payload, [
            'eligibleOwners' => $eligibleOwners,
            /* Bills already waiting on the contracts shown, so one is paid rather than raised twice. */
            'orders' => fn () => app(SubscriptionOrderService::class)->summaries(
                SubscriptionOrder::query()
                    ->whereIn('company_subscription_id', collect($payload['renewals'])->pluck('id'))
                    ->open()
                    ->latest('id')
                    ->get(),
                $request->user(),
            ),
            /*
             * The plan catalogue, so a plan can be changed here.
             *
             * This queue could only raise a CRM *deal* against a customer who
             * had already bought — the pipeline built for winning a stranger.
             * Another year on the plan they already hold is not a sale, so the
             * contract verbs now live on this page.
             */
            /* Named with their specialty, since a renewal keeps the product the customer bought. */
            'plans' => fn () => CompanyPlan::query()
                ->with('features:id,key')
                ->orderBy('name')
                ->get(['id', 'name', 'price', 'billing_period', 'is_active', 'max_users', 'max_doctors', 'max_branches'])
                ->map(fn (CompanyPlan $plan) => [
                    'id' => $plan->id,
                    'name' => $plan->name.(app(PlanSpecialty::class)->label($plan) ? ' · '.app(PlanSpecialty::class)->label($plan) : ''),
                    'monthly' => app(MrrService::class)->monthlyValueOf($plan),
                    'for_sale' => (bool) $plan->is_active,
                    'limits' => "{$plan->max_users} users · {$plan->max_doctors} doctors · {$plan->max_branches} branches",
                ])
                ->values(),
            'gstFactor' => app(GstCalculationService::class)->listPriceOfNet(100) / 100,
            'can' => [
                'manageContract' => Gate::allows('cs.contracts.manage'),
                'viewAccount' => Gate::allows('view-organizations'),
            ],
        ]));
    }
}
