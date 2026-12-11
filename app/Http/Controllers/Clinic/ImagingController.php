<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\AttachedDocument;
use App\Models\Patient;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicAccess\ClinicAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every X-ray and tooth photo in the clinic, newest first. Files are added on
 * the patient's record; opening one goes through the same checked and logged
 * route as there, so this page never hands out a file itself. For clinical
 * roles, on plans that include X-ray records.
 */
class ImagingController extends Controller
{
    private const TYPES = ['xray' => 'X-ray', 'intraoral_photo' => 'Tooth photo', 'before_photo' => 'Before photo', 'after_photo' => 'After photo'];

    private const IMAGES = ['jpg', 'jpeg', 'png', 'webp'];

    public function __construct(
        protected ClinicContext $clinicContext,
        protected PatientBranchAccess $branchAccess,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless(app(ClinicAccess::class)->allows(['capabilities' => ['xray'], 'permissions' => [ClinicPermission::ClinicalView->value]]), 403);
        $clinic = $this->clinicContext->clinic() ?? abort(403);

        $type = array_key_exists((string) $request->query('type'), self::TYPES) ? (string) $request->query('type') : null;
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $tooth = $request->integer('tooth');
        $tooth = $tooth >= 11 && $tooth <= 85 ? $tooth : null;

        $files = fn (): Builder => AttachedDocument::query()->where('clinic_id', $clinic->id)
            ->whereIn('document_type', array_keys(self::TYPES))
            ->whereIn('patient_id', $this->branchAccess->restrict(Patient::query()->where('patients.clinic_id', $clinic->id))
                ->when($search !== '', fn (Builder $q) => $q->matchingSearch($search))
                ->select('patients.id'))
            ->when($tooth, fn (Builder $q) => $q->where(fn (Builder $teeth) => $teeth->whereJsonContains('tooth_numbers', $tooth)->orWhereJsonContains('tooth_numbers', (string) $tooth)));

        $byType = $files()->selectRaw('document_type, count(*) as total')->groupBy('document_type')->pluck('total', 'document_type');
        // X-rays no doctor has marked as seen.
        $unseen = fn (Builder $q) => $q->where('document_type', 'xray')->whereNull('reviewed_at');
        $waiting = $request->boolean('waiting');
        $mayReview = (bool) $request->user()->hasClinicPermission(ClinicPermission::ClinicalEdit);

        $page = $files()->when($type && ! $waiting, fn (Builder $q) => $q->where('document_type', $type))
            ->when($waiting, $unseen)
            ->with(['patient', 'uploader:id,name', 'reviewer:id,name'])
            ->latest('id')->paginate(24)->withQueryString()
            ->through(function (AttachedDocument $file) use ($mayReview) {
                $extension = strtolower(pathinfo((string) $file->file_path, PATHINFO_EXTENSION));
                $url = fn (array $query = []) => $file->isCleared() ? route('clinic.patients.documents.download', [$file->patient_id, $file->id] + $query) : null;

                return [
                    'id' => $file->id,
                    'name' => $file->file_name,
                    'type' => $file->document_type,
                    'type_label' => self::TYPES[$file->document_type],
                    'patient' => ['name' => $file->patient?->name ?? 'Patient', 'url' => route('clinic.patients.show', $file->patient_id)],
                    'teeth' => array_values(array_map('intval', (array) ($file->tooth_numbers ?? []))),
                    'added_on' => $file->created_at?->toIso8601String(),
                    'added_by' => $file->uploader?->name,
                    'ready' => $file->isCleared(),
                    'is_image' => in_array($extension, self::IMAGES, true),
                    'view_url' => in_array($extension, [...self::IMAGES, 'pdf'], true) ? $url(['inline' => 1]) : null,
                    'download_url' => $url(),
                    'seen' => $file->reviewed_at ? ['by' => $file->reviewer?->name, 'on' => $file->reviewed_at->toIso8601String()] : null,
                    'review_url' => $mayReview && $file->document_type === 'xray' && ! $file->reviewed_at && $file->isCleared()
                        ? route('clinic.imaging.reviewed', $file->id, false)
                        : null,
                ];
            });

        return Inertia::render('ClinicPortal/Imaging/Index', [
            'files' => $page,
            'counts' => ['all' => (int) $byType->sum(), ...collect(self::TYPES)->map(fn (string $label, string $key) => (int) $byType->get($key, 0))->all()],
            'waiting_count' => $unseen($files())->count(),
            'filters' => ['type' => $type, 'q' => $search, 'tooth' => $tooth, 'waiting' => $waiting],
        ]);
    }

    /** A doctor says they have looked at an X-ray. Said once; the first doctor's name stays. */
    public function reviewed(Request $request, int $document, SecurityAudit $audit): RedirectResponse
    {
        abort_unless(app(ClinicAccess::class)->allows(['capabilities' => ['xray'], 'permissions' => [ClinicPermission::ClinicalEdit->value]]), 403);
        $clinic = $this->clinicContext->clinic() ?? abort(403);

        $file = AttachedDocument::query()->where('clinic_id', $clinic->id)->where('document_type', 'xray')
            ->whereIn('patient_id', $this->branchAccess->restrict(Patient::query()->where('patients.clinic_id', $clinic->id))->select('patients.id'))
            ->findOrFail($document);

        if (! $file->reviewed_at && $file->isCleared()) {
            $file->update(['reviewed_at' => now(), 'reviewed_by' => $request->user()->id]);
            $audit->record('imaging.reviewed', $file, ['patient_id' => $file->patient_id], ['clinic_id' => $clinic->id]);
        }

        return back()->with('success', 'Marked as seen.');
    }
}
