<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Jobs\ExportClinicReport;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicReportExport;
use App\Services\ClinicContext;
use App\Services\Reports\ClinicReports;
use App\Services\Staff\StaffDirectory;
use App\Support\ClinicClock;
use App\Support\CsvCell;
use App\Support\Specialty\SpecialtyRegistry;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports: one page, one report at a time, filtered on the server. The
 * report list is what this user may open in this clinic (its specialties,
 * their permissions); a report outside it is a 404. Exports are queued and
 * downloaded by the person who asked.
 */
class ReportController extends Controller
{
    /** The most rows a file written while the person waits holds. */
    private const EXCEL_ROWS = 20000;

    private const PDF_ROWS = 500;

    public function __construct(
        protected ClinicContext $clinicContext,
        protected ClinicReports $reports,
        protected SpecialtyRegistry $specialties,
    ) {}

    public function index(Request $request): Response
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $available = $this->reports->available($clinic, $request->user());
        // Neither the clinic's reports nor a practitioner's own: nothing to open here.
        abort_if($available === [], 403);
        $mine = $this->reports->scopedPractitioner($request->user());
        $key = $request->query('report');
        $key = is_string($key) && isset($available[$key]) ? $key : array_key_first($available);
        abort_if($request->filled('report') && $key !== $request->query('report'), 404);
        $reach = $this->reach($clinic);
        $filters = [...$this->reports->filters($clinic, $this->withinReach($request->query(), $reach), $mine), 'money' => $this->reports->seesMoney($request->user(), $mine !== null)];

