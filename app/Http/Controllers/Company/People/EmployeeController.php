<?php

namespace App\Http\Controllers\Company\People;

use App\EmploymentStatus;
use App\Http\Controllers\Controller;
use App\Models\CompanyCandidate;
use App\Models\CompanyDepartment;
use App\Models\CompanyEmployee;
use App\Models\CompanyTeam;
use App\Models\User;
use App\Services\CompanyEmployeeInvitationService;
use App\Services\CompanyRoleService;
use App\Services\EmployeeWorkspaceService;
use App\Services\People\EmployeeDocumentService;
use App\Support\Company\CompanyRoleCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;
use Throwable;

class EmployeeController extends Controller
{
    public function __construct(
        protected EmployeeWorkspaceService $workspaceService,
        protected CompanyEmployeeInvitationService $invitations,
        protected CompanyRoleService $companyRoles,
    ) {}

    /**
     * Display HQ Employee Directory workspace.
     */
    public function index(Request $request): Response|RedirectResponse
    {
        /* Older links asked the directory to open the form over itself. */
        if ($request->boolean('create')) {
            return redirect()->route('company.people.employees.create');
        }

        $filters = $request->only(['search', 'department_id', 'team_id', 'employment_status']);
        $payload = $this->workspaceService->getEmployeesPayload($filters);

        return Inertia::render('Company/People/EmployeesWorkspace', [
            ...$payload,
            'can' => ['manage' => Gate::allows('manage-employees')],
        ]);
    }

    /**
     * Display single Employee Detail profile page.
     */
    public function show(int $id): Response
    {
        $payload = $this->workspaceService->getEmployeeDetailPayload($id);
        $mayAssign = Gate::allows('roles.manage');
        $employee = Gate::allows('manage-employees') ? CompanyEmployee::find($id) : null;

        return Inertia::render('Company/People/EmployeeDetail', [
            ...$payload,
            'documents' => $employee ? EmployeeDocumentService::rows($employee) : [],
            'checklist' => $employee ? ChecklistController::rows($employee) : [],
            'assignableRoles' => $mayAssign ? $this->roleOptions() : [],
            'can' => [
                'manage' => Gate::allows('manage-employees'),
                'assignRoles' => $mayAssign,
            ],
        ]);
    }

    /**
     * The form for a new member of staff.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('Company/People/EmployeeForm', [
            ...$this->formOptions(),
            'employee' => null,
            'suggestedCode' => $this->workspaceService->nextEmployeeCode(),
            'prefill' => $this->prefillFromCandidate($request->integer('candidate')),
        ]);
    }

    /**
     * What Hiring already knows about someone it hired, so nobody types it twice.
     *
     * Only a candidate marked hired carries across; any other id is ignored rather than refused,
     * so a stale link still opens an ordinary blank form.
     *
     * @return array{name: string, email: string|null, phone: string|null, designation: string, department_id: int|null, notes: string|null}|null
     */
    protected function prefillFromCandidate(int $candidateId): ?array
    {
        $candidate = $candidateId > 0 ? CompanyCandidate::query()->with('opening')->find($candidateId) : null;

        if ($candidate === null || $candidate->stage !== 'hired') {
            return null;
        }

        return [
            'name' => $candidate->name,
            'email' => $candidate->email,
            'phone' => $candidate->phone,
            'designation' => (string) $candidate->opening?->title,
            'department_id' => $candidate->opening?->department_id,
            'notes' => $candidate->notes,
        ];
    }

    /**
     * The same form, filled in, for somebody already on the books.
     */
    public function edit(CompanyEmployee $employee): Response
    {
        $employee->loadMissing('user:id,name,email,phone');

        return Inertia::render('Company/People/EmployeeForm', [
            ...$this->formOptions($employee),
            'employee' => [
                'id' => $employee->id,
                'name' => $employee->user?->name,
                'email' => $employee->user?->email,
                'phone' => $employee->user?->phone,
                'employee_code' => $employee->employee_code,
                'designation' => $employee->designation,
                'department_id' => $employee->department_id,
                'team_id' => $employee->team_id,
                'manager_id' => $employee->manager_id,
                'joining_date' => $employee->joining_date?->toDateString(),
                'notes' => $employee->notes,
            ],
            'suggestedCode' => $employee->employee_code,
        ]);
    }

