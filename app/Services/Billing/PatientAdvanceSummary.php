<?php

namespace App\Services\Billing;

use App\BillingStatus;
use App\ClinicPermission;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\PatientAdvance;
use App\Models\PatientBilling;
use App\Models\User;
use App\Services\PaymentService;

/**
 * The advance card on a patient's page: what is left, recent entries, and the
 * actions this member may take at the branch they are in.
 */
class PatientAdvanceSummary
{
    public function __construct(protected PatientAdvances $advances, protected PaymentService $payments) {}

    /**
     * Null for a member who neither collects money nor reads the ledger.
     *
     * @return array<string, mixed>|null
     */
    public function forPatient(Patient $patient, User $user, ?Branch $branch): ?array
    {
        if ($branch === null) {
            return null;
        }
        $collects = $user->hasClinicPermissionAt(ClinicPermission::PaymentCollect, $branch);
        if (! $collects && ! $user->hasClinicPermissionAt(ClinicPermission::BillingView, $branch)) {
            return null;
        }
        $balance = $this->advances->balance($patient->clinic_id, $patient->id);
        $refunds = $user->hasClinicPermissionAt(ClinicPermission::RefundProcess, $branch);

        return [
            'balance' => $balance,
            'entries' => PatientAdvance::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
                ->latest('id')->limit(5)->get()->map(fn (PatientAdvance $entry) => [
                    'id' => $entry->id,
                    'returned' => $entry->kind === PatientAdvance::RETURNED,
                    'amount' => (float) $entry->amount,
                    'method' => $entry->payment_method->label(),
                    'receipt' => $entry->receipt_number,
                    'date' => $entry->created_at->toIso8601String(),
                ])->all(),
            // Bills of this branch with something left to pay.
            'bills' => ! $collects || $balance <= 0 ? [] : PatientBilling::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
                ->where('branch_id', $branch->id)->whereIn('status', [BillingStatus::Pending->value, BillingStatus::PartiallyPaid->value])->where('outstanding_balance', '>', 0)
                ->orderBy('id')->limit(20)->get()->map(fn (PatientBilling $bill) => [
                    'id' => $bill->id,
                    'number' => $bill->billing_number,
                    'due' => (float) $bill->outstanding_balance,
                ])->all(),
            'methods' => $this->payments->methodOptions($branch->clinic, $this->payments->atDesk($user, $branch->id)),
            'take_url' => $collects ? route('clinic.patients.advance.store', $patient) : null,
            'use_url' => $collects ? route('clinic.patients.advance.use', $patient) : null,
            'return_url' => $refunds && $balance > 0 ? route('clinic.patients.advance.return', $patient) : null,
        ];
    }
}
