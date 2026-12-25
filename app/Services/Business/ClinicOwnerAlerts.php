<?php

namespace App\Services\Business;

use App\AppointmentStatus;
use App\BranchStatus;
use App\ClinicMembershipStatus;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Clinic;
use App\Models\ClinicEmployee;
use App\Models\ClinicMembership;
use App\Models\ClinicPayrollEntry;
use App\Models\ClinicPayrollPeriod;
use App\Models\ClinicSalaryStructure;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\User;
use App\Services\Billing\BillingRegister;
use App\Services\Billing\DayClosing;
use App\Services\Inventory\ClinicInventory;
use App\Services\Patient\ClinicWorkAlerts;
use App\Services\Patient\PatientDirectory;
use App\Services\Provisioning\EntitlementResolver;
use App\Services\Reports\ClinicReports;
use App\Services\WhatsApp\ClinicWhatsApp;
use App\Shared\Notification\DTO\NotificationActionDTO;
use App\Shared\Notification\DTO\SendNotificationDTO;
use App\Shared\Notification\Enums\NotificationCategory;
use App\Shared\Notification\Enums\NotificationPriority;
use App\Support\ClinicAccess\BranchReach;
use App\Support\ClinicAccess\ClinicCapabilities;
use App\Support\ClinicClock;
use Illuminate\Support\Collection;

