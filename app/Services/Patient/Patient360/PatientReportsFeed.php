<?php

namespace App\Services\Patient\Patient360;

use App\ClinicPermission;
use App\Models\AttachedDocument;
use App\Models\ClinicalOrderItem;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\PatientTimelineEvent;
use App\Models\Prescription;
use App\Models\User;
use App\Services\Dental\DentalContextFilter;
use App\Support\ClinicFrontend;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * One list of everything on file about a patient that reads like a report or a document: the X-rays and their reports, the
 * diagnostic lab's reports, the dental lab's cases, prescriptions, clinical files and the other documents. It reads the
 * records the rest of the app already keeps (orders, results, attached files, prescriptions, lab cases) and stores nothing
 * of its own; a file is listed once, under the report it belongs to.
 *
 * Each kind is read only by whoever the patient policy lets read that kind, so a member sees a part of the list or none
 * of it, never a row they could not open elsewhere. Branch limits are those of the sections the rows come from.
 */
class PatientReportsFeed
{
    /** The kinds of entry, as the filter names them. */
    public const SOURCES = [
        'xray' => 'X-rays',
        'lab' => 'Lab reports',
        'dental_lab' => 'Dental lab',
        'prescription' => 'Prescriptions',
        'clinical' => 'Clinical files',
        'other' => 'Other',
    ];

    private const PER_PAGE = 12;

    /** Rows read per kind: a patient's own papers, not a library. */
    private const PER_SOURCE = 150;

    /** The flags the result of an investigation can read as, in the words of the screen. */
    private const ITEM_STATUS = [
        ClinicalOrderItem::ORDERED => ['Ordered', 'slate'],
        ClinicalOrderItem::COLLECTED => ['Done, report awaited', 'blue'],
        ClinicalOrderItem::RESULTED => ['Report in, not yet reviewed', 'amber'],
        ClinicalOrderItem::REVIEWED => ['Reviewed', 'green'],
        ClinicalOrderItem::CANCELLED => ['Cancelled', 'slate'],
    ];

    public function __construct(
        protected Patient360Summary $summary,
        protected Patient360SectionPolicy $policy,
        protected DentalContextFilter $dental,
        protected Patient360Sections $sections,
    ) {}

