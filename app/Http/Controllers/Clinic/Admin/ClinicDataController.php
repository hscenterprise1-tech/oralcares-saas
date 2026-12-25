<?php

namespace App\Http\Controllers\Clinic\Admin;

use App\Http\Controllers\Concerns\LinksSettingsPages;
use App\Http\Controllers\Controller;
use App\Models\BackupRun;
use App\Models\Clinic;
use App\Models\SecurityAuditLog;
use App\Models\User;
use App\Services\ClinicContext;
use App\Services\Governance\ClinicDataExport;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Security\SecurityAudit;
use App\Services\Support\SupportTicketService;
use App\SupportTicketPriority;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
            'history' => $this->history($clinic),
            'files' => $export->contents($clinic),
            'links' => [
                'confirm' => route('admin.settings.data.confirm'),
                'download' => route('admin.settings.data.download'),
                'restore' => route('admin.settings.data.restore'),
            ],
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

    /**
     * Asking OralCares to bring back the data as it was on an earlier day.
     * Nothing is restored here: the request goes to the support desk, who
     * confirm with the owner first, because it replaces what is there now.
     */
    public function restore(Request $request, SupportTicketService $tickets, SecurityAudit $audit): RedirectResponse
    {
        $clinic = $this->clinicOfOwner();
        $data = $request->validate([
            'from_date' => ['required', 'date', 'before:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], ['from_date' => 'day']);
        $user = $request->user();

        $ticket = $tickets->open([
            'organization_id' => $clinic->organization_id,
            'clinic_id' => $clinic->id,
            'reporter_name' => $user->name,
            'reporter_email' => $user->email,
            'subject' => 'Bring back my data as it was on '.Carbon::parse($data['from_date'])->format('d M Y'),
            'body' => 'The owner asks for the clinic data as it was at the end of '.Carbon::parse($data['from_date'])->format('d M Y').".\n\n".($data['note'] ?? 'No reason given.')."\n\nPlease call the owner to confirm before anything is replaced.",
            'priority' => SupportTicketPriority::High->value,
            'channel' => 'portal',
        ], $user);
        $audit->record('backup.restore_requested', $clinic, ['ticket' => $ticket->reference, 'from_date' => $data['from_date']]);

        return back()->with('success', "Request {$ticket->reference} sent. OralCares support will call you before anything is changed.");
    }

    /**
     * The last backups of the system and the last copies this clinic took.
     * Dates and outcomes only; where files are kept stays with the company.
     *
     * @return array{backups: list<array{at: string|null, ok: bool, checked: bool}>, downloads: list<array{at: string, by: string}>}
     */
    private function history(Clinic $clinic): array
    {
        $downloads = SecurityAuditLog::query()->where('clinic_id', $clinic->id)->where('event', 'backup.clinic_data_downloaded')
            ->orderByDesc('id')->limit(10)->get();
        $names = User::query()->whereIn('id', $downloads->pluck('actor_user_id')->filter())->pluck('name', 'id');

        return [
            'backups' => BackupRun::query()->whereIn('status', [BackupRun::SUCCEEDED, BackupRun::FAILED])->latest('started_at')->limit(10)->get()
                ->map(fn (BackupRun $run) => [
                    'at' => ($run->finished_at ?? $run->started_at)?->toIso8601String(),
                    'ok' => $run->status === BackupRun::SUCCEEDED,
                    'checked' => $run->verification_status === 'passed',
                ])->all(),
            'downloads' => $downloads->map(fn (SecurityAuditLog $entry) => [
                'at' => CarbonImmutable::parse($entry->occurred_at, config('app.timezone'))->toIso8601String(),
                'by' => $names[$entry->actor_user_id] ?? 'Someone no longer here',
            ])->all(),
        ];
    }

    private function clinicOfOwner(): Clinic
    {
        app(OwnerMode::class)->assertOwnerPrivileges('Only the owner can take the clinic\'s data.');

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
