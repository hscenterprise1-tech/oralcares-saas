<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Concerns\LinksSettingsPages;
use App\Http\Controllers\Controller;
use App\Services\Clinical\Departments;
use App\Services\ClinicContext;
use App\Services\Security\SecurityAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Settings, Departments: who does X-ray, diagnostic lab and dental lab work at this clinic. */
class DepartmentWorkSettingsController extends Controller
{
    use LinksSettingsPages;

    public function __construct(protected ClinicContext $clinicContext, protected Departments $departments) {}

    public function index(): Response
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $current = $this->departments->for($clinic);

        return Inertia::render('ClinicPortal/Settings/Departments', [
            'departments' => collect(Departments::ALL)->map(fn (array $department, string $key) => [
                'key' => $key, 'label' => $department['label'], ...$current[$key],
            ])->values(),
            'modes' => Departments::MODES,
            'links' => $this->settingsLinks($clinic),
            'update_url' => route('admin.settings.departments.update'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $data = $request->validate([
            'department' => ['required', Rule::in(array_keys(Departments::ALL))],
            'mode' => ['required', Rule::in(array_keys(Departments::MODES))],
            'provider' => ['nullable', 'string', 'max:150'],
        ]);
        $before = $this->departments->for($clinic)[$data['department']];
        $this->departments->set($clinic, $data['department'], $data['mode'], $data['provider'] ?? null);
        app(SecurityAudit::class)->record('clinic.department.changed', $clinic, ['department' => $data['department'], 'from' => $before['mode'], 'to' => $data['mode']], ['clinic_id' => $clinic->id]);

        return back()->with('success', 'Saved.');
    }
}
