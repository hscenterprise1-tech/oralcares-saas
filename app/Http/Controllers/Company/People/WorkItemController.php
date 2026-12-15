<?php

namespace App\Http\Controllers\Company\People;

use App\Http\Controllers\Controller;
use App\Models\CompanyEmployee;
use App\Models\CompanyWorkItem;
use App\Services\People\WorkplaceNotifier;
use App\Support\PeopleScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Internal tasks for everybody on staff. You see what is yours and what you
 * gave; whoever manages employees sees all of it.
 */
class WorkItemController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $mine = PeopleScope::employeeFor($user)?->id;
        $manages = Gate::allows('manage-employees');

        $items = CompanyWorkItem::with(['assignee.user:id,name', 'creator:id,name'])
            ->when(! $manages, fn (Builder $query) => $query->where(fn (Builder $own) => $own->where('assignee_id', $mine)->orWhere('created_by', $user->id)))
            ->where(fn (Builder $query) => $query->whereNull('done_at')->orWhere('done_at', '>=', now()->subDays(30)))
            ->orderByRaw('done_at is not null')->orderByRaw('due_on is null')->orderBy('due_on')->orderByDesc('id')
            ->limit(300)->get();

        return Inertia::render('Company/People/Tasks', [
            'tasks' => $items->map(fn (CompanyWorkItem $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'notes' => $item->notes,
                'priority' => $item->priority,
                'due_on' => $item->due_on?->toDateString(),
                'overdue' => $item->done_at === null && $item->due_on !== null && $item->due_on->toDateString() < now('Asia/Kolkata')->toDateString(),
                'done' => $item->done_at !== null,
                'assignee' => $item->assignee?->user?->name,
                'assignee_id' => $item->assignee_id,
                'mine' => $item->assignee_id === $mine,
                'by' => $item->creator?->name,
                'removable' => $manages || (int) $item->created_by === (int) $user->id,
            ])->all(),
            /* Names to hand a task to are for people who can hand one out. */
            'employees' => $mine === null && ! $manages ? [] : CompanyEmployee::with('user:id,name')->get()
                ->reject(fn (CompanyEmployee $e) => in_array($e->employment_status->value, ['terminated', 'resigned'], true))
                ->map(fn (CompanyEmployee $e) => ['id' => $e->id, 'name' => $e->user?->name ?? $e->employee_code])
                ->values()->all(),
            'myEmployeeId' => $mine,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /* Company staff only: somebody with no record of their own must manage staff. */
        abort_unless(PeopleScope::employeeFor($request->user()) !== null || Gate::allows('manage-employees'), 403);

        $item = CompanyWorkItem::create($this->validated($request) + ['created_by' => $request->user()->id]);

        $this->tellAssignee($request, $item);

        return back()->with('success', 'Task added.');
    }

    /** Whoever may remove a task may correct it. */
    public function update(Request $request, CompanyWorkItem $item): RedirectResponse
    {
        abort_unless((int) $item->created_by === (int) $request->user()->id || Gate::allows('manage-employees'), 403);

        $item->update($this->validated($request));

        if ($item->wasChanged('assignee_id')) {
            $this->tellAssignee($request, $item->load('assignee.user'));
        }

        return back()->with('success', 'Task saved.');
    }

    public function toggle(Request $request, CompanyWorkItem $item): RedirectResponse
    {
        abort_unless(
            $item->assignee_id === PeopleScope::employeeFor($request->user())?->id
            || (int) $item->created_by === (int) $request->user()->id
            || Gate::allows('manage-employees'),
            403,
        );

        $finishing = $item->done_at === null;
        $item->update(['done_at' => $finishing ? now() : null]);

        if ($finishing && (int) $item->created_by !== (int) $request->user()->id) {
            app(WorkplaceNotifier::class)->send($item->creator, 'Task done', "{$request->user()->name}: {$item->title}", route('company.work.index'));
        }

        return back();
    }

    public function destroy(Request $request, CompanyWorkItem $item): RedirectResponse
    {
        abort_unless((int) $item->created_by === (int) $request->user()->id || Gate::allows('manage-employees'), 403);

        $item->delete();

        return back()->with('success', 'Task removed.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'assignee_id' => ['required', 'exists:company_employees,id'],
            'priority' => ['required', Rule::in(CompanyWorkItem::PRIORITIES)],
            'due_on' => ['nullable', 'date'],
        ]);
    }

    private function tellAssignee(Request $request, CompanyWorkItem $item): void
    {
        $assignee = $item->assignee?->user;

        if ($assignee && $assignee->id !== $request->user()->id) {
            app(WorkplaceNotifier::class)->send($assignee, 'A task for you', "{$request->user()->name}: {$item->title}", route('company.work.index'));
        }
    }
}
