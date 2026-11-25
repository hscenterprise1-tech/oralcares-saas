<?php

namespace App\Console\Commands;

use App\Models\MarketingWhatsAppAccount;
use App\Services\Marketing\WhatsAppAccountService;
use Illuminate\Console\Command;

class RefreshWhatsAppHealth extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'whatsapp:refresh-health';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Read the quality rating and daily messaging limit of every connected WhatsApp number';

    /**
     * Execute the console command.
     */
    public function handle(WhatsAppAccountService $accounts): int
    {
        $checked = 0;

        MarketingWhatsAppAccount::query()
            ->where('status', 'connected')
            ->each(function (MarketingWhatsAppAccount $account) use ($accounts, &$checked) {
                if ($accounts->refreshHealth($account)) {
                    $checked++;
                }
            });

        $this->info("Checked {$checked} number(s).");

        return self::SUCCESS;
    }
}