    /**
     * @return array<string, mixed> `data`, `meta`, the count of each kind, the kinds this member may see, and the upload form
     */
    public function build(Patient $patient, User $user, ?string $source, int $page): array
    {
        $entries = collect()
            ->merge($this->orders($patient, $user))
            ->merge($this->looseFiles($patient, $user))
            ->merge($this->prescriptions($patient, $user))
            ->merge($this->labCases($patient, $user))
            ->sortByDesc('date')->values();

        $counts = array_merge(array_fill_keys(array_keys(self::SOURCES), 0), $entries->countBy('source')->all());
        $source = array_key_exists((string) $source, self::SOURCES) ? $source : null;
        $shown = $source ? $entries->where('source', $source)->values() : $entries;
        $paginator = new LengthAwarePaginator($shown->forPage($page, self::PER_PAGE)->values(), $shown->count(), self::PER_PAGE, $page);

        return [
            'data' => $paginator->getCollection()->all(),
            'meta' => ['page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
            'counts' => $counts,
            'sources' => array_map(fn (string $key, string $label) => ['key' => $key, 'label' => $label, 'count' => $counts[$key]], array_keys(self::SOURCES), self::SOURCES),
            'upload' => $this->sections->documentUpload($patient, $user),
        ];
    }

    /**
     * Imaging, lab and outside investigations with what came of them: the report, its earlier versions and the files that
     * belong to it. Whoever may not read results sees none of this (the front desk follows an order's progress elsewhere).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function orders(Patient $patient, User $user): Collection
    {
        if (! $this->policy->field($user, $patient, 'investigation_results')) {
            return collect();
        }
        $items = $this->summary->orderItems($patient)->where('status', '!=', ClinicalOrderItem::CANCELLED)
            ->with(['order:id,order_number,encounter_id,orderer_id,created_at', 'order.orderingDoctor:id,name', 'order.encounter:id,encounter_number', 'result', 'documents.uploader:id,name'])
            ->latest('id')->limit(self::PER_SOURCE)->get();
        $versions = $this->versions($patient, $items->pluck('id')->all());

        return $items->map(function (ClinicalOrderItem $item) use ($patient, $user, $versions) {
            $files = $item->documents->map(fn (AttachedDocument $document) => $this->file($patient, $document))->values()->all();
            $encounter = $item->order?->encounter;
            $status = self::ITEM_STATUS[$item->status] ?? [ucfirst((string) $item->status), 'slate'];
            $result = $item->result;

            return [
                'key' => "item-{$item->id}",
                'source' => match ($item->category) {
                    'imaging' => 'xray',
                    'lab' => 'lab',
                    default => 'other',
                },
                'kind' => 'report',
                'title' => $item->item_name,
                'subtitle' => implode(' · ', array_filter([$item->order?->order_number, $item->order?->orderingDoctor?->name ? 'Ordered by '.$item->order->orderingDoctor->name : null, $item->body_site])),
                'date' => ($result?->reported_at ?? $item->resulted_at ?? $item->order?->created_at ?? $item->created_at)?->toIso8601String(),
                'status' => ['label' => $status[0], 'tone' => $status[1]],
                'visit' => $encounter ? ['number' => $encounter->encounter_number, 'url' => $this->consultation($user, $encounter->id)] : null,
                'teeth' => $this->teeth($item->body_site, $item->documents),
                'summary' => $result?->summary,
                'values' => $result ? array_values((array) ($result->content['values'] ?? [])) : [],
                'abnormal' => (bool) $result?->is_abnormal,
                'review_note' => $result?->review_note,
                'files' => $files,
                'versions' => $versions[$item->id] ?? [],
                'url' => ClinicFrontend::available('clinic.orders.show') ? route('clinic.orders.show', $item->clinical_order_id) : null,
            ];
        });
    }

    /**
     * Files that belong to no order: the patient's own X-rays and photos, clinical reports and the administrative papers.
     * Each is read under the same rule the Files list applies, and a file filed against an investigation is not listed twice.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function looseFiles(Patient $patient, User $user): Collection
    {
        $clinical = $this->policy->field($user, $patient, 'clinical_documents');
        $admin = $this->policy->field($user, $patient, 'admin_documents');
        if (! $clinical && ! $admin) {
            return collect();
        }
        $types = Patient360SectionPolicy::CLINICAL_DOCUMENT_TYPES;

        return AttachedDocument::query()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)->whereNull('clinical_order_item_id')
            ->when(! $clinical, fn ($query) => $query->whereNull('encounter_id')->whereNotIn('document_type', $types))
            ->when(! $admin, fn ($query) => $query->where(fn ($q) => $q->whereNotNull('encounter_id')->orWhereIn('document_type', $types)))
            ->with(['uploader:id,name', 'encounter:id,encounter_number'])->latest('id')->limit(self::PER_SOURCE)->get()
            ->map(function (AttachedDocument $document) use ($patient, $user) {
                $clinicalFile = $this->policy->isClinicalDocument($document);

                return [
                    'key' => "file-{$document->id}",
                    'source' => $document->document_type === 'xray' ? 'xray' : ($clinicalFile ? 'clinical' : 'other'),
                    'kind' => 'file',
                    'title' => $document->file_name,
                    'subtitle' => implode(' · ', array_filter([Patient360Sections::documentTypeLabel($document->document_type), $document->uploader?->name ? 'Added by '.$document->uploader->name : null])),
                    'date' => ($document->taken_on ?? $document->created_at)?->toIso8601String(),
                    'status' => $document->isCleared() ? ['label' => 'Filed', 'tone' => 'green'] : ['label' => 'Being scanned', 'tone' => 'amber'],
                    'visit' => $document->encounter ? ['number' => $document->encounter->encounter_number, 'url' => $this->consultation($user, $document->encounter->id)] : null,
                    'teeth' => array_values(array_map('intval', (array) ($document->tooth_numbers ?? []))),
                    'summary' => null,
                    'values' => [],
                    'abnormal' => false,
                    'review_note' => null,
                    'files' => [$this->file($patient, $document)],
                    'versions' => [],
                    'url' => null,
                ];
            });
    }

    /**
     * What was prescribed, once it was signed. Opens the consultation, or the printed page for whoever may print it.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function prescriptions(Patient $patient, User $user): Collection
    {
        if (! $this->policy->field($user, $patient, 'prescriptions')) {
            return collect();
        }

        return $this->summary->prescriptions($patient)->where('status', '!=', Prescription::DRAFT)
            ->with(['items:id,prescription_id,drug_name', 'prescribingDoctor:id,name', 'encounter:id,encounter_number'])
            ->latest('id')->limit(self::PER_SOURCE)->get()
            ->map(fn (Prescription $rx) => [
                'key' => "rx-{$rx->id}",
                'source' => 'prescription',
                'kind' => 'prescription',
                'title' => 'Prescription '.$rx->prescription_number,
                'subtitle' => implode(' · ', array_filter([$rx->prescribingDoctor?->name, $rx->items->count().' '.($rx->items->count() === 1 ? 'medicine' : 'medicines')])),
                'date' => ($rx->finalized_at ?? $rx->created_at)?->toIso8601String(),
                'status' => $rx->status === Prescription::DRAFT ? ['label' => 'Draft', 'tone' => 'slate'] : ($rx->status === 'cancelled' ? ['label' => 'Cancelled', 'tone' => 'rose'] : ['label' => 'Signed', 'tone' => 'green']),
                'visit' => $rx->encounter ? ['number' => $rx->encounter->encounter_number, 'url' => $this->consultation($user, $rx->encounter->id)] : null,
                'teeth' => [],
                'summary' => $rx->items->pluck('drug_name')->filter()->implode(', ') ?: null,
                'values' => [],
                'abnormal' => false,
                'review_note' => null,
                'files' => $user->can('print', $rx) ? [[
                    'id' => 0, 'name' => "{$rx->prescription_number}.pdf", 'type' => 'PDF', 'size' => null, 'status' => 'clean',
                    'preview_url' => route('clinic.prescriptions.print', $rx), 'download_url' => route('clinic.prescriptions.print', [$rx, 'download' => 1]),
                ]] : [],
                'versions' => [],
                'url' => null,
            ]);
    }

    /**
     * The dental lab's cases for this patient: what was made, for which teeth, where it stands and when each step happened.
     * Clinical members only; the front desk sees a case's progress in the dental summary.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function labCases(Patient $patient, User $user): Collection
    {
        if (! $this->policy->field($user, $patient, 'dental')) {
            return collect();
        }

        return $this->dental->record($patient)['lab']->map(function (LabOrder $case) use ($user) {
            $status = $this->dental->labStatus($case);
            $steps = array_values(array_filter([
                $case->created_at ? ['label' => 'Ordered', 'at' => $case->created_at->toIso8601String()] : null,
                $case->sent_at ? ['label' => 'Sent to the lab', 'at' => $case->sent_at->toIso8601String()] : null,
                $case->received_at ? ['label' => 'Received from the lab', 'at' => $case->received_at->toIso8601String()] : null,
                $case->fitted_at ? ['label' => 'Fitted', 'at' => $case->fitted_at->toIso8601String()] : null,
                $case->completed_at ? ['label' => 'Completed', 'at' => $case->completed_at->toIso8601String()] : null,
                $case->cancelled_at ? ['label' => 'Cancelled', 'at' => $case->cancelled_at->toIso8601String()] : null,
            ]));

            return [
                'key' => "lab-{$case->id}",
                'source' => 'dental_lab',
                'kind' => 'lab_case',
                'title' => trim(($case->restoration ?: 'Lab work').' · '.$case->lab_order_number),
                'subtitle' => implode(' · ', array_filter([$case->laboratory_name, $case->delivery_due_date ? 'Due '.$case->delivery_due_date->format('j M Y') : null])),
                'date' => ($case->completed_at ?? $case->received_at ?? $case->sent_at ?? $case->created_at)?->toIso8601String(),
                'status' => ['label' => DentalContextFilter::labLabel($status), 'tone' => match ($status) {
                    'cancelled' => 'slate', 'completed', 'fitted' => 'green', 'delivered', 'dispatched', 'ready_for_delivery' => 'teal', default => 'blue',
                }],
                'visit' => $case->encounter_id ? ['number' => null, 'url' => $this->consultation($user, $case->encounter_id)] : null,
                'teeth' => array_values(array_map('intval', (array) $case->requested_teeth)),
                'summary' => $case->notes,
                'values' => [],
                'abnormal' => false,
                'review_note' => null,
                'files' => [],
                'versions' => $steps,
                'url' => null,
            ];
        });
    }

    /**
     * Each report as it stood before it was entered again: what a correction replaced, from the patient's timeline.
     *
     * @param  list<int>  $itemIds
     * @return array<int, list<array<string, mixed>>>
     */
    private function versions(Patient $patient, array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }
        $versions = [];
        PatientTimelineEvent::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->where('event_type', 'investigation_resulted')->orderBy('id')->limit(500)->get()
            ->each(function (PatientTimelineEvent $event) use (&$versions, $itemIds) {
                $itemId = (int) ($event->context['item_id'] ?? 0);
                $previous = $event->context['previous'] ?? null;
                if ($previous && in_array($itemId, $itemIds, true)) {
                    $versions[$itemId][] = [
                        'label' => 'Earlier version, replaced by a correction',
                        'at' => $previous['reported_at'] ?? null,
                        'summary' => $previous['summary'] ?? null,
                        'abnormal' => (bool) ($previous['is_abnormal'] ?? false),
                    ];
                }
            });

        return $versions;
    }

