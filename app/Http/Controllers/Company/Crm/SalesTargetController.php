<?php

namespace App\Http\Controllers\Company\Crm;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\SalesTarget;
use App\Models\User;
use App\Services\CRM\SalesTargetService;
use App\Services\Security\SecurityAudit;
use App\Support\CrmScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        /* Everyone on a sales team is listed, even before their first deal, so a new rep can be given a target. */
        $teamMemberIds = DB::table('team_users')
            ->join('teams', 'teams.id', '=', 'team_users.team_id')
            ->where('teams.organization_id', $organizationId)
            ->pluck('team_users.user_id')
            ->map(fn ($id) => (int) $id)
            ->when($visibleIds !== null, fn ($ids) => $ids->intersect($visibleIds))
            ->unique()
            ->values()
            ->all();

        $rows = $this->targets->progress($organizationId, $month, $visibleIds, $teamMemberIds);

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
                'incentive_earned' => round($rows->sum(fn ($row) => $row['incentive']['earned'] ?? 0), 2),
                'incentive_unpaid' => round($rows->sum(fn ($row) => ($row['incentive'] !== null && $row['incentive']['paid_at'] === null) ? $row['incentive']['earned'] : 0), 2),
            ],
            'reps' => $reps,
            'canSet' => $canSet,
        ]);
    }

    /**
     * Set or change the target and incentive of one rep, or of several at once.
     */
    public function store(Request $request)
    {
        Gate::authorize('crm.targets.manage');

        $user = $request->user();
        $validated = $request->validate([
            'user_id' => 'required_without:user_ids|nullable|integer',
            'user_ids' => 'required_without:user_id|nullable|array|min:1|max:200',
            'user_ids.*' => 'integer',
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'target_deals' => 'nullable|integer|min:0|max:100000',
            'target_revenue' => 'nullable|numeric|min:0|max:100000000000',
            'incentive_bonus' => 'nullable|numeric|min:0|max:100000000000',
            'incentive_commission_percent' => 'nullable|numeric|min:0|max:100',
            'incentive_accelerator_percent' => 'nullable|numeric|min:0|max:100',
        ], [
            'user_id.required_without' => 'Choose at least one rep.',
            'user_ids.required_without' => 'Choose at least one rep.',
            'user_ids.min' => 'Choose at least one rep.',
        ]);

        $organizationId = $this->organizationId($user);
        $ids = collect($validated['user_ids'] ?? [$validated['user_id']])->map(fn ($id) => (int) $id)->unique()->values();
        $reps = User::query()->where('organization_id', $organizationId)->whereIn('id', $ids)->get();
        $visibleIds = CrmScope::visibleUserIds($user);
        abort_if(
            $reps->count() !== $ids->count()
            || ($visibleIds !== null && $reps->contains(fn ($rep) => ! in_array($rep->id, $visibleIds, true))),
            404,
        );

        $month = $this->targets->monthStart($validated['month']);
        $number = fn (string $key) => isset($validated[$key]) ? (float) $validated[$key] : null;
        $values = [
            'target_deals' => isset($validated['target_deals']) ? (int) $validated['target_deals'] : null,
            'target_revenue' => $number('target_revenue'),
            'incentive_bonus' => $number('incentive_bonus'),
            'incentive_commission_percent' => $number('incentive_commission_percent'),
            'incentive_accelerator_percent' => $number('incentive_accelerator_percent'),
        ];

        foreach ($reps as $rep) {
            $target = $this->targets->set($organizationId, $rep->id, $month, $values, $user);

            $this->audit->record('crm.sales_target_set', $target, [
                'rep_user_id' => $rep->id,
                'month' => $month->format('Y-m'),
                'target_deals' => $target->target_deals,
                'target_revenue' => $target->target_revenue,
                'incentive_bonus' => $target->incentive_bonus,
                'incentive_commission_percent' => $target->incentive_commission_percent,
                'incentive_accelerator_percent' => $target->incentive_accelerator_percent,
            ]);
        }

        return back()->with('success', $reps->count() === 1 ? "Target saved for {$reps->first()->name}." : "Target saved for {$reps->count()} reps.");
    }

    /**
     * Start a month from the one before: every rep who has no target yet gets last month's.
     */
    public function copy(Request $request)
    {
        Gate::authorize('crm.targets.manage');

        $user = $request->user();
        $validated = $request->validate(['month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $month = $this->targets->monthStart($validated['month']);

        $copied = $this->targets->copyFromPrevious($this->organizationId($user), $month, CrmScope::visibleUserIds($user), $user);

        if ($copied > 0) {
            $this->audit->record('crm.sales_targets_copied', null, ['month' => $month->format('Y-m'), 'reps' => $copied]);
        }

        return back()->with($copied > 0 ? 'success' : 'warning', $copied > 0
            ? "Copied last month's targets for {$copied} ".($copied === 1 ? 'rep' : 'reps').'.'
            : 'Nothing to copy: last month has no targets, or every rep already has one.');
    }

    /**
     * Record that a rep's incentive for the month has been paid out, or undo it.
     */
    public function paid(Request $request, int $userId)
    {
        Gate::authorize('crm.targets.manage');

        $user = $request->user();
        $validated = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'paid' => 'required|boolean',
        ]);

        $organizationId = $this->organizationId($user);
        $visibleIds = CrmScope::visibleUserIds($user);
        abort_if($visibleIds !== null && ! in_array($userId, $visibleIds, true), 404);

        $month = $this->targets->monthStart($validated['month']);
        $target = SalesTarget::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->whereDate('period_month', $month->toDateString())
            ->firstOrFail();

        $award = $this->targets->awards($month, [$userId])->get($userId);

        if ($award?->payroll_entry_id) {
            return back()->with('warning', 'This incentive is already on a payslip, so it is paid with that salary.');
        }

        $target->update(['incentive_paid_at' => $validated['paid'] ? now() : null]);
        /* Paid by hand keeps it off the payslip; undoing that puts it back in line. */
        $award?->update(['outside_payroll' => $validated['paid']]);

        $this->audit->record('crm.sales_incentive_paid', $target, [
            'rep_user_id' => $userId,
            'month' => $month->format('Y-m'),
            'paid' => (bool) $validated['paid'],
        ]);

        return back()->with('success', $validated['paid'] ? 'Marked as paid.' : 'Marked as not paid.');
    }
}
