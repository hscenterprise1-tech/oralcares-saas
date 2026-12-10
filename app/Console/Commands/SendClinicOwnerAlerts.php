<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Services\Business\ClinicOwnerAlerts;
use Illuminate\Console\Command;

/** The evening run of `ClinicOwnerAlerts` (day's money, stock) for every clinic. */
class SendClinicOwnerAlerts extends Command
{
    protected $signature = 'clinic:owner-alerts';

    protected $description = 'Send each clinic owner the day\'s money summary and what stock needs attention';

    public function handle(ClinicOwnerAlerts $alerts): int
    {
        $summaries = 0;
        $stock = 0;
        Clinic::query()->chunkById(200, function ($clinics) use ($alerts, &$summaries, &$stock) {
            foreach ($clinics as $clinic) {
                // One clinic's bad data must not keep the others from hearing about their day.
                rescue(function () use ($alerts, $clinic, &$summaries, &$stock) {
                    $summaries += $alerts->daySummary($clinic);
                    $stock += $alerts->stock($clinic);
                });
            }
        });

        $this->info("Day summaries sent: {$summaries}. Stock alerts sent: {$stock}.");

        return self::SUCCESS;
    }
}
