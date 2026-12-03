<?php

namespace App\Console\Commands;

use App\Services\Lifecycle\SubscriptionLifecycleService;
use Illuminate\Console\Command;

class SyncSubscriptionLifecycle extends Command
{
    /**
     * @var string
     */
    protected $signature = 'subscriptions:sync-lifecycle {--dry-run : Report what would change without writing anything}';

    /**
     * @var string
     */
    protected $description = 'Expire lapsed subscriptions, raise renewal quotations and send renewal reminders';

    public function handle(SubscriptionLifecycleService $lifecycle): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $result = $lifecycle->sync($dryRun);

        $this->table(
            ['Expired', 'Renewal quotations', 'No deal linked', 'Reminders', 'Nearly full', 'Failed'],
            [[$result['expired'], $result['quoted'], $result['no_deal'], $result['reminded'], $result['limit_alerts'], $result['failed']]],
        );

        if ($dryRun) {
            $this->info('Dry run: nothing was written.');
        }

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
