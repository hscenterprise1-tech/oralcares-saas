<?php

namespace App\Support\Dashboards\Sources;

use App\ClinicPermission;
use App\Models\AttachedDocument;
use App\Models\ClinicalOrderItem;
use App\Models\Patient;
use App\Services\Clinical\ImageRecord;
use App\Services\Patient\PatientBranchAccess;
use App\Support\Dashboards\Block;
use Illuminate\Database\Eloquent\Builder;

/**
 * Imaging: what doctors asked for, what is still to be taken, and what has
 * been filed. Only the imaging request (test, tooth, patient) is
 * read from the clinical record; no notes, diagnosis or history.
 */
class ImagingSources extends Source
{
    /** Imaging asked for in consultations at the member's branches. */
    private function requests(): Builder
    {
        return ClinicalOrderItem::query()->where('clinical_order_items.clinic_id', $this->clinic()->id)->where('category', 'imaging')
            ->whereHas('order', fn (Builder $order) => $this->scoped($order, 'branch_id', ClinicPermission::ImagingManage));
    }

    /** Images filed for patients this member may see. */
    private function images(): Builder
    {
        return AttachedDocument::query()->where('clinic_id', $this->clinic()->id)->whereIn('document_type', array_keys(ImageRecord::TYPES))
            ->whereIn('patient_id', app(PatientBranchAccess::class)->restrict(Patient::query()->where('patients.clinic_id', $this->clinic()->id))->select('patients.id'));
    }

    public function imagingPending(): array
    {
        return Block::kpi('imaging_pending', 'Pending imaging', $this->requests()->where('status', ClinicalOrderItem::ORDERED)->count(), 'clock', 'amber', $this->link('clinic.imaging.index'));
    }

    public function imagingRequestsToday(): array
    {
        return Block::kpi('imaging_requests_today', "Today's imaging requests", $this->requests()->where('clinical_order_items.created_at', '>=', $this->dayStart($this->today()))->count(), 'clipboard', 'blue');
    }

    public function imagingCompletedToday(): array
    {
        return Block::kpi('imaging_completed_today', 'Imaging completed today', $this->completed()->where('clinical_order_items.updated_at', '>=', $this->dayStart($this->today()))->count(), 'check', 'green');
    }

    public function imagingImagesToday(): array
    {
        return Block::kpi('imaging_images_today', 'Images filed today', $this->images()->where('created_at', '>=', $this->dayStart($this->today()))->count(), 'image', 'violet', $this->link('clinic.imaging.index'));
    }

    public function imagingCompleted(): array
    {
        $rows = $this->completed()->with(['order' => fn ($order) => $order->with(['patient' => fn ($patient) => $patient->withoutGlobalScopes()])])
            ->latest('clinical_order_items.updated_at')->limit(8)->get();

        return Block::list('imaging_completed', 'Completed imaging', 'check', 'green', $rows->map(fn (ClinicalOrderItem $item) => [
            'id' => $item->id,
            'primary' => $item->order?->patient?->full_name ?? 'Patient',
            'secondary' => implode(' · ', array_filter([$item->item_name, $item->body_site])),
            'badge' => ucfirst((string) $item->status),
            'tone' => 'green',
        ])->all(), 'No imaging has been completed yet.', $this->link('clinic.imaging.index'));
    }

    /** Requests that have been taken. */
    private function completed(): Builder
    {
        return $this->requests()->whereNotIn('status', [ClinicalOrderItem::ORDERED, ClinicalOrderItem::CANCELLED]);
    }

    /** The patients still to be imaged, urgent first; a row opens the upload popup for that request. @return array<string, mixed> */
    public function imagingQueue(): array
    {
        $files = $this->may([ClinicPermission::DocumentsManage], ['module' => 'patients']);
        $rows = $this->requests()->where('status', ClinicalOrderItem::ORDERED)
            ->with(['order' => fn ($order) => $order->with(['patient' => fn ($patient) => $patient->withoutGlobalScopes(), 'orderingDoctor:id,name'])])
            ->orderByRaw("case when exists (select 1 from clinical_orders o where o.id = clinical_order_items.clinical_order_id and o.priority in ('stat', 'urgent')) then 0 else 1 end")
            ->orderBy('clinical_order_items.created_at')->limit(30)->get();

        return Block::table('imaging_queue', 'Imaging queue and assigned patients', 'image', 'amber', [
            ['key' => 'patient', 'label' => 'Patient'],
            ['key' => 'uhid', 'label' => 'Patient ID'],
            ['key' => 'test', 'label' => 'Imaging'],
            ['key' => 'site', 'label' => 'Tooth / area'],
            ['key' => 'doctor', 'label' => 'Asked by'],
            ['key' => 'priority', 'label' => 'Priority'],
        ], $rows->map(fn (ClinicalOrderItem $item) => [
            'id' => $item->id,
            'cells' => [
                'patient' => $item->order?->patient?->full_name ?? 'Patient',
                'uhid' => $item->order?->patient?->uhid ?? '—',
                'test' => $item->item_name,
                'site' => $item->body_site ?: '—',
                'doctor' => $item->order?->orderingDoctor?->name ?? '—',
                'priority' => ucfirst((string) ($item->order?->priority ?? 'routine')),
            ],
            'popup' => $files && $item->order?->patient_id ? [
                'kind' => 'upload',
                'patient' => ['id' => $item->order->patient_id, 'name' => $item->order->patient?->full_name ?? 'Patient'],
                'order_item_id' => $item->id,
                'url' => route('clinic.patients.documents.store', $this->routeParameters + ['patient' => $item->order->patient_id], false),
            ] : null,
        ])->all(), 'No imaging is waiting.');
    }

    /** @return array<string, mixed> */
    public function recentImaging(): array
    {
        $rows = $this->images()->latest('id')->limit(8)->get(['id', 'patient_id', 'file_name', 'document_type', 'created_at']);
        $names = $this->patientNames($rows->pluck('patient_id')->all());

        return Block::list('recent_images', 'Recent imaging records', 'history', 'violet', $rows->map(fn (AttachedDocument $file) => [
            'id' => $file->id,
            'primary' => $names[$file->patient_id] ?? 'Patient',
            'secondary' => $file->file_name,
            'badge' => ImageRecord::TYPES[$file->document_type] ?? 'Image',
            'tone' => 'violet',
            'href' => $this->patientLink($file->patient_id),
        ])->all(), 'No images filed yet.', $this->link('clinic.imaging.index'));
    }
}
