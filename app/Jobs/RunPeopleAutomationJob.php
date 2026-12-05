<?php

namespace App\Jobs;

use App\Models\CompanyEmployee;
use App\Services\People\ChecklistAutomation;
use App\Services\People\PeopleAutomation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Every morning: leave for the year, last month's payroll draft and sales
 * incentives, and the checklist steps the records prove.
 */
class RunPeopleAutomationJob implements ShouldQueue
{
    use Queueable;

    public function handle(PeopleAutomation $automation, ChecklistAutomation $checklists): void
    {
        $automation->grantYearlyLeave();
        $automation->draftLastMonthsPayroll();
        $automation->recordSalesIncentives();

        CompanyEmployee::with('user')->get()->each(fn (CompanyEmployee $employee) => $checklists->sync($employee));
    }
}
