<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Services\Business\ClinicOwnerAlerts;
use Illuminate\Console\Command;

/** The monthly run of `ClinicOwnerAlerts::monthlyReport` for every clinic. */
class SendClinicMonthlyReport extends Command
{
    protected $signature = 'clinic:monthly-report';

    protected $description = 'Tell every clinic owner last month\'s money collected, spent and left';

    public function handle(ClinicOwnerAlerts $alerts): int
    {
        $told = 0;
        Clinic::query()->chunkById(200, function ($clinics) use ($alerts, &$told) {
            foreach ($clinics as $clinic) {
                // One clinic's bad data must not keep the others from getting their report.
                rescue(function () use ($alerts, $clinic, &$told) {
                    $told += $alerts->monthlyReport($clinic);
                });
            }
        });

        $this->info("Owners sent last month's report: {$told}.");

        return self::SUCCESS;
    }
}
