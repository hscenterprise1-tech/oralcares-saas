<?php

namespace App\Http\Controllers\Company\Crm;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Services\CRM\SalesTargetService;
use App\Services\Security\SecurityAudit;
use App\Support\CrmScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SalesTargetController extends Controller
{
    public function __construct(
        protected SalesTargetService $targets,
        protected SecurityAudit $audit,
    ) {}

    /**
     * A master admin belongs to no organisation, so they work in the provider's:
     * the one every deal and every sales rep is filed under.
     */
    protected function organizationId(User $user): int
    {
        return (int) ($user->organization_id ?? Organization::provider()?->id);
    }

    /**
     * Targets against what each rep has closed this month. A rep sees only
     * their own row; a manager sees everyone they manage and can set targets.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $organizationId = $this->organizationId($user);
        $month = $this->targets->monthStart($request->input('month'));
        $canSet = Gate::allows('crm.targets.manage');

        $visibleIds = CrmScope::visibleUserIds($user);
        $rows = $this->targets->progress($organizationId, $month, $visibleIds);

        $reps = $canSet
            ? User::query()
                ->where('organization_id', $organizationId)
                ->when($visibleIds !== null, fn ($q) => $q->whereIn('id', $visibleIds))
                ->orderBy('name')
                ->get(['id', 'name'])
            : collect();

        return Inertia::render('Company/Crm/Targets/Index', [
            'month' => $month->format('Y-m'),
            'monthLabel' => $month->format('F Y'),
            'previousMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonth()->format('Y-m'),
            'rows' => $rows,
            'totals' => [
                'target_revenue' => $rows->sum('target_revenue'),
                'won_revenue' => $rows->sum('won_revenue'),
                /* Closed by the reps who have a target, so the headline percentage compares like with like. */
                'targeted_won_revenue' => $rows->filter(fn ($row) => $row['target_revenue'] !== null)->sum('won_revenue'),
                'forecast_revenue' => $rows->sum('forecast_revenue'),
                'target_deals' => $rows->sum('target_deals'),
                'won_deals' => $rows->sum('won_deals'),
            ],
            'reps' => $reps,
            'canSet' => $canSet,
        ]);
    }

    /**
     * Set or change one rep's target for a month.
     */
    public function store(Request $request)
    {
        Gate::authorize('crm.targets.manage');

        $user = $request->user();
        $validated = $request->validate([
            'user_id' => 'required|integer',
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'target_deals' => 'nullable|integer|min:0|max:100000',
            'target_revenue' => 'nullable|numeric|min:0|max:100000000000',
        ]);

        $organizationId = $this->organizationId($user);
        $rep = User::query()->where('organization_id', $organizationId)->find($validated['user_id']);
        $visibleIds = CrmScope::visibleUserIds($user);
        abort_if(! $rep || ($visibleIds !== null && ! in_array($rep->id, $visibleIds, true)), 404);

        $month = $this->targets->monthStart($validated['month']);

        $target = $this->targets->set(
            $organizationId,
            $rep->id,
            $month,
            isset($validated['target_deals']) ? (int) $validated['target_deals'] : null,
            isset($validated['target_revenue']) ? (float) $validated['target_revenue'] : null,
            $user,
        );

        $this->audit->record('crm.sales_target_set', $target, [
            'rep_user_id' => $rep->id,
            'month' => $month->format('Y-m'),
            'target_deals' => $target->target_deals,
            'target_revenue' => $target->target_revenue,
        ]);

        return back()->with('success', "Target saved for {$rep->name}.");
    }
}
