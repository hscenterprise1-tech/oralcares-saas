<?php

namespace App\Services\Business;

use App\AppointmentStatus;
use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicMembership;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\User;
use App\Services\Billing\BillingRegister;
use App\Services\Inventory\ClinicInventory;
use App\Services\Patient\ClinicWorkAlerts;
use App\Services\Patient\PatientDirectory;
use App\Services\Provisioning\EntitlementResolver;
use App\Shared\Notification\DTO\NotificationActionDTO;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Support\ClinicAccess\BranchReach;
use App\Support\ClinicAccess\ClinicCapabilities;
use App\Support\ClinicClock;
use Illuminate\Support\Collection;

/**
 * What the clinic owner is told each evening, as in-app notifications:
 *
 * - the day's money: collected, refunded, spent, what is left, patients seen,
 *   money still owed and tomorrow's bookings (`communication_config.day_summary`);
 * - stock that has run out, runs low, has expired or expires soon, per branch,
 *   where the plan carries stock (`communication_config.stock_alerts`).
 *
 * Both are on unless the clinic turns them off, and both are safe to run again:
 * one summary a day, and one stock alert a week unless what needs attention changes.
 */
class ClinicOwnerAlerts
{
    /** How many item names a stock alert spells out before it only counts. */
    private const NAMES = 3;

    public function __construct(
        protected ClinicWorkAlerts $alerts,
        protected BillingRegister $register,
        protected ClinicInventory $inventory,
        protected EntitlementResolver $entitlements,
        protected ClinicCapabilities $capabilities,
    ) {}

    public function daySummaryEnabled(Clinic $clinic): bool
    {
        return (bool) ($clinic->communication_config['day_summary'] ?? true);
    }

    public function stockAlertsEnabled(Clinic $clinic): bool
    {
        return (bool) ($clinic->communication_config['stock_alerts'] ?? true);
    }

    /** Returns how many summaries were sent. A day on which nothing happened sends none. */
    public function daySummary(Clinic $clinic): int
    {
        $owners = $this->owners($clinic);
        if (! $this->daySummaryEnabled($clinic) || $owners->isEmpty()) {
            return 0;
        }

        $now = ClinicClock::now();
        $today = $now->toDateString();
        $whole = BranchReach::wholeClinic();
        $money = $this->register->summary($clinic->id, $whole, $whole, ['branch' => null, 'from' => $today, 'to' => $today]);
        $collected = $money['figures']['collected'];
        $refunded = $money['figures']['refunded'];
        $spent = $money['expenses']['spent'];
        $seen = PatientVisit::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereDate('visit_date', $today)
            ->whereIn('status', PatientDirectory::ATTENDED)->distinct()->count('patient_id');
        $newPatients = Patient::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereBetween('created_at', [$now->startOfDay(), $now->endOfDay()])->count();

        if ($collected + $refunded + $spent <= 0 && $seen + $newPatients + $money['figures']['bills'] === 0) {
            return 0;
        }

        $tomorrow = $now->addDay();
        $booked = Appointment::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereBetween('scheduled_at', [$tomorrow->startOfDay(), $tomorrow->endOfDay()])
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::NoShow->value])->count();

        $message = collect([
            'Spent '.$this->rupees($spent),
            $refunded > 0 ? 'Refunded '.$this->rupees($refunded) : null,
            'Left '.$this->rupees($money['figures']['net_collected'] - $spent),
            $seen.' '.($seen === 1 ? 'patient' : 'patients').' seen'.($newPatients ? " ({$newPatients} new)" : ''),
            $money['figures']['outstanding'] > 0 ? $this->rupees($money['figures']['outstanding']).' still owed' : null,
            $booked.' '.($booked === 1 ? 'booking' : 'bookings').' tomorrow',
        ])->filter()->implode(' · ');

        $sent = 0;
        foreach ($owners as $owner) {
            $sent += (int) $this->alerts->notify($owner, $clinic, "day_summary:{$owner->id}:{$today}", new SendNotificationDTO(
                title: 'Today you collected '.$this->rupees($collected),
                message: $message,
                category: NotificationCategory::INFORMATION,
                priority: NotificationPriority::NORMAL,
                clinicId: $clinic->id,
                actions: [new NotificationActionDTO('Open the clinic', route('clinic.dashboard'))],
            ));
        }

        return $sent;
    }

    /** Returns how many stock alerts were sent: at most one per branch and owner. */
    public function stock(Clinic $clinic): int
    {
        $owners = $this->owners($clinic);
        if (! $this->stockAlertsEnabled($clinic) || $owners->isEmpty()
            || ! in_array('inventory', $this->capabilities->capabilities($this->entitlements->forClinic($clinic)), true)) {
            return 0;
        }

        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', BranchStatus::Active)->get();
        $week = ClinicClock::now()->format('o-W');

        $sent = 0;
        foreach ($branches as $branch) {
            $items = collect($this->inventory->items($clinic, $branch))->where('is_active', true);
            $groups = [
                'finished' => $items->where('status', 'out'),
                'running low' => $items->where('status', 'low'),
                'expired' => $items->filter(fn (array $item) => $item['expired_quantity'] > 0),
                'expiring soon' => $items->filter(fn (array $item) => $item['expiring_soon'] > 0),
            ];
            $flagged = collect($groups)->flatMap(fn (Collection $group, string $label) => $group->map(fn (array $item) => "{$label}:{$item['id']}"));
            if ($flagged->isEmpty()) {
                continue;
            }

            $count = collect($groups)->flatMap(fn (Collection $group) => $group->pluck('id'))->unique()->count();
            $message = collect($groups)->filter(fn (Collection $group) => $group->isNotEmpty())->map(function (Collection $group, string $label) {
                $more = $group->count() - self::NAMES;

                return ucfirst($label).': '.$group->take(self::NAMES)->pluck('name')->implode(', ').($more > 0 ? " and {$more} more" : '');
            })->implode(' · ');
            $key = "stock:{$branch->id}:{$week}:".md5($flagged->sort()->implode(','));

            foreach ($owners as $owner) {
                $sent += (int) $this->alerts->notify($owner, $clinic, $key, new SendNotificationDTO(
                    title: ($count === 1 ? '1 stock item needs' : "{$count} stock items need").' attention'.($branches->count() > 1 ? " at {$branch->name}" : ''),
                    message: $message,
                    category: NotificationCategory::INFORMATION,
                    priority: $groups['finished']->isNotEmpty() || $groups['expired']->isNotEmpty() ? NotificationPriority::HIGH : NotificationPriority::MEDIUM,
                    clinicId: $clinic->id,
                    actions: [new NotificationActionDTO('Open stock', route('clinic.inventory.index'))],
                ));
            }
        }

        return $sent;
    }

    /** @return Collection<int, User> */
    private function owners(Clinic $clinic): Collection
    {
        return User::query()->whereIn('id', ClinicMembership::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->where('is_primary_owner', true)->where('status', ClinicMembershipStatus::Active)->select('user_id'))->get();
    }

    private function rupees(float $amount): string
    {
        return ($amount < 0 ? '-₹' : '₹').number_format(abs($amount), 0);
    }
}
