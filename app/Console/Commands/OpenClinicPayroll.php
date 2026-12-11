<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Services\Business\ClinicOwnerAlerts;
use Illuminate\Console\Command;

/** The monthly run of `ClinicOwnerAlerts::payrollDraft` for every clinic. */
class OpenClinicPayroll extends Command
{
    protected $signature = 'clinic:open-payroll';

    protected $description = 'Open last month\'s payroll as a draft for every clinic that pays salaries, and tell its owner';

    public function handle(ClinicOwnerAlerts $alerts): int
    {
        $told = 0;
        Clinic::query()->chunkById(200, function ($clinics) use ($alerts, &$told) {
            foreach ($clinics as $clinic) {
                // One clinic's bad data must not keep the others from getting their draft.
                rescue(function () use ($alerts, $clinic, &$told) {
                    $told += $alerts->payrollDraft($clinic);
                });
            }
        });

        $this->info("Owners told of a new payroll draft: {$told}.");

        return self::SUCCESS;
    }
}