        return Inertia::render('ClinicPortal/Reports/Index', [
            'reports' => collect($available)->map(fn (array $r, string $k) => [
                'key' => $k, 'group' => $r['group'], 'label' => $r['label'], 'description' => $r['description'],
                // A practitioner's own reports have no practitioner to choose: it is always them.
                'filters' => $mine !== null ? array_values(array_diff($r['filters'], ['practitioner'])) : $r['filters'],
            ])->values(),
            // The current report's own filters, with the choices this clinic has.
            'facets' => $key ? collect($available[$key]['facets'] ?? [])
                ->map(fn (string $facet) => ['key' => $facet, 'label' => ClinicReports::FACETS[$facet]['label'], 'all' => ClinicReports::FACETS[$facet]['all'],
                    'options' => collect($this->reports->facetOptions($clinic, $facet))->map(fn (string $label, string $value) => ['value' => (string) $value, 'label' => $label])->values()])
                ->filter(fn (array $facet) => $facet['options']->isNotEmpty())->values() : [],
            // 'clinic' for the clinic's reports, 'mine' for a practitioner's own work.
            'scope' => $mine !== null ? 'mine' : 'clinic',
            'report' => $key,
            'filters' => $filters,
            // Built with the page, so the report shows at once (no loading state).
            'result' => $key ? fn () => $this->reports->build($clinic, $key, $filters) : null,
            'options' => [
                'branches' => Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->when($reach !== null, fn ($q) => $q->whereIn('id', $reach ?: [0]))->orderBy('name')->get(['id', 'name']),
                'practitioners' => ClinicEmployee::query()->where('clinic_id', $clinic->id)->whereHas('practitionerProfile')->orderBy('name')->limit(300)->get(['id', 'name']),
                'specialties' => collect($this->specialties->forClinic($clinic))->map(fn (string $s) => ['key' => $s, 'label' => $this->specialties->get($s)['label'] ?? $s])->values(),
            ],
            'exports' => ClinicReportExport::query()->where('clinic_id', $clinic->id)->where('requested_by', $request->user()->id)->orderByDesc('id')->limit(5)->get()
                ->map(fn (ClinicReportExport $e) => ['id' => $e->id, 'report' => $available[$e->report]['label'] ?? $e->report, 'status' => $e->status, 'rows' => $e->rows,
                    'at' => $e->created_at?->toIso8601String(), 'url' => $e->status === 'ready' ? route('clinic.reports.exports.download', $e->id, false) : null]),
        ]);
    }

    /**
     * The branches this member's reports may cover: null for the whole clinic (the owner, or anyone with every branch),
     * else the branches they work at. A branch-limited member never reads another branch's figures.
     *
     * @return list<int>|null
     */
    private function reach(Clinic $clinic): ?array
    {
        $membership = $this->clinicContext->membership();
        $directory = app(StaffDirectory::class);

        return $directory->clinicWide($membership)
            ? null
            : $directory->branches($clinic, $membership)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Keeps a branch-limited member's report to a branch they work at: the one they asked for if it is theirs, else the
     * branch they are working in.
     *
     * @param  array<string, mixed>  $input
     * @param  list<int>|null  $reach
     * @return array<string, mixed>
     */
    private function withinReach(array $input, ?array $reach): array
    {
        if ($reach === null) {
            return $input;
        }
        $asked = (int) ($input['branch_id'] ?? 0);
        $input['branch_id'] = in_array($asked, $reach, true) ? $asked : ($this->clinicContext->workingBranch()?->id ?? ($reach[0] ?? 0));

        return $input;
    }

    /**
     * The report on screen, as a file now: a spreadsheet (CSV, which Excel
     * opens) or a PDF to print. Very long reports go through the queued export.
     */
    public function file(Request $request): SymfonyResponse
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $available = $this->reports->available($clinic, $request->user());
        $key = (string) $request->query('report');
        abort_unless(isset($available[$key]), 404);
        $format = $request->query('format') === 'pdf' ? 'pdf' : 'excel';
        $mine = $this->reports->scopedPractitioner($request->user());
        $filters = [
            ...$this->reports->filters($clinic, $this->withinReach($request->query(), $this->reach($clinic)), $mine),
            'money' => $this->reports->seesMoney($request->user(), $mine !== null),
        ];
        $result = $this->reports->build($clinic, $key, $filters, $format === 'pdf' ? self::PDF_ROWS : self::EXCEL_ROWS);
        $period = in_array('period', $available[$key]['filters'], true) ? "{$filters['from']}-to-{$filters['to']}" : ClinicClock::today()->toDateString();
        $name = Str::slug($available[$key]['label']).'-'.$period;

        if ($format === 'pdf') {
            return Pdf::loadView('clinic.report_pdf', [
                'clinic' => $clinic,
                'report' => $available[$key],
                'branch' => $filters['branch_id'] ? Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->find($filters['branch_id'])?->name : null,
                'filters' => $filters,
                'result' => $result,
            ])->setPaper('a4', count($result['columns']) > 6 ? 'landscape' : 'portrait')->download("{$name}.pdf");
        }

        return response()->streamDownload(function () use ($result) {
            $handle = fopen('php://output', 'w');
            // So that Excel reads ₹ and names in Indian languages correctly.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_column($result['columns'], 'label'));
            foreach ($result['rows'] as $row) {
                fputcsv($handle, array_map(fn (array $column) => CsvCell::from($row[$column['key']] ?? null), $result['columns']));
            }
            fclose($handle);
        }, "{$name}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function export(Request $request): RedirectResponse
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        $key = (string) $request->input('report');
        abort_unless(isset($this->reports->available($clinic, $request->user())[$key]), 404);

        $export = ClinicReportExport::query()->create([
            'clinic_id' => $clinic->id, 'requested_by' => $request->user()->id, 'report' => $key,
            'filters' => [
                ...$this->reports->filters($clinic, $this->withinReach($request->all(), $this->reach($clinic)), $mine = $this->reports->scopedPractitioner($request->user())),
                'money' => $this->reports->seesMoney($request->user(), $mine !== null),
            ], 'status' => 'queued',
        ]);
        ExportClinicReport::dispatch($export->id)->afterCommit();

        return back()->with('success', 'Export started. It appears under Exports when it is ready.');
    }

    public function download(Request $request, int $export): StreamedResponse
    {
        $record = ClinicReportExport::query()->where('clinic_id', $this->clinicContext->clinic()?->id)->where('requested_by', $request->user()->id)->findOrFail($export);
        abort_unless($record->status === 'ready' && $record->path && Storage::disk('private')->exists($record->path), 404);

        return Storage::disk('private')->download($record->path, basename($record->path));
    }
}
