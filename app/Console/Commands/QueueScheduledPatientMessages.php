<?php

namespace App\Console\Commands;

use App\BillingStatus;
use App\Models\Clinic;
use App\Models\ClinicWhatsAppSettings;
use App\Models\Patient;
use App\Models\PatientBilling;
use App\Models\PatientFollowUp;
use App\Models\PatientSessionPackage;
use App\Services\Communication\PatientMessaging;
use App\Services\Patient\PatientAutomation;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\Support\ClinicClock;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Patient messages that no single change triggers, only the calendar:
 * balance due, balance overdue (again at 15 and 30 days), a follow-up's own
 * day, a package about to expire and a birthday. It also runs `PatientAutomation`'s
 * missed-appointment step for every clinic. Only clinics whose WhatsApp carries that message are read (a
 * small set), each bounded per run; event keys make reruns harmless.
 */
class QueueScheduledPatientMessages extends Command
{
    protected $signature = 'clinic:queue-scheduled-messages';

    protected $description = 'Queue due, overdue, follow-up-day, package-expiry and birthday patient messages for clinics that send them';

    private const PER_CLINIC = 500;

    /** Days after the bill when an overdue balance is reminded again. */
    public const OVERDUE_STAGES = [15, 30];

    /** From this clinic-time hour, no birthday wish is queued for the day. */
    private const LAST_BIRTHDAY_HOUR = 20;

    public function handle(PatientMessaging $messages, ClinicWhatsApp $whatsApp, PatientAutomation $automation): int
    {
        $today = ClinicClock::now()->startOfDay();
        $overdueDays = (int) config('clinic_whatsapp.overdue_after_days', 7);
        $queued = 0;

        ClinicWhatsAppSettings::query()->withoutGlobalScopes()->where('enabled', true)
            ->chunkById(200, function ($settings) use ($messages, $whatsApp, $today, $overdueDays, &$queued) {
                foreach ($settings as $setting) {
                    $clinic = Clinic::query()->find($setting->clinic_id);
                    if (! $clinic) {
                        continue;
                    }
                    $open = fn () => PatientBilling::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
                        ->whereIn('status', [BillingStatus::Pending->value, BillingStatus::PartiallyPaid->value])->where('outstanding_balance', '>', 0)
                        ->orderBy('id')->limit(self::PER_CLINIC);

                    if ($whatsApp->carries($clinic, 'payment_due')) {
                        foreach ($open()->whereBetween('issued_at', [$today->subDays($overdueDays - 1), $today->subDay()->endOfDay()])->get() as $bill) {
                            $messages->balanceOpen($bill, overdue: false);
                            $queued++;
                        }
                    }
                    if ($whatsApp->carries($clinic, 'payment_overdue')) {
                        foreach ($open()->where('issued_at', '<', $today->subDays($overdueDays - 1))->get() as $bill) {
                            // The latest stage the bill has reached: the first overdue reminder, then again at 15 and 30 days.
                            $age = (int) $bill->issued_at->copy()->startOfDay()->diffInDays($today);
                            $stage = collect([$overdueDays, ...self::OVERDUE_STAGES])->filter(fn (int $days) => $age >= $days)->max() ?? $overdueDays;
                            $messages->balanceOpen($bill, overdue: true, stage: $stage);
                            $queued++;
                        }
                    }
                    if ($whatsApp->carries($clinic, 'follow_up_due')) {
                        $due = PatientFollowUp::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', PatientFollowUp::DUE)
                            ->whereOnDate('due_on', $today)->orderBy('id')->limit(self::PER_CLINIC)->get();
                        foreach ($due as $followUp) {
                            $messages->followUpToday($followUp);
                            $queued++;
                        }
                    }
                    if ($whatsApp->carries($clinic, 'physio_package_expiry')) {
                        $ending = PatientSessionPackage::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', 'active')
                            ->whereBetween('valid_until', [$today->toDateString(), $today->addDays((int) config('clinic_whatsapp.package_expiry_days', 7))->toDateString()])
                            ->orderBy('id')->limit(self::PER_CLINIC)->get();
                        foreach ($ending as $package) {
                            $messages->packageExpiring($package);
                            $queued++;
                        }
                    }
                    // No wish after 8 pm: it would arrive at an odd hour.
                    if (ClinicClock::now()->hour < self::LAST_BIRTHDAY_HOUR && $whatsApp->carries($clinic, 'birthday_wish')) {
                        foreach ($this->bornToday($clinic->id, $today) as $patient) {
                            $messages->birthday($patient);
                            $queued++;
                        }
                    }
                }
            }, 'id');

        // Missed bookings, for every clinic (the message that follows still needs the clinic's WhatsApp).
        $missed = 0;
        Clinic::query()->select(['id', 'appointment_config'])->chunkById(200, function ($clinics) use ($automation, &$missed) {
            foreach ($clinics as $clinic) {
                $missed += $automation->markMissedAppointments($clinic);
            }
        });

        $this->info("Checked scheduled patient messages ({$queued} considered); {$missed} missed appointments marked.");

        return self::SUCCESS;
    }

    /**
     * Patients whose birthday is today; those born on 29 February are wished
     * on the 28th in other years.
     *
     * @return Collection<int, Patient>
     */
    private function bornToday(int $clinicId, CarbonImmutable $today): Collection
    {
        $days = $today->month === 2 && $today->day === 28 && ! $today->isLeapYear() ? [28, 29] : [$today->day];

        return Patient::query()->withoutGlobalScopes()->where('clinic_id', $clinicId)->whereNull('date_of_death')
            ->whereMonth('date_of_birth', $today->month)
            ->where(function ($query) use ($days) {
                foreach ($days as $day) {
                    $query->orWhereDay('date_of_birth', $day);
                }
            })
            ->orderBy('id')->limit(self::PER_CLINIC)->get();
    }
}
