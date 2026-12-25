<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\RoleHome\HomeNotifications;
use App\Services\Dashboard\RoleHome\HrHome;
use App\Services\Dashboard\RoleHome\OperationsHome;
use App\Services\Dashboard\RoleHome\RoleHomeDashboard;
use App\Services\Dashboard\RoleHome\SupportHome;
use App\Services\Dashboard\RoleHome\SystemAdminHome;
use App\Support\Company\HomePeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The home pages of the roles that have no dashboard of their own elsewhere: People (HR), Support and customers, and
 * Operations. Every page is read-only and built block by block under each block's own permission; the page itself needs
 * only the permission that makes it that role's page.
 */
class RoleHomeController extends Controller
{
    public function hr(Request $request, HrHome $home): Response
    {
        Gate::authorize('view-employees');

        return $this->render($request, $home);
    }

    public function support(Request $request, SupportHome $home): Response
    {
        Gate::authorize('view-support');

        return $this->render($request, $home);
    }

    public function operations(Request $request, OperationsHome $home): Response
    {
        abort_unless(OperationsHome::opensFor($request->user()), 403);

        return $this->render($request, $home);
    }

    public function admin(Request $request, SystemAdminHome $home): Response
    {
        abort_unless(SystemAdminHome::opensFor($request->user()), 403);

        return $this->render($request, $home);
    }

    /**
     * What is true now arrives with the page; the period figures, the person's own work, the team, the queues and the
     * notifications arrive straight after it as one deferred request, each in its own envelope, so one that cannot be
     * read shows its own error and a retry and does not blank the rest.
     *
     * Nothing is read from the request but the period (`period`, `from`, `to`): there is no parameter that names another
     * person, team or scope, and the person is always the signed-in user.
     */
    private function render(Request $request, RoleHomeDashboard $home): Response
    {
        $user = $request->user();
        $period = HomePeriod::fromQuery($request->only(['period', 'from', 'to']));

        return Inertia::render('Company/Home/Index', [
            'home' => $home->build($user),
            'period' => $period->toArray(),
            'flow' => Inertia::defer(fn () => $this->safely(fn () => $home->flow($user, $period)), 'sections'),
            'personal' => Inertia::defer(fn () => $this->safely(fn () => $home->personal($user, $period)), 'sections'),
            'team' => Inertia::defer(fn () => $this->safely(fn () => $home->team($user, $period)), 'sections'),
            'queues' => Inertia::defer(fn () => $this->safely(fn () => $home->queues($user)), 'sections'),
            'notifications' => Inertia::defer(fn () => $this->safely(fn () => app(HomeNotifications::class)->forUser($user)), 'sections'),
        ]);
    }

    /**
     * @param  callable(): mixed  $read
     * @return array{status: 'ok'|'error', data: mixed, message: ?string}
     */
    private function safely(callable $read): array
    {
        try {
            return ['status' => 'ok', 'data' => $read(), 'message' => null];
        } catch (Throwable $e) {
            report($e);

            return ['status' => 'error', 'data' => null, 'message' => 'This part could not be read just now.'];
        }
    }
}
