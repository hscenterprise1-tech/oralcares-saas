<?php

namespace App\Services\People;

use App\EmploymentStatus;
use App\LeaveBalanceEntryType;
use App\Models\CompanyEmployee;
use App\Models\CompanyIncentive;
use App\Models\CompanyLeaveBalanceEntry;
use App\Models\CompanyLeaveType;
use App\Models\PayrollPeriod;
use App\Models\SalesTarget;
use App\PayrollPeriodStatus;
use App\Services\CRM\SalesTargetService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The routine People work the application does by itself. Every method is safe
 * to run daily: what was already done is not done again. Nothing here approves
 * or pays money; that stays with a person.
 */
class PeopleAutomation
{
    public function __construct(
        private readonly LeaveBalanceService $balances,
        private readonly PayrollService $payroll,
        private readonly SalesTargetService $targets,
        private readonly WorkplaceNotifier $notifier,
    ) {}

    /**
     * This year's leave for every active person, once per type. Somebody who
     * joins during the year gets the months that are left.
     */
    public function grantYearlyLeave(): int
    {
        $year = (int) $this->today()->year;
        $reason = "Yearly leave {$year}";
        $types = CompanyLeaveType::query()->active()->where('days_per_year', '>', 0)->get();
        $granted = 0;

        foreach (CompanyEmployee::where('employment_status', EmploymentStatus::Active->value)->get() as $employee) {
            $joined = $employee->joining_date;

            if ($joined !== null && $joined->year > $year) {
                continue;
            }

            $months = $joined !== null && $joined->year === $year ? 13 - $joined->month : 12;

            foreach ($types as $type) {
                $balance = $this->balances->balanceFor($employee, $type, $year);

                if (CompanyLeaveBalanceEntry::where('leave_balance_id', $balance->id)->where('reason', $reason)->exists()) {
                    continue;
                }

                $days = round((float) $type->days_per_year * $months / 12 * 2) / 2;
                $this->balances->record($balance, LeaveBalanceEntryType::Accrual, $days, Carbon::create($year, 1, 1), $reason);
                $granted++;
            }
        }

        return $granted;
    }

    /** Last month's payroll, calculated and waiting for a person to check and submit it. */
    public function draftLastMonthsPayroll(): ?PayrollPeriod
    {
        $month = $this->today()->subMonthNoOverflow()->startOfMonth();
        $end = $month->endOfMonth();

        $covered = PayrollPeriod::whereDate('period_start', '<=', $end->toDateString())
            ->whereDate('period_end', '>=', $month->toDateString())->exists();

        $payable = CompanyEmployee::all()->contains(fn (CompanyEmployee $employee) => $this->payroll->compensationFor($employee, $end) !== null);

        if ($covered || ! $payable) {
            return null;
        }

        $period = PayrollPeriod::create([
            'code' => 'PR-'.$month->format('Ymd').'-'.Str::upper(Str::random(4)),
            'label' => $month->format('F Y').' salaries',
            'period_start' => $month->toDateString(),
            'period_end' => $end->toDateString(),
            'status' => PayrollPeriodStatus::Draft,
        ]);

        $this->payroll->calculate($period);

        $this->notifier->send(
            $this->notifier->holders('manage-payroll'),
            'Payroll is ready to check',
            "{$period->label} has been calculated.",
            route('company.people.payroll.show', $period),
        );

        return $period;
    }

    /**
     * What last month's sales targets earned, written to Incentives once, from
     * where the next payroll picks it up. One already marked paid is left alone.
     */
    public function recordSalesIncentives(): int
    {
        $month = $this->today()->subMonthNoOverflow()->startOfMonth();
        $description = SalesTargetService::awardName($month);
        $recorded = 0;

        $organizations = SalesTarget::whereDate('period_month', $month->toDateString())->distinct()->pluck('organization_id');

        foreach ($organizations as $organizationId) {
            foreach ($this->targets->progress((int) $organizationId, $month) as $row) {
                $earned = (float) ($row['incentive']['earned'] ?? 0);
                $employee = CompanyEmployee::where('user_id', $row['user_id'])->first();

                if ($earned <= 0 || $employee === null || $row['incentive']['paid_at'] !== null) {
                    continue;
                }

                $incentive = CompanyIncentive::firstOrCreate(
                    ['employee_id' => $employee->id, 'description' => $description],
                    ['amount' => $earned, 'awarded_date' => $this->today()->toDateString()],
                );

                $recorded += (int) $incentive->wasRecentlyCreated;
            }
        }

        return $recorded;
    }

    private function today(): CarbonImmutable
    {
        /* India's date, held as a plain date so month arithmetic matches what is stored. */
        return CarbonImmutable::parse(CompanyEmployee::localDate(now()));
    }
}
