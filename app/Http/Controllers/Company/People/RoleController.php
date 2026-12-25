<?php

namespace App\Http\Controllers\Company\People;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CompanyRoleService;
use App\Support\Company\CompanyPermissionGuide;
use App\Support\Company\CompanyRoleCatalogue;
use App\UserType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Who holds which role, and what a role grants.
 *
 * Fourteen roles and roughly ninety permissions have existed with no way to see
 * either. This surfaces them and lets a role be given to or taken from a person.
 *
 * Roles themselves are read-only here, deliberately. `spatie_roles` carries
 * `id`, `branch_id`, `name` and `guard_name` — there is no column marking a role
 * as a system role, and every seeded role has a null `branch_id`, which the
 * seeders describe as the template scope. Offering edit or delete would mean
 * inventing the rule that decides whether `Organization Admin` may be stripped
 * of its permissions, and that decision is not this batch's to make.
 *
 * Assignment goes through `CompanyRoleService`, which writes in the company's
 * own permission team so that what is given here applies on every page.
 */
class RoleController extends Controller
{
    public function __construct(protected CompanyRoleService $companyRoles) {}

    /**
     * Permission names come in four conventions — `view-crm`, `crm.view`,
     * `view_crm` and `manage billing`. Grouping reads the subject out of each
     * shape so the matrix is legible without renaming anything.
     */
    protected function moduleOf(string $permission): string
    {
        if (str_contains($permission, '.')) {
            return Str::headline(explode('.', $permission)[0]);
        }

        $normalised = str_replace(['-', '_'], ' ', $permission);
        $words = array_values(array_filter(explode(' ', $normalised)));

        /* Drop a leading verb so `view-crm` and `manage-employees` both group by subject. */
        if (count($words) > 1 && in_array($words[0], ['view', 'manage', 'create', 'edit', 'delete'], true)) {
            array_shift($words);
        }

        return Str::headline($words[0] ?? 'other');
    }

