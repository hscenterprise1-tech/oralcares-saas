<?php

namespace App\Services\Billing;

use App\ClinicDocument;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\Patient;
use App\Models\PatientAdvance;
use App\Models\PatientBilling;
use App\Models\PatientBillingPayment;
use App\Models\PatientTimelineEvent;
use App\PaymentMethod;
use App\Services\Numbering\ClinicDocumentNumbers;
use App\Services\PaymentService;
use App\Services\Security\SecurityAudit;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A patient's advance: money taken before there is a bill.
 *
 * Balance = deposits − money given back − what was used on bills + refunds
 * returned into the advance. Using it is an ordinary payment on the bill
 * (`PaymentService`, method `advance`), which checks the balance with the
 * patient row locked, so the same rupee is never spent twice.
 */
class PatientAdvances
{
    public function __construct(protected ClinicDocumentNumbers $numbers, protected SecurityAudit $audit) {}

    public function balance(int $clinicId, int $patientId): float
    {
        return $this->balancePaise($clinicId, $patientId) / 100;
    }

    public function balancePaise(int $clinicId, int $patientId): int
    {
        $held = DB::table('patient_advances')->where('clinic_id', $clinicId)->where('patient_id', $patientId)
            ->selectRaw("coalesce(sum(case when kind = 'deposit' then amount else -amount end), 0) as total")->value('total');
        $onBills = fn (string $table) => DB::table("{$table} as m")->join('patient_billings as b', 'b.id', '=', 'm.patient_billing_id')
            ->where('b.clinic_id', $clinicId)->where('b.patient_id', $patientId)->where('m.payment_method', PaymentMethod::Advance->value);
        $used = $onBills('patient_billing_payments')->where('m.status', 'successful')->sum('m.amount');
        $cameBack = $onBills('patient_billing_refunds')->sum('m.amount');

        return (int) round(((float) $held - (float) $used + (float) $cameBack) * 100);
    }

    public function deposit(Patient $patient, Branch $branch, PaymentMethod $method, float $amount, ?string $note, ?ClinicEmployee $by, ?string $requestKey = null): PatientAdvance
    {
        return $this->record(PatientAdvance::DEPOSIT, $patient, $branch, $method, $amount, $note, $by, $requestKey);
    }

    public function giveBack(Patient $patient, Branch $branch, PaymentMethod $method, float $amount, ?string $note, ?ClinicEmployee $by, ?string $requestKey = null): PatientAdvance
    {
        return $this->record(PatientAdvance::RETURNED, $patient, $branch, $method, $amount, $note, $by, $requestKey);
    }

    /**
     * Pay a bill out of the patient's advance.
     */
    public function useOn(PatientBilling $bill, float $amount, ?ClinicEmployee $by): PatientBillingPayment
    {
        return app(PaymentService::class)->recordPayment($bill, PaymentMethod::Advance, $amount, null, $by);
    }

    private function record(string $kind, Patient $patient, Branch $branch, PaymentMethod $method, float $amount, ?string $note, ?ClinicEmployee $by, ?string $requestKey): PatientAdvance
    {
        $paise = (int) round($amount * 100);
        if ($paise <= 0) {
            throw new InvalidArgumentException('The amount must be more than zero.');
        }
        if ($method === PaymentMethod::Advance) {
            throw new InvalidArgumentException('Choose how the money changes hands.');
        }

        return DB::transaction(function () use ($kind, $patient, $branch, $method, $paise, $note, $by, $requestKey) {
            Patient::query()->withoutGlobalScopes()->whereKey($patient->id)->lockForUpdate()->firstOrFail();
            $repeat = $requestKey === null ? null : PatientAdvance::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('request_key', $requestKey)->first();
            if ($repeat) {
                return $repeat;
            }
            if ($kind === PatientAdvance::RETURNED && $paise > $this->balancePaise($patient->clinic_id, $patient->id)) {
                throw new DomainException('That is more than the advance left.');
            }

            $clinic = Clinic::query()->findOrFail($patient->clinic_id);
            $entry = PatientAdvance::query()->create([
                'clinic_id' => $clinic->id,
                'branch_id' => $branch->id,
                'patient_id' => $patient->id,
                'kind' => $kind,
                'receipt_number' => $this->numbers->next($kind === PatientAdvance::DEPOSIT ? ClinicDocument::Receipt : ClinicDocument::Refund, $clinic, $branch),
                'amount' => $paise / 100,
                'payment_method' => $method,
                'note' => $note,
                'recorded_by' => $by?->id,
                'request_key' => $requestKey,
            ]);

            $event = $kind === PatientAdvance::DEPOSIT ? 'advance_received' : 'advance_returned';
            PatientTimelineEvent::create([
                'organization_id' => $clinic->organization_id,
                'clinic_id' => $clinic->id,
                'patient_id' => $patient->id,
                'actor_id' => auth()->id(),
                'event_type' => $event,
                'context' => ['receipt_number' => $entry->receipt_number, 'amount' => $entry->amount, 'method' => $method->value],
            ]);
            $this->audit->record("billing.{$event}", $entry, ['amount' => $paise / 100], ['clinic_id' => $clinic->id, 'branch_id' => $branch->id]);

            return $entry;
        });
    }
}
