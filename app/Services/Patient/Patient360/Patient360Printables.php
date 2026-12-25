<?php

namespace App\Services\Patient\Patient360;

use App\BillingStatus;
use App\ClinicPermission;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\Models\PatientBillingPayment;
use App\Models\Prescription;
use App\Models\TreatmentPlan;
use App\Models\TreatmentRecord;
use App\Models\User;
use App\Services\Communication\ManualShare;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\Support\ClinicClock;
use App\TreatmentStatus;
use Illuminate\Database\Eloquent\Builder;

/**
 * Patient 360 → Print & Send: everything this member may hand this patient,
 * on paper or on WhatsApp. It only gathers: each print link opens the page
 * that already prints that record (and checks the permission again), and each
 * WhatsApp row is `ManualShare`'s own.
 *
 * @phpstan-type Printable array{key: string, group: string, label: string, detail: string, url: string}
 */
class Patient360Printables
{
    /** Why WhatsApp cannot send it that is the clinic's set-up, not the patient's choice. */
    private const SETUP_REASONS = ['WhatsApp is off for this message.', 'No active WhatsApp number for this clinic.', 'No approved template for this message.'];

    public function __construct(
        protected Patient360Summary $summary,
        protected Patient360SectionPolicy $policy,
        protected Patient360Access $access,
        protected ManualShare $share,
        protected ClinicWhatsApp $whatsApp,
    ) {}

    /**
     * @return array{print: list<Printable>, send: list<array<string, mixed>>, send_url: string}
     */
    public function for(Patient $patient, User $user): array
    {
        return [
            'print' => [
                ...$this->patientPapers($patient, $user),
                ...$this->prescriptions($patient, $user),
                ...$this->money($patient, $user),
                ...$this->treatment($patient, $user),
                ...$this->visitSummaries($patient, $user),
            ],
            'send' => $this->messages($patient, $user),
            'send_url' => route('clinic.patients.messages.share', $patient->id),
        ];
    }

    /** @return list<Printable> */
    private function patientPapers(Patient $patient, User $user): array
    {
        $rows = [$this->row('summary', 'Patient', 'Patient summary', 'Details, treatment and next visit', route('clinic.patients.print', $patient))];

        if ($this->access->canViewAppointments($user) && ($next = $this->nextAppointment($patient)) !== null) {
            $rows[] = $this->row('appointment', 'Patient', 'Appointment slip', $next->scheduled_at->format('D, d M Y, h:i A'), route('clinic.patients.appointment-slip', $patient));
        }
        if ($user->hasClinicPermission(ClinicPermission::ConsentManage)) {
            $rows[] = $this->row('consent', 'Patient', 'Consent form', 'Print, sign and keep', route('clinic.patients.consents.print', $patient));
        }

        return $rows;
    }

    /**
     * Signed prescriptions this member may print: clinicians and the front desk (`PrescriptionPolicy::print`).
     *
     * @return list<Printable>
     */
    private function prescriptions(Patient $patient, User $user): array
    {
        return $this->summary->prescriptions($patient)->where('status', Prescription::FINALIZED)->latest('id')->limit(5)->get()
            ->filter(fn (Prescription $rx) => $user->can('print', $rx))
            ->map(fn (Prescription $rx) => $this->row('prescription', 'Prescriptions', "Prescription {$rx->prescription_number}", (string) $rx->finalized_at?->format('d M Y'), route('clinic.prescriptions.print', $rx)))
            ->values()->all();
    }

    /**
     * Bills and receipts, for whoever works with money at the bill's branch
     * (the print page's own rule).
     *
     * @return list<Printable>
     */
    private function money(Patient $patient, User $user): array
    {
        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->get()->keyBy('id');
        $may = fn (?int $branchId) => $branches->has($branchId ?? 0) && collect([ClinicPermission::BillingView, ClinicPermission::BillingCreate, ClinicPermission::PaymentCollect])
            ->contains(fn (ClinicPermission $permission) => $user->hasClinicPermissionAt($permission, $branches[$branchId]));

        $bills = $this->summary->bills($patient)->where('status', '!=', BillingStatus::Cancelled->value)->latest('issued_at')->latest('id')->limit(5)->get()
            ->filter(fn (PatientBilling $bill) => $may($bill->branch_id));
        $rows = $bills->map(fn (PatientBilling $bill) => $this->row('bill', 'Bills & receipts', "Bill {$bill->billing_number}", '₹'.number_format((float) $bill->final_amount, 2), route('clinic.billing.bills.print', $bill)))->values()->all();

        $payments = PatientBillingPayment::query()->whereIn('patient_billing_id', $this->summary->bills($patient)->select('id'))
            ->whereNotNull('receipt_number')->with('billing:id,branch_id')->latest('id')->limit(5)->get()
            ->filter(fn (PatientBillingPayment $payment) => $may($payment->billing?->branch_id));
        foreach ($payments as $payment) {
            $rows[] = $this->row('receipt', 'Bills & receipts', "Receipt {$payment->receipt_number}", '₹'.number_format((float) $payment->amount, 2),
                route('clinic.billing.bills.print', ['bill' => $payment->patient_billing_id, 'layout' => 'receipt', 'payment' => $payment->id]));
        }

        return $rows;
    }

