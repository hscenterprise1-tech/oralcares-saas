<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\CustomerSuccess\AccountSnapshotService;
use App\Services\CustomerSuccess\CustomerRecordCompleter;
use Illuminate\Console\Command;

class CompleteCustomerRecordsCommand extends Command
{
    protected $signature = 'cs:records:complete';

    protected $description = 'Give every customer an owner and a contract price where one is missing';

    public function handle(CustomerRecordCompleter $completer, AccountSnapshotService $snapshots): int
    {
        $owners = 0;
        $prices = 0;

        Organization::query()
            ->customerAccounts()
            ->whereHas('subscriptions')
            ->with('assignedUser')
            ->chunkById(100, function ($organizations) use ($completer, $snapshots, &$owners, &$prices) {
                foreach ($organizations as $organization) {
                    $filled = $completer->complete($organization);

                    if ($filled['owner'] === null && $filled['values'] === []) {
                        continue;
                    }

                    $owners += $filled['owner'] === null ? 0 : 1;
                    $prices += count($filled['values']);
                    $snapshots->refresh($organization);

                    $this->line(trim($organization->name.': '.implode('; ', array_filter([
                        $filled['owner'] ? 'owner '.$filled['owner'] : null,
                        $filled['values'] ? 'price '.implode(', ', $filled['values']) : null,
                    ]))));
                }
            });

        $this->info("Filled {$owners} owners and {$prices} contract prices.");

        return self::SUCCESS;
    }
}
