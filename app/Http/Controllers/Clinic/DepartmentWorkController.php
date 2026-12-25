<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\LabCaseStatus;
use App\Models\AttachedDocument;
use App\Models\ClinicalOrderItem;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Services\Clinical\DepartmentQueues;
use App\Services\Clinical\Departments;
use App\Services\ClinicalOrderService;
use App\Services\ClinicContext;
use App\Services\LaboratoryWorkflowService;
use App\Services\Patient\ClinicWorkAlerts;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Security\Malware\ScannedUploadIntake;
use App\Services\Security\Malware\UploadRejectedException;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * The work list of the clinic's own X-ray, diagnostic lab and dental lab. A department member sees the orders waiting for them
 * and nothing else of the patient: no record, no history, no money. Only a department set to "our own" has a list; in the other
 * modes the doctor works the same orders from the consultation and Investigations.
 */
class DepartmentWorkController extends Controller
{
    /** The dental lab steps the lab itself takes; sending, fitting and remaking stay with the clinic. */
    private const LAB_STEPS = [
        'draft' => [],
        'requested' => ['acknowledge' => 'Order received'],
        'accepted' => ['design' => 'Start design', 'start' => 'Start work'],
        'design' => ['start' => 'Start work'],
        'in_production' => ['ready' => 'Mark ready'],
        'quality_check' => ['ready' => 'Mark ready'],
        'ready_for_delivery' => ['dispatch' => 'Dispatched'],
    ];

    public function __construct(
        protected ClinicContext $clinicContext,
        protected Departments $departments,
        protected PatientBranchAccess $branchAccess,
        protected DepartmentQueues $queues,
    ) {}

    public function index(Request $request): Response
    {
        $mine = $this->mine();
        abort_if($mine === [], 403, 'You do not do department work at this clinic.');
        $clinic = $this->clinicContext->clinic();
        $open = array_values(array_filter($mine, fn (string $key) => $this->departments->mode($clinic, $key) === Departments::INTERNAL));
        $tab = in_array($request->query('tab'), $open, true) ? (string) $request->query('tab') : ($open[0] ?? null);

        return Inertia::render('ClinicPortal/DepartmentWork/Index', [
            'tabs' => collect($open)->map(fn (string $key) => ['key' => $key, 'label' => Departments::ALL[$key]['label'], 'count' => $this->waiting($key)])->values(),
            'tab' => $tab,
            'items' => match ($tab) {
                null => [],
                Departments::DENTAL_LAB => $this->dentalItems(),
                default => $this->orderItems($tab),
            },
            'url' => route('clinic.department-work.index'),
        ]);
    }

    /**
     * Call the patient to the department. Recorded on the line (when, by whom, how many times) and the front desk is told once for each call, so
     * the patient is sent along; it changes nothing about the order itself and is only open before the work starts.
     */
    public function call(int $item): RedirectResponse
    {
        $line = $this->item($item);
        abort_unless($line->status === ClinicalOrderItem::ORDERED, 422, 'This patient is already being seen or the work is done.');

        $details = $line->details ?? [];
        $count = (int) ($details['called']['count'] ?? 0) + 1;
        $employee = $this->clinicContext->currentEmployee();
        $details['called'] = ['count' => $count, 'at' => now()->toIso8601String(), 'by' => $employee?->id, 'by_name' => $employee?->name];
        $line->update(['details' => $details]);
        $order = $line->order()->withoutGlobalScopes()->firstOrFail();
        app(SecurityAudit::class)->record('department.patient_called', $line, ['patient_id' => $order->patient_id, 'order_id' => $order->id, 'department' => $line->category, 'call' => $count]);
        // A notice that cannot be sent must not undo the call being recorded.
        rescue(fn () => app(ClinicWorkAlerts::class)->patientCalled($line, $count));

        return back()->with('success', $count === 1 ? 'Patient called.' : "Patient called again ({$count} calls).");
    }

    /** Start an imaging study or lab test (images being taken, sample collected). */
    public function start(int $item): RedirectResponse
    {
        $line = $this->item($item);

        return $this->attempt(function () use ($line) {
            app(ClinicalOrderService::class)->markCollected($line, $this->clinicContext->currentEmployee());

            return back()->with('success', 'Started.');
        });
    }

