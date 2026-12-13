<?php

namespace App\Services\Clinical;

use App\Models\AttachedDocument;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PatientTimelineEvent;
use App\Models\User;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicFrontend;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * An X-ray or a tooth photo as the clinical record keeps it: what it is, which teeth it shows, when it was taken, which visit it
 * belongs to, whether a doctor has looked at it and what the doctors said about it. One presenter, so Patient 360, the imaging
 * page and the visit all describe an image the same way, and the one writer of remarks.
 *
 * Remarks are only ever added to: a correction is a new remark, and each one keeps its author and time.
 */
class ImageRecord
{
    /** The document types that are images of the mouth. */
    public const TYPES = ['xray' => 'X-ray', 'intraoral_photo' => 'Tooth photo', 'before_photo' => 'Before photo', 'after_photo' => 'After photo'];

    private const PICTURES = ['jpg', 'jpeg', 'png', 'webp'];

    /** The most remarks one image holds. */
    public const MAX_REMARKS = 50;

    /**
     * @return array<string, mixed>
     */
    public function row(AttachedDocument $document, Patient $patient): array
    {
        $extension = strtolower(pathinfo((string) $document->file_path, PATHINFO_EXTENSION));
        $isPicture = in_array($extension, self::PICTURES, true);
        $url = fn (array $query = []) => $document->isCleared() ? route('clinic.patients.documents.download', [$patient->id, $document->id] + $query) : null;
        $encounter = $document->encounter_id ? $document->encounter : null;

        return [
            'id' => $document->id,
            'name' => $document->file_name,
            'type' => $document->document_type,
            'type_label' => self::TYPES[$document->document_type] ?? ucfirst(str_replace('_', ' ', (string) $document->document_type)),
            'kind' => $document->image_kind,
            'kind_label' => $document->image_kind ? config("clinic_dental.image_kinds.{$document->image_kind}") : null,
            'taken_on' => ($document->taken_on ?? $document->created_at)?->toDateString(),
            'filed_on' => $document->created_at?->toIso8601String(),
            'teeth' => array_values(array_map('intval', (array) ($document->tooth_numbers ?? []))),
            'remarks' => collect($document->remarks ?? [])->reverse()->map(fn (array $remark) => ['text' => $remark['text'], 'by' => $remark['by_name'] ?? null, 'at' => $remark['at'] ?? null])->values()->all(),
            'seen' => $document->reviewed_at ? ['by' => $document->reviewer?->name, 'on' => $document->reviewed_at->toIso8601String()] : null,
            'visit' => $encounter ? [
                'number' => $encounter->encounter_number,
                'url' => ClinicFrontend::available('clinic.consultations.show') ? route('clinic.consultations.show', $encounter->id) : null,
            ] : null,
            'added_by' => $document->uploader?->name,
            'ready' => $document->isCleared(),
            'is_image' => $isPicture,
            'preview_url' => $isPicture ? $url(['inline' => 1]) : null,
            'view_url' => $isPicture || $extension === 'pdf' ? $url(['inline' => 1]) : null,
            'download_url' => $url(),
        ];
    }

    /**
     * Relations a row reads, so a page of images costs a fixed number of queries.
     *
     * @return array<string, mixed>
     */
    public static function with(): array
    {
        return ['uploader:id,name', 'reviewer:id,name', 'encounter' => fn ($query) => $query->withoutGlobalScopes()->select('id', 'encounter_number')];
    }

    /**
     * A doctor adds a remark. The first remark on an X-ray also counts as the doctor having looked at it.
     *
     * @throws InvalidArgumentException when the remark is empty
     * @throws DomainException when the image holds as many remarks as it may
     */
    public function addRemark(AttachedDocument $document, User $by, string $text): AttachedDocument
    {
        $text = trim($text);
        if (mb_strlen($text) < 3) {
            throw new InvalidArgumentException('Write what you see on this image.');
        }

        return DB::transaction(function () use ($document, $by, $text) {
            /** @var AttachedDocument $locked */
            $locked = AttachedDocument::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKey($document->id)->lockForUpdate()->firstOrFail();
            $remarks = $locked->remarks ?? [];
            if (count($remarks) >= self::MAX_REMARKS) {
                throw new DomainException('This image already holds '.self::MAX_REMARKS.' remarks.');
            }

            $remarks[] = ['text' => $text, 'by' => $by->id, 'by_name' => $by->name, 'at' => now()->toIso8601String()];
            $locked->remarks = $remarks;
            if ($locked->document_type === 'xray' && $locked->reviewed_at === null) {
                $locked->reviewed_at = now();
                $locked->reviewed_by = $by->id;
            }
            $locked->save();

            PatientTimelineEvent::create([
                'organization_id' => Clinic::query()->withoutGlobalScopes()->whereKey($locked->clinic_id)->value('organization_id'),
                'clinic_id' => $locked->clinic_id,
                'patient_id' => $locked->patient_id,
                'actor_id' => $by->id,
                'event_type' => 'image_remarked',
                'context' => ['document_id' => $locked->id, 'type_label' => self::TYPES[$locked->document_type] ?? 'Image', 'teeth' => array_values((array) ($locked->tooth_numbers ?? [])), 'doctor' => $by->name],
            ]);
            app(SecurityAudit::class)->record('imaging.remarked', $locked, ['patient_id' => $locked->patient_id, 'remarks' => count($remarks)], ['clinic_id' => $locked->clinic_id]);

            return $locked;
        });
    }
}
