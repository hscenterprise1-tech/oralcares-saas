import React from 'react';
import { router } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { ActivityChart, type ActivityPoint } from '../components/ActivityChart';
import { BestTimeCard, type BestTimes } from '../components/BestTimeCard';
import {
  CrmPageHead,
  CrmPageStat,
  CrmCard,
  CrmEmpty,
  CrmSection,
  CrmProgress,
  CrmRing,
  CrmButton,
  CrmSelect,
  CrmFilterBar,
  CrmTable,
  CrmStatusPill,
  inr,
  type CrmFilterDef,
  type CrmColumn,
  type CrmStatusTone,
} from '@/pages/Company/design';
import {
  Clock,
  Download,
  Filter,
  Megaphone,
  MessageSquare,
  Send,
  Target,
} from 'lucide-react';

interface KpiItem {
  value: number;
  prev_value: number;
  pct_change: number;
}

interface FunnelStage {
  key: string;
  label: string;
  count: number;
  conversion_rate: number;
  overall_rate: number;
  drop_off_rate: number;
}

interface CampaignRow {
  id: number;
  name: string;
  status: string;
  audience_name: string;
  recipients: number;
  sent: number;
  delivered: number;
  read: number;
  replies: number;
  failed: number;
  leads: number;
  won: number;
  won_value: number;
  cost: number;
  delivery_rate: number;
  read_rate: number;
  reply_rate: number;
  win_rate: number;
  created_at: string;
}

interface SourceAttribution {
  source_key: string;
  source_label: string;
  leads: number;
  won: number;
  lost: number;
  win_rate: number;
}

interface FilterOption {
  id: number;
  name: string;
}

interface AnalyticsPayload {
  daily: ActivityPoint[];
  best_times?: BestTimes;
  kpis: {
    messages_delivered: KpiItem;
    replies: KpiItem;
    crm_leads: KpiItem;
    won_leads: KpiItem;
  };
  funnel: {
    stages: FunnelStage[];
    summary: Record<string, number>;
  };
  campaign_performance: CampaignRow[];
  lead_attribution: SourceAttribution[];
  safety_metrics: {
    active: number;
    opted_out: number;
    suppressed: number;
    total: number;
  };
  filter: {
    period: string;
    start_date: string | null;
    end_date: string | null;
    campaign_id: number | null;
    audience_id: number | null;
    whatsapp_account_id: number | null;
  };
}

interface IndexProps {
  analytics: AnalyticsPayload;
  filterOptions: {
    campaigns: FilterOption[];
    audiences: FilterOption[];
    whatsappAccounts: FilterOption[];
  };
}

/** Post status → pill tone — same tones Audience.tsx already uses for the same campaign statuses. */
const CAMPAIGN_TONE: Record<string, CrmStatusTone> = {
  draft: 'neutral',
  scheduled: 'warn',
  preparing: 'warn',
  sending: 'warn',
  paused: 'warn',
  completed: 'good',
  cancelled: 'neutral',
  failed: 'bad',
};

const humanize = (value: string) => value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

// Cycling accent per funnel stage tile — same treatment as the CRM Dashboard's
// Sales Pipeline Overview, so a stage-breakdown grid reads the same way in
// both modules instead of Marketing's version looking flatter/plainer.
/**
 * The funnel ramp — the same sequence of hues the CRM pipeline uses, so a
 * stage means the same colour wherever it appears in the product. The block
 * this replaces painted in raw Tailwind slate, blue, purple and amber, none of
 * which are in this palette.
 */
const STAGE_HUES = ['#C9CDD6', '#2F6BE4', '#3E93A3', '#E0B21E', '#F59245', '#2FA96B'] as const;

type DrillDownKey = 'campaign_id' | 'audience_id' | 'whatsapp_account_id';

