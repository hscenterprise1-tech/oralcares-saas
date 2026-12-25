<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Services\CommandCenter\AlertsService;
use App\Services\CommandCenter\CommandCenterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * The Super Admin Command Center.
 *
 * Every route here sits behind the `company.command-center` gate. The page
 * itself reads; the only writes are the four things a person does to an alert —
 * acknowledge it, give it an owner, resolve it with a note, reopen it — and each
 * is validated, authorized against the alert the viewer can actually see, and
 * recorded in the security trail. Approvals are decided on their own module's
 * route, never here.
 */
class CommandCenterController extends Controller
{
    public function __construct(
        protected CommandCenterService $center,
        protected AlertsService $alerts,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Company/CommandCenter/Index', [
            'commandCenter' => $this->center->build($request->user(), (string) $request->input('period', 'month')),
        ]);
    }

    /**
     * Ask for the whole-book figures to be counted again, and return at once.
     *
     * Nothing is counted here: the request goes to a queue worker, one per set at a time, and the page
     * shows the figures it has (with their time) until the new ones land. Asking for a set that is
     * already queued or running is answered as such, not queued again. Also the way to try again after a failure.
     */
    public function refresh(Request $request): RedirectResponse
    {
        $data = $request->validate(['period' => ['nullable', 'string', 'max:20']]);

        $result = $this->center->requestRefresh($request->user(), (string) ($data['period'] ?? 'month'), retry: true);

        return match ($result) {
            'queued' => back()->with('success', 'Refresh requested. The figures update here as soon as they are counted.'),
            'already' => back()->with('success', 'A refresh is already on its way.'),
            'disabled' => back()->with('success', 'Figures are counted on every read here, so there is nothing to refresh.'),
            default => back()->withErrors(['figures' => 'The refresh could not be requested. Try again in a moment.']),
        };
    }

    public function acknowledge(Request $request): RedirectResponse
    {
        $data = $request->validate(['ref' => ['required', 'string', 'max:200'], 'note' => ['nullable', 'string', 'max:1000']]);

        return $this->act($request, $data['ref'], fn (array $alert) => $this->alerts->acknowledge($request->user(), $alert, $data['note'] ?? null), 'Alert acknowledged.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ref' => ['required', 'string', 'max:200'],
            'assignee_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return $this->act($request, $data['ref'], fn (array $alert) => $this->alerts->assign($request->user(), $alert, (int) $data['assignee_id'], $data['note'] ?? null), 'Alert assigned.');
    }

    public function resolve(Request $request): RedirectResponse
    {
        $data = $request->validate(['ref' => ['required', 'string', 'max:200'], 'note' => ['required', 'string', 'min:3', 'max:1000']]);

        return $this->act($request, $data['ref'], fn (array $alert) => $this->alerts->resolve($request->user(), $alert, $data['note']), 'Alert resolved.');
    }

    public function reopen(Request $request): RedirectResponse
    {
        $data = $request->validate(['ref' => ['required', 'string', 'max:200'], 'note' => ['nullable', 'string', 'max:1000']]);

        return $this->act($request, $data['ref'], fn (array $alert) => $this->alerts->reopen($request->user(), $alert, $data['note'] ?? null), 'Alert reopened.');
    }

    /**
     * Run one alert action against an alert that is real and visible to this viewer.
     *
     * The reference is looked up among the alerts derived for this viewer just now,
     * so a made-up reference, an alert whose cause has gone and an alert built
     * from a block the viewer may not see are all the same answer: not found.
     */
    protected function act(Request $request, string $ref, callable $do, string $done): RedirectResponse
    {
        $alert = $this->center->alertFor($request->user(), $ref);

        if ($alert === null) {
            return back()->withErrors(['alert' => 'That alert is no longer active.']);
        }

        try {
            $do($alert);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['alert' => $e->getMessage()]);
        }

        return back()->with('success', $done);
    }
}
