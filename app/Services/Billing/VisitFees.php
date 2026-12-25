<?php

namespace App\Services\Billing;

use App\BillingStatus;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicFeeVersion;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\Models\PatientBillingItem;
use App\Models\PatientVisit;
use App\Models\TreatmentPlan;

/**
 * What a visit costs under the clinic's fee rules, worked out on the server.
 * The desk only displays the quote and sends back the total it showed.
 *
 * Kinds: *new* (the patient's first attended visit at this clinic, any
 * branch), *repeat* (an old patient with a new problem, or a problem whose
 * case is closed), *follow-up* (the desk names the patient's open case: a
 * treatment plan that is not completed, declined, cancelled or referred, at
 * any branch). Emergency is its own fee only when one is set and enabled;
 * otherwise the normal fee for the kind applies.
 *
 * Returns null when the rules do not apply (switched off, or not a Dental
 * visit): the caller keeps pricing the visit exactly as it always did.
 */
class VisitFees
{
    public function __construct(protected ClinicFees $fees) {}

    /**
     * @return array{kind: string, base: string, reason: string, case_id: ?int}
     */
    public function classify(Clinic $clinic, Patient $patient, bool $emergency = false, ?int $planId = null, ?int $exceptVisitId = null): array
    {
        $seenBefore = PatientVisit::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('patient_id', $patient->id)
            ->when($exceptVisitId, fn ($q) => $q->where('id', '!=', $exceptVisitId))->attended()->exists();

        if (! $seenBefore) {
            $base = ['kind' => ClinicFeeVersion::CONSULTATION_NEW, 'reason' => 'First visit at this clinic.', 'case_id' => null];
        } else {
            $plan = $planId ? TreatmentPlan::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('patient_id', $patient->id)->find($planId) : null;
            $base = match (true) {
                $plan === null => ['kind' => ClinicFeeVersion::CONSULTATION_REPEAT, 'reason' => 'Returning patient, new problem.', 'case_id' => null],
                in_array($plan->status, TreatmentPlan::CLOSED, true) => ['kind' => ClinicFeeVersion::CONSULTATION_REPEAT, 'reason' => 'The earlier case is closed, so this is a repeat visit.', 'case_id' => $plan->id],
                default => ['kind' => ClinicFeeVersion::CONSULTATION_FOLLOW_UP, 'reason' => 'Same open case.', 'case_id' => $plan->id],
            };
        }

        return ['kind' => $emergency ? ClinicFeeVersion::CONSULTATION_EMERGENCY : $base['kind'], 'base' => $base['kind'], 'reason' => $emergency ? 'Emergency visit.' : $base['reason'], 'case_id' => $base['case_id']];
    }

    /**
     * @return array{kind: string, reason: string, case_id: ?int, lines: list<array{fee_key: string, description: string, amount: float, free: bool, fee_version_id: ?int}>, total: float}|null
     */
    public function quote(Clinic $clinic, Branch $branch, Patient $patient, ?ClinicEmployee $doctor, ?string $module, bool $emergency = false, ?int $planId = null, ?int $exceptVisitId = null): ?array
    {
        if (! $this->fees->appliesTo($clinic, $module)) {
            return null;
        }
        $class = $this->classify($clinic, $patient, $emergency, $planId, $exceptVisitId);
        $lines = [];

        if ($class['base'] === ClinicFeeVersion::CONSULTATION_NEW && ($registration = $this->registrationLine($clinic, $branch, $patient, $doctor))) {
            $lines[] = $registration;
        }

        $key = $class['kind'];
        $row = $this->fees->resolve($clinic->id, $key, $branch->id, $doctor?->id);
        if ($key === ClinicFeeVersion::CONSULTATION_EMERGENCY && ($row === null || ! $row->is_enabled)) {
            $key = $class['base'];
            $row = $this->fees->resolve($clinic->id, $key, $branch->id, $doctor?->id);
        }
        $reason = $class['reason'];
        if ($row !== null && $row->is_enabled) {
            $amount = (float) $row->amount;
            if ($key === ClinicFeeVersion::CONSULTATION_FOLLOW_UP && $amount > 0 && $this->withinFreeWindow($clinic, $patient, $class['case_id'])) {
                $amount = 0.0;
                $reason = 'Follow-up inside the free follow-up window.';
            }
            $lines[] = ['fee_key' => $key, 'description' => 'Consultation', 'amount' => $amount, 'free' => $amount <= 0, 'fee_version_id' => $row->id];
        }

        return [
            'kind' => $key, 'reason' => $reason, 'case_id' => $class['case_id'], 'lines' => $lines,
            'total' => round(array_sum(array_column($lines, 'amount')), 2),
        ];
    }

    /**
     * Registration is charged once per patient per clinic, on a first visit,
     * and only while an owner-confirmed, enabled fee is in force: existing
     * patients are never charged for it afterwards.
     *
     * @return array{fee_key: string, description: string, amount: float, free: bool, fee_version_id: ?int}|null
     */
    private function registrationLine(Clinic $clinic, Branch $branch, Patient $patient, ?ClinicEmployee $doctor): ?array
    {
        $row = $this->fees->resolve($clinic->id, ClinicFeeVersion::REGISTRATION, $branch->id, $doctor?->id);
        if ($row === null || ! $row->is_enabled || (float) $row->amount <= 0) {
            return null;
        }
        $charged = PatientBillingItem::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('fee_key', ClinicFeeVersion::REGISTRATION)
            ->whereHas('billing', fn ($bill) => $bill->withoutGlobalScopes()->where('patient_id', $patient->id)->where('status', '!=', BillingStatus::Cancelled->value))
            ->exists();

        return $charged ? null : ['fee_key' => ClinicFeeVersion::REGISTRATION, 'description' => 'Registration fee', 'amount' => (float) $row->amount, 'free' => false, 'fee_version_id' => $row->id];
    }

    /** The last paid consultation of the same case, at any branch, is within the clinic's free follow-up days. */
    private function withinFreeWindow(Clinic $clinic, Patient $patient, ?int $caseId): bool
    {
        $days = $this->fees->followUpFreeDays($clinic);
        if ($days === null || $caseId === null) {
            return false;
        }
        $last = PatientBilling::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('patient_id', $patient->id)
            ->where('status', BillingStatus::Paid->value)
            ->whereHas('items', fn ($item) => $item->withoutGlobalScopes()->where('fee_case_id', $caseId)->where('fee_key', 'like', 'consultation_%')->where('final_amount', '>', 0))
            ->latest('issued_at')->first();

        return $last !== null && $last->issued_at->gte(now()->subDays($days)->startOfDay());
    }
}
