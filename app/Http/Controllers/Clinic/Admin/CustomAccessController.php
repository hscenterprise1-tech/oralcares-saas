<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\ClinicMembershipStatus;
use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicCustomRole;
use App\Models\ClinicMemberPermissionOverride;
use App\Models\ClinicMembership;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Staff\ClinicCustomAccess;
use App\Services\Staff\ClinicRolePermissions;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Roles the owner makes for their own clinic, who holds which, and what one
 * login is allowed or denied on top of its roles.
 *
 * Owner only, like the roles screen: whoever may hand out permissions could
 * hand them to themself. Each change is a sensitive action (Owner Mode) and
 * is audited by `ClinicCustomAccess`. Everything is looked up inside the
 * session's clinic, so no id can reach another clinic's role or login.
 */
class CustomAccessController extends Controller
{
    public function __construct(
        protected ClinicContext $clinicContext,
        protected ClinicCustomAccess $access,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $clinic = $this->owned();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'template' => ['nullable', 'string', Rule::in(array_keys(ClinicCustomAccess::TEMPLATES))],
        ]);
        $this->stepUp($request, 'roles.custom', ['name' => $data['name']]);

        return $this->attempt(fn () => $this->access->create($clinic, $data['name'], $data['template'] ?? null, $request->user()), "{$data['name']} is ready. Choose what it may do.");
    }

    public function setPermission(Request $request, int $role): RedirectResponse
    {
        $clinic = $this->owned();
        $customRole = $this->role($clinic, $role);
        $data = $request->validate(['permission' => ['required', Rule::enum(ClinicPermission::class)], 'granted' => ['required', 'boolean']]);
        $this->stepUp($request, 'roles.custom', ['role_id' => $customRole->id, 'permission' => $data['permission']]);

        return $this->attempt(fn () => $this->access->setPermission($customRole, ClinicPermission::from($data['permission']), (bool) $data['granted'], $request->user()), 'Saved.');
    }

    public function destroy(Request $request, int $role): RedirectResponse
    {
        $clinic = $this->owned();
        $customRole = $this->role($clinic, $role);
        $this->stepUp($request, 'roles.custom', ['role_id' => $customRole->id, 'delete' => true]);

        return $this->attempt(fn () => $this->access->delete($customRole, $request->user()), "{$customRole->name} is deleted. Its holders lose what it gave them.");
    }

    /**
     * Who holds what: every login of the clinic with its roles and its own choices.
     */
    public function people(): Response
    {
        $clinic = $this->owned();
        $members = ClinicMembership::query()->withoutGlobalScopes()
            ->where('clinic_id', $clinic->id)->where('status', ClinicMembershipStatus::Active)->where('is_primary_owner', false)
            ->with(['user:id,name,email', 'customRoles:id,name'])->get();

        $standard = DB::table(config('permission.table_names.model_has_roles').' as assignments')
            ->join(config('permission.table_names.roles').' as roles', 'roles.id', '=', 'assignments.role_id')
            ->where('assignments.model_type', User::class)->whereIn('assignments.model_id', $members->pluck('user_id'))
            ->whereIn('assignments.branch_id', DB::table('branches')->where('clinic_id', $clinic->id)->select('id'))
            ->select('assignments.model_id', 'roles.name')->distinct()->get()->groupBy('model_id');
        $overrides = ClinicMemberPermissionOverride::query()->whereIn('clinic_membership_id', $members->pluck('id'))->get()->groupBy('clinic_membership_id');

        return Inertia::render('ClinicPortal/Admin/AccessPeople', [
            'people' => $members->sortBy(fn ($m) => mb_strtolower((string) $m->user?->name))->values()->map(fn (ClinicMembership $member) => [
                'id' => $member->id,
                'name' => $member->user?->name,
                'email' => $member->user?->email,
                'standard_roles' => collect($standard->get($member->user_id, []))->pluck('name')->sort()->values()->all(),
                'custom_role_ids' => $member->customRoles->pluck('id')->all(),
                'overrides' => ($overrides->get($member->id) ?? collect())->mapWithKeys(fn ($row) => [$row->permission => (bool) $row->granted])->all(),
            ])->all(),
            'custom_roles' => collect($this->access->rolesFor($clinic))->map(fn (array $role) => ['id' => $role['id'], 'name' => $role['name']])->all(),
            'areas' => collect(ClinicRolePermissions::AREAS)->map(fn (array $area, string $key) => [
                'key' => $key,
                'label' => $area['label'],
                'items' => collect($area['items'])->reject(fn ($text, string $permission) => in_array($permission, [...ClinicRolePermissions::LOCKED, ...ClinicRolePermissions::hiddenFor($clinic)], true))
                    ->map(fn (array $text, string $permission) => ['permission' => $permission, 'label' => $text[0], 'description' => $text[1]])->values()->all(),
            ])->values()->all(),
            'links' => ['base' => route('admin.access.index'), 'roles' => route('admin.roles.index')],
        ]);
    }

    public function assign(Request $request, int $membership): RedirectResponse
    {
        $clinic = $this->owned();
        $member = $this->member($clinic, $membership);
        $data = $request->validate(['roles' => ['present', 'array'], 'roles.*' => ['integer']]);
        $this->stepUp($request, 'access.assign', ['member_id' => $member->id]);

        return $this->attempt(fn () => $this->access->assign($member, array_map('intval', $data['roles']), $request->user()), 'Saved.');
    }

    public function setOverride(Request $request, int $membership): RedirectResponse
    {
        $clinic = $this->owned();
        $member = $this->member($clinic, $membership);
        $data = $request->validate(['permission' => ['required', Rule::enum(ClinicPermission::class)], 'granted' => ['nullable', 'boolean']]);
        $this->stepUp($request, 'access.override', ['member_id' => $member->id, 'permission' => $data['permission']]);

        return $this->attempt(fn () => $this->access->setOverride($member, ClinicPermission::from($data['permission']), $data['granted'] ?? null, $request->user()), 'Saved.');
    }

    private function owned(): Clinic
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        abort_unless($this->clinicContext->membership()?->is_primary_owner, 403, 'Only the owner decides what each role may do.');

        return $clinic;
    }

    /** @param  array<string, mixed>  $subject */
    private function stepUp(Request $request, string $action, array $subject): void
    {
        app(OwnerMode::class)->requireForSensitiveAction($request->user(), $action, OwnerMode::STANDARD, $subject);
    }

    private function role(Clinic $clinic, int $id): ClinicCustomRole
    {
        return ClinicCustomRole::query()->where('clinic_id', $clinic->id)->findOrFail($id);
    }

    private function member(Clinic $clinic, int $id): ClinicMembership
    {
        return ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->findOrFail($id);
    }

    private function attempt(callable $change, string $message): RedirectResponse
    {
        try {
            $change();
        } catch (DomainException $e) {
            return back()->withErrors(['access' => $e->getMessage()]);
        }

        return back()->with('success', $message);
    }
}
