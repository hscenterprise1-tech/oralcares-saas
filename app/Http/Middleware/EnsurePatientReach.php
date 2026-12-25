<?php

namespace App\Http\Middleware;

use App\ClinicPermission;
use App\Exceptions\OwnerModeRequired;
use App\Models\AttachedDocument;
use App\Models\ClinicalEncounter;
use App\Models\ClinicalOrder;
use App\Models\DiscountRequest;
use App\Models\InsuranceClaim;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\Models\PatientBillingPayment;
use App\Models\PatientCoverage;
use App\Models\PatientFollowUp;
use App\Models\PatientTreatment;
use App\Models\PatientVisit;
use App\Services\ClinicContext;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Patient\PatientReach;
use App\Services\Security\SecurityAudit;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every clinic route that names a patient, or a record belonging to one, is
 * checked against the member's reach before its controller runs: a doctor
 * cannot open or change another doctor's patient by typing an address or
 * calling the endpoint. Opening a record, and every change made while
 * covering, is written to the security audit.
 */
class EnsurePatientReach
{
    /** Route parameters that arrive as plain ids, by the record they name. */
    private const IDS = ['bill' => PatientBilling::class, 'followUp' => PatientFollowUp::class, 'labOrder' => LabOrder::class, 'payment' => PatientBillingPayment::class, 'claim' => InsuranceClaim::class, 'discount' => DiscountRequest::class];

    /** A doctor's record view is written once in this many seconds, not on every refresh. */
    private const VIEW_EVERY = 900;

    public function __construct(
        protected ClinicContext $clinicContext,
        protected PatientReach $reach,
        protected SecurityAudit $audit,
        protected OwnerMode $ownerMode,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $this->clinicContext->hasClinic() || $this->clinicContext->currentEmployee()?->practitionerProfile === null) {
            return $next($request);
        }

        $patients = $this->patientsOf($request);
        foreach ($patients as $patientId) {
            if (! $this->reach->allows($patientId)) {
                // A route the member may not use at all says so itself, as it did before.
                if ($this->gateWillRefuse($request)) {
                    return $next($request);
                }
                $this->refuse($request);
            }
        }

        $writes = ! $request->isMethodSafe();
        $covers = [];
        foreach ($patients as $patientId) {
            $cover = $this->reach->coverFor($patientId);
            if ($cover !== null && $writes) {
                abort_unless($cover->grants($this->ability($request)), 403, 'Your cover for this patient does not include this.');
                $covers[$patientId] = $cover;
            }
        }

        $response = $next($request);

        if ($response->isSuccessful() || $response->isRedirection()) {
            $writes ? $this->recordCoveredChanges($request, $covers) : $this->recordViews($request, $patients);
        }

        return $response;
    }

    /** Whether the route's own permission check is going to refuse this member anyway. */
    private function gateWillRefuse(Request $request): bool
    {
        foreach (app(Router::class)->gatherRouteMiddleware($request->route()) as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, EnsureClinicPermission::class.':')) {
                continue;
            }
            $permission = ClinicPermission::tryFrom(substr($middleware, strlen(EnsureClinicPermission::class) + 1));
            if ($permission !== null && ! $request->user()->hasClinicPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /** A doctor-owner is offered Owner Mode, which opens every patient; anybody else needs a cover. */
    private function refuse(Request $request): never
    {
        if ($this->ownerMode->isDoctorOwner() && ! $this->ownerMode->authorized()) {
            $this->audit->record('owner_mode.action_refused', $this->clinicContext->membership(), [
                'action' => $request->route()?->getName(), 'permission' => 'patient.reach', 'tier' => OwnerMode::STANDARD, 'reason' => 'owner_mode_inactive',
            ]);

            throw OwnerModeRequired::inactive(OwnerMode::ACTION_REFUSAL);
        }

        abort(403, 'This patient belongs to another doctor. Ask the clinic owner for cover.');
    }

    /** What a change needs a cover to grant. */
    private function ability(Request $request): string
    {
        $name = (string) $request->route()?->getName();

        return match (true) {
            str_contains($name, 'treatment') => 'treatment',
            str_contains($name, 'consultations.start') => 'consult',
            default => 'notes',
        };
    }

    /**
     * The patients this request is about: those bound to the route, named by a plain id, or given as `patient_id`.
     *
     * @return list<int>
     */
    private function patientsOf(Request $request): array
    {
        $ids = [];
        $route = $request->route();
        foreach ($route?->parameters() ?? [] as $name => $value) {
            if (! $value instanceof Model && is_numeric($value)) {
                $class = self::IDS[$name] ?? ($name === 'document' && str_contains((string) $route->getName(), 'imaging') ? AttachedDocument::class : null);
                $value = $class ? $class::query()->withoutGlobalScopes()->find((int) $value) : null;
            }
            // Another clinic's record is left to the controller, which answers that there is no such thing.
            $clinic = $value instanceof Model ? $value->getAttribute('clinic_id') : null;
            if ($value instanceof Model && ($clinic === null || (int) $clinic === (int) $this->clinicContext->clinic()->id)) {
                $ids[] = $this->patientOf($value);
            }
        }
        if (is_numeric($request->input('patient_id'))) {
            $ids[] = (int) $request->input('patient_id');
        }

        return array_values(array_unique(array_filter($ids)));
    }

    private function patientOf(Model $record): ?int
    {
        if ($record instanceof Patient) {
            return (int) $record->id;
        }
        if ($record->getAttribute('patient_id') !== null) {
            return (int) $record->getAttribute('patient_id');
        }
        foreach (['patient_billing_id' => PatientBilling::class, 'encounter_id' => ClinicalEncounter::class, 'clinical_order_id' => ClinicalOrder::class, 'patient_visit_id' => PatientVisit::class, 'patient_treatment_id' => PatientTreatment::class] as $column => $class) {
            if ($record->getAttribute($column) !== null) {
                return (int) $class::query()->withoutGlobalScopes()->whereKey($record->getAttribute($column))->value('patient_id') ?: null;
            }
        }

        return null;
    }

    /** @param  array<int, PatientCoverage>  $covers */
    private function recordCoveredChanges(Request $request, array $covers): void
    {
        foreach ($covers as $patientId => $cover) {
            $this->audit->record('patient.covered_change', null, [
                'patient_id' => $patientId,
                'coverage_id' => $cover->id,
                // Who the patient belongs to and who did the work are kept apart.
                'original_doctor_id' => $cover->original_doctor_id,
                'performing_doctor_id' => $cover->covering_doctor_id,
                'action' => (string) $request->route()?->getName(),
                'method' => $request->method(),
            ]);
        }
    }

    /** @param  list<int>  $patients */
    private function recordViews(Request $request, array $patients): void
    {
        foreach ($patients as $patientId) {
            $key = "patient-view:{$this->clinicContext->clinic()->id}:{$request->user()->id}:{$patientId}";
            if (! Cache::add($key, true, self::VIEW_EVERY)) {
                continue;
            }
            $cover = $this->reach->coverFor($patientId);
            $this->audit->record('patient.record_viewed', null, [
                'patient_id' => $patientId,
                'doctor_id' => $this->clinicContext->currentEmployee()->id,
                'access' => $cover ? 'cover' : 'own',
                'coverage_id' => $cover?->id,
                'action' => (string) $request->route()?->getName(),
            ]);
        }
    }
}
