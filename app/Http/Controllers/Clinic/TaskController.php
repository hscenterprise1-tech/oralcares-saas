<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\ClinicEmployee;
use App\Models\ClinicTask;
use App\Models\ClinicTaskComment;
use App\Models\Patient;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\Patient\ClinicWorkAlerts;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Security\Malware\ScannedUploadIntake;
use App\Services\Security\Malware\UploadRejectedException;
use App\Services\Staff\StaffDirectory;
use App\Shared\Notification\DTO\NotificationActionDTO;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff tasks. Everyone sees the work given to them and the work they wrote
 * down; whoever manages staff (`staff.manage`) sees the team's and gives work
 * to others. The person given a task hears of it on their bell, and whoever
 * gave it hears when it is done.
 */
class TaskController extends Controller
{
    private const VIEWS = ['open', 'overdue', 'today', 'done'];

    public function __construct(
        protected ClinicContext $context,
        protected StaffDirectory $directory,
        protected PatientBranchAccess $patientAccess,
        protected ClinicWorkAlerts $alerts,
    ) {}

    public function index(Request $request): Response
    {
        $manager = $this->manages();
        $me = $this->context->currentEmployee();
        $view = in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'open';
        $mine = $request->boolean('mine');
        $focus = $request->integer('task') ?: null;
        $today = ClinicClock::today()->toDateString();

        $base = fn (): Builder => $this->visibleTasks()->when($mine, fn (Builder $q) => $q->where('assigned_employee_id', $me?->id ?? 0));
        $inView = fn (Builder $q, string $of): Builder => match ($of) {
            'overdue' => $q->whereIn('status', ClinicTask::PENDING)->whereDate('due_on', '<', $today),
            'today' => $q->whereIn('status', ClinicTask::PENDING)->whereDate('due_on', $today),
            'done' => $q->whereIn('status', [ClinicTask::DONE, ClinicTask::CANCELLED]),
            default => $q->whereIn('status', ClinicTask::PENDING),
        };
        $with = ['assignee:id,name', 'creator:id,name', 'patient:id,first_name,last_name,name,uhid', 'comments.author:id,name'];

        $page = $inView($base(), $view)->with($with)
            ->when($view === 'done', fn (Builder $q) => $q->orderByDesc('updated_at'))
            ->when($view !== 'done', fn (Builder $q) => $q
                ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 ELSE 2 END")
                ->orderByRaw('CASE WHEN due_on IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_on'))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();

        // A bell link names one task, which may be on another page or tab.
        $focused = $focus ? $this->visibleTasks()->with($with)->find($focus) : null;

        return Inertia::render('ClinicPortal/Tasks/Index', [
            'tasks' => $page->through(fn (ClinicTask $task) => $this->present($task)),
            'counts' => collect(self::VIEWS)->mapWithKeys(fn (string $of) => [$of => $inView($base(), $of)->count()]),
            'focus' => $focused ? $this->present($focused) : null,
            'filters' => ['view' => $view, 'mine' => $mine],
            'staff' => $manager
                ? $this->assignable()->orderBy('name')->limit(500)->get(['clinic_employees.id', 'name'])
                    ->map(fn (ClinicEmployee $employee) => ['id' => $employee->id, 'name' => $employee->name])->values()
                : [],
            'me' => $me ? ['id' => $me->id, 'name' => $me->name] : null,
            'can' => ['manage' => $manager, 'link_patient' => $this->seesPatients()],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $task = ClinicTask::query()->create($data + [
            'clinic_id' => $this->context->clinic()->id,
            'created_by' => $request->user()->id,
            'status' => ClinicTask::OPEN,
        ]);
        $this->tellAssignee($task, $request->user());

        return back()->with('success', 'Task added.');
    }

    public function update(Request $request, int $task): RedirectResponse
    {
        $record = $this->taskOrFail($task);
        abort_unless($this->owns($record), 403, 'Only the person who gave this task can change it.');
        $before = $record->assigned_employee_id;

        $record->update($this->validated($request, $record));
        if ($record->assigned_employee_id !== $before) {
            $this->tellAssignee($record, $request->user());
        }

        return back()->with('success', 'Task saved.');
    }

    public function status(Request $request, int $task): RedirectResponse
    {
        $record = $this->taskOrFail($task);
        $status = $request->validate(['status' => ['required', Rule::in(ClinicTask::STATUSES)]])['status'];
        // The person doing it moves it along; only whoever gave it can drop it.
        $isMine = $record->assigned_employee_id !== null && $record->assigned_employee_id === $this->context->currentEmployee()?->id;
        abort_unless($this->owns($record) || ($isMine && $status !== ClinicTask::CANCELLED), 403);

        $wasDone = $record->status === ClinicTask::DONE;
        $record->update([
            'status' => $status,
            'completed_at' => $status === ClinicTask::DONE ? ($record->completed_at ?? now()) : null,
            'completed_by' => $status === ClinicTask::DONE ? ($record->completed_by ?? $request->user()->id) : null,
        ]);
        if ($status === ClinicTask::DONE && ! $wasDone) {
            $this->tellCreator($record, $request->user());
        }

        return back()->with('success', match ($status) {
            ClinicTask::DONE => 'Task done.',
            ClinicTask::IN_PROGRESS => 'Marked as being worked on.',
            ClinicTask::CANCELLED => 'Task removed from the list.',
            default => 'Task opened again.',
        });
    }

    /** A photo or paper showing the work was done. Whoever may move the task may add it; a new one replaces the old. */
    public function proof(Request $request, ScannedUploadIntake $intake, int $task): RedirectResponse
    {
        $record = $this->taskOrFail($task);
        $isMine = $record->assigned_employee_id !== null && $record->assigned_employee_id === $this->context->currentEmployee()?->id;
        abort_unless($this->owns($record) || $isMine, 403);
        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240']]);
        $file = $request->file('file');

        try {
            $admitted = $intake->admit($file, "clinic_{$record->clinic_id}/task_proof");
        } catch (UploadRejectedException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $record->update(['proof_path' => $admitted['path'], 'proof_name' => $file->getClientOriginalName(), 'proof_at' => now()]);

        return back()->with('success', 'Proof added.');
    }

    public function downloadProof(int $task): StreamedResponse
    {
        $record = $this->taskOrFail($task);
        abort_unless($record->proof_path && Storage::disk('private')->exists($record->proof_path), 404);

        return Storage::disk('private')->download($record->proof_path, "task-{$record->id}-proof.".pathinfo($record->proof_path, PATHINFO_EXTENSION));
    }

    public function comment(Request $request, int $task): RedirectResponse
    {
        $record = $this->taskOrFail($task);
        $body = $request->validate(['body' => ['required', 'string', 'max:1000']])['body'];

        ClinicTaskComment::query()->create([
            'clinic_id' => $record->clinic_id,
            'clinic_task_id' => $record->id,
            'user_id' => $request->user()->id,
            'body' => trim($body),
        ]);

        return back()->with('success', 'Note added.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?ClinicTask $existing = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'details' => ['nullable', 'string', 'max:2000'],
            'priority' => ['required', Rule::in(ClinicTask::PRIORITIES)],
            'due_on' => ['nullable', 'date'],
            'assigned_employee_id' => ['nullable', 'integer'],
            'patient_uhid' => ['nullable', 'string', 'max:60'],
        ]);

        $me = $this->context->currentEmployee();
        $assignee = $data['assigned_employee_id'] ?? null;
        if (! $this->manages()) {
            // Without the team to manage, a task is a note to oneself.
            $assignee = $existing?->assigned_employee_id ?? $me?->id;
        } elseif ($assignee !== null && $assignee !== $existing?->assigned_employee_id && ! $this->assignable()->whereKey($assignee)->exists()) {
            throw ValidationException::withMessages(['assigned_employee_id' => 'Choose someone on your team.']);
        }

        $patientId = $existing?->patient_id;
        if ($request->has('patient_uhid') && $this->seesPatients()) {
            $uhid = trim((string) ($data['patient_uhid'] ?? ''));
            $patientId = null;
            if ($uhid !== '') {
                $patientId = $this->patientAccess->restrict(Patient::query()->where('clinic_id', $this->context->clinic()->id))->where('uhid', $uhid)->value('id');
                if ($patientId === null) {
                    throw ValidationException::withMessages(['patient_uhid' => 'No patient has this file number.']);
                }
            }
        }

        return [
            'title' => trim($data['title']),
            'details' => ($data['details'] ?? null) !== null ? trim($data['details']) : null,
            'priority' => $data['priority'],
            'due_on' => $data['due_on'] ?? null,
            'assigned_employee_id' => $assignee,
            'patient_id' => $patientId,
        ];
    }

    private function visibleTasks(): Builder
    {
        $clinic = $this->context->clinic() ?? abort(403);
        $tasks = ClinicTask::query()->where('clinic_tasks.clinic_id', $clinic->id);
        if ($this->manages() && $this->directory->clinicWide($this->context->membership())) {
            return $tasks;
        }

        $me = $this->context->currentEmployee()?->id ?? 0;

        return $tasks->where(fn (Builder $q) => $q
            ->where('assigned_employee_id', $me)
            ->orWhere('created_by', auth()->id())
            ->when($this->manages(), fn (Builder $team) => $team->orWhereIn('assigned_employee_id', $this->assignable()->select('clinic_employees.id'))));
    }

    private function assignable(): Builder
    {
        return $this->directory->visible($this->context->clinic(), $this->context->membership())->whereIn('status', ['active', 'verified']);
    }

    private function taskOrFail(int $id): ClinicTask
    {
        return $this->visibleTasks()->findOrFail($id);
    }

    private function manages(): bool
    {
        return auth()->user()->hasClinicPermission(ClinicPermission::StaffManage);
    }

    private function seesPatients(): bool
    {
        return auth()->user()->hasClinicPermission(ClinicPermission::PatientView);
    }

    private function owns(ClinicTask $task): bool
    {
        return $this->manages() || (int) $task->created_by === (int) auth()->id();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ClinicTask $task): array
    {
        $isMine = $task->assigned_employee_id !== null && $task->assigned_employee_id === $this->context->currentEmployee()?->id;
        $patient = $this->seesPatients() ? $task->patient : null;

        return [
            'id' => $task->id,
            'title' => $task->title,
            'details' => $task->details,
            'priority' => $task->priority,
            'status' => $task->status,
            'due_on' => $task->due_on?->toDateString(),
            'overdue' => in_array($task->status, ClinicTask::PENDING, true) && $task->due_on !== null && $task->due_on->toDateString() < ClinicClock::today()->toDateString(),
            'assignee' => $task->assignee ? ['id' => $task->assignee->id, 'name' => $task->assignee->name] : null,
            'created_by' => $task->creator?->name,
            'patient' => $patient ? ['name' => $patient->name, 'uhid' => $patient->uhid, 'url' => route('clinic.patients.show', $patient->id)] : null,
            'comments' => $task->comments->map(fn (ClinicTaskComment $comment) => [
                'id' => $comment->id,
                'body' => $comment->body,
                'by' => $comment->author?->name ?? 'Someone no longer here',
                'at' => $comment->created_at->toIso8601String(),
            ])->values(),
            'proof' => $task->proof_path ? ['name' => $task->proof_name, 'url' => route('clinic.tasks.proof.download', $task->id)] : null,
            'can' => ['edit' => $this->owns($task), 'move' => $this->owns($task) || $isMine],
        ];
    }

    private function tellAssignee(ClinicTask $task, User $by): void
    {
        $userId = $task->assigned_employee_id ? ClinicEmployee::withoutGlobalScopes()->whereKey($task->assigned_employee_id)->value('user_id') : null;
        if (! $userId || (int) $userId === $by->id) {
            return;
        }

        $this->tell(User::query()->find($userId), $task, "task_assigned:{$task->id}:{$task->assigned_employee_id}",
            "New task: {$task->title}", "{$by->name} gave you a task".($task->due_on ? ', due '.$task->due_on->format('d M') : '').'.');
    }

    private function tellCreator(ClinicTask $task, User $by): void
    {
        if (! $task->created_by || (int) $task->created_by === $by->id) {
            return;
        }

        $this->tell(User::query()->find($task->created_by), $task, "task_done:{$task->id}", "Done: {$task->title}", "{$by->name} finished this task.");
    }

    private function tell(?User $user, ClinicTask $task, string $key, string $title, string $message): void
    {
        // A notice that fails never undoes the task.
        rescue(fn () => $this->alerts->notify($user, $this->context->clinic(), $key, new SendNotificationDTO(
            title: $title,
            message: $message,
            category: NotificationCategory::INFORMATION,
            priority: $task->priority === 'urgent' ? NotificationPriority::HIGH : NotificationPriority::NORMAL,
            clinicId: $task->clinic_id,
            actions: [new NotificationActionDTO('Open task', route('clinic.tasks.index', ['task' => $task->id]))],
        )));
    }
}
