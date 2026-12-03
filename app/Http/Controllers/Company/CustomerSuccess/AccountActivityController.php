<?php

declare(strict_types=1);

namespace App\Http\Controllers\Company\CustomerSuccess;

use App\ActivityType;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Task;
use App\Services\CustomerSuccess\AccountSnapshotService;
use App\Support\CrmScope;
use App\TaskPriority;
use App\TaskStatus;
use App\TaskType;
use App\UserType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Looking after a customer: writing down that somebody spoke to them, and what
 * is to be done next.
 *
 * Health, churn risk and "gone quiet" are all read from this record, and until
 * now nothing in Customer Success could add to it, so every account stayed
 * silent however often it was called.
 *
 * Both are additions to the history of an account the reader can already open.
 * Neither changes the account, its contract or its clinics, so they take the
 * permission to open it rather than the permission to change it.
 */
class AccountActivityController extends Controller
{
    /** What a person can log, in the words the page offers. */
    public const CONTACT_TYPES = ['call', 'whatsapp', 'email', 'meeting', 'note'];

    public function __construct(protected AccountSnapshotService $snapshots) {}

    public function storeContact(Request $request, Organization $organization): RedirectResponse
    {
        $this->assertReachable($request, $organization);

        $validated = $request->validate([
            'type' => ['required', Rule::in(self::CONTACT_TYPES)],
            'summary' => ['required', 'string', 'max:2000'],
        ]);

        $organization->activities()->create([
            'user_id' => $request->user()->id,
            'type' => ActivityType::from($validated['type']),
            'description' => trim($validated['summary']),
        ]);

        $this->snapshots->refreshIfCustomer($organization);

        return back()->with('success', 'Saved to this customer’s history.');
    }

    public function storeFollowUp(Request $request, Organization $organization): RedirectResponse
    {
        $this->assertReachable($request, $organization);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
            'assigned_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereIn('user_type', [UserType::CompanyUser->value, UserType::MasterAdmin->value])],
        ]);

        $user = $request->user();

        Task::create([
            'title' => trim($validated['title']),
            'type' => TaskType::FollowUp,
            'status' => TaskStatus::Pending,
            'priority' => TaskPriority::Medium,
            /* Due by the end of the working day it was promised for. */
            'due_at' => Carbon::parse($validated['due_on'])->setTime(18, 0),
            'assigned_user_id' => $validated['assigned_user_id'] ?? $user->id,
            'creator_id' => $user->id,
            /* The company's own task about a customer, not the customer's. */
            'organization_id' => $user->resolveOrganizationId(),
            'taskable_type' => $organization->getMorphClass(),
            'taskable_id' => $organization->id,
        ]);

        return back()->with('success', 'Follow-up added.');
    }

    public function completeFollowUp(Request $request, Organization $organization, Task $task): RedirectResponse
    {
        $this->assertReachable($request, $organization);

        abort_unless(
            $task->taskable_type === $organization->getMorphClass() && (int) $task->taskable_id === $organization->id,
            404,
        );

        if ($task->status === TaskStatus::Pending) {
            $task->update(['status' => TaskStatus::Completed]);
        }

        return back()->with('success', 'Follow-up done.');
    }

    /**
     * Only a customer inside this reader's own book, whatever id the address
     * names.
     */
    private function assertReachable(Request $request, Organization $organization): void
    {
        Gate::authorize('view', $organization);

        abort_unless(
            CrmScope::customerAccounts($request->user())->where('organizations.id', $organization->id)->exists(),
            404,
        );
    }
}