    /** @return list<Printable> */
    private function treatment(Patient $patient, User $user): array
    {
        $reads = collect([ClinicPermission::ClinicalView, ClinicPermission::BillingView, ClinicPermission::BillingCreate])
            ->contains(fn (ClinicPermission $permission) => $user->hasClinicPermission($permission));
        if (! $reads || ! $this->policy->allows($user, $patient, 'dental')) {
            return [];
        }

        return TreatmentPlan::query()->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->whereNotIn('status', [TreatmentPlan::DECLINED, TreatmentPlan::CANCELLED])->with('records')->latest('id')->limit(3)->get()
            ->map(function (TreatmentPlan $plan) use ($patient): array {
                $live = $plan->records->reject(fn (TreatmentRecord $item) => $item->status === TreatmentStatus::Aborted);
                // Two plans for the same work are told apart by their teeth.
                $names = $live->map(fn (TreatmentRecord $item) => preg_replace('/ — .*/', '', (string) $item->description).($item->tooth_number ? " (tooth {$item->tooth_number})" : ''))
                    ->filter()->unique()->take(2)->implode(', ');
                $total = (float) $live->sum(fn (TreatmentRecord $item) => (float) $item->price);
                $detail = implode(' · ', array_filter([$names ?: $plan->title, $total > 0 ? '₹'.number_format($total, 2) : null, $plan->created_at?->format('d M Y')]));

                return $this->row('estimate', 'Treatment', 'Treatment estimate', $detail, route('clinic.patients.dental.plans.estimate', [$patient, $plan->id]));
            })
            ->values()->all();
    }

    /** @return list<Printable> */
    private function visitSummaries(Patient $patient, User $user): array
    {
        if (! $this->access->canViewClinical($user) || ! $this->policy->allows($user, $patient, 'dental')) {
            return [];
        }

        return $this->summary->encounters($patient)->whereNotNull('finalized_at')->whereNull('voided_at')->with('doctor:id,name')->latest('started_at')->limit(3)->get()
            ->filter(fn ($encounter) => $user->can('view', $encounter))
            ->map(fn ($encounter) => $this->row('visit', 'Visit summaries', 'Visit summary', implode(' · ', array_filter([$encounter->started_at?->format('d M Y, h:i A'), $encounter->doctor?->name])), route('clinic.consultations.dental.summary', $encounter)))
            ->values()->all();
    }

    /**
     * What may be sent on WhatsApp. Where the clinic's own WhatsApp is not set
     * up, a link that opens this phone's WhatsApp with the same words is
     * offered, to members who may see the number.
     *
     * @return list<array<string, mixed>>
     */
    private function messages(Patient $patient, User $user): array
    {
        $options = $this->share->options($patient, $user);
        $clinic = Clinic::query()->findOrFail($patient->clinic_id);
        $phone = $this->summary->identity($patient, $user)['phone'];
        $number = ClinicWhatsApp::normalizePhone($phone);
        // The clinic's own consent rule holds for the phone too: no way around it.
        $agreed = $this->whatsApp->agreed($patient, $this->whatsApp->settings($clinic));

        return array_map(function (array $option) use ($number, $agreed): array {
            $byPhone = $number !== null && in_array($option['blocked'], self::SETUP_REASONS, true);

            return [
                ...$option,
                'phone_url' => $byPhone && $agreed ? "https://wa.me/{$number}?text=".rawurlencode($option['preview']) : null,
                'needs_consent' => $byPhone && ! $agreed,
            ];
        }, $options);
    }

    public function nextAppointment(Patient $patient): ?Appointment
    {
        return Appointment::query()->where('clinic_id', $patient->clinic_id)->where('patient_id', $patient->id)
            ->tap(fn (Builder $query) => $this->summary->inBranches($query))
            ->where('scheduled_at', '>=', ClinicClock::now()->startOfDay())->whereIn('status', ['scheduled', 'confirmed'])
            // The slip is handed over on paper, so it carries the branch's address and phone too.
            ->with(['practitioner:id,name', 'branch' => fn ($query) => $query->withoutGlobalScopes()->where('clinic_id', $patient->clinic_id)->select(['id', 'name', 'address_line1', 'address_line2', 'city', 'pincode', 'phone'])])->orderBy('scheduled_at')->first();
    }

    /** @return Printable */
    private function row(string $key, string $group, string $label, string $detail, string $url): array
    {
        return ['key' => $key, 'group' => $group, 'label' => $label, 'detail' => $detail, 'url' => $url];
    }
}
