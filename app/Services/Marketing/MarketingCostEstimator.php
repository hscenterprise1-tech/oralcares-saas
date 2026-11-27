<?php

namespace App\Services\Marketing;

use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a campaign is likely to cost in WhatsApp charges.
 *
 * Meta bills each delivered template message, at a rate set by its category
 * (marketing costs far more than utility) and by the recipient's country. The
 * defaults are Meta's published India rates in rupees at the time of writing;
 * they are only a starting point, because Meta revises them, so each
 * organisation can set its own in Marketing Settings and the estimate follows.
 *
 * It is an estimate and the pages that show it say so: the invoice is Meta's.
 */
class MarketingCostEstimator
{
    /** Rupees per delivered message, by template category. */
    public const DEFAULT_RATES = [
        'MARKETING' => 0.7846,
        'UTILITY' => 0.115,
        'AUTHENTICATION' => 0.115,
    ];

    /**
     * @return array<string, float>
     */
    public function rates(?int $orgId): array
    {
        /*
         * Read only. Looking up a rate to show on a page must not create a
         * settings row as a side effect, which `getSettings()` does.
         */
        $own = $orgId
            ? (array) (MarketingSettings::query()->where('organization_id', $orgId)->value('message_rates') ?? [])
            : [];

        $rates = [];

        foreach (self::DEFAULT_RATES as $category => $default) {
            $value = $own[$category] ?? null;
            $rates[$category] = is_numeric($value) && (float) $value >= 0 ? (float) $value : $default;
        }

        return $rates;
    }

    public function rateFor(?string $category, ?int $orgId): float
    {
        $rates = $this->rates($orgId);

        return $rates[strtoupper((string) $category)] ?? $rates['MARKETING'];
    }

    /**
     * The same, against rates already loaded — for a list of campaigns, where asking
     * for the rates again on every row would be one query per row.
     *
     * @param  array<string, float>  $rates
     */
    public function costWith(array $rates, int $deliveredMessages, ?string $category): float
    {
        return round($deliveredMessages * ($rates[strtoupper((string) $category)] ?? $rates['MARKETING']), 2);
    }

    /**
     * How many of these recipients have a number outside India.
     *
     * Meta charges those at their own country's rate, which is not held here, so
     * the estimate has to say how many messages it is likely to be wrong about.
     * A number written with "+" says its country; one without is Indian unless it
     * is longer than a ten-digit mobile and does not start with 91.
     *
     * @param  Builder<MarketingCampaignRecipient>|HasMany<MarketingCampaignRecipient, MarketingCampaign>  $recipients
     */
    public function countOutsideIndia(Builder|HasMany $recipients): int
    {
        return (int) $recipients
            ->where(fn ($query) => $query
                ->where(fn ($plus) => $plus->where('phone', 'like', '+%')->where('phone', 'not like', '+91%'))
                ->orWhere(fn ($bare) => $bare
                    ->where('phone', 'not like', '+%')
                    ->where('normalized_phone', 'like', '___________%')
                    ->where('normalized_phone', 'not like', '91%')))
            ->count();
    }

    /** What this many delivered messages of a category cost, to the paisa. */
    public function cost(int $deliveredMessages, ?string $category, ?int $orgId): float
    {
        return round($deliveredMessages * $this->rateFor($category, $orgId), 2);
    }
}