    /**
     * @return array<string, mixed>
     */
    private function file(Patient $patient, AttachedDocument $document): array
    {
        $extension = strtolower(pathinfo((string) $document->file_path, PATHINFO_EXTENSION));
        $cleared = $document->isCleared();

        return [
            'id' => $document->id,
            'name' => $document->file_name,
            'type' => strtoupper($extension),
            'size' => $document->file_size_bytes,
            'status' => $cleared ? 'clean' : (string) $document->scan_status,
            'preview_url' => $cleared && in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true)
                ? route('clinic.patients.documents.download', [$patient->id, $document->id, 'inline' => 1]) : null,
            'download_url' => $cleared ? route('clinic.patients.documents.download', [$patient->id, $document->id]) : null,
        ];
    }

    /**
     * The teeth a report is about: the files' own, else the digits the order named.
     *
     * @param  Collection<int, AttachedDocument>  $documents
     * @return list<int>
     */
    private function teeth(?string $site, Collection $documents): array
    {
        $teeth = $documents->flatMap(fn (AttachedDocument $document) => (array) ($document->tooth_numbers ?? []))->map(fn ($tooth) => (int) $tooth);
        if ($teeth->isEmpty() && $site !== null && preg_match_all('/\b([1-8][1-8])\b/', $site, $matches)) {
            $teeth = collect($matches[1])->map(fn (string $tooth) => (int) $tooth);
        }

        return $teeth->filter()->unique()->sort()->values()->all();
    }

    private function consultation(User $user, int $encounterId): ?string
    {
        return ClinicFrontend::available('clinic.consultations.show') && $user->hasClinicPermission(ClinicPermission::VisitView)
            ? route('clinic.consultations.show', $encounterId) : null;
    }
}
