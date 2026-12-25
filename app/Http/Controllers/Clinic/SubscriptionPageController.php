<?php

namespace App\Http\Controllers\Clinic;

use App\Http\Controllers\Controller;
use App\Models\CommercialInvoice;
use App\Models\CommercialPayment;
use App\Services\ClinicContext;
use App\Services\CRM\GstCalculationService;
use App\Services\OwnerMode\OwnerMode;
use App\Services\Provisioning\EntitlementResolver;
use App\Services\ResourceLimitService;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The owner's own plan: its name, how long it runs, the logins and branches in
 * use against its limits, and what it includes. Read only — the plan is set by
 * OralCares; a change is asked for through Support.
 */
class SubscriptionPageController extends Controller
{
    public function __construct(
        protected ClinicContext $clinicContext,
        protected ResourceLimitService $limits,
        protected EntitlementResolver $entitlements,
    ) {}

    public function index(): Response
    {
        $clinic = $this->clinicContext->clinic() ?? abort(403);
        app(OwnerMode::class)->assertOwnerPrivileges('Only the owner can see the plan.');

        $subscription = $this->limits->getActiveSubscription($clinic);
        $entitlement = $this->entitlements->forClinic($clinic);
        $window = $entitlement['has_subscription'] ? $entitlement['window'] : null;
        $ends = match ($window['state'] ?? null) {
            'trial' => $window['trial_ends_at'],
            'grace' => $window['grace_ends_at'],
            'paid' => $window['ends_at'],
            default => null,
        };
        $day = fn (mixed $instant) => $instant ? CarbonImmutable::parse($instant)->setTimezone(ClinicClock::timezone())->toDateString() : null;

        $doctors = $this->limits->getCurrentDoctorCount($clinic);
        $staffAllowed = $subscription ? $this->limits->getAllowedStaff($subscription) : null;

        return Inertia::render('ClinicPortal/Subscription/Index', [
            'plan' => $subscription === null ? null : [
                'name' => $subscription->plan?->name ?? 'Your plan',
                'state' => $window['state'] ?? null,
                'started_on' => $day($subscription->starts_at),
                'ends_on' => $day($ends),
                'days_left' => $window['days_remaining'] ?? null,
                // MRR is what this subscription was sold for, before GST, per month. The owner knows the price with GST,
                // put back by the same configured rate (and the same switch) that took it out.
                'monthly' => $subscription->mrr !== null && (float) $subscription->mrr > 0 ? app(GstCalculationService::class)->listPriceOfNet((float) $subscription->mrr) : null,
                'monthly_includes_gst' => (bool) config('commercial.prices_include_gst'),
            ],
            'usage' => array_values(array_filter([
                ['label' => 'Doctor logins', 'used' => $doctors, 'allowed' => $subscription ? $this->limits->getAllowedDoctors($subscription) : null],
                $staffAllowed === null ? null : ['label' => 'Staff logins', 'used' => $this->limits->getCurrentStaffCount($clinic), 'allowed' => $staffAllowed],
                ['label' => 'All logins', 'used' => $this->limits->getCurrentUserCount($clinic), 'allowed' => $subscription ? $this->limits->getAllowedUsers($subscription) : null],
                ['label' => 'Branches', 'used' => $this->limits->getCurrentBranchCount($clinic), 'allowed' => $subscription ? $this->limits->getAllowedBranches($subscription) : null],
            ])),
            'bills' => $this->bills($clinic->id),
            // "Lab" and "Laboratory" are two features in the catalogue but one thing to the owner.
            'includes' => $subscription?->plan?->features()->pluck('name')->map(fn (string $name) => in_array($name, ['Lab', 'Laboratory'], true) ? 'Lab work' : $name)->unique()->sort()->values() ?? [],
            'links' => ['support' => route('clinic.support.index')],
        ]);
    }

    /**
     * What OralCares has billed this clinic and what has been paid against
     * each bill, newest first. A payment since cancelled is not counted.
     *
     * @return list<array{id: int, number: string, issued_on: string|null, amount: float, paid: float, status: string, payments: list<array{on: string|null, amount: float, method: string|null, receipt: string|null}>}>
     */
    private function bills(int $clinicId): array
    {
        $day = fn (mixed $instant) => $instant ? CarbonImmutable::parse($instant)->setTimezone(ClinicClock::timezone())->toDateString() : null;

        return CommercialInvoice::query()->where('clinic_id', $clinicId)->where('status', '!=', 'draft')
            ->with(['payments' => fn ($payments) => $payments->inflows()->orderByDesc('paid_at')])
            ->latest('issued_at')->latest('id')->limit(24)->get()
            ->map(fn (CommercialInvoice $invoice) => [
                'id' => $invoice->id,
                'number' => (string) $invoice->invoice_number,
                'issued_on' => $day($invoice->issued_at),
                'amount' => (float) ($invoice->final_amount ?? $invoice->amount),
                'paid' => (float) $invoice->payments->sum('amount'),
                'status' => (string) $invoice->status,
                'payments' => $invoice->payments->map(fn (CommercialPayment $payment) => [
                    'on' => $day($payment->paid_at),
                    'amount' => (float) $payment->amount,
                    'method' => $payment->payment_method ? strtoupper((string) $payment->payment_method) : null,
                    'receipt' => $payment->receipt_number,
                ])->values()->all(),
            ])->values()->all();
    }
}
