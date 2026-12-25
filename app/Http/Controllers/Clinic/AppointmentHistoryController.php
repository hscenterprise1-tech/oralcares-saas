<?php

namespace App\Http\Controllers\Clinic;

use App\ClinicPermission;
use App\Http\Controllers\Clinic\Concerns\ScopesAppointments;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Clinic;
use App\Services\Appointments\AppointmentAvailabilityService;
use App\Services\Appointments\AppointmentHistoryReport;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicClock;
use App\Support\CsvCell;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cancellations, reschedules and edits of the working branch's bookings, by appointment, patient or doctor. A doctor
 * sees only their own reach. Taking it away as a file needs `reports.view`, as report exports do.
 */
class AppointmentHistoryController extends Controller
{
    use ScopesAppointments;

    private const PER_PAGE = 25;

    public function __construct(protected AppointmentHistoryReport $report, protected AppointmentAvailabilityService $availability) {}

    public function index(Request $request): Response
    {
        [$clinic, $branch] = $this->scope();
        $filters = $this->filters($request);
        $rows = $this->report->rows($this->visibleAppointments($clinic, $branch), $filters);
        $last = max(1, (int) ceil($rows->count() / self::PER_PAGE));
        $page = min(max(1, $request->integer('page', 1)), $last);

        return Inertia::render('ClinicPortal/Appointments/History', [
            'branch' => $branch->display_name ?: $branch->name,
            'filters' => $filters,
            'rows' => $rows->forPage($page, self::PER_PAGE)->values(),
            'meta' => ['page' => $page, 'last_page' => $last, 'total' => $rows->count(), 'capped' => $rows->count() >= AppointmentHistoryReport::LIMIT],
            'providers' => $this->providers($clinic, $branch),
            'can' => ['export' => $request->user()->hasClinicPermission(ClinicPermission::ReportsView)],
            'links' => [
                'index' => route('clinic.appointments.history'),
                'export' => route('clinic.appointments.history.export'),
                'calendar' => route('clinic.appointments.index'),
                'patientSearch' => route('clinic.patients.search'),
            ],
        ]);
    }

    public function export(Request $request, SecurityAudit $audit): StreamedResponse
    {
        [$clinic, $branch] = $this->scope();
        $filters = $this->filters($request);
        $rows = $this->report->rows($this->visibleAppointments($clinic, $branch), $filters);
        $audit->record('appointment.history_exported', null, ['rows' => $rows->count(), 'filters' => array_filter($filters)]);

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            // So that Excel reads names in Indian languages correctly.
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Changed on', 'Changed by', 'Action', 'Appointment', 'Patient', 'Before', 'After', 'Reason']);
            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn ($value) => CsvCell::from($value), [
                    CarbonImmutable::parse($row['at'])->format('d M Y H:i'), $row['by'], ucfirst($row['action']), $row['reference'], $row['patient'],
                    implode('; ', array_column($row['changes'], 'before_line')), implode('; ', array_column($row['changes'], 'after_line')), $row['reason'],
                ]));
            }
            fclose($handle);
        }, 'appointment-history-'.ClinicClock::today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{appointment: int|null, patient_id: int|null, practitioner_id: int|null, action: string|null, from: string, to: string}
     */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'appointment' => ['nullable', 'integer'],
            // Named so the reach guard refuses a doctor another doctor's patient.
            'patient_id' => ['nullable', 'integer'],
            'practitioner_id' => ['nullable', 'integer'],
            'action' => ['nullable', Rule::in(['rescheduled', 'edited', 'cancelled'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $today = ClinicClock::today();
        // One booking or one patient is shown whole; the branch as a whole, the last 90 days.
        $narrow = ! empty($data['appointment']) || ! empty($data['patient_id']);

        return [
            'appointment' => isset($data['appointment']) ? (int) $data['appointment'] : null,
            'patient_id' => isset($data['patient_id']) ? (int) $data['patient_id'] : null,
            'practitioner_id' => isset($data['practitioner_id']) ? (int) $data['practitioner_id'] : null,
            'action' => $data['action'] ?? null,
            'from' => $data['from'] ?? ($narrow ? '2000-01-01' : $today->subDays(90)->toDateString()),
            'to' => $data['to'] ?? $today->toDateString(),
        ];
    }

    /** @return list<array{id: int, name: string}> */
    private function providers(Clinic $clinic, Branch $branch): array
    {
        return $this->availability->providers($clinic, $branch)->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name])->values()->all();
    }
}
