<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Controller;
use App\Models\ClinicDocument;
use App\Services\ClinicContext;
use App\Services\Security\Malware\ScannedUploadIntake;
use App\Services\Security\Malware\UploadRejectedException;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The clinic's document library. Whoever manages the clinic's settings adds
 * and removes papers; other members see only those marked for staff. Files go
 * through the same malware scan as patient and staff documents and are only
 * streamed through `download()`.
 */
class DocumentLibraryController extends Controller
{
    private const MIMES = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx'];

    private const MAX_KB = 10240;

    public function __construct(
        protected ClinicContext $context,
        protected ScannedUploadIntake $intake,
        protected SecurityAudit $audit,
    ) {}

    public function index(Request $request): Response
    {
        $category = array_key_exists((string) $request->query('category'), ClinicDocument::CATEGORIES) ? (string) $request->query('category') : null;
        $q = trim((string) $request->query('q'));
        $today = ClinicClock::today()->toDateString();
        $soon = ClinicClock::today()->addDays(ClinicDocument::EXPIRY_NOTICE_DAYS)->toDateString();
        $expiring = $request->boolean('expiring');

        $page = $this->visible()
            ->when($category, fn (Builder $query) => $query->where('category', $category))
            ->when($q !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->where('title', 'like', "%{$q}%")->orWhere('file_name', 'like', "%{$q}%")))
            ->when($expiring, fn (Builder $query) => $query->whereNotNull('expires_on')->whereDate('expires_on', '<=', $soon))
            ->with('uploader:id,name')
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')->orderBy('expires_on')->orderByDesc('id')
            ->paginate(24)->withQueryString();

        return Inertia::render('ClinicPortal/Documents/Index', [
            'documents' => $page->through(fn (ClinicDocument $document) => [
                'id' => $document->id,
                'title' => $document->title,
                'category' => $document->category,
                'category_label' => ClinicDocument::CATEGORIES[$document->category] ?? 'Other',
                'file_name' => $document->file_name,
                'size_kb' => (int) ceil($document->file_size_bytes / 1024),
                'expires_on' => $document->expires_on?->toDateString(),
                'expired' => $document->expires_on !== null && $document->expires_on->toDateString() < $today,
                'expiring' => $document->expires_on !== null && $document->expires_on->toDateString() >= $today && $document->expires_on->toDateString() <= $soon,
                'staff_visible' => $document->staff_visible,
                'added_by' => $document->uploader?->name,
                'download_url' => route('clinic.documents.download', $document->id),
            ]),
            'categories' => collect(ClinicDocument::CATEGORIES)->map(fn (string $label, string $key) => [
                'key' => $key, 'label' => $label,
            ])->values(),
            'expiring_count' => $this->visible()->whereNotNull('expires_on')->whereDate('expires_on', '<=', $soon)->count(),
            'filters' => ['category' => $category, 'q' => $q, 'expiring' => $expiring],
            'can_manage' => $this->manages(),
            'max_mb' => intdiv(self::MAX_KB, 1024),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->manages(), 403);
        $data = $this->validated($request, [
            'file' => ['required', 'file', 'mimes:'.implode(',', self::MIMES), 'max:'.self::MAX_KB],
        ]);
        $clinic = $this->context->clinic();
        $file = $request->file('file');

        try {
            $admitted = $this->intake->admit($file, "clinic_{$clinic->id}/library");
        } catch (UploadRejectedException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $document = ClinicDocument::query()->create([
            'clinic_id' => $clinic->id,
            'title' => trim($data['title']),
            'category' => $data['category'],
            'expires_on' => $data['expires_on'] ?? null,
            'staff_visible' => (bool) ($data['staff_visible'] ?? false),
            'file_path' => $admitted['path'],
            'file_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'file_size_bytes' => $file->getSize(),
            'file_sha256' => $admitted['sha256'],
            'uploaded_by' => $request->user()->id,
        ]);
        $this->audit->record('document.library_added', $document, ['category' => $document->category]);

        return back()->with('success', 'Document saved.');
    }

    public function update(Request $request, int $document): RedirectResponse
    {
        abort_unless($this->manages(), 403);
        $record = $this->visible()->findOrFail($document);
        $data = $this->validated($request);

        $record->update([
            'title' => trim($data['title']),
            'category' => $data['category'],
            'expires_on' => $data['expires_on'] ?? null,
            'staff_visible' => (bool) ($data['staff_visible'] ?? false),
        ]);
        $this->audit->record('document.library_changed', $record, ['staff_visible' => $record->staff_visible]);

        return back()->with('success', 'Document updated.');
    }

    public function destroy(int $document): RedirectResponse
    {
        abort_unless($this->manages(), 403);
        $record = $this->visible()->findOrFail($document);
        $record->delete();
        $this->audit->record('document.library_removed', $record, ['title' => $record->title]);

        return back()->with('success', 'Document removed from the list.');
    }

    public function download(int $document): StreamedResponse
    {
        $record = $this->visible()->findOrFail($document);
        abort_unless(Storage::disk('private')->exists($record->file_path), 404);
        $this->audit->record('document.library_downloaded', $record);

        $extension = pathinfo($record->file_path, PATHINFO_EXTENSION);

        return Storage::disk('private')->download($record->file_path, (Str::slug($record->title) ?: 'document').($extension ? ".{$extension}" : ''));
    }

    /**
     * @param  array<string, list<mixed>>  $extra
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $extra = []): array
    {
        return $request->validate($extra + [
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_keys(ClinicDocument::CATEGORIES))],
            'expires_on' => ['nullable', 'date'],
            'staff_visible' => ['nullable', 'boolean'],
        ]);
    }

    private function visible(): Builder
    {
        $clinic = $this->context->clinic() ?? abort(403);

        return ClinicDocument::query()->where('clinic_id', $clinic->id)
            ->when(! $this->manages(), fn (Builder $query) => $query->where('staff_visible', true));
    }

    private function manages(): bool
    {
        return auth()->user()->hasClinicPermission(ClinicPermission::SettingsManage);
    }
}