    /**
     * Send the work to the doctor: a written result, files, or both. The line moves only once what was sent is stored; a refused
     * file changes nothing, and sending the same file twice files it once.
     */
    public function complete(Request $request, int $item): RedirectResponse
    {
        $line = $this->item($item);
        $data = $request->validate([
            'summary' => ['nullable', 'string', 'max:20000'],
            'is_abnormal' => ['boolean'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $files = $request->file('files') ?? [];
        $summary = trim((string) ($data['summary'] ?? ''));
        if ($summary === '' && $files === [] && ! $line->documents()->withoutGlobalScopes()->exists()) {
            return back()->withErrors(['summary' => 'Write the result or add a file.']);
        }
        $order = $line->order()->withoutGlobalScopes()->firstOrFail();
        if (! $line->isOpen()) {
            return back()->withErrors(['summary' => 'The doctor has already reviewed this, or it was cancelled.']);
        }

        $admitted = [];
        foreach ($files as $file) {
            try {
                $admitted[] = [$file, app(ScannedUploadIntake::class)->admit($file, "clinic_{$order->clinic_id}/patients/{$order->patient_id}/documents")];
            } catch (UploadRejectedException $e) {
                return back()->withErrors(['files' => $e->getMessage()]);
            }
        }

        return $this->attempt(function () use ($line, $order, $admitted, $summary, $data) {
            DB::transaction(function () use ($line, $order, $admitted, $summary, $data) {
                $imaging = $line->category === 'imaging';
                foreach ($admitted as [$file, $stored]) {
                    if ($line->documents()->withoutGlobalScopes()->where('file_sha256', $stored['sha256'])->exists()) {
                        continue;
                    }
                    $tooth = (int) preg_replace('/\D/', '', (string) $line->body_site);
                    $document = AttachedDocument::create([
                        'clinic_id' => $order->clinic_id,
                        'patient_id' => $order->patient_id,
                        'encounter_id' => $order->encounter_id,
                        'clinical_order_item_id' => $line->id,
                        'uploaded_by' => auth()->id(),
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $stored['path'],
                        'file_size_bytes' => $file->getSize(),
                        'document_type' => $imaging ? 'xray' : 'lab_report',
                        'scan_status' => AttachedDocument::SCAN_CLEAN,
                        'scanned_at' => now(),
                        'scanner' => $stored['scanner'],
                        'file_sha256' => $stored['sha256'],
                        'tooth_numbers' => $tooth >= 11 && $tooth <= 85 ? [$tooth] : null,
                        'taken_on' => $imaging ? ClinicClock::now()->toDateString() : null,
                    ]);
                    app(SecurityAudit::class)->record('document.uploaded', $document, ['patient_id' => $order->patient_id, 'document_type' => $document->document_type, 'order_item_id' => $line->id]);
                }
                app(ClinicalOrderService::class)->recordResult($line, $this->clinicContext->currentEmployee(), [
                    'summary' => $summary !== '' ? $summary : null,
                    'is_abnormal' => (bool) ($data['is_abnormal'] ?? false),
                    'content' => ['files' => $line->documents()->withoutGlobalScopes()->count()],
                ]);
            });

            return back()->with('success', 'Sent to the doctor.');
        });
    }

    /** A dental lab step. */
    public function step(int $labOrder, string $step, LaboratoryWorkflowService $workflow): RedirectResponse
    {
        $this->assertWorks(Departments::DENTAL_LAB);
        $case = $this->dentalCases()->whereKey($labOrder)->firstOrFail();
        abort_unless(isset(self::LAB_STEPS[$case->status->value][$step]), 422, 'That step is not open for this case.');

        return $this->attempt(function () use ($case, $step, $workflow) {
            $workflow->advance($case, $step);

            return back()->with('success', 'Case updated.');
        });
    }

    /** @return list<string> */
    private function mine(): array
    {
        return $this->queues->mine(request()->user());
    }

    private function assertWorks(string $key): void
    {
        abort_unless(in_array($key, $this->mine(), true) && $this->departments->mode($this->clinicContext->clinic(), $key) === Departments::INTERNAL, 403, 'You do not do this department\'s work.');
    }

    /** An order line of this clinic, at a branch the member holds, in a department they work. Anything else does not exist. */
    private function item(int $id): ClinicalOrderItem
    {
        $line = $this->orderLines()->whereKey($id)->first();
        abort_unless($line !== null && Departments::ofCategory($line->category) !== null, 404);
        $this->assertWorks(Departments::ofCategory($line->category));

        return $line;
    }

    private function orderLines(): Builder
    {
        return $this->queues->orderLines();
    }

    private function dentalCases(): Builder
    {
        return $this->queues->dentalCases();
    }

    private function waiting(string $key): int
    {
        return $this->queues->waiting($key);
    }

    /** @return list<array<string, mixed>> */
    private function orderItems(string $category): array
    {
        return $this->orderLines()->where('category', $category)->whereIn('status', ClinicalOrderItem::OPEN)
            ->with(['order' => fn ($query) => $query->withoutGlobalScopes()->with(['orderingDoctor:id,name', 'patient' => fn ($patient) => $patient->withoutGlobalScopes()]),
                'documents' => fn ($query) => $query->withoutGlobalScopes(), 'collector' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'name')])
            ->orderByRaw("case when status = 'resulted' then 1 else 0 end")->orderBy('created_at')->limit(100)->get()
            ->map(fn (ClinicalOrderItem $item) => [
                'id' => $item->id,
                'kind' => 'order',
                'title' => $item->item_name,
                'status' => $item->status,
                'status_label' => ['ordered' => 'Waiting', 'collected' => 'Started', 'resulted' => 'With the doctor'][$item->status],
                'patient' => $this->patient($item->order->patient),
                'doctor' => $item->order->orderingDoctor?->name,
                'urgent' => in_array($item->order->priority, ['urgent', 'stat'], true),
                'site' => $item->body_site,
                'instructions' => trim(implode("\n", array_filter([$item->order->clinical_instructions, $item->notes]))) ?: null,
                'files' => $item->documents->pluck('file_name')->values(),
                'ordered_at' => $item->created_at?->toIso8601String(),
                // Who has it and whether the patient was called: what the next person at the desk needs to know.
                'called' => isset($item->details['called']) ? ['count' => (int) $item->details['called']['count'], 'at' => $item->details['called']['at'], 'by' => $item->details['called']['by_name'] ?? null] : null,
                'started_by' => $item->status === ClinicalOrderItem::COLLECTED ? $item->collector?->name : null,
                'call_url' => $item->status === ClinicalOrderItem::ORDERED ? route('clinic.department-work.call', $item->id) : null,
                'actions' => $item->status === ClinicalOrderItem::ORDERED
                    ? [['label' => $category === 'imaging' ? 'Start imaging' : 'Sample collected', 'url' => route('clinic.department-work.start', $item->id)]] : [],
                'complete_url' => route('clinic.department-work.complete', $item->id),
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function dentalItems(): array
    {
        return $this->dentalCases()->with(['patient' => fn ($query) => $query->withoutGlobalScopes(), 'requestingDoctor' => fn ($query) => $query->withoutGlobalScopes()])
            ->orderByRaw('case when delivery_due_date is null then 1 else 0 end')->orderBy('delivery_due_date')->limit(100)->get()
            ->map(fn (LabOrder $case) => [
                'id' => $case->id,
                'kind' => 'dental',
                'title' => $case->restoration ?: 'Lab work',
                'status' => $case->status->value,
                'status_label' => self::label($case->status),
                'patient' => $this->patient($case->patient),
                'doctor' => $case->requestingDoctor?->name,
                'urgent' => $case->delivery_due_date !== null && $case->delivery_due_date->toDateString() <= ClinicClock::now()->toDateString(),
                'site' => implode(', ', (array) $case->requested_teeth) ?: null,
                'instructions' => trim(implode("\n", array_filter([
                    implode(' · ', array_filter([$case->material ? "Material: {$case->material}" : null, $case->shade ? "Shade: {$case->shade}" : null])),
                    $case->notes,
                ]))) ?: null,
                'due' => $case->delivery_due_date?->toDateString(),
                'number' => $case->lab_order_number,
                'files' => [],
                'ordered_at' => $case->created_at?->toIso8601String(),
                'actions' => collect(self::LAB_STEPS[$case->status->value])->map(fn (string $label, string $step) => ['label' => $label, 'url' => route('clinic.department-work.step', [$case->id, $step])])->values()->all(),
                'complete_url' => null,
            ])->values()->all();
    }

    private static function label(LabCaseStatus $status): string
    {
        return ['requested' => 'New', 'accepted' => 'Received', 'design' => 'Design', 'in_production' => 'In progress', 'quality_check' => 'Checking', 'ready_for_delivery' => 'Ready'][$status->value] ?? $status->value;
    }

    /** Enough to be sure it is the right person, and no more. */
    private function patient(?Patient $patient): ?array
    {
        return $patient ? ['name' => $patient->full_name, 'uhid' => $patient->uhid, 'age' => $patient->age, 'gender' => $patient->gender] : null;
    }

    private function attempt(\Closure $action): RedirectResponse
    {
        try {
            return $action();
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['summary' => $e->getMessage()]);
        }
    }
}
