<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Services\Business\CollectionHealth;
use App\Services\Clinical\ImagingRequests;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientDirectory;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicWorkspaces;
use App\Support\Dashboard\ClinicNumbers;
use App\Support\Dashboards\DashboardEngine;
use App\Support\Dashboards\DashboardFocus;
use App\Support\Dashboards\DashboardRange;
use App\Support\Dashboards\WidgetRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * `clinic.dashboard`: the one Dashboard. What is on it follows what the member
 * may do (`WidgetRegistry`), never their role's name; the server sends only
 * that, and only for the widgets they keep on it.
 */
class ClinicDashboardController extends Controller
{
    public function __construct(
        protected ClinicContext $clinicContext,
        protected ClinicAccess $access,
    ) {}

    public function index(Request $request, DashboardEngine $dashboard, ClinicNumbers $numbers): Response|RedirectResponse
    {
        $routeParameters = array_filter(['clinic' => $request->route('clinic')], fn ($value) => is_string($value));

        // A member with nothing to see here (no permissions, or no branch) goes to their messages.
        if (! ClinicWorkspaces::hasDashboard($this->access)) {
            return redirect()->to(ClinicWorkspaces::landing($this->access, $routeParameters));
        }

        // A member with no branch access sees no branch's figures.
        $this->clinicContext->branchScopeOrAbort();
        $query = $request->query();

        $membership = $this->clinicContext->membership();
        $branch = $this->clinicContext->branch();
        $branchCount = $membership ? $membership->accessibleActiveBranches()->count() : 0;
        // Only the owner may look across every branch at once; anyone else with several picks one.
        $allBranches = $branch === null && $this->access->ownerModeActive() && $branchCount > 1;
        $needsBranch = $branch === null && ! $this->access->ownerModeActive() && $branchCount > 1;

        $layout = $needsBranch ? [] : $dashboard->layout();
        $props = [
            'title' => 'Dashboard',
            'section_labels' => app(DashboardFocus::class)->sections(),
            'layout' => $layout,
            // Each section with an analysis has its own dates; today's figures are always today's.
            'ranges' => fn () => $needsBranch ? [] : $dashboard->ranges($query),
            'actions' => fn () => $needsBranch ? [] : $dashboard->data($query, $routeParameters, actions: true),
            // The figures and lists arrive after the page, each holding its place with a skeleton until then.
            'widgets' => Inertia::defer(fn () => $needsBranch ? [] : $dashboard->data($query, $routeParameters, actions: false)),
            'popups' => fn () => $dashboard->popups(DashboardRange::fromQuery([]), $routeParameters),
            'scope' => [
                'branch' => $branch ? ['id' => $branch->id, 'name' => $branch->name] : null,
                'all_branches' => $allBranches,
                'needs_branch' => $needsBranch,
            ],
            'is_owner' => (bool) $membership?->is_primary_owner,
        ];

        // The numbers for chosen dates and a doctor, both read from the address.
        if (collect($layout)->contains(fn (array $widget) => $widget['id'] === 'numbers' && ! $widget['hidden'])) {
            $props['numbers'] = fn () => $numbers->build($request->query(), $routeParameters);
        }

        return Inertia::render('ClinicPortal/Dashboard/Index', $props);
    }

    /** The dashboard's patient popup: name, number and where to go, for patients at the member's branches. */
    public function patients(Request $request, PatientBranchAccess $branchAccess, PatientDirectory $directory, DashboardEngine $dashboard): JsonResponse
    {
        abort_unless($this->access->allows(['permissions' => [ClinicPermission::PatientSearch->value], 'module' => 'patients']), 403);
        $query = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:80']])['q'] ?? ''));
        if (mb_strlen($query) < 2) {
            return response()->json(['patients' => []]);
        }
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $mayOpen = $this->access->allows(['permissions' => [ClinicPermission::PatientView->value]]);
        $routeParameters = array_filter(['clinic' => $request->route('clinic')], fn ($value) => is_string($value));

        // A doctor finds their own patients here; someone who only takes images finds those with a request open.
        $doctor = $dashboard->ownPatientsOnly() ? $this->clinicContext->currentEmployee() : null;
        $imaging = $dashboard->imagingPatientsOnly();

        return response()->json([
            'patients' => $branchAccess->restrict(Patient::query()->where('patients.clinic_id', $clinic->id))
                ->when($doctor, fn ($patients) => $patients->whereIn('patients.id', $directory->ownPatientIds($clinic->id, $doctor->id, $branchAccess->branchIds())))
                ->when($imaging, fn ($patients) => $patients->whereIn('patients.id', ImagingRequests::openPatientIds($clinic->id, $branchAccess->branchIds())))
                ->matchingSearch($query)->limit(8)->get()
                ->map(fn (Patient $patient) => [
                    'id' => $patient->id,
                    'name' => $patient->full_name,
                    'uhid' => $patient->uhid,
                    'href' => $mayOpen ? route('clinic.patients.show', $routeParameters + ['patient' => $patient->id], false) : null,
                    'upload_url' => route('clinic.patients.documents.store', $routeParameters + ['patient' => $patient->id], false),
                ])->values()->all(),
        ]);
    }

    /** The owner's money target for a month; empty takes it away. */
    public function updateTarget(Request $request, CollectionHealth $health): RedirectResponse
    {
        abort_unless($this->access->isOwner() && $this->access->ownerModeActive(), 403);

        $data = $request->validate(['amount' => ['present', 'nullable', 'integer', 'min:1', 'max:1000000000']]);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $health->setTarget($clinic, $data['amount'] === null ? null : (float) $data['amount'], $request->user());

        return back()->with('success', $data['amount'] === null ? 'Monthly target removed.' : 'Monthly target saved.');
    }
}
