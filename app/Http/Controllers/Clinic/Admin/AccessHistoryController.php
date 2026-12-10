<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\ClinicPermission;
use App\ClinicRole;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicCustomRole;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Staff\AccessHistory;
use App\Services\Staff\AccessPreview;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The history of access changes, undoing one, and who a change would touch
 * before it is made. Owner only, like the roles screen; undoing is a
 * sensitive action (Owner Mode).
 */
class AccessHistoryController extends Controller
{
    public function __construct(protected ClinicContext $clinicContext) {}

    public function index(AccessHistory $history): Response
    {
        $clinic = $this->owned();

        return Inertia::render('ClinicPortal/Admin/AccessHistory', [
            'entries' => $history->entries($clinic),
            'limit' => AccessHistory::LIMIT,
            'links' => ['base' => route('admin.access-history.index'), 'roles' => route('admin.roles.index')],
        ]);
    }

    public function undo(Request $request, AccessHistory $history, int $entry): RedirectResponse
    {
        $clinic = $this->owned();
        app(OwnerMode::class)->requireForSensitiveAction($request->user(), 'access.undo', OwnerMode::STANDARD, ['entry_id' => $entry]);

        try {
            $history->undo($clinic, $entry, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['access' => $e->getMessage()]);
        }

        return back()->with('success', 'Undone.');
    }

    public function preview(Request $request, AccessPreview $preview): JsonResponse
    {
        $clinic = $this->owned();
        $data = $request->validate([
            'role' => ['required_without:custom_role', 'nullable', Rule::enum(ClinicRole::class)],
            'custom_role' => ['required_without:role', 'nullable', 'integer'],
            'permission' => ['required', Rule::enum(ClinicPermission::class)],
            'granted' => ['required', 'boolean'],
        ]);
        $role = isset($data['custom_role'])
            ? (int) ClinicCustomRole::query()->where('clinic_id', $clinic->id)->findOrFail($data['custom_role'])->id
            : $data['role'];

        return response()->json($preview->rolePermission($clinic, $role, $data['permission'], (bool) $data['granted']));
    }

    private function owned(): Clinic
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        abort_unless($this->clinicContext->membership()?->is_primary_owner, 403, 'Only the owner decides what each role may do.');

        return $clinic;
    }
}