    /**
     * Store a new Company Employee profile and the sign-in that goes with it.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => ['nullable', 'string', 'regex:/^[0-9+()\-\s]{6,20}$/'],
            'employee_code' => 'nullable|string|max:50|unique:company_employees,employee_code',
            'designation' => 'required|string|max:255',
            'department_id' => 'required|exists:company_departments,id',
            'team_id' => ['nullable', Rule::exists('company_teams', 'id')->where('department_id', $request->integer('department_id'))],
            'manager_id' => 'nullable|exists:company_employees,id',
            'employment_status' => ['nullable', Rule::enum(EmploymentStatus::class)],
            'joining_date' => 'required|date',
            'timezone' => 'nullable|timezone',
            'notes' => 'nullable|string|max:2000',
            'role_id' => ['nullable', Rule::in($this->companyRoles->assignable()->pluck('id')->all())],
            'send_invite' => 'sometimes|boolean',
        ], [
            'team_id.exists' => 'That team is not part of the chosen department.',
            'phone.regex' => 'Enter a phone number using digits, spaces, + ( ) or -.',
            'email.unique' => 'Somebody already signs in with this email address.',
        ]);

        $role = isset($validated['role_id']) ? Role::findById((int) $validated['role_id'], 'web') : null;

        if ($role !== null) {
            Gate::authorize('roles.manage');
            $this->companyRoles->authorizeChange($request->user(), null, $role);
        }

        $invite = (bool) ($validated['send_invite'] ?? false);

        $employee = DB::transaction(function () use ($validated, $role, $invite): CompanyEmployee {
            /*
             * An unguessable password, and nobody ever learns it. The employee
             * chooses their own through the invitation.
             */
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make(Str::random(40)),
                'user_type' => 'company_user',
            ]);

            $employee = CompanyEmployee::create([
                'user_id' => $user->id,
                'employee_code' => $validated['employee_code'] ?? $this->workspaceService->nextEmployeeCode(),
                'designation' => $validated['designation'],
                'department_id' => $validated['department_id'],
                'team_id' => $validated['team_id'] ?? null,
                'manager_id' => $validated['manager_id'] ?? null,
                'employment_status' => $invite
                    ? EmploymentStatus::PendingInvitation->value
                    : ($validated['employment_status'] ?? EmploymentStatus::PendingInvitation->value),
                'joining_date' => $validated['joining_date'],
                'timezone' => $validated['timezone'] ?? 'Asia/Kolkata',
                'notes' => $validated['notes'] ?? null,
            ]);

            if ($role !== null) {
                $this->companyRoles->assign($user, $role);
            }

            return $employee;
        });

        $page = redirect()->route('company.people.employees.show', $employee->id);

        if (! $invite) {
            return $page->with('success', "{$validated['name']} added as {$employee->employee_code}.");
        }

        return $this->sendInvitation($employee, $request->user())
            ? $page->with('success', "{$validated['name']} added. An invitation was emailed to {$validated['email']}.")
            : $page->with('error', "{$validated['name']} was added, but the invitation email could not be sent. Check the mail settings, then send it again from this page.");
    }

    /**
     * Update an existing Company Employee profile.
     *
     * Employment status is not changed here: it goes through the status action,
     * which records it on the audit trail.
     */
    public function update(Request $request, CompanyEmployee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9+()\-\s]{6,20}$/'],
            'designation' => 'required|string|max:255',
            'department_id' => 'required|exists:company_departments,id',
            'team_id' => ['nullable', Rule::exists('company_teams', 'id')->where('department_id', $request->integer('department_id'))],
            'manager_id' => ['nullable', 'exists:company_employees,id', Rule::notIn($this->workspaceService->selfAndReportsOf($employee))],
            'joining_date' => 'required|date',
            'notes' => 'nullable|string|max:2000',
        ], [
            'team_id.exists' => 'That team is not part of the chosen department.',
            'phone.regex' => 'Enter a phone number using digits, spaces, + ( ) or -.',
            'manager_id.not_in' => 'A person cannot report to themselves or to somebody who reports to them.',
        ]);

        DB::transaction(function () use ($employee, $validated): void {
            $employee->update(collect($validated)->except(['name', 'phone'])->all());

            $account = collect($validated)->only(['name', 'phone'])->all();

            if ($account !== []) {
                $employee->user?->update($account);
            }
        });

        return redirect()
            ->route('company.people.employees.show', $employee->id)
            ->with('success', 'Employee profile updated.');
    }

    /**
     * Email the employee a fresh link to set their password.
     */
    public function invite(Request $request, CompanyEmployee $employee): RedirectResponse
    {
        $user = $employee->user;

        if (in_array($employee->employment_status->value, EmploymentStatus::accessEnding(), true)) {
            return back()->with('error', 'This person no longer has access. Change their status before inviting them again.');
        }

        if ($employee->employment_status === EmploymentStatus::Active && $user?->email_verified_at !== null) {
            return back()->with('error', "{$user->name} already signs in. They can reset their password from the sign-in page.");
        }

        /* Only the newest link works. */
        $employee->invitations()
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        return $this->sendInvitation($employee, $request->user())
            ? back()->with('success', "Invitation emailed to {$user->email}.")
            : back()->with('error', 'The invitation email could not be sent. Check the mail settings and try again.');
    }

    /**
     * Transition employee status.
     */
    public function transitionStatus(Request $request, CompanyEmployee $employee): RedirectResponse
    {
        $validated = $request->validate([
            'employment_status' => ['required', Rule::enum(EmploymentStatus::class)],
        ]);

        $this->workspaceService->transitionEmployeeStatus($employee, $validated['employment_status'], $request->user()->id);

        return back()->with('success', "Employee {$employee->employee_code} status updated to {$validated['employment_status']}.");
    }

    /**
     * A mail server that is down must not undo the record that was just saved.
     */
    protected function sendInvitation(CompanyEmployee $employee, User $actor): bool
    {
        try {
            $this->invitations->generateInvitation($employee, $employee->user->email, $actor);

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /**
     * What the add and edit form choose from.
     *
     * @return array<string, mixed>
     */
    protected function formOptions(?CompanyEmployee $editing = null): array
    {
        $excluded = $editing ? $this->workspaceService->selfAndReportsOf($editing) : [];
        $mayAssign = $editing === null && Gate::allows('roles.manage');

        return [
            'departments' => CompanyDepartment::query()->where('status', 'active')->orderBy('sort_order')->get(['id', 'name']),
            'teams' => CompanyTeam::query()->where('status', 'active')->orderBy('name')->get(['id', 'department_id', 'name']),
            'managers' => CompanyEmployee::query()
                ->with('user:id,name')
                ->whereNotIn('id', $excluded)
                ->whereNotIn('employment_status', EmploymentStatus::accessEnding())
                ->get()
                ->map(fn (CompanyEmployee $person) => [
                    'id' => $person->id,
                    'name' => $person->user?->name ?? $person->employee_code,
                    'designation' => $person->designation,
                ])
                ->sortBy('name')
                ->values(),
            'roles' => $mayAssign ? $this->roleOptions() : [],
        ];
    }

    /**
     * Each role with what its holder will find: the page they start on and the
     * areas in their menu, so nobody is given a role blind.
     *
     * @return list<array{id: int, name: string, permissions_count: int, description: ?string, home: string, areas: list<string>}>
     */
    protected function roleOptions(): array
    {
        $catalogue = CompanyRoleCatalogue::roles();

        return $this->companyRoles->assignable()
            ->filter(fn (Role $role) => $this->companyRoles->mayChange(request()->user(), null, $role))
            ->load('permissions:id,name')
            ->map(function (Role $role) use ($catalogue) {
                $permissions = $role->permissions->pluck('name')->all();

                return [
                    'id' => $role->id,
                    'name' => CompanyRoleCatalogue::label($role->name),
                    'permissions_count' => (int) $role->permissions_count,
                    'description' => $catalogue[$role->name]['description'] ?? null,
                    'home' => CompanyRoleCatalogue::homeLabel($catalogue[$role->name]['home'] ?? ''),
                    'areas' => CompanyRoleCatalogue::areasFor($permissions),
                ];
            })
            ->values()
            ->all();
    }
}
