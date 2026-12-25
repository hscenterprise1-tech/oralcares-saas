<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\Patient;
use App\Models\PatientCoverage;
use App\Services\ClinicContext;
use App\Services\Patient\PatientBranchAccess;
use App\Services\Patient\PatientReach;
use App\Services\Security\SecurityAudit;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who covers whose patient: given and ended by the owner or whoever manages
 * the clinic's staff. Every change is written to the security audit.
 */
class PatientCoverageController extends Controller
{
    /** The longest one cover may run; a longer absence is a transfer. */
    private const MAX_DAYS = 90;

    public function __construct(
        protected ClinicContext $context,
        protected ClinicAccess $access,
        protected PatientBranchAccess $branchAccess,
        protected SecurityAudit $audit,
    ) {}

    public function index(Request $request): Response
    {
        $clinic = $this->authorized();
        $ready = PatientReach::coverageReady();
        $covers = $ready ? PatientCoverage::query()->where('clinic_id', $clinic->id)
            ->whereIn('patient_id', $this->branchAccess->restrict(Patient::query()->where('patients.clinic_id', $clinic->id))->select('patients.id'))
            ->with(['patient' => fn ($query) => $query->withoutGlobalScopes(), 'coveringDoctor' => fn ($query) => $query->withoutGlobalScopes(), 'originalDoctor' => fn ($query) => $query->withoutGlobalScopes()])
            ->orderByRaw("case when status = 'active' then 0 else 1 end")->orderByDesc('expires_at')->limit(100)->get() : collect();
        $wanted = $request->integer('patient');
        $preselected = $wanted ? $this->branchAccess->restrict(Patient::query()->where('patients.clinic_id', $clinic->id))->whereKey($wanted)->first() : null;
        $zone = ClinicClock::timezone();

        return Inertia::render('ClinicPortal/PatientCoverage/Index', [
            'ready' => $ready,
            'covers' => $covers->map(fn (PatientCoverage $cover) => [
                'id' => $cover->id,
                'patient' => $cover->patient?->full_name ?? 'Patient',
                'uhid' => $cover->patient?->uhid,
                'original' => $cover->originalDoctor?->name ?? 'Not assigned',
                'covering' => $cover->coveringDoctor?->name ?? 'Doctor',
                'starts' => $cover->starts_at->timezone($zone)->format('j M, g:i A'),
                'ends' => $cover->expires_at->timezone($zone)->format('j M, g:i A'),
                'reason' => $cover->reason,
                'may' => array_values(array_intersect_key(PatientCoverage::ABILITIES, array_flip(['view', ...($cover->permissions ?? [])]))),
                'state' => match (true) {
                    $cover->status === PatientCoverage::REVOKED => 'ended',
                    $cover->expires_at->isPast() => 'expired',
                    $cover->starts_at->isFuture() => 'upcoming',
                    default => 'running',
                },
                'revoke_url' => route('clinic.coverage.destroy', $cover->id, false),
            ])->values(),
            'doctors' => $this->doctors($clinic->id),
            'abilities' => collect(PatientCoverage::ABILITIES)->except('view'),
            'patient' => $preselected ? ['id' => $preselected->id, 'name' => $preselected->full_name, 'uhid' => $preselected->uhid] : null,
            'search_url' => route('clinic.dashboard.patients', [], false),
            'store_url' => route('clinic.coverage.store', [], false),
            'now' => ClinicClock::now()->format('Y-m-d\TH:i'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $clinic = $this->authorized();
        abort_unless(PatientReach::coverageReady(), 503, 'Doctor cover is not set up on this server yet.');

        $data = $request->validate([
            'patient_id' => ['required', 'integer'],
            'covering_doctor_id' => ['required', 'integer', Rule::in(array_column($this->doctors($clinic->id), 'id'))],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'expires_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'permissions' => ['present', 'array'],
            'permissions.*' => [Rule::in(array_keys(PatientCoverage::ABILITIES))],
        ], ['covering_doctor_id.in' => 'Choose one of the clinic’s doctors.', 'expires_at.after' => 'The cover must end after it starts.']);

        $patient = $this->branchAccess->restrict(Patient::query()->where('patients.clinic_id', $clinic->id))->whereKey($data['patient_id'])->first()
            ?? throw ValidationException::withMessages(['patient_id' => 'Choose a patient of your branches.']);
        if ((int) $data['covering_doctor_id'] === (int) $patient->current_practitioner_id) {
            throw ValidationException::withMessages(['covering_doctor_id' => 'This is already the patient’s own doctor.']);
        }
        $at = fn (string $value) => CarbonImmutable::createFromFormat('Y-m-d\TH:i', $value, ClinicClock::timezone())->setTimezone(config('app.timezone'));
        $starts = $at($data['starts_at']);
        $expires = $at($data['expires_at']);
        if ($expires->isPast() || $expires->gt($starts->addDays(self::MAX_DAYS))) {
            throw ValidationException::withMessages(['expires_at' => 'Choose an end in the future, within '.self::MAX_DAYS.' days of the start.']);
        }

        // Locked on the patient, so two clicks cannot leave a second cover that outlives "End".
        $cover = DB::transaction(function () use ($clinic, $patient, $data, $starts, $expires, $request): PatientCoverage {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();
            $already = PatientCoverage::query()->where('clinic_id', $clinic->id)->where('patient_id', $patient->id)
                ->where('covering_doctor_id', $data['covering_doctor_id'])->where('status', PatientCoverage::ACTIVE)
                ->where('starts_at', '<', $expires)->where('expires_at', '>', $starts)->where('expires_at', '>', now())->exists();
            if ($already) {
                throw ValidationException::withMessages(['covering_doctor_id' => 'This doctor already covers this patient then. End that cover first.']);
            }

            return PatientCoverage::query()->create([
                'clinic_id' => $clinic->id,
                'patient_id' => $patient->id,
                'original_doctor_id' => $this->treatingDoctorId($patient, (int) $data['covering_doctor_id']),
                'covering_doctor_id' => $data['covering_doctor_id'],
                'starts_at' => $starts,
                'expires_at' => $expires,
                'reason' => $data['reason'],
                'permissions' => array_values(array_diff($data['permissions'], ['view'])),
                'status' => PatientCoverage::ACTIVE,
                'created_by' => $request->user()->id,
            ]);
        });
        $this->audit->record('patient.coverage_assigned', null, $this->facts($cover));

        return back()->with('success', 'Cover given.');
    }

    public function destroy(Request $request, int $coverage): RedirectResponse
    {
        $clinic = $this->authorized();
        abort_unless(PatientReach::coverageReady(), 404);
        $cover = PatientCoverage::query()->where('clinic_id', $clinic->id)->findOrFail($coverage);
        $patient = Patient::query()->where('patients.clinic_id', $clinic->id)->findOrFail($cover->patient_id);
        abort_unless($this->branchAccess->allows($patient), 403);

        if ($cover->status === PatientCoverage::ACTIVE && $cover->expires_at->isFuture()) {
            $cover->update(['status' => PatientCoverage::REVOKED, 'revoked_by' => $request->user()->id, 'revoked_at' => now()]);
            $this->audit->record('patient.coverage_revoked', null, $this->facts($cover));
        }

        return back()->with('success', 'Cover ended.');
    }

    /** Whose patient this is: the assigned doctor, else who treated them last, else who has them in the queue. */
    private function treatingDoctorId(Patient $patient, int $covering): ?int
    {
        if ($patient->current_practitioner_id) {
            return (int) $patient->current_practitioner_id;
        }
        $last = fn (string $table) => DB::table($table)->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->whereNotNull('doctor_id')->where('doctor_id', '!=', $covering);
        $doctor = $last('clinical_encounters')->whereNull('voided_at')->latest('id')->value('doctor_id')
            ?? $last('patient_visits')->latest('id')->value('doctor_id')
            ?? DB::table('clinic_queue_items')->join('patient_visits', 'patient_visits.id', '=', 'clinic_queue_items.patient_visit_id')
                ->where('patient_visits.clinic_id', $patient->clinic_id)->where('patient_visits.patient_id', $patient->id)
                ->whereNotNull('clinic_queue_items.doctor_id')->where('clinic_queue_items.doctor_id', '!=', $covering)
                ->orderByDesc('clinic_queue_items.id')->value('clinic_queue_items.doctor_id');

        return $doctor === null ? null : (int) $doctor;
    }

    private function authorized(): Clinic
    {
        abort_unless(in_array('command_center', $this->access->workspaces(), true), 403, 'Only the owner or a clinic administrator gives cover.');

        return $this->context->clinic() ?? abort(403);
    }

    /** @return list<array{id: int, name: string}> */
    private function doctors(int $clinicId): array
    {
        return ClinicEmployee::withoutGlobalScopes()->where('clinic_id', $clinicId)->whereIn('status', ['active', 'verified'])
            ->whereHas('practitionerProfile', fn ($profile) => $profile->withoutGlobalScopes())->orderBy('name')->limit(200)->get(['id', 'name'])
            ->map(fn (ClinicEmployee $doctor) => ['id' => $doctor->id, 'name' => $doctor->name])->values()->all();
    }

    /** @return array<string, mixed> */
    private function facts(PatientCoverage $cover): array
    {
        return [
            'coverage_id' => $cover->id,
            'patient_id' => $cover->patient_id,
            'original_doctor_id' => $cover->original_doctor_id,
            'covering_doctor_id' => $cover->covering_doctor_id,
            'starts_at' => $cover->starts_at->toIso8601String(),
            'expires_at' => $cover->expires_at->toIso8601String(),
            'permissions' => $cover->permissions,
            'reason' => $cover->reason,
        ];
    }
}
