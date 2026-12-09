<?php

namespace App\Services;

use App\BillingStatus;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A practitioner's own fees: what the bills raised in their name come to, today and this month, and how much
 * of it is still unpaid. Never the clinic's ledger: only bills whose `doctor_id` is this practitioner, at every
 * branch they work. Cancelled bills carry no money. Days are the clinic's calendar days (`ClinicClock`).
 */
class DoctorOwnFees
{
    /**
     * @return array{currency: string, today: array{billed: float, bills: int}, month: array{billed: float, bills: int}, due: float}
     */
    public function for(Clinic $clinic, ClinicEmployee $doctor): array
    {
        $today = ClinicClock::today();
        $live = fn () => DB::table('patient_billings')->where('clinic_id', $clinic->id)->where('doctor_id', $doctor->id)
            ->where('status', '!=', BillingStatus::Cancelled->value);
        $since = fn (CarbonImmutable $day) => $live()->where('issued_at', '>=', $day->startOfDay()->setTimezone(config('app.timezone')))
            ->where('issued_at', '<', $today->addDay()->startOfDay()->setTimezone(config('app.timezone')))
            ->selectRaw('count(*) as n, sum(final_amount) as total')->first();
        $day = $since($today);
        $month = $since($today->startOfMonth());

        return [
            'currency' => (string) config('reception.currency', 'INR'),
            'today' => ['billed' => round((float) $day->total, 2), 'bills' => (int) $day->n],
            'month' => ['billed' => round((float) $month->total, 2), 'bills' => (int) $month->n],
            'due' => round((float) $live()->whereIn('status', [BillingStatus::Pending->value, BillingStatus::PartiallyPaid->value])->sum('outstanding_balance'), 2),
        ];
    }
}