export default function AnalyticsIndex({ analytics, filterOptions }: IndexProps) {
  const { kpis, funnel, campaign_performance = [], lead_attribution = [], safety_metrics, filter, daily = [] } = analytics;

  /*
   * The funnel is this page's spine. The server already computes each stage's
   * conversion and drop-off, so the page's job is to make the drop-off legible
   * — a stage list of raw counts hides where people actually leave, which is
   * the only thing anyone reads a funnel for.
   */
  const funnelMax = Math.max(...funnel.stages.map((s) => s.count), 1);
  /*
   * A stage can only "lose" people it was handed. Once a stage is empty, every
   * stage after it is trivially 100% — "Won Customers: 100% leave here" under
   * a stage of zero — which is arithmetic, not insight, and it swamped the one
   * real drop-off. So drop-off is read only where the stage before had people.
   */
  const cameFromSomeone = (index: number) => index > 0 && funnel.stages[index - 1].count > 0;
  const worstDrop = funnel.stages.reduce(
    (worst, stage, index) =>
      cameFromSomeone(index) && stage.drop_off_rate > (worst?.drop_off_rate ?? -1) ? stage : worst,
    null as FunnelStage | null
  );

  const reachRate =
    safety_metrics.total > 0 ? (safety_metrics.active / safety_metrics.total) * 100 : 0;

  /*
   * One filter contract for the whole page: every section below reads from
   * the same `MarketingAnalyticsFilter` the server builds from these exact
   * query params, so there is no way for a filter to move the KPI band
   * without also moving the funnel, the campaign table and lead attribution.
   * Period is the primary, always-present dimension; the other three are
   * optional drill-downs — omitted entirely from the request (not sent as
   * "all") when unset, which is what keeps the page in its organization-wide
   * view.
   */
  const currentDrillDowns: Record<DrillDownKey, string> = {
    campaign_id: filter.campaign_id ? String(filter.campaign_id) : 'all',
    audience_id: filter.audience_id ? String(filter.audience_id) : 'all',
    whatsapp_account_id: filter.whatsapp_account_id ? String(filter.whatsapp_account_id) : 'all',
  };

  const buildParams = (overrides: Partial<Record<'period' | DrillDownKey, string>>) => {
    const next = { period: filter.period, ...currentDrillDowns, ...overrides };
    const params: Record<string, string> = { period: next.period };

    (['campaign_id', 'audience_id', 'whatsapp_account_id'] as DrillDownKey[]).forEach((key) => {
      if (next[key] !== 'all') {
        params[key] = next[key];
      }
    });

    return params;
  };

  const applyFilters = (overrides: Partial<Record<'period' | DrillDownKey, string>>) =>
    router.get('/company/marketing/analytics', buildParams(overrides), {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    });

  const setPeriod = (period: string) => applyFilters({ period });
  const handleDrillDownChange = (key: string, value: string) => applyFilters({ [key]: value } as Partial<Record<DrillDownKey, string>>);
  const clearDrillDowns = () => applyFilters({ campaign_id: 'all', audience_id: 'all', whatsapp_account_id: 'all' });

  const hasActiveDrillDown = filter.campaign_id !== null || filter.audience_id !== null || filter.whatsapp_account_id !== null;

  const exportHref = `/company/marketing/analytics/export?${new URLSearchParams(buildParams({})).toString()}`;

  const drillDownFilters: CrmFilterDef[] = [
    {
      key: 'campaign_id',
      label: 'Campaign',
      value: currentDrillDowns.campaign_id,
      options: [
        { value: 'all', label: 'All campaigns' },
        ...filterOptions.campaigns.map((c) => ({ value: String(c.id), label: c.name })),
      ],
    },
    {
      key: 'audience_id',
      label: 'Audience',
      value: currentDrillDowns.audience_id,
      options: [
        { value: 'all', label: 'All audiences' },
        ...filterOptions.audiences.map((a) => ({ value: String(a.id), label: a.name })),
      ],
    },
    {
      key: 'whatsapp_account_id',
      label: 'WhatsApp account',
      value: currentDrillDowns.whatsapp_account_id,
      options: [
        { value: 'all', label: 'All accounts' },
        ...filterOptions.whatsappAccounts.map((w) => ({ value: String(w.id), label: w.name })),
      ],
    },
  ];

  const campaignColumns: CrmColumn<CampaignRow>[] = [
    {
      key: 'name',
      header: 'Campaign',
      primary: true,
      cell: (row) => (
        <div className="min-w-0">
          <p className="truncate text-[13px] font-medium text-ovs-crm-text-primary">{row.name}</p>
          <p className="truncate text-[11.5px] text-ovs-crm-text-muted">{row.audience_name}</p>
        </div>
      ),
    },
    {
      key: 'status',
      header: 'Status',
      cell: (row) => <CrmStatusPill tone={CAMPAIGN_TONE[row.status] ?? 'neutral'}>{humanize(row.status)}</CrmStatusPill>,
    },
    {
      key: 'sent',
      header: 'Sent',
      align: 'right',
      hideOnMobile: true,
      cell: (row) => <span className="tabular-nums">{row.sent.toLocaleString('en-IN')}</span>,
    },
    {
      key: 'delivered',
      header: 'Delivered',
      align: 'right',
      cell: (row) => <span className="tabular-nums">{row.delivered.toLocaleString('en-IN')}</span>,
    },
    {
      key: 'read',
      header: 'Read',
      align: 'right',
      hideOnMobile: true,
      cell: (row) => <span className="tabular-nums">{row.read.toLocaleString('en-IN')}</span>,
    },
    {
      key: 'replies',
      header: 'Replied',
      align: 'right',
      cell: (row) => <span className="tabular-nums">{row.replies.toLocaleString('en-IN')}</span>,
    },
    {
      key: 'delivery_rate',
      header: 'Delivery',
      align: 'right',
      hideOnMobile: true,
      cell: (row) => <span className="tabular-nums text-ovs-crm-text-muted">{row.delivery_rate.toFixed(1)}%</span>,
    },
    {
      key: 'read_rate',
      header: 'Read rate',
      align: 'right',
      hideOnMobile: true,
      cell: (row) => <span className="tabular-nums text-ovs-crm-text-muted">{row.read_rate.toFixed(1)}%</span>,
    },
    {
      key: 'reply_rate',
      header: 'Reply rate',
      align: 'right',
      hideOnMobile: true,
      cell: (row) => <span className="tabular-nums text-ovs-crm-text-muted">{row.reply_rate.toFixed(1)}%</span>,
    },
    {
      key: 'leads',
      header: 'Leads',
      align: 'right',
      cell: (row) => <span className="tabular-nums font-medium text-ovs-crm-text-primary">{row.leads}</span>,
    },
    {
      key: 'won',
      header: 'Won',
      align: 'right',
      cell: (row) => <span className="tabular-nums font-medium text-ovs-crm-success">{row.won}</span>,
    },
    {
      key: 'cost',
      header: 'Est. cost',
      align: 'right',
      hideOnMobile: true,
      cell: (row) => (
        <div className="text-right">
          <p className="tabular-nums text-ovs-crm-text-primary">{row.cost > 0 ? `₹${row.cost.toLocaleString('en-IN', { maximumFractionDigits: 2 })}` : '—'}</p>
          {row.cost > 0 && row.leads > 0 && (
            <p className="text-[11px] tabular-nums text-ovs-crm-text-muted">₹{Math.round(row.cost / row.leads).toLocaleString('en-IN')} / lead</p>
          )}
        </div>
      ),
    },
    {
      key: 'won_value',
      header: 'Won value / yr',
      align: 'right',
      cell: (row) => (
        <span className="tabular-nums font-medium text-ovs-crm-text-primary">
          {row.won_value > 0 ? inr(row.won_value, { compact: true }) : '—'}
        </span>
      ),
    },
  ];

  return (
    <MarketingShell title="Analytics">
      <CrmPageHead
        eyebrow="Marketing"
        title="Analytics"
        stats={
          <>
            <CrmPageStat
              icon={Target}
              value={kpis.crm_leads.value}
              chip={kpis.won_leads.value > 0 ? `${kpis.won_leads.value} won` : undefined}
              chipHue="#2FA96B"
              caption="Leads marketing produced"
            />
            <CrmPageStat
              icon={Send}
              value={kpis.messages_delivered.value.toLocaleString('en-IN')}
              caption="Messages that reached a phone"
            />
            <CrmPageStat
              icon={MessageSquare}
              value={kpis.replies.value}
              caption="People who wrote back"
            />
          </>
        }
        actions={
          <>
            <CrmSelect
              aria-label="Reporting period"
              value={filter.period}
              onChange={(e) => setPeriod(e.target.value)}
              className="w-auto"
            >
              {/*
                * These values are the canonical period keys the backend
                * resolves to (MarketingAnalyticsFilter::PERIOD_ALIASES /
                * calculateDateBoundaries()), not shorthand — the select is
                * controlled by `filter.period`, which the server always
                * echoes back as the canonical value, so the option values
                * have to match it exactly or the dropdown shows nothing
                * selected.
                */}
              <option value="last_7_days">Last 7 days</option>
              <option value="last_30_days">Last 30 days</option>
              <option value="last_90_days">Last 90 days</option>
              <option value="all_time">All time</option>
              {/* A date range from a link or export has no option of its own; without this the select rendered blank. */}
              {!['last_7_days', 'last_30_days', 'last_90_days', 'all_time'].includes(filter.period) && (
                <option value={filter.period}>Custom range</option>
              )}
            </CrmSelect>
            <CrmButton
              icon={Download}
              onClick={() => window.open(exportHref, '_blank', 'noreferrer')}
            >
              Export
            </CrmButton>
          </>
        }
      />

      {/*
        * Period is the primary, always-visible dimension (it lives in the
        * header above, next to Export). Campaign / Audience / WhatsApp
        * account are optional drill-downs — a flat three-select bar rather
        * than the "More" panel CrmFilterBar can also do, since three filters
        * is short enough to just show, and hiding them behind a toggle would
        * work against people actually finding and using them. No search:
        * these are day-to-day-sized option lists a native select already
        * handles (type-ahead included), not something to build a picker for.
        */}
      <CrmFilterBar
        className="mb-4"
        filters={drillDownFilters}
        onFilterChange={handleDrillDownChange}
        onClearAll={hasActiveDrillDown ? clearDrillDowns : undefined}
        resultCount={campaign_performance.length}
        resultNoun="campaign"
      />

      {/* ═══ Messages over time ═════════════════════════════════════════ */}
      <CrmSection
        step={0}
        icon={Send}
        hue="#2F6BE4"
        title="Messages over time"
        description="Sent, delivered, read and replied, by the day they were sent"
        className="mb-4"
      >
        {daily.length > 1 ? (
          <ActivityChart data={daily} />
        ) : (
          <CrmEmpty
            icon={Send}
            hue="#2F6BE4"
            title="Nothing sent in this period"
            description="Pick a longer period above, or send a campaign — the days will fill in here."
          />
        )}
      </CrmSection>

      {analytics.best_times && (
        <CrmSection
          step={0}
          icon={Clock}
          hue="#E8912D"
          title="When people read your messages"
          description="Share of delivered messages that were read, by the hour they were sent (your clock)"
          className="mb-4"
        >
          <BestTimeCard data={analytics.best_times} />
        </CrmSection>
      )}

      {/* ═══ Where people fall out ══════════════════════════════════════ */}
      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        <CrmSection
          step={0}
          className="lg:col-span-8"
          icon={Filter}
          hue="#7C6FE0"
          title="The funnel"
          description={
            worstDrop && worstDrop.drop_off_rate > 0
              ? `Most people leave at ${worstDrop.label.toLowerCase()} — ${Math.round(worstDrop.drop_off_rate)}% drop off there`
              : 'Not enough traffic yet to say where people leave'
          }
        >
          <p className="mb-4 text-[52px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary sm:text-[64px]">
            {kpis.crm_leads.value}
            <span className="ml-2 text-[17px] tracking-[-0.01em] text-ovs-crm-text-muted">leads produced</span>
          </p>

          <div className="space-y-2">
            {funnel.stages.map((stage, index) => (
              <CrmProgress
                key={stage.key}
                label={stage.label}
                hint={stage.drop_off_rate > 0 && cameFromSomeone(index) ? `${Math.round(stage.drop_off_rate)}% leave here` : undefined}
                value={stage.count}
                display={stage.count.toLocaleString('en-IN')}
                max={funnelMax}
                hue={STAGE_HUES[index % STAGE_HUES.length]}
              />
            ))}
          </div>
        </CrmSection>

        <CrmCard step={1} className="flex flex-col items-center lg:col-span-4">
          <div className="mb-4 w-full">
            <h2 className="text-[15px] font-semibold tracking-[-0.01em] text-ovs-crm-text-primary">
              Still reachable
            </h2>
            <p className="mt-0.5 text-[11.5px] text-ovs-crm-text-muted">
              A list shrinks every time someone opts out
            </p>
          </div>
          <CrmRing
            value={safety_metrics.active}
            max={Math.max(safety_metrics.total, 1)}
            color="#1F9D66"
            size={176}
            thickness={13}
            caption={
              <>
                <span className="text-[44px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary">{Math.round(reachRate)}%</span>
                <span className="mt-1 text-[12px] text-ovs-crm-text-secondary">reachable</span>
              </>
            }
          />
          <p className="mt-3 text-[12.5px] text-ovs-crm-text-secondary">{safety_metrics.opted_out + safety_metrics.suppressed} off limits</p>
        </CrmCard>
      </div>

      {/* ═══ Which campaigns actually produced something ════════════════ */}
      <CrmSection
        step={2}
        icon={Megaphone}
        hue="#8B5CF6"
        title="Campaign performance"
        description="Delivery is not the point — leads are"
        className="mb-4"
      >
        <CrmTable
          columns={campaignColumns}
          rows={campaign_performance}
          rowKey={(row) => row.id}
          onRowClick={(row) => router.visit(`/company/marketing/campaigns/${row.id}`)}
          isFiltered={hasActiveDrillDown}
          empty={{
            icon: Megaphone,
            title: 'No campaign has run yet',
            description: 'Once a campaign sends, its performance shows up here.',
          }}
          emptyFiltered={{
            title: 'No campaign matches these filters',
            description: 'Try a different period, campaign, audience, or account — or clear the filters above.',
          }}
        />
      </CrmSection>

      <CrmSection
        step={3}
        icon={Filter}
        hue="#1F9D66"
        title="Where leads came from"
        description="And which sources actually close"
      >
        {lead_attribution.length === 0 ? (
          <CrmEmpty icon={Filter} hue="#1F9D66" title="No leads yet" description="No leads attributed in this period." />
        ) : (
          <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
            {lead_attribution.map((source) => (
              <CrmProgress
                key={source.source_key}
                label={source.source_label}
                hint={`${source.leads} lead${source.leads === 1 ? '' : 's'} · ${Math.round(source.win_rate)}% won`}
                value={source.won}
                display={source.won}
                max={Math.max(source.leads, 1)}
                hue="#1F9D66"
              />
            ))}
          </div>
        )}
      </CrmSection>
    </MarketingShell>
  );
}
