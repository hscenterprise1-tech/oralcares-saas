<?php

namespace App\Services\Patient;

use App\EmploymentStatus;
use App\Models\ClinicEmployee;
use App\Models\Patient;
use App\Models\PatientCoverage;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use App\Support\ClinicAccess\ClinicAccess;
use App\Support\ClinicClock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whose records a doctor may reach: their own patients (assigned to them, or
 * seen, treated, booked or followed up by them), those waiting for them or for
 * any doctor today, and those they cover for another doctor while the cover
 * runs. Nobody else's, by any route.
 *
 * It narrows only a member whose job here is their own patients. The owner
 * (in Owner Mode), whoever manages staff and the front desk are not narrowed.
 * Branch limits (`PatientBranchAccess`) apply on top.
 */
class PatientReach
{
    /** Where a doctor-owner does the desk's work in Doctor Mode. */
    private const DESK_ROUTES = [
        'clinic.reception', 'clinic.reception.*', 'clinic.queue', 'clinic.queue.*', 'clinic.appointments.*',
        'clinic.patients.store', 'clinic.patients.check-duplicate', 'clinic.dashboard.patients',
    ];

    /** @var array<string, mixed> */
    private array $memo = [];

    public function __construct(protected ClinicContext $context) {}

    /** The practitioner whose reach applies, or null when this member is not narrowed. */
    public function doctorId(): ?int
    {
        return $this->remember('doctor', function (): ?int {
            if (! auth()->check() || ! $this->context->hasClinic() || $this->context->membership() === null) {
                return null;
            }
            $employee = $this->context->currentEmployee();
            if ($employee === null || $employee->practitionerProfile === null) {
                return null;
            }
            // A doctor-owner in Doctor Mode reads records as any doctor does, although they also do the desk's
            // work. Desk work names any patient; with no other doctor, every patient is theirs.
            $ownerMode = app(OwnerMode::class);
            if ($ownerMode->isDoctorOwner() && ! $ownerMode->authorized()) {
                return $this->atTheDesk() || ! $this->anotherDoctorWorksHere((int) $employee->id) ? null : (int) $employee->id;
            }
            $workspaces = app(ClinicAccess::class)->workspaces();

            return array_intersect($workspaces, ['command_center', 'front_desk']) === [] ? (int) $employee->id : null;
        });
    }

    /** Whether this request is the desk's work on a patient: who they are and when they come, never their record. */
    private function atTheDesk(): bool
    {
        $request = request();

        return $request->routeIs(...self::DESK_ROUTES) && ! $request->routeIs('clinic.appointments.brief');
    }

    private function anotherDoctorWorksHere(int $employeeId): bool
    {
        return ClinicEmployee::query()->withoutGlobalScopes()->where('clinic_id', $this->context->clinic()->id)
            ->whereKeyNot($employeeId)->where('status', EmploymentStatus::Active)
            ->whereHas('practitionerProfile', fn ($profile) => $profile->withoutGlobalScopes()->where('is_active', true))
            ->exists();
    }

    public function isNarrowed(): bool
    {
        return $this->doctorId() !== null;
    }

    public function allows(int|Patient $patient): bool
    {
        if (! $this->isNarrowed()) {
            return true;
        }
        $id = $patient instanceof Patient ? (int) $patient->id : $patient;

        return $this->remember("allows:{$id}", fn () => DB::query()->fromSub($this->patientIds(), 'reach')->where('patient_id', $id)->exists());
    }

