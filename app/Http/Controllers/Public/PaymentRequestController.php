<?php

namespace App\Http\Controllers\Public;

use App\BillingStatus;
use App\ClinicMembershipStatus;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\ClinicMembership;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\Models\User;
use App\Services\Billing\PaymentRequestLink;
use App\Services\Patient\ClinicWorkAlerts;
use App\Shared\Notification\DTO\NotificationActionDTO;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Support\ClinicClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where a patient pays one bill by UPI, from the link the clinic sent on
 * WhatsApp. There is no login: the signed, expiring address names one bill.
 * The page shows only what is needed to pay (the clinic, the bill number and
 * what is still due) and takes no money itself. The desk records the payment
 * once it arrives; "I have paid" only tells the clinic to look.
 */
class PaymentRequestController extends Controller
{
    private const PAYABLE = [BillingStatus::Pending, BillingStatus::PartiallyPaid];

    public function show(Request $request, int $bill): Response
    {
        $bill = $this->bill($bill);
        $clinic = Clinic::query()->findOrFail($bill->clinic_id);
        $upi = data_get($clinic->billing_config, 'upi_id');
        abort_if(blank($upi) && $this->owes($bill), 404);

        return Inertia::render('Public/Pay', [
            'clinic' => ['name' => $clinic->branding_name, 'logo_url' => $clinic->logo_url],
            'bill' => ['number' => (string) $bill->billing_number, 'owed' => $this->owes($bill) ? (float) $bill->outstanding_balance : 0.0],
            'upi_id' => $upi,
            'upi_link' => $this->owes($bill) ? $this->upiLink((string) $upi, (string) $clinic->branding_name, (float) $bill->outstanding_balance) : null,
            'confirm_url' => $this->owes($bill) ? PaymentRequestLink::confirmation($bill) : null,
            'told' => (bool) $request->session()->get('payment_claim_'.$bill->id),
        ]);
    }

    public function paid(Request $request, int $bill, ClinicWorkAlerts $alerts): RedirectResponse
    {
        $bill = $this->bill($bill);
        abort_unless($this->owes($bill), 404);
        $clinic = Clinic::query()->findOrFail($bill->clinic_id);
        $amount = '₹'.number_format((float) $bill->outstanding_balance, 0);
        $name = Patient::query()->withoutGlobalScopes()->find($bill->patient_id)?->first_name ?: 'A patient';
        $day = ClinicClock::today()->toDateString();

        foreach (User::query()->whereIn('id', ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('is_primary_owner', true)->where('status', ClinicMembershipStatus::Active)->select('user_id'))->get() as $owner) {
            $alerts->notify($owner, $clinic, "paid_claim:{$bill->id}:{$day}", new SendNotificationDTO(
                title: "{$name} says they paid",
                message: "{$name} tapped “I have paid” for {$amount} on bill {$bill->billing_number}. Check your UPI app, then record the payment.",
                category: NotificationCategory::INFORMATION,
                priority: NotificationPriority::HIGH,
                clinicId: $clinic->id,
                actions: [new NotificationActionDTO('Open bills', route('clinic.billing.index'))],
            ));
        }
        $request->session()->put('payment_claim_'.$bill->id, true);

        return back();
    }

    /** The address every UPI app understands: who is paid and how much. */
    private function upiLink(string $upiId, string $payee, float $amount): string
    {
        return 'upi://pay?pa='.str_replace('%40', '@', rawurlencode($upiId)).'&pn='.rawurlencode($payee).'&am='.number_format($amount, 2, '.', '').'&cu=INR';
    }

    private function bill(int $id): PatientBilling
    {
        $bill = PatientBilling::query()->withoutGlobalScopes()->find($id);
        abort_if($bill === null || $bill->status === BillingStatus::Cancelled || $bill->status === BillingStatus::Draft, 404);

        return $bill;
    }

    private function owes(PatientBilling $bill): bool
    {
        return in_array($bill->status, self::PAYABLE, true) && (float) $bill->outstanding_balance > 0;
    }
}