/**
 * What the clinic owner is told, as in-app notifications:
 *
 * - each evening, the day's money: collected, refunded, spent, what is left,
 *   patients seen, money still owed and tomorrow's bookings
 *   (`communication_config.day_summary`);
 * - each evening, stock that has run out, runs low, has expired or expires soon,
 *   per branch, where the plan carries stock (`communication_config.stock_alerts`);
 * - on the 1st, that last month's salaries have been worked out as a draft
 *   (`communication_config.payroll_draft`);
 * - on the 1st, last month's profit and loss
 *   (`communication_config.monthly_report`);
 * - each morning, a day that took money yesterday and was not closed
 *   (`communication_config.day_closing_alert`);
 * - each morning, collections that have fallen sharply on the week before
 *   (`communication_config.collection_drop_alert`).
 *
 * Each is on unless the clinic turns it off, and each is safe to run again: one
 * summary a day, one stock alert a week unless what needs attention changes, one
 * salary draft and one report a month, and one reminder for a day left open.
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
        protected ClinicPayroll $payroll,
        protected ClinicReports $reports,
        protected DayClosing $closing,
        protected CollectionHealth $health,
        protected ClinicWhatsApp $whatsApp,
    ) {}

    /** The same report on the owner's WhatsApp, when they asked for it. It never undoes the bell notice. */
    private function onWhatsApp(Clinic $clinic, User $owner, string $code, string $key, string $title, string $message): void
    {
        rescue(fn () => $this->whatsApp->toOwner($clinic, $owner, $code, "{$title}. {$message}", $key));
    }

    public function collectionDropAlertEnabled(Clinic $clinic): bool
    {
        return (bool) ($clinic->communication_config['collection_drop_alert'] ?? true);
    }

    public function daySummaryEnabled(Clinic $clinic): bool
    {
        return (bool) ($clinic->communication_config['day_summary'] ?? true);
    }

    public function stockAlertsEnabled(Clinic $clinic): bool
    {
        return (bool) ($clinic->communication_config['stock_alerts'] ?? true);
    }

    public function payrollDraftEnabled(Clinic $clinic): bool
    {
        return (bool) ($clinic->communication_config['payroll_draft'] ?? true);
    }

    public function monthlyReportEnabled(Clinic $clinic): bool
    {
        return (bool) ($clinic->communication_config['monthly_report'] ?? true);
    }

    public function dayClosingAlertEnabled(Clinic $clinic): bool
    {
        return (bool) ($clinic->communication_config['day_closing_alert'] ?? true);
    }

    /**
     * Money taken yesterday that nobody has counted: one alert for each branch
     * that took a payment and did not close the day. Returns how many were sent.
     */
    public function dayNotClosed(Clinic $clinic): int
    {
        $owners = $this->owners($clinic);
        if (! $this->dayClosingAlertEnabled($clinic) || $owners->isEmpty()) {
            return 0;
        }

        $yesterday = ClinicClock::today()->subDay();
        $branches = Branch::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', BranchStatus::Active)->get();

        $sent = 0;
        foreach ($branches as $branch) {
            $day = $this->closing->summary($clinic, $branch, $yesterday->toDateString());
            if ($day['totals']['payments'] === 0 || ($day['closing'] !== null && $day['closing']['status'] !== 'reopened')) {
                continue;
            }
            $cash = $day['expected_cash'] > 0 ? ', '.$this->rupees($day['expected_cash']).' of it in cash' : '';

            foreach ($owners as $owner) {
                $sent += (int) $this->alerts->notify($owner, $clinic, "day_not_closed:{$branch->id}:{$yesterday->toDateString()}", new SendNotificationDTO(
                    title: 'Yesterday was not closed'.($branches->count() > 1 ? " at {$branch->name}" : ''),
                    message: $this->rupees($day['totals']['collected']).' was collected on '.$yesterday->format('D j M').$cash.'. Close the day to check the cash matches.',
                    category: NotificationCategory::INFORMATION,
                    priority: NotificationPriority::MEDIUM,
                    clinicId: $clinic->id,
                    actions: [new NotificationActionDTO('Close the day', route('clinic.billing.index', ['close_day' => $yesterday->toDateString()]))],
                ));
            }
        }

        return $sent;
    }

    /**
     * Collections that have fallen sharply on the week before: told once a
     * week. Returns how many owners were told.
     */
    public function collectionDrop(Clinic $clinic): int
    {
        $owners = $this->owners($clinic);
        if (! $this->collectionDropAlertEnabled($clinic) || $owners->isEmpty()) {
            return 0;
        }

        $drop = $this->health->drop($clinic, BranchReach::wholeClinic());
        if ($drop === null) {
            return 0;
        }
        $week = ClinicClock::now()->format('o-W');

        $sent = 0;
        foreach ($owners as $owner) {
            $sent += (int) $this->alerts->notify($owner, $clinic, "collection_drop:{$owner->id}:{$week}", new SendNotificationDTO(
                title: 'Money received has dropped',
                message: $this->rupees($drop['recent']).' in the last 7 days, against '.$this->rupees($drop['before']).' in the 7 days before.',
                category: NotificationCategory::INFORMATION,
                priority: NotificationPriority::HIGH,
                clinicId: $clinic->id,
                actions: [new NotificationActionDTO('Open the clinic', route('clinic.dashboard'))],
            ));
        }

        return $sent;
    }

    /**
     * Last month's profit and loss, as the report works it out. A month with no
     * money in or out sends nothing. Returns how many owners were told.
     */
    public function monthlyReport(Clinic $clinic): int
    {
        $owners = $this->owners($clinic);
        if (! $this->monthlyReportEnabled($clinic) || $owners->isEmpty()) {
            return 0;
        }

        $month = ClinicClock::today()->startOfMonth()->subMonth();
        ['collected' => $collected, 'expenses' => $expenses, 'salaries' => $salaries, 'profit' => $profit, 'payroll' => $payroll] = $this->reports->profitForMonth($clinic, $month);
        if ($collected == 0 && $expenses == 0 && $salaries == 0) {
            return 0;
        }

        $result = match (true) {
            $payroll === 'none' => $this->rupees($profit).' left before salaries',
            $profit < 0 => 'a loss of '.$this->rupees(-$profit),
            default => 'a profit of '.$this->rupees($profit),
        };
        $message = implode(' · ', [
            'Collected '.$this->rupees($collected),
            'Expenses '.$this->rupees($expenses),
            $payroll === 'none' ? 'Salaries not worked out yet' : 'Salaries '.$this->rupees($salaries).($payroll === 'draft' ? ' (not final)' : ''),
        ]);

        $sent = 0;
        foreach ($owners as $owner) {
            $this->onWhatsApp($clinic, $owner, 'owner_monthly_report', "monthly:{$clinic->id}:{$owner->id}:{$month->format('Y-m')}", $month->format('F').': '.$result, $message);
            $sent += (int) $this->alerts->notify($owner, $clinic, "monthly_report:{$owner->id}:{$month->format('Y-m')}", new SendNotificationDTO(
                title: $month->format('F').': '.$result,
                message: $message,
                category: NotificationCategory::INFORMATION,
                priority: NotificationPriority::MEDIUM,
                clinicId: $clinic->id,
                actions: [new NotificationActionDTO('Open the report', route('clinic.reports.index', ['report' => 'finance_profit', 'from' => $month->toDateString(), 'to' => $month->endOfMonth()->toDateString()]))],
            ));
        }

        return $sent;
    }

    /**
     * Last month's payroll, opened as a draft where someone active has a salary
     * and nobody has opened that month yet. Returns how many owners were told.
     */
    public function payrollDraft(Clinic $clinic): int
    {
        $owners = $this->owners($clinic);
        if (! $this->payrollDraftEnabled($clinic) || $owners->isEmpty()) {
            return 0;
        }

        $month = ClinicClock::today()->startOfMonth()->subMonth();
        $salaried = ClinicSalaryStructure::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)
            ->whereDate('effective_from', '<=', $month->endOfMonth()->toDateString())
            ->whereIn('clinic_employee_id', ClinicEmployee::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->where('status', 'active')->select('id'))
            ->exists();
        if (! $salaried || ClinicPayrollPeriod::query()->withoutGlobalScopes()->where('clinic_id', $clinic->id)->whereDate('period_start', $month->toDateString())->exists()) {
            return 0;
        }

        $period = $this->payroll->open($clinic, $month->format('Y-m'), $owners->first());
        $pay = ClinicPayrollEntry::query()->withoutGlobalScopes()->where('payroll_period_id', $period->id)->get(['net']);
        $people = $pay->count().' '.($pay->count() === 1 ? 'person' : 'people');

        $sent = 0;
        foreach ($owners as $owner) {
            $sent += (int) $this->alerts->notify($owner, $clinic, "payroll_draft:{$owner->id}:{$month->format('Y-m')}", new SendNotificationDTO(
                title: $month->format('F').' salaries are ready to check',
                message: "{$people}, ".$this->rupees((float) $pay->sum('net')).' to pay. Nothing is final until you finalise it.',
                category: NotificationCategory::INFORMATION,
                priority: NotificationPriority::MEDIUM,
                clinicId: $clinic->id,
                actions: [new NotificationActionDTO('Open payroll', route('clinic.payroll.index', ['period' => $period->id]))],
            ));
        }

        return $sent;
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
            $this->onWhatsApp($clinic, $owner, 'owner_day_summary', "day:{$clinic->id}:{$owner->id}:{$today}", 'You collected '.$this->rupees($collected), $message);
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
