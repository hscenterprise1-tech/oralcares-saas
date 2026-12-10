<?php

namespace App\Http\Controllers\Company\Crm;

use App\ActivityType;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Task;
use App\Models\User;
use App\Services\CRM\DealActivityRecorder;
use App\TaskStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The write endpoints behind My Work's task composer.
 *
 * There is no tasks page any more. The index this class used to render was a
 * third list of the same rows — My Work already carried your open tasks and,
 * for an admin, everyone else's — so it was retired and its URL redirects
 * there. These three endpoints stayed, because the modal on My Work posts to
 * them and a task created from a person's own queue belongs to no single deal.
 *
 * Kept distinct from the lead-scoped CrmTaskController on purpose: that one
 * authorizes against the deal a task hangs off, this one against the task.
 */
class TaskController extends Controller
{
    public function store(Request $request)
    {
        Gate::authorize('create', Task::class);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'required|string',
            'type' => 'required|string',
            'priority' => 'required|string',
            'due_at' => 'required|date',
            'assigned_user_id' => 'nullable|exists:users,id',
            'taskable_type' => 'nullable|string',
            'taskable_id' => 'nullable|integer',
        ]);

        $validated['creator_id'] = auth()->id();

        $this->assertSameTenant($request->user(), $validated);

        Task::create($validated);

        return back()->with('success', 'Task created successfully.');
    }

    public function update(Request $request, Task $task)
    {
        Gate::authorize('update', $task);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'required|string',
            'type' => 'required|string',
            'priority' => 'required|string',
            'due_at' => 'required|date',
            'assigned_user_id' => 'nullable|exists:users,id',
        ]);

        $this->assertSameTenant($request->user(), $validated);

        /* The form picks a day only, so the time the task already had is kept. */
        if ($task->due_at && preg_match('/^\d{4}-\d{2}-\d{2}$/', $validated['due_at'])) {
            $validated['due_at'] = Carbon::parse($validated['due_at'])->setTimeFrom($task->due_at);
        }

        $task->update($validated);

        return back()->with('success', 'Task updated successfully.');
    }

    /**
     * Refuse a write that would hand this task to a target — a taskable
     * record or an assignee — outside the acting user's own organisation.
     *
     * `Task::deriveOrganizationId()` stamps every task's tenant from exactly
     * these fields, so an attacker pointing `taskable_type`/`taskable_id` at
     * another tenant's lead did not fail to create a task — it created one
     * that then belonged, correctly, to the other tenant. The fix is to
     * refuse the write before it happens, not to change what the tenant
     * derivation resolves to.
     *
     * @param  array<string, mixed>  $data
     */
    protected function assertSameTenant(?User $user, array $data): void
    {
        if (! $user) {
            return;
        }

        $actingOrgId = $user->resolveOrganizationId();
        $targetOrgId = Task::deriveOrganizationId(new Task($data));

        if ($targetOrgId && $targetOrgId !== $actingOrgId) {
            throw ValidationException::withMessages([
                'taskable_id' => 'That record is not in your organisation.',
            ]);
        }
    }

    /**
     * Finish one task from wherever it is listed, changing nothing else on it.
     * A task about a deal is written on that deal's timeline, as it is when
     * finished from the deal page.
     */
    public function complete(Request $request, Task $task, DealActivityRecorder $activity)
    {
        Gate::authorize('update', $task);

        if ($task->status === TaskStatus::Cancelled) {
            throw ValidationException::withMessages([
                'status' => 'A cancelled task cannot be marked complete.',
            ]);
        }

        if ($task->status !== TaskStatus::Completed) {
            $task->update(['status' => TaskStatus::Completed]);

            if ($task->taskable instanceof Lead) {
                $activity->relatedRecord(
                    $task->taskable,
                    ActivityType::FollowUp,
                    'Task completed —',
                    (string) $task->title,
                    ['task_id' => $task->id],
                    $request->user(),
                );
            }
        }

        return back()->with('success', 'Task marked as complete.');
    }

    public function destroy(Task $task)
    {
        Gate::authorize('delete', $task);

        $task->delete();

        return back()->with('success', 'Task deleted successfully.');
    }
}
