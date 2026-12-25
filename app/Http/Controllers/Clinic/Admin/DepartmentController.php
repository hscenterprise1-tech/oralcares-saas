<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Concerns\LinksInfrastructurePages;
use App\Http\Controllers\Controller;
use App\Models\ClinicDepartment;
use App\Services\Clinic\BranchAccess;
use App\Services\ClinicContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    use LinksInfrastructurePages;

    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        $departments = ClinicDepartment::query()
            ->orderBy('name')
            ->get(['id', 'name', 'key', 'is_active']);

        return Inertia::render('ClinicPortal/Admin/Departments', [
            'links' => $this->links(),
            'departments' => $departments,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, ClinicContext $context): RedirectResponse
    {
        app(BranchAccess::class)->authorizeClinicWide();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'key' => [
                'required',
                'string',
                'max:50',
                Rule::unique('clinic_departments')->where(function ($query) use ($context) {
                    return $query->where('clinic_id', $context->clinic()->id);
                }),
            ],
            'is_active' => ['boolean'],
        ]);

        $validated['clinic_id'] = $context->clinic()->id;

        ClinicDepartment::create($validated);

        return redirect()->route('admin.departments.index')->with('success', 'Department created successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ClinicDepartment $department, ClinicContext $context): RedirectResponse
    {
        abort_unless($department->clinic_id === $context->clinic()->id, 404);
        app(BranchAccess::class)->authorizeClinicWide();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'key' => [
                'required',
                'string',
                'max:50',
                Rule::unique('clinic_departments')->ignore($department->id)->where(function ($query) use ($context) {
                    return $query->where('clinic_id', $context->clinic()->id);
                }),
            ],
            'is_active' => ['boolean'],
        ]);

        $department->update($validated);

        return redirect()->route('admin.departments.index')->with('success', 'Department updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ClinicDepartment $department, ClinicContext $context): RedirectResponse
    {
        abort_unless($department->clinic_id === $context->clinic()->id, 404);
        app(BranchAccess::class)->authorizeClinicWide();

        $department->delete();

        return redirect()->route('admin.departments.index')->with('success', 'Department deleted successfully.');
    }
}
