<?php

namespace App\Http\Controllers\Company\Operations;

use App\Http\Controllers\Controller;
use App\Models\CompanySupportReply;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Ready replies and help articles for the support desk. */
class SupportLibraryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Company/Operations/SupportLibrary', [
            'items' => CompanySupportReply::orderBy('kind')->orderBy('title')->get(['id', 'kind', 'title', 'category', 'body'])->all(),
            'can' => ['manage' => Gate::allows('manage-support')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-support');

        CompanySupportReply::create($this->validated($request) + ['updated_by' => $request->user()->id]);

        return back()->with('success', 'Saved to the library.');
    }

    public function update(Request $request, CompanySupportReply $reply): RedirectResponse
    {
        Gate::authorize('manage-support');

        $reply->update($this->validated($request) + ['updated_by' => $request->user()->id]);

        return back()->with('success', 'Saved.');
    }

    public function destroy(CompanySupportReply $reply): RedirectResponse
    {
        Gate::authorize('manage-support');

        $reply->delete();

        return back()->with('success', 'Removed.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'kind' => ['required', Rule::in(CompanySupportReply::KINDS)],
            'title' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
    }
}