    public function index(): Response
    {
        Gate::authorize('roles.manage');

        $catalogue = CompanyRoleCatalogue::roles();
        $order = array_flip(array_keys($catalogue));
        $customised = $this->companyRoles->customisedRoleNames();

        $roles = $this->companyRoles->assignable()
            ->load('permissions:id,name')
            ->sortBy(fn (Role $role) => $order[$role->name] ?? count($order))
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => CompanyRoleCatalogue::label($role->name),
                'customised' => in_array($role->name, $customised, true),
                'guard_name' => $role->guard_name,
                'permissions_count' => $role->permissions_count,
                'users_count' => $this->companyRoles->holderIds($role)->count(),
                /*
                 * The seeders call a null branch the template scope. Reported
                 * rather than acted on: nothing here edits a role.
                 */
                'is_template' => $role->branch_id === null,
                /* What somebody given this role finds when they sign in. */
                'description' => $catalogue[$role->name]['description'] ?? null,
                'home' => CompanyRoleCatalogue::homeLabel($catalogue[$role->name]['home'] ?? ''),
                'areas' => CompanyRoleCatalogue::areasFor($role->permissions->pluck('name')->all()),
            ])
            ->values();

        return Inertia::render('Company/People/RolesWorkspace', [
            'roles' => $roles,
            'permissionCount' => Permission::count(),
        ]);
    }

    public function show(Role $role): Response
    {
        Gate::authorize('roles.manage');
        abort_if($this->companyRoles->isClinicRole($role), 404);

        $granted = $role->permissions->pluck('name')->all();

        /* Only the company permissions, in plain words and menu order; the same list the edit accepts. */
        $matrix = collect(CompanyPermissionGuide::groups())->map(fn (array $group) => [
            'module' => $group['module'],
            'permissions' => collect($group['permissions'])->map(fn (array $permission) => $permission + [
                'granted' => in_array($permission['name'], $granted, true),
            ])->values(),
        ])->values();

        $holders = User::query()
            ->whereIn('id', $this->companyRoles->holderIds($role))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'user_type'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'user_type' => $user->user_type?->value ?? (string) $user->user_type,
            ])
            ->values();

        return Inertia::render('Company/People/RoleDetail', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => CompanyRoleCatalogue::label($role->name),
                'description' => CompanyRoleCatalogue::roles()[$role->name]['description'] ?? null,
                'guard_name' => $role->guard_name,
                'is_template' => $role->branch_id === null,
                'permissions_count' => $role->permissions->count(),
                'customised' => in_array($role->name, $this->companyRoles->customisedRoleNames(), true),
                /* The CEO role is fixed, and a role the company does not use yet is not edited. */
                'editable' => CompanyRoleCatalogue::isActive($role->name) && ! in_array($role->name, CompanyRoleService::PROTECTED, true),
                'recommended' => CompanyRoleCatalogue::roles()[$role->name]['permissions'] ?? null,
            ],
            'matrix' => $matrix,
            'holders' => $holders,
            'locked' => ! $this->companyRoles->mayChange(request()->user(), null, $role),
            /* Only people who work for the company: a clinic's staff are not handed HQ roles from here. */
            'assignableUsers' => User::query()
                ->whereIn('user_type', [UserType::CompanyUser->value, UserType::MasterAdmin->value])
                ->whereNotIn('id', $holders->pluck('id'))
                ->when(! request()->user()->isMasterAdmin(), fn ($query) => $query->whereKeyNot(request()->user()->id))
                ->orderBy('name')
                ->limit(200)
                ->get(['id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])
                ->values(),
        ]);
    }

    /**
     * Decide what a role may do. Only the CEO and the master admin reach this (`roles.manage`); the CEO role itself is never
     * edited, a role the company does not use yet is not edited, and a permission that cannot be delegated is refused.
     */
    public function updatePermissions(Request $request, Role $role)
    {
        $this->authorizeEdit($role);

        $validated = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(CompanyPermissionGuide::names())],
        ]);

        $names = array_values(array_unique($validated['permissions']));
        $forbidden = array_values(array_filter($names, fn (string $name) => ! CompanyPermissionGuide::delegable($name)));

        abort_if($forbidden !== [], 422, 'Only the CEO can hold: '.implode(', ', $forbidden).'.');

        $result = $this->companyRoles->setPermissions($role, $names);

        if ($result['added'] === [] && $result['removed'] === []) {
            return back()->with('success', 'Nothing changed.');
        }

        return back()->with('success', CompanyRoleCatalogue::label($role->name).' updated: '.count($result['added']).' added, '.count($result['removed']).' taken away.');
    }

    /** Put a role back to what the approved catalogue gives it. */
    public function resetPermissions(Role $role)
    {
        $this->authorizeEdit($role);

        $default = CompanyRoleCatalogue::roles()[$role->name]['permissions'] ?? null;
        abort_if($default === null, 404);

        $this->companyRoles->setPermissions($role, $default, 'company.role_permissions_reset');

        return back()->with('success', CompanyRoleCatalogue::label($role->name).' is back to the recommended permissions.');
    }

    private function authorizeEdit(Role $role): void
    {
        Gate::authorize('roles.manage');
        abort_if($this->companyRoles->isClinicRole($role), 404);
        abort_if(in_array($role->name, CompanyRoleService::PROTECTED, true), 403, 'The CEO role always holds everything and is not edited.');
        abort_unless(CompanyRoleCatalogue::isActive($role->name), 422, 'This role is not in use yet.');
    }

    public function assign(Request $request, Role $role)
    {
        Gate::authorize('roles.manage');
        abort_if($this->companyRoles->isClinicRole($role), 404);

        /* Removal stays open to anybody, so a role given to the wrong account before this rule can be taken back. */
        $validated = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->whereIn('user_type', [UserType::CompanyUser->value, UserType::MasterAdmin->value])],
        ], [
            'user_id.exists' => 'Only company staff can hold a company role.',
        ]);

        abort_if(
            array_key_exists($role->name, CompanyRoleCatalogue::roles()) && ! CompanyRoleCatalogue::isActive($role->name),
            422,
            CompanyRoleCatalogue::label($role->name).' is not in use yet. The company uses CEO, Marketing and Support for now.',
        );

        $user = User::findOrFail($validated['user_id']);
        $this->companyRoles->authorizeChange($request->user(), $user, $role);

        $this->companyRoles->assign($user, $role);

        return back()->with('success', "{$user->name} now holds {$role->name}.");
    }

    public function revoke(Request $request, Role $role)
    {
        Gate::authorize('roles.manage');
        abort_if($this->companyRoles->isClinicRole($role), 404);

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
        ]);

        $user = User::findOrFail($validated['user_id']);
        $this->companyRoles->authorizeChange($request->user(), $user, $role, removing: true);

        $this->companyRoles->revoke($user, $role);

        return back()->with('success', "{$role->name} removed from {$user->name}.");
    }
}
