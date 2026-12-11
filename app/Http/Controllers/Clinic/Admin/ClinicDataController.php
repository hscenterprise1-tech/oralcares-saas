<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Concerns\LinksSettingsPages;
use App\Http\Controllers\Controller;
use App\Models\BackupRun;
use App\Models\Clinic;
use App\Services\ClinicContext;
use App\Services\Governance\ClinicDataExport;
use App\Services\Security\SecurityAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The owner's "Data & backup" settings: whether the system is being backed up,
 * and a download of everything the clinic holds. Owner only; the download
 * also needs Owner Mode and is written to the activity log.
 */
class ClinicDataController extends Controller
{
    use LinksSettingsPages;

    public function __construct(protected ClinicContext $clinicContext) {}

    public function index(ClinicDataExport $export): Response
    {
        $clinic = $this->clinicOfOwner();

        return Inertia::render('ClinicPortal/Settings/Data', [
            'backup' => $this->backup(),
            'files' => $export->contents($clinic),
            'links' => ['confirm' => route('admin.settings.data.confirm'), 'download' => route('admin.settings.data.download')],
            'settings_links' => $this->settingsLinks($clinic),
        ]);
    }

    /** Asks for Owner Mode before the browser fetches the file. */
    public function confirm(): RedirectResponse
    {
        $this->clinicOfOwner();

        return back();
    }

    public function download(ClinicDataExport $export, SecurityAudit $audit): BinaryFileResponse
    {
        $clinic = $this->clinicOfOwner();
        $path = $export->build($clinic);
        $audit->record('backup.clinic_data_downloaded', $clinic);

        return response()
            ->download($path, Str::slug($clinic->name).'-data-'.now()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private'])
            ->deleteFileAfterSend();
    }

    private function clinicOfOwner(): Clinic
    {
        abort_unless($this->clinicContext->membership()?->is_primary_owner, 403, 'Only the owner can take the clinic\'s data.');

        return $this->clinicContext->clinic() ?? abort(403);
    }

    /**
     * The backup of the whole system, as dates only: where it is kept and why
     * an attempt failed stay with the company.
     *
     * @return array{state: 'good'|'late'|'none', last_at: string|null, tested_at: string|null}
     */
    private function backup(): array
    {
        $last = BackupRun::query()->succeeded()->latest('finished_at')->first();
        $tested = BackupRun::query()->where('verification_status', 'passed')->latest('verified_at')->first();
        $maximumAge = (int) config('security.backup.max_age_hours', 26);

        return [
            'state' => $last?->finished_at === null ? 'none' : ($last->finished_at->gt(now()->subHours($maximumAge)) ? 'good' : 'late'),
            'last_at' => $last?->finished_at?->toIso8601String(),
            'tested_at' => $tested?->verified_at?->toIso8601String(),
        ];
    }
}
