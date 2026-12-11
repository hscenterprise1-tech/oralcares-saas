<?php

namespace App\Services\Billing;

use App\Models\PatientBilling;
use Illuminate\Support\Facades\URL;

/**
 * The link a patient opens to pay one bill by UPI. It is signed and expires,
 * so it names one bill and cannot be edited to name another, and it stops
 * working after a week.
 */
class PaymentRequestLink
{
    public const DAYS = 7;

    public static function for(PatientBilling $bill): string
    {
        return URL::temporarySignedRoute('public.pay', now()->addDays(self::DAYS), ['bill' => $bill->id]);
    }

    public static function confirmation(PatientBilling $bill): string
    {
        return URL::temporarySignedRoute('public.pay.paid', now()->addDays(self::DAYS), ['bill' => $bill->id]);
    }
}
