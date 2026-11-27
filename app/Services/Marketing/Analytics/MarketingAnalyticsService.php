<?php

namespace App\Services\Marketing\Analytics;

use App\LeadStatus;
use App\Models\Lead;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingContact;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class MarketingAnalyticsService
{
    public function __construct(
        protected MarketingFunnelService $funnelService,
        protected CampaignAnalyticsService $campaignAnalyticsService,
        protected MarketingAttributionService $attributionService,
        protected MarketingJourneyService $journeyService
    ) {}

    /**
     * Get complete Executive Analytics Overview Dashboard Payload.
     */
    public function getExecutiveOverview(int $orgId, MarketingAnalyticsFilter $filter): array
    {
        $cacheKey = "mkt_analytics_overview:org_{$orgId}:".md5(serialize($filter->toArray()));

        return Cache::remember($cacheKey, 30, function () use ($orgId, $filter) {
            // 1. Executive Top KPI Cards with Period-over-Period % comparison
            $kpis = $this->calculateExecutiveKpis($orgId, $filter);

            // 2. Marketing-to-Won Funnel
            $funnel = $this->funnelService->calculateFunnel($orgId, $filter);

            // 3. Campaign Performance Table
            $campaignPerformance = $this->campaignAnalyticsService->getCampaignPerformanceTable($orgId, $filter);

            // 4. Lead Source Attribution
            $leadAttribution = $this->attributionService->getLeadSourceAttribution($orgId, $filter);

            // 5. Safety & Suppression Metrics
            $safetyMetrics = $this->calculateSafetyMetrics($orgId);

            return [
                'best_times' => $this->bestTimes($orgId, $filter),
                'daily' => $this->dailySeries($orgId, $filter),
                'kpis' => $kpis,
                'funnel' => $funnel,
                'campaign_performance' => $campaignPerformance,
                'lead_attribution' => $leadAttribution,
                'safety_metrics' => $safetyMetrics,
                'filter' => $filter->toArray(),
            ];
        });
    }

    /**
     * When messages sent by this organisation actually get read and answered.
     *
     * Grouped by the hour (and weekday) a message was sent, in the organisation's own
     * clock, with the share of delivered messages that were read and replied to. The
     * answer is only worth showing once there is enough to be an answer: a window with
     * two messages in it reading 100% is noise, so the best window is picked only
     * among those with a fair number of deliveries, and the whole block says it is not
     * ready until the sample is large enough.
     *
     * @return array{ready: bool, delivered: int, hours: list<array<string, int|float>>, weekdays: list<array<string, int|float|string>>, best_hour: ?int, best_weekday: ?string, average_read_rate: ?float}
     */
    protected function bestTimes(int $orgId, MarketingAnalyticsFilter $filter): array
    {
        $timezone = MarketingContact::resolveBusinessTimezone(Organization::find($orgId));

        $rows = MarketingCampaignRecipient::query()
            ->whereHas('campaign', function ($q) use ($orgId, $filter) {
                $q->where('organization_id', $orgId);
                if ($filter->campaignId) {
                    $q->where('id', $filter->campaignId);
                }
                if ($filter->audienceId) {
                    $q->where('audience_id', $filter->audienceId);
                }
                if ($filter->whatsappAccountId) {
                    $q->where('whatsapp_account_id', $filter->whatsappAccountId);
                }
            })
            ->whereNotNull('sent_at')
            ->whereNotNull('delivered_at')
            ->when($filter->startDate && $filter->endDate, fn ($q) => $q->whereBetween('created_at', [$filter->startDate, $filter->endDate]))
            ->limit(50000)
            ->get(['sent_at', 'read_at', 'replied_at']);

        $hours = array_fill(0, 24, ['delivered' => 0, 'read' => 0, 'replied' => 0]);
        $days = array_fill(0, 7, ['delivered' => 0, 'read' => 0, 'replied' => 0]);

        foreach ($rows as $row) {
            $local = $row->sent_at->copy()->setTimezone($timezone);
            $h = (int) $local->format('G');
            $d = (int) $local->format('w');

            $hours[$h]['delivered']++;
            $days[$d]['delivered']++;

            if ($row->read_at) {
                $hours[$h]['read']++;
                $days[$d]['read']++;
            }

            if ($row->replied_at) {
                $hours[$h]['replied']++;
                $days[$d]['replied']++;
            }
        }

        $delivered = $rows->count();
        $read = $rows->whereNotNull('read_at')->count();
        $average = $delivered > 0 ? round($read / $delivered * 100, 1) : null;

        $rate = fn (array $b) => $b['delivered'] > 0 ? round($b['read'] / $b['delivered'] * 100, 1) : 0.0;

        $hourList = [];
        foreach ($hours as $hour => $b) {
            $hourList[] = ['hour' => $hour, 'delivered' => $b['delivered'], 'read' => $b['read'], 'replied' => $b['replied'], 'read_rate' => $rate($b)];
        }

        $dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $dayList = [];
        foreach ($days as $day => $b) {
            $dayList[] = ['day' => $dayNames[$day], 'delivered' => $b['delivered'], 'read' => $b['read'], 'replied' => $b['replied'], 'read_rate' => $rate($b)];
        }

        /* A window needs a fair number of deliveries before it can be called best. */
        $enough = fn (array $b) => $b['delivered'] >= 10;
        $bestHour = collect($hourList)->filter($enough)->sortByDesc('read_rate')->first();
        $bestDay = collect($dayList)->filter($enough)->sortByDesc('read_rate')->first();

        return [
            'ready' => $delivered >= 50,
            'delivered' => $delivered,
            'hours' => $hourList,
            'weekdays' => $dayList,
            'best_hour' => $delivered >= 50 ? ($bestHour['hour'] ?? null) : null,
            'best_weekday' => $delivered >= 50 ? ($bestDay['day'] ?? null) : null,
            'average_read_rate' => $average,
        ];
    }

    /**
     * Messages per day over the selected period: how many went out, and how many of
     * those were delivered, read and answered.
     *
     * Every other figure on the page is a total, so there was no way to see a
     * campaign's effect arrive, or a quiet fortnight. A message is counted on the
     * day it was queued — the same `created_at` the KPI band and funnel filter on —
     * so the days add up to the headline numbers. Days with nothing are returned as
     * zeros so the line does not skip across a gap.
     *
     * @return list<array{date: string, sent: int, delivered: int, read: int, replied: int}>
     */
    protected function dailySeries(int $orgId, MarketingAnalyticsFilter $filter): array
    {
        $rows = MarketingCampaignRecipient::query()
            ->whereHas('campaign', function ($q) use ($orgId, $filter) {
                $q->where('organization_id', $orgId);
                if ($filter->campaignId) {
                    $q->where('id', $filter->campaignId);
                }
                if ($filter->audienceId) {
                    $q->where('audience_id', $filter->audienceId);
                }
                if ($filter->whatsappAccountId) {
                    $q->where('whatsapp_account_id', $filter->whatsappAccountId);
                }
            })
            ->when($filter->startDate && $filter->endDate, fn ($q) => $q->whereBetween('created_at', [$filter->startDate, $filter->endDate]))
            ->selectRaw(
                'DATE(created_at) as day,
                SUM(CASE WHEN sent_at IS NOT NULL THEN 1 ELSE 0 END) as sent,
                SUM(CASE WHEN delivered_at IS NOT NULL THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN read_at IS NOT NULL THEN 1 ELSE 0 END) as read_count,
                SUM(CASE WHEN replied_at IS NOT NULL THEN 1 ELSE 0 END) as replied'
            )
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        if ($rows->isEmpty()) {
            return [];
        }

        /* "All time" has no start; begin at the first day anything was sent, and never plot more than 120 days. */
        $start = $filter->startDate?->copy()->startOfDay() ?? Carbon::parse($rows->keys()->first())->startOfDay();
        $end = ($filter->endDate?->copy() ?? now())->startOfDay();

        if ($start->diffInDays($end) > 120) {
            $start = $end->copy()->subDays(120);
        }

        $series = [];

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $key = $day->toDateString();
            $row = $rows->get($key);

            $series[] = [
                'date' => $key,
                'sent' => (int) ($row->sent ?? 0),
                'delivered' => (int) ($row->delivered ?? 0),
                'read' => (int) ($row->read_count ?? 0),
                'replied' => (int) ($row->replied ?? 0),
            ];
        }

        return $series;
    }

    /**
     * Calculate Top Executive KPI metrics with period-over-period comparison.
     *
     * Scoped by the same campaign/audience/WhatsApp-account selection the
     * funnel and campaign-performance table already honor, so all three
     * sections of the page agree for a given filter — previously this only
     * applied organization + date, silently ignoring the rest of the
     * filter contract. Recipient filtering mirrors
     * `MarketingFunnelService::calculateFunnel()`'s `$recipientQuery`
     * exactly; lead filtering mirrors that same funnel's `$leadQuery` —
     * `audienceId`/`whatsappAccountId` have no direct column on `leads`,
     * so both scope through `marketing_campaign_id` via an identical
     * subquery, rather than one service filtering leads by audience and
     * the other silently not.
     */
    protected function calculateExecutiveKpis(int $orgId, MarketingAnalyticsFilter $filter): array
    {
        $recipientQuery = MarketingCampaignRecipient::whereHas('campaign', function ($q) use ($orgId, $filter) {
            $q->where('organization_id', $orgId);
            if ($filter->campaignId) {
                $q->where('id', $filter->campaignId);
            }
            if ($filter->audienceId) {
                $q->where('audience_id', $filter->audienceId);
            }
            if ($filter->whatsappAccountId) {
                $q->where('whatsapp_account_id', $filter->whatsappAccountId);
            }
        });

        $messagesDelivered = (clone $recipientQuery)
            ->when($filter->startDate && $filter->endDate, fn ($q) => $q->whereBetween('created_at', [$filter->startDate, $filter->endDate]))
            ->whereIn('status', ['delivered', 'read', 'replied'])
            ->count();

        $repliesCount = (clone $recipientQuery)
            ->when($filter->startDate && $filter->endDate, fn ($q) => $q->whereBetween('created_at', [$filter->startDate, $filter->endDate]))
            ->where('status', 'replied')
            ->count();

        $leadsQuery = Lead::where('organization_id', $orgId)
            ->whereNotNull('marketing_contact_id')
            ->when($filter->campaignId, fn ($q) => $q->where('marketing_campaign_id', $filter->campaignId))
            ->when($filter->audienceId || $filter->whatsappAccountId, function ($q) use ($filter) {
                $q->whereIn('marketing_campaign_id', function ($sub) use ($filter) {
                    $sub->select('id')->from('marketing_campaigns');
                    if ($filter->audienceId) {
                        $sub->where('audience_id', $filter->audienceId);
                    }
                    if ($filter->whatsappAccountId) {
                        $sub->where('whatsapp_account_id', $filter->whatsappAccountId);
                    }
                });
            });

        $crmLeads = (clone $leadsQuery)
            ->when($filter->startDate && $filter->endDate, fn ($q) => $q->whereBetween('created_at', [$filter->startDate, $filter->endDate]))
            ->count();
        $wonLeads = (clone $leadsQuery)
            ->when($filter->startDate && $filter->endDate, fn ($q) => $q->whereBetween('created_at', [$filter->startDate, $filter->endDate]))
            ->where('status', LeadStatus::Won)
            ->count();

        // Previous Period Counts (for period-over-period % comparison) — same scope, prior window.
        $prevDelivered = (clone $recipientQuery)
            ->when($filter->prevStartDate && $filter->prevEndDate, fn ($q) => $q->whereBetween('created_at', [$filter->prevStartDate, $filter->prevEndDate]))
            ->whereIn('status', ['delivered', 'read', 'replied'])
            ->count();

        $prevReplies = (clone $recipientQuery)
            ->when($filter->prevStartDate && $filter->prevEndDate, fn ($q) => $q->whereBetween('created_at', [$filter->prevStartDate, $filter->prevEndDate]))
            ->where('status', 'replied')
            ->count();

        $prevLeads = (clone $leadsQuery)
            ->when($filter->prevStartDate && $filter->prevEndDate, fn ($q) => $q->whereBetween('created_at', [$filter->prevStartDate, $filter->prevEndDate]))
            ->count();

        $prevWon = (clone $leadsQuery)
            ->when($filter->prevStartDate && $filter->prevEndDate, fn ($q) => $q->whereBetween('created_at', [$filter->prevStartDate, $filter->prevEndDate]))
            ->where('status', LeadStatus::Won)
            ->count();

        return [
            'messages_delivered' => [
                'value' => $messagesDelivered,
                'prev_value' => $prevDelivered,
                'pct_change' => $this->pctChange($messagesDelivered, $prevDelivered),
            ],
            'replies' => [
                'value' => $repliesCount,
                'prev_value' => $prevReplies,
                'pct_change' => $this->pctChange($repliesCount, $prevReplies),
            ],
            'crm_leads' => [
                'value' => $crmLeads,
                'prev_value' => $prevLeads,
                'pct_change' => $this->pctChange($crmLeads, $prevLeads),
            ],
            'won_leads' => [
                'value' => $wonLeads,
                'prev_value' => $prevWon,
                'pct_change' => $this->pctChange($wonLeads, $prevWon),
            ],
        ];
    }

    protected function pctChange(int $current, int $previous): float
    {
        if ($previous <= 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    protected function calculateSafetyMetrics(int $orgId): array
    {
        $base = MarketingContact::where('organization_id', $orgId);

        return [
            'active' => (clone $base)->where('marketing_status', 'active')->count(),
            'opted_out' => (clone $base)->where('marketing_status', 'opted_out')->count(),
            'suppressed' => (clone $base)->where('marketing_status', 'suppressed')->count(),
            'total' => (clone $base)->count(),
        ];
    }
}
