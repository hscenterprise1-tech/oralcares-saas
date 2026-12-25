<?php

declare(strict_types=1);

namespace App\Http\Controllers\Company\CustomerSuccess;

use App\Http\Controllers\Controller;
use App\Models\OnboardingProgress;
use App\Models\Organization;
use App\Models\Trial;
use App\Support\CrmScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Clinics that have been sold to, or are trying the product, and are not working yet.
 *
 * The longest waiting come first: a clinic that paid and cannot use what it
 * paid for is the account most likely to be lost before it ever renews.
 */
class SetupController extends Controller
{
    /** Days without a step being ticked before a setup counts as stuck. */
    public const STUCK_DAYS = 7;

    /** How far back "recently went live" looks. */
    public const LIVE_DAYS = 30;

    public function index(Request $request): Response
    {
        Gate::authorize('cs.overview.view');

        $user = $request->user();
        $view = in_array($request->input('view'), ['stuck', 'live'], true) ? (string) $request->input('view') : 'waiting';
        $accountIds = fn () => CrmScope::customerAccounts($user)->select('organizations.id');

        $all = fn () => OnboardingProgress::query()->whereIn('organization_id', $accountIds());
        $waiting = fn () => $all()->where('status', '!=', 'completed');
        $stuck = fn () => $waiting()->where('updated_at', '<=', now()->subDays(self::STUCK_DAYS));
        $live = fn () => $all()->where('status', 'completed')->where('updated_at', '>=', now()->subDays(self::LIVE_DAYS));

        $query = match ($view) {
            'stuck' => $stuck()->orderBy('updated_at'),
            'live' => $live()->orderByDesc('updated_at'),
            default => $waiting()->orderBy('created_at'),
        };

        $page = $query
            ->with(['template.steps', 'organization.assignedUser:id,name', 'organization.snapshot.plan:id,name', 'organization.subscriptions:id,organization_id,trial_ends_at'])
            ->orderBy('id')
            ->paginate(24)
            ->withQueryString();

        return Inertia::render('Company/CustomerSuccess/Setup/Index', [
            'view' => $view,
            'summary' => [
                'waiting' => $waiting()->count(),
                'stuck' => $stuck()->count(),
                'live' => $live()->count(),
                'stuck_days' => self::STUCK_DAYS,
                'live_days' => self::LIVE_DAYS,
            ],
            'rows' => $page->getCollection()
                ->filter(fn (OnboardingProgress $progress) => $progress->organization !== null)
                ->map(fn (OnboardingProgress $progress) => $this->row($progress))
                ->values(),
            'paginator' => [
                'links' => $page->linkCollection(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
            ],
            /* Accounts the system tried to set up and could not: nobody can sign in until somebody looks. */
            'failed' => fn () => Trial::query()
                ->whereIn('customer_organization_id', $accountIds())
                ->whereNotNull('provisioning_error')
                ->latest('id')
                ->limit(10)
                ->get(['id', 'customer_organization_id', 'provisioning_error', 'updated_at'])
                ->map(fn (Trial $trial) => [
                    'trial_id' => $trial->id,
                    'account_id' => $trial->customer_organization_id,
                    'account' => Organization::query()->whereKey($trial->customer_organization_id)->value('name'),
                    'error' => $trial->provisioning_error,
                    'at' => $trial->updated_at?->format('d M Y'),
                ])
                ->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(OnboardingProgress $progress): array
    {
        $organization = $progress->organization;
        $steps = $progress->steps();
        $done = $progress->status === 'completed'
            ? $steps->count()
            : $steps->whereIn('step_key', $progress->completed_steps ?? [])->count();
        $next = $progress->status === 'completed'
            ? null
            : $steps->first(fn ($step) => ! in_array($step->step_key, $progress->completed_steps ?? [], true));

        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'city' => $organization->city,
            'owner' => $organization->assignedUser?->name,
            'mobile' => $organization->mobile ?? $organization->phone ?? null,
            'plan' => $organization->snapshot?->plan?->name,
            'status' => $progress->status,
            /* A contract still carrying a trial date has not been sold: converting it clears the date. */
            'is_trial' => $organization->subscriptions->sortByDesc('id')->first()?->trial_ends_at !== null,
            'steps_total' => $steps->count(),
            'steps_done' => $done,
            'next_step' => $next?->label ?? ($progress->status === 'completed' ? null : str_replace('_', ' ', (string) $progress->current_step)),
            'waiting_days' => (int) $progress->created_at?->diffInDays(now()),
            'quiet_days' => (int) $progress->updated_at?->diffInDays(now()),
            'is_stuck' => $progress->status !== 'completed' && $progress->updated_at?->lte(now()->subDays(self::STUCK_DAYS)),
            'finished_on' => $progress->status === 'completed' ? $progress->updated_at?->format('d M Y') : null,
        ];
    }
}
