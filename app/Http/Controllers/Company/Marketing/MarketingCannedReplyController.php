<?php

namespace App\Http\Controllers\Company\Marketing;

use App\Http\Controllers\Controller;
use App\Models\MarketingCannedReply;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Saved replies for the inbox composer.
 *
 * Anyone who can use the inbox can keep replies of their own. A reply shared with the
 * whole team changes what every rep sends, so only someone who manages Marketing
 * settings may create, edit or remove one.
 */
class MarketingCannedReplyController extends Controller
{
    /** Every reply the reader may use, most used first. */
    public function index(Request $request): JsonResponse
    {
        $replies = MarketingCannedReply::query()
            ->visibleTo($request->user())
            ->orderByDesc('uses')
            ->orderBy('title')
            ->get(['id', 'user_id', 'title', 'body', 'uses'])
            ->map(fn (MarketingCannedReply $reply) => [
                'id' => $reply->id,
                'title' => $reply->title,
                'body' => $reply->body,
                'uses' => $reply->uses,
                'shared' => $reply->isShared(),
                'mine' => $reply->user_id === $request->user()->id,
            ]);

        return response()->json($replies);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        $shared = (bool) ($validated['shared'] ?? false);

        if ($shared) {
            Gate::authorize('manage-marketing-settings');
        }

        MarketingCannedReply::create([
            'organization_id' => $request->user()->resolveOrganizationId(),
            'user_id' => $shared ? null : $request->user()->id,
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
        ]);

        return back()->with('success', 'Quick reply saved.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $reply = $this->editable($request, $id);

        $validated = $this->validated($request);

        $reply->update([
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
        ]);

        return back()->with('success', 'Quick reply updated.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->editable($request, $id)->delete();

        return back()->with('success', 'Quick reply removed.');
    }

    /** Counted when one is used, so the ones people reach for float to the top. */
    public function used(Request $request, int $id): JsonResponse
    {
        $reply = MarketingCannedReply::query()->visibleTo($request->user())->findOrFail($id);
        $reply->increment('uses');

        return response()->json(['uses' => $reply->uses]);
    }

    /**
     * The reply, if this person may change it: their own, or a shared one and they manage settings.
     */
    protected function editable(Request $request, int $id): MarketingCannedReply
    {
        $reply = MarketingCannedReply::query()->visibleTo($request->user())->findOrFail($id);

        if ($reply->isShared()) {
            Gate::authorize('manage-marketing-settings');
        }

        return $reply;
    }

    /**
     * @return array{title: string, body: string, shared?: bool}
     */
    protected function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:1000'],
            'shared' => ['sometimes', 'boolean'],
        ]);
    }
}
