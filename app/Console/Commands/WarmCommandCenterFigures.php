<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CommandCenter\CommandCenterService;
use App\Services\Dashboard\CompanyDashboardService;
use Illuminate\Console\Command;

/**
 * Keeps the Command Center's whole-book figures counted ahead of the people who read them.
 *
 * The overview and operations blocks scan the customer book, which at the sizes this
 * product is meant for takes tens of seconds. Scheduled every few minutes, this asks a
 * worker to count every viewer scope and period read in the last day (one queued job per
 * set that needs one, none for a set that is young or already requested), so the scheduler
 * is never held up by a count and a page read takes the figures from the cache. `--viewer`
 * names one user (all three periods unless `--period` narrows them) — the way to warm a
 * fresh install before anyone has opened the page. `--now` counts here, in this process,
 * one set at a time, instead of asking a worker: a deploy step, or a machine with no queue.
 */
class WarmCommandCenterFigures extends Command
{
    protected $signature = 'command-center:warm
        {--viewer= : User id to count for; without it, every set read in the last day}
        {--period=* : Only these periods ('.'month, quarter, year'.')}
        {--force : Count even a set that is still fresh}
        {--now : Count in this process instead of asking a queue worker to}';

    protected $description = 'Count the Command Center whole-book figures ahead of the readers';

    public function handle(CommandCenterService $center): int
    {
        $periods = array_values(array_filter((array) $this->option('period')));
        $invalid = array_diff($periods, array_keys(CompanyDashboardService::PERIODS));

        if ($invalid !== []) {
            $this->error('Unknown period: '.implode(', ', $invalid).'. Use '.implode(', ', array_keys(CompanyDashboardService::PERIODS)).'.');

            return self::FAILURE;
        }

        $viewer = null;

        if ($this->option('viewer') !== null) {
            $viewer = User::query()->find((int) $this->option('viewer'));

            if ($viewer === null) {
                $this->error('No user has that id.');

                return self::FAILURE;
            }
        }

        $done = $center->warm($periods ?: null, $viewer, (bool) $this->option('force'), (bool) $this->option('now'));

        if ($done === []) {
            $this->info('Nothing to count: no set has been read yet, or keeping figures is switched off.');

            return self::SUCCESS;
        }

        foreach ($done as $row) {
            $this->line(sprintf('%-8s %-8s %5.2fs  %s', $row['period'], $row['status'], $row['seconds'], $row['scope']));
        }

        return self::SUCCESS;
    }
}
