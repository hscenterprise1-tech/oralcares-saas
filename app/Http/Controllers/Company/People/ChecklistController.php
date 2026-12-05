<?php

namespace App\Http\Controllers\Company\People;

use App\Http\Controllers\Controller;
use App\Models\CompanyChecklistItem;
use App\Models\CompanyEmployee;
use App\Services\People\ChecklistAutomation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * What has to happen when somebody joins, and when somebody leaves.
 */
class ChecklistController extends Controller
{
    /** Start a checklist from its template. Starting twice adds nothing. */
    public function start(Request $request, CompanyEmployee $employee): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $kind = $this->kind($request);

        DB::transaction(function () use ($employee, $kind): void {
            CompanyEmployee::whereKey($employee->id)->lockForUpdate()->first();

            if (CompanyChecklistItem::where('employee_id', $employee->id)->where('kind', $kind)->exists()) {
                return;
            }

            foreach (CompanyChecklistItem::TEMPLATES[$kind] as $position => $title) {
                CompanyChecklistItem::create(['employee_id' => $employee->id, 'kind' => $kind, 'title' => $title, 'position' => $position]);
            }
        });

        return back()->with('success', ucfirst($kind).' checklist ready.');
    }

    public function store(Request $request, CompanyEmployee $employee): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $kind = $this->kind($request);
        $validated = $request->validate(['title' => ['required', 'string', 'max:200']]);

        CompanyChecklistItem::create([
            'employee_id' => $employee->id,
            'kind' => $kind,
            'title' => $validated['title'],
            'position' => 1 + (int) CompanyChecklistItem::where('employee_id', $employee->id)->where('kind', $kind)->max('position'),
        ]);

        return back()->with('success', 'Step added.');
    }

    public function toggle(Request $request, CompanyChecklistItem $item): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $item->update($item->done_at
            ? ['done_at' => null, 'done_by' => null]
            : ['done_at' => now(), 'done_by' => $request->user()->id]);

        return back();
    }

    /** @return list<array{id: int, kind: string, title: string, done: bool}> */
    public static function rows(CompanyEmployee $employee): array
    {
        app(ChecklistAutomation::class)->sync($employee);

        return CompanyChecklistItem::where('employee_id', $employee->id)
            ->orderBy('kind')->orderBy('position')->orderBy('id')->get()
            ->map(fn (CompanyChecklistItem $item) => [
                'id' => $item->id,
                'kind' => $item->kind,
                'title' => $item->title,
                'done' => $item->done_at !== null,
            ])->all();
    }

    private function kind(Request $request): string
    {
        return $request->validate(['kind' => ['required', Rule::in(array_keys(CompanyChecklistItem::TEMPLATES))]])['kind'];
    }
}
