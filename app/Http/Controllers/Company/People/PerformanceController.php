<?php

namespace App\Http\Controllers\Company\People;

use App\Http\Controllers\Controller;
use App\Models\CompanyEmployee;
use App\Models\CompanyGoal;
use App\Models\CompanyReview;
use App\Services\People\GoalProgressService;
use App\Services\People\WorkplaceNotifier;
use App\Support\PeopleScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Goals and reviews. Everyone sees their own goals and the reviews shared with
 * them; whoever manages employees writes both and sees everyone's.
 */
class PerformanceController extends Controller
{
    public function index(Request $request, GoalProgressService $measure): Response
    {
        /* Zero matches no record: somebody without one sees nothing of their own. */
        $mine = PeopleScope::employeeFor($request->user())?->id ?? 0;
        $manages = Gate::allows('manage-employees');

        return Inertia::render('Company/People/Performance', [
            'goals' => CompanyGoal::with('employee.user:id,name')
                ->when(! $manages, fn ($query) => $query->where('employee_id', $mine))
                ->orderByRaw('due_on is null')->orderBy('due_on')->limit(300)->get()
                ->map(function (CompanyGoal $goal) use ($measure) {
                    $achieved = $measure->achieved($goal);

                    return [
                        'id' => $goal->id,
                        'employee' => $goal->employee?->user?->name,
                        'title' => $goal->title,
                        'due_on' => $goal->due_on?->toDateString(),
                        'metric' => $goal->metric,
                        'target' => $goal->target,
                        'starts_on' => $goal->starts_on?->toDateString(),
                        'achieved' => $achieved,
                        'progress' => $measure->percent($goal, $achieved),
                    ];
                })
                /* Reached goals go to the bottom. */
                ->sortBy(fn (array $goal) => $goal['progress'] >= 100)->values()->all(),
            'metrics' => GoalProgressService::METRICS,
            'reviews' => CompanyReview::with(['employee.user:id,name', 'reviewer:id,name'])
                ->when(! $manages, fn ($query) => $query->where('employee_id', $mine)->whereNotNull('shared_at'))
                ->orderByDesc('id')->limit(200)->get()
                ->map(fn (CompanyReview $review) => [
                    'id' => $review->id,
                    'employee' => $review->employee?->user?->name,
                    'period' => $review->period,
                    'rating' => $review->rating,
                    'strengths' => $review->strengths,
                    'improvements' => $review->improvements,
                    'shared' => $review->shared_at !== null,
                    'reviewer' => $review->reviewer?->name,
                ])->all(),
            'employees' => $manages ? CompanyEmployee::with('user:id,name')->get()
                ->reject(fn (CompanyEmployee $e) => in_array($e->employment_status->value, ['terminated', 'resigned'], true))
                ->map(fn (CompanyEmployee $e) => ['id' => $e->id, 'name' => $e->user?->name ?? $e->employee_code])
                ->values()->all() : [],
            'can' => ['manage' => $manages],
        ]);
    }

    public function storeGoal(Request $request): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $validated = $this->goal($request, ['employee_id' => ['required', 'exists:company_employees,id']]);

        $goal = CompanyGoal::create($validated + ['created_by' => $request->user()->id]);

        app(WorkplaceNotifier::class)->send($goal->employee?->user, 'A new goal for you', $goal->title, route('company.performance.index'));

        return back()->with('success', 'Goal set.');
    }

    /** A goal stays with the person it was set for; the rest may be corrected. */
    public function updateGoal(Request $request, CompanyGoal $goal): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $goal->update($this->goal($request));

        return back()->with('success', 'Goal saved.');
    }

    public function progress(Request $request, CompanyGoal $goal): RedirectResponse
    {
        abort_unless($goal->employee_id === PeopleScope::employeeFor($request->user())?->id || Gate::allows('manage-employees'), 403);

        abort_if($goal->metric !== null, 422, 'This goal is counted automatically.');

        $goal->update($request->validate(['progress' => ['required', 'integer', 'min:0', 'max:100']]));

        return back()->with('success', 'Progress saved.');
    }

    /**
     * @param  array<string, array<int, mixed>>  $also
     * @return array<string, mixed>
     */
    private function goal(Request $request, array $also = []): array
    {
        $validated = $request->validate($also + [
            'title' => ['required', 'string', 'max:200'],
            'metric' => ['nullable', Rule::in(array_keys(GoalProgressService::METRICS))],
            'target' => ['nullable', 'required_with:metric', 'integer', 'min:1', 'max:999999999'],
            'starts_on' => ['nullable', 'required_with:metric', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        /* A goal counted by hand carries no target to count against. */
        if (empty($validated['metric'])) {
            $validated = array_merge($validated, ['metric' => null, 'target' => null, 'starts_on' => null]);
        }

        return $validated;
    }

    public function destroyGoal(CompanyGoal $goal): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $goal->delete();

        return back()->with('success', 'Goal removed.');
    }

    public function storeReview(Request $request): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $validated = $request->validate([
            'employee_id' => ['required', 'exists:company_employees,id'],
            'period' => ['required', 'string', 'max:60'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'strengths' => ['nullable', 'string', 'max:3000'],
            'improvements' => ['nullable', 'string', 'max:3000'],
        ]);

        abort_if((int) $validated['employee_id'] === PeopleScope::employeeFor($request->user())?->id, 403, 'You cannot review yourself.');

        CompanyReview::create($validated + ['reviewer_id' => $request->user()->id]);

        return back()->with('success', 'Review saved. Only HR sees it until you share it.');
    }

    public function shareReview(CompanyReview $review): RedirectResponse
    {
        Gate::authorize('manage-employees');

        if ($review->shared_at === null) {
            $review->update(['shared_at' => now()]);
            app(WorkplaceNotifier::class)->send($review->employee?->user, 'Your review is ready', $review->period, route('company.performance.index'));
        }

        return back()->with('success', 'Review shared.');
    }
}
