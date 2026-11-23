<?php

namespace App\Jobs;

use App\Models\MarketingCampaign;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Release the campaigns whose time has come.
 *
 * A scheduled campaign is only a row until this runs. Each one is claimed with a
 * single conditional update (scheduled to preparing), so two overlapping runs,
 * or two servers, cannot both start the same campaign. Preparing it is the
 * same road an immediate launch takes, which is also where freeze, quiet hours
 * and suppression are applied — a contact who opted out after it was scheduled
 * is skipped at send time, not at schedule time.
 *
 * It is catch-up safe: a run that was missed starts everything that is overdue.
 */
class DispatchDueCampaignsJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $started = 0;

        MarketingCampaign::query()
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->limit(50)
            ->pluck('id')
            ->each(function (int $id) use (&$started) {
                $claimed = MarketingCampaign::where('id', $id)
                    ->where('status', 'scheduled')
                    ->update(['status' => 'preparing']);

                if ($claimed) {
                    PrepareCampaignJob::dispatch($id);
                    $started++;
                }
            });

        if ($started > 0) {
            Log::info('Scheduled campaigns released', ['count' => $started]);
        }
    }
}
