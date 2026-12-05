<?php

namespace App\Http\Controllers\Company\People;

use App\Http\Controllers\Controller;
use App\Models\CompanyAnnouncement;
use App\Models\CompanyEmployee;
use App\Services\People\WorkplaceNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notices to the whole company. Everyone reads them; HR writes them.
 */
class AnnouncementController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Company/People/Announcements', [
            'announcements' => CompanyAnnouncement::with('publisher:id,name')
                ->orderByDesc('pinned')->orderByDesc('id')->limit(100)->get()
                ->map(fn (CompanyAnnouncement $notice) => self::row($notice))->all(),
            'can' => ['manage' => Gate::allows('manage-employees')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $validated = $this->validated($request);

        $notice = CompanyAnnouncement::create($validated + ['published_by' => $request->user()->id]);

        $notifier = app(WorkplaceNotifier::class);
        $notifier->send(
            $notifier->staff()->where('id', '!=', $request->user()->id)->values(),
            'New announcement',
            $notice->title,
            route('company.people.announcements.index'),
        );

        return back()->with('success', 'Announcement published.');
    }

    /** A correction, not a new notice: nobody is notified again. */
    public function update(Request $request, CompanyAnnouncement $announcement): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $announcement->update($this->validated($request));

        return back()->with('success', 'Announcement saved.');
    }

    public function destroy(CompanyAnnouncement $announcement): RedirectResponse
    {
        Gate::authorize('manage-employees');

        $announcement->delete();

        return back()->with('success', 'Announcement removed.');
    }

    /** @return array<string, mixed> */
    public static function row(CompanyAnnouncement $notice): array
    {
        return [
            'id' => $notice->id,
            'title' => $notice->title,
            'body' => $notice->body,
            'pinned' => $notice->pinned,
            'by' => $notice->publisher?->name,
            'published' => CompanyEmployee::localDate($notice->created_at),
            'expires_on' => $notice->expires_on?->toDateString(),
            'expired' => $notice->expires_on !== null && $notice->expires_on->toDateString() < CompanyEmployee::localDate(now()),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
            'pinned' => ['boolean'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:'.CompanyEmployee::localDate(now())],
        ]);
    }
}
