<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\AttachedDocument;
use App\Models\Patient;
use App\Services\Clinical\ImageRecord;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicAccess\ClinicAccess;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Every X-ray and tooth photo in the clinic, newest first. Files are added on
 * the patient's record; opening one goes through the same checked and logged
 * route as there, so this page never hands out a file itself. For clinical
 * roles, on plans that include X-ray records.
 */
class ImagingController extends Controller
{
    private const TYPES = ImageRecord::TYPES;

    public function __construct(
        protected ClinicContext $clinicContext,
        protected PatientBranchAccess $branchAccess,
        protected ImageRecord $images,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless(app(ClinicAccess::class)->allows(['capabilities' => ['xray'], 'permissions' => [ClinicPermission::ClinicalView->value, ClinicPermission::ImagingManage->value]]), 403);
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

        // Someone who only takes the images sees them without the doctors' remarks or the visit.
        $clinical = (bool) $request->user()->hasClinicPermission(ClinicPermission::ClinicalView);

        $page = $files()->when($type && ! $waiting, fn (Builder $q) => $q->where('document_type', $type))
            ->when($waiting, $unseen)
            ->with(['patient', ...ImageRecord::with()])
            ->latest('id')->paginate(24)->withQueryString()
            ->through(fn (AttachedDocument $file) => [
                ...$this->images->row($file, $file->patient),
                ...($clinical ? [] : ['remarks' => [], 'visit' => null]),
                'patient' => ['name' => $file->patient?->name ?? 'Patient', 'url' => route('clinic.patients.show', $file->patient_id)],
                'added_on' => $file->created_at?->toIso8601String(),
                'review_url' => $mayReview && $file->document_type === 'xray' && ! $file->reviewed_at && $file->isCleared()
                    ? route('clinic.imaging.reviewed', $file->id, false)
                    : null,
                'remark_url' => $mayReview && $file->isCleared() ? route('clinic.imaging.remarks', $file->id, false) : null,
            ]);

        return Inertia::render('ClinicPortal/Imaging/Index', [
            'files' => $page,
            'counts' => ['all' => (int) $byType->sum(), ...collect(self::TYPES)->map(fn (string $label, string $key) => (int) $byType->get($key, 0))->all()],
            'waiting_count' => $unseen($files())->count(),
            'filters' => ['type' => $type, 'q' => $search, 'tooth' => $tooth, 'waiting' => $waiting],
        ]);
    }

    /** A doctor adds a remark to an image. The first remark on an X-ray also marks it as seen. */
    public function remarks(Request $request, int $document): RedirectResponse
    {
        abort_unless(app(ClinicAccess::class)->allows(['capabilities' => ['xray'], 'permissions' => [ClinicPermission::ClinicalEdit->value]]), 403);
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $validated = $request->validate(['remarks' => ['required', 'string', 'min:3', 'max:1000']], ['remarks.required' => 'Write what you see on this image.', 'remarks.min' => 'Write what you see on this image.']);

        $file = AttachedDocument::query()->where('clinic_id', $clinic->id)->whereIn('document_type', array_keys(self::TYPES))
            ->whereIn('patient_id', $this->branchAccess->restrict(Patient::query()->where('patients.clinic_id', $clinic->id))->select('patients.id'))
            ->findOrFail($document);
        abort_unless($file->isCleared(), 404);

        try {
            $this->images->addRemark($file, $request->user(), $validated['remarks']);
        } catch (DomainException|InvalidArgumentException $e) {
            return back()->withErrors(['remarks' => $e->getMessage()]);
        }

        return back()->with('success', 'Remarks added.');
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
