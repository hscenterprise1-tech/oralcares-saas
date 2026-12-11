<?php

namespace App\Console\Commands;

use App\Models\Clinic;
use App\Services\Business\ClinicOwnerAlerts;
use Illuminate\Console\Command;

/**
 * `ClinicOwnerAlerts` for every clinic: in the evening the day's money and
 * stock; with `--morning`, whether yesterday was closed and whether
 * collections have dropped.
 */
class SendClinicOwnerAlerts extends Command
{
    protected $signature = 'clinic:owner-alerts {--morning : Only the morning checks: was yesterday closed, have collections dropped}';

    protected $description = 'Send each clinic owner the day\'s money summary and what stock needs attention';

    public function handle(ClinicOwnerAlerts $alerts): int
    {
        $morning = (bool) $this->option('morning');
        $sent = ['summaries' => 0, 'stock' => 0, 'open days' => 0, 'drops' => 0];
        Clinic::query()->chunkById(200, function ($clinics) use ($alerts, $morning, &$sent) {
            foreach ($clinics as $clinic) {
                // One clinic's bad data must not keep the others from hearing about their day.
                rescue(function () use ($alerts, $clinic, $morning, &$sent) {
                    if ($morning) {
                        $sent['open days'] += $alerts->dayNotClosed($clinic);
                        $sent['drops'] += $alerts->collectionDrop($clinic);

                        return;
                    }
                    $sent['summaries'] += $alerts->daySummary($clinic);
                    $sent['stock'] += $alerts->stock($clinic);
                });
            }
        });

        $this->info($morning
            ? "Reminders to close yesterday sent: {$sent['open days']}. Collection drop alerts sent: {$sent['drops']}."
            : "Day summaries sent: {$sent['summaries']}. Stock alerts sent: {$sent['stock']}.");

        return self::SUCCESS;
    }
}
