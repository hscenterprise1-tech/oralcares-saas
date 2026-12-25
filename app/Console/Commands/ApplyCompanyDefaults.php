<?php

namespace App\Console\Commands;

use App\Services\Company\FirstDayDefaults;
use Illuminate\Console\Command;

class ApplyCompanyDefaults extends Command
{
    protected $signature = 'company:apply-defaults';

    protected $description = 'Fill leave types, support response targets and fixed national holidays once, where none exist';

    public function handle(FirstDayDefaults $defaults): int
    {
        $added = $defaults->apply();

        $this->info(sprintf('Leave types: %d, support targets: %d, holidays: %d added.', $added['leave_types'], $added['support_targets'], $added['holidays']));

        return self::SUCCESS;
    }
}
