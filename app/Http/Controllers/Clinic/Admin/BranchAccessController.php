<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\ClinicEmployee;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Staff\BranchRoles;
use App\Services\Staff\StaffDirectory;
use App\Services\Staff\TeamLinks;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who works at which branch with which roles, and setting a person's roles
 * branch by branch.
 *
 * Reading is behind `staff.manage` and shows only the branches and people the
 * manager reaches. Changing roles is its own permission (`roles.manage`),
 * needs Owner Mode, and re-checks that the person and every branch named are
 * ones this manager may touch.
 */
class BranchAccessController extends Controller
{
    public function __construct(
        protected ClinicContext $context,
        protected BranchRoles $roles,
        protected StaffDirectory $directory,
    ) {}

    public function index(): Response
    {
        return Inertia::render('ClinicPortal/Staff/BranchAccess', [
            ...$this->roles->matrix($this->context->clinic(), $this->context->membership()),
            'canChangeRoles' => (bool) request()->user()?->hasClinicPermission(ClinicPermission::RolesManage),
            'links' => [
                ...TeamLinks::tabs(),
                'profile' => route('admin.employees.show', ['employee' => '__ID__']),
                'branchRoles' => route('admin.branch-access.update', ['employee' => '__ID__']),
            ],
        ]);
    }

    public function update(Request $request, ClinicEmployee $employee): RedirectResponse
    {
        $clinic = $this->context->clinic();
        abort_unless($this->directory->canSee($employee, $clinic, $this->context->membership()), 403);

        $data = $request->validate([
            'branches' => ['required', 'array', 'min:1'],
            'branches.*.branch_id' => ['required', 'integer'],
            'branches.*.roles' => ['present', 'array'],
            'branches.*.roles.*' => ['string'],
        ]);

        $rolesByBranch = [];
        foreach ($data['branches'] as $entry) {
            $rolesByBranch[(int) $entry['branch_id']] = array_values($entry['roles']);
        }

        app(OwnerMode::class)->requireForSensitiveAction($request->user(), 'staff.roles', OwnerMode::STANDARD, ['employee_id' => $employee->id]);

        try {
            $this->roles->update($employee, $clinic, $this->context->membership(), $rolesByBranch);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$employee->name}'s roles are saved.");
    }
}