    /** The ids of the patients within reach, as a sub-query selecting `patient_id`. */
    public function patientIds(): Builder
    {
        $doctor = $this->doctorId();
        $clinic = (int) $this->context->clinic()->id;
        $rows = fn (string $table, string $column) => DB::table($table)->select('patient_id')->where('clinic_id', $clinic)->where($column, $doctor);
        $today = ClinicClock::today();

        $assigned = DB::table('patients')->select('id as patient_id')->where('clinic_id', $clinic)->where('current_practitioner_id', $doctor);
        // Waiting today for this doctor, or for whichever doctor is free, at a branch the member holds.
        $branches = app(PatientBranchAccess::class)->branchIds();
        $waiting = DB::table('clinic_queue_items')
            ->join('clinic_queues', 'clinic_queues.id', '=', 'clinic_queue_items.clinic_queue_id')
            ->join('patient_visits', 'patient_visits.id', '=', 'clinic_queue_items.patient_visit_id')
            ->where('clinic_queues.clinic_id', $clinic)
            ->whereDate('clinic_queues.queue_date', $today->toDateString())
            ->where(fn (Builder $query) => $query->where('clinic_queue_items.doctor_id', $doctor)->orWhereNull('clinic_queue_items.doctor_id'))
            ->when($branches !== null, fn (Builder $query) => $query->whereIn('clinic_queues.branch_id', $branches === [] ? [0] : $branches))
            ->select('patient_visits.patient_id');

        // Work done while covering belongs to the cover: it does not make the patient this doctor's once the cover ends.
        $outsideCover = fn (Builder $query, string $table) => ! self::coverageReady() ? $query : $query->whereNotExists(
            fn (Builder $cover) => $cover->selectRaw('1')->from('patient_coverages')
                ->where('patient_coverages.clinic_id', $clinic)->where('patient_coverages.covering_doctor_id', $doctor)
                ->whereColumn('patient_coverages.patient_id', "{$table}.patient_id")
                ->whereColumn('patient_coverages.starts_at', '<=', "{$table}.created_at")
                ->whereRaw("coalesce(patient_coverages.revoked_at, patient_coverages.expires_at) >= {$table}.created_at"));

        $reach = $assigned
            ->union($outsideCover($rows('clinical_encounters', 'doctor_id')->whereNull('voided_at'), 'clinical_encounters'))
            ->union($outsideCover($rows('patient_visits', 'doctor_id')->where(fn (Builder $query) => $query->whereNull('visit_status')->orWhere('visit_status', '!=', 'cancelled')), 'patient_visits'))
            ->union($outsideCover($rows('patient_treatments', 'practitioner_id'), 'patient_treatments'))
            ->union($outsideCover($rows('patient_follow_ups', 'practitioner_id'), 'patient_follow_ups'))
            // A booking still to come is the desk putting the patient with this doctor, whenever it was made.
            ->union($rows('appointments', 'practitioner_id')->whereNotNull('patient_id')->where('status', '!=', 'cancelled')
                ->where(fn (Builder $query) => $query->whereDate('scheduled_at', '>=', $today->toDateString())
                    ->orWhere(fn (Builder $past) => $outsideCover($past, 'appointments'))))
            ->union($waiting);

        return self::coverageReady() ? $reach->union($this->covering()->select('patient_id')) : $reach;
    }

    /** The covers this member holds that are running now. */
    public function covering(): Builder
    {
        return PatientCoverage::query()->withoutGlobalScopes()->running()
            ->where('clinic_id', $this->context->clinic()->id)
            ->where('covering_doctor_id', $this->doctorId() ?? $this->context->currentEmployee()?->id ?? 0)
            ->toBase();
    }

    /**
     * The running cover this member holds for a patient who is not otherwise
     * theirs, or null. What they may do with the record is what it grants.
     */
    public function coverFor(int $patientId): ?PatientCoverage
    {
        if (! self::coverageReady() || ! $this->isNarrowed()) {
            return null;
        }

        return $this->remember("cover:{$patientId}", function () use ($patientId): ?PatientCoverage {
            $cover = PatientCoverage::query()->withoutGlobalScopes()->running()
                ->where('clinic_id', $this->context->clinic()->id)->where('patient_id', $patientId)
                ->where('covering_doctor_id', $this->doctorId())->latest('id')->first();

            return $cover && ! $this->isOwn($patientId) ? $cover : null;
        });
    }

    /** Assigned to this doctor: theirs whatever else is true. */
    private function isOwn(int $patientId): bool
    {
        return DB::table('patients')->where('id', $patientId)->where('current_practitioner_id', $this->doctorId())->exists();
    }

    /** The cover table arrives with its own migration; until it has run there is simply no cover. */
    public static function coverageReady(): bool
    {
        static $ready = [];
        $connection = DB::getDefaultConnection().':'.spl_object_id(app());

        return $ready[$connection] ??= Schema::hasTable('patient_coverages');
    }

    /** One request's answers: Laravel reuses the instances that hold this. */
    private function remember(string $key, \Closure $value): mixed
    {
        $key = spl_object_id(request()).':'.($this->context->membership()?->id ?? 0).':'.$key;
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $value();
        }

        return $this->memo[$key];
    }
}
