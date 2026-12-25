import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import {
  CrmPageHead,
  CrmPageStat,
  CrmSection,
  CrmStatusPill,
  CrmButton,
  CrmInput,
  CrmPagination,
  CrmTabs,
  CrmTable,
  CrmIconTile,
  useCrmConfirm,
  type CrmColumn,
  type CrmStatusTone,
} from '@/pages/Company/design';
import { Copy, Megaphone, MessageSquare, Plus, Search, Send, Target } from 'lucide-react';

interface CampaignStats {
  recipients: number;
  sent: number;
  delivered: number;
  read: number;
  replied: number;
  failed: number;
  leads: number;
  won: number;
  won_value: number;
  cost: number;
}

interface CampaignItem {
  id: number;
  name: string;
  description: string | null;
  status: 'draft' | 'scheduled' | 'preparing' | 'sending' | 'paused' | 'completed' | 'cancelled' | 'failed';
  created_at: string;
  scheduled_at: string | null;
  started_at: string | null;
  completed_at: string | null;
  whatsapp_account?: { verified_name: string; display_phone_number: string };
  audience?: { name: string };
  template?: { name: string };
  stats: CampaignStats;
}

interface Metrics {
  total: number;
  sending: number;
  completed: number;
  drafts: number;
  scheduled: number;
  stopped: number;
}

interface Last30 {
  sent: number;
  delivered: number;
  read: number;
  replied: number;
  leads: number;
}

interface PaginatedData<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number;
  to: number;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface IndexProps {
  campaigns: PaginatedData<CampaignItem>;
  metrics: Metrics;
  last30: Last30;
  filters: {
    search: string;
    status: string;
  };
}

type StatusKey = 'all' | 'draft' | 'scheduled' | 'sending' | 'completed' | 'stopped';

/** Campaign status → the pill tone that means the same thing. */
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

/** The colour a campaign's row leads with, by where it has got to. */
const CAMPAIGN_HUE: Record<string, string> = {
  draft: '#7C6FE0',
  scheduled: '#E0932E',
  preparing: '#E0932E',
  sending: '#2F6BE4',
  paused: '#E0932E',
  completed: '#2FA96B',
  cancelled: '#C2478C',
  failed: '#EF6F4E',
};

const humanize = (value: string) =>value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

/** A share, rounded, or null when there is nothing to divide by. */
const pct = (part: number, whole: number): number | null => (whole > 0 ? Math.round((part / whole) * 100) : null);

const shortDate = (iso: string) =>
  new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });

const shortDateTime = (iso: string) =>
  new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });

/** The one date worth showing for a campaign, with what it means. */
function whenOf(c: CampaignItem): { label: string; date: string } {
  if (c.status === 'scheduled' && c.scheduled_at) return { label: 'Goes out', date: shortDateTime(c.scheduled_at) };
  if (c.completed_at) return { label: 'Finished', date: shortDate(c.completed_at) };
  if (c.started_at) return { label: 'Started', date: shortDate(c.started_at) };

  return { label: 'Created', date: shortDate(c.created_at) };
}

/** A figure with a thin bar under it, so a column of rates can be compared by eye. */
function RateCell({ value, hue }: { value: number | null; hue: string }) {
  if (value === null) {
    return <span className="text-ovs-crm-text-muted">—</span>;
  }

  return (
    /* Right-aligned in the table's column; on a phone card it starts under its label. */
    <div className="w-[68px] lg:ml-auto">
      <p className="text-[13px] font-medium tabular-nums text-ovs-crm-text-primary lg:text-right">{value}%</p>
      <div className="mt-1 h-1.5 overflow-hidden rounded-full" style={{ backgroundColor: `${hue}26` }}>
        <div className="h-full rounded-full" style={{ width: `${value}%`, backgroundColor: hue }} />
      </div>
    </div>
  );
}

export default function CampaignsDirectory({ campaigns, metrics, last30, filters }: IndexProps) {
  const [search, setSearch] = useState(filters.search || '');
  const status = (filters.status || 'all') as StatusKey;
  const { confirm, dialog: confirmDialog } = useCrmConfirm();

  const applyFilters = (next: { search?: string; status?: StatusKey }) => {
    const nextStatus = next.status ?? status;

    router.get(
      '/company/marketing/campaigns',
      {
        search: next.search !== undefined ? next.search : search,
        // "All" is the absence of a filter, not a status to look for.
        status: nextStatus === 'all' ? '' : nextStatus,
      },
      { preserveState: true, preserveScroll: true, replace: true }
    );
  };

  const handleDuplicate = (id: number) => {
    confirm({
      title: 'Duplicate this campaign?',
      description: 'A new draft is created with the same audience and template. Nothing is sent until you launch it.',
      confirmLabel: 'Create the draft',
      onConfirm: () => router.post(`/company/marketing/campaigns/${id}/duplicate`),
    });
  };

  const columns: CrmColumn<CampaignItem>[] = [
    {
      key: 'name',
      header: 'Campaign',
      primary: true,
      cell: (c) => (
        <div className="flex min-w-0 items-center gap-3">
          <CrmIconTile icon={Megaphone} hue={CAMPAIGN_HUE[c.status] ?? '#7C6FE0'} />
          <div className="min-w-0">
            <p className="truncate text-[13px] font-semibold text-ovs-crm-text-primary">{c.name}</p>
            <p className="truncate text-[11.5px] text-ovs-crm-text-muted">
              {[c.audience?.name, c.template?.name].filter(Boolean).join(' → ') || 'No audience or template yet'}
            </p>
          </div>
        </div>
      ),
    },
    {
      key: 'status',
      header: 'Status',
      width: '108px',
      cell: (c) => <CrmStatusPill tone={CAMPAIGN_TONE[c.status] ?? 'neutral'}>{humanize(c.status)}</CrmStatusPill>,
    },
    {
      key: 'when',
      header: 'Date',
      width: '120px',
      hideOnMobile: true,
      cell: (c) => {
        const w = whenOf(c);

        return (
          <div>
            <p className="whitespace-nowrap text-[12.5px] text-ovs-crm-text-primary">{w.date}</p>
            <p className="whitespace-nowrap text-[11px] text-ovs-crm-text-muted">{w.label}</p>
          </div>
        );
      },
    },
    {
      key: 'recipients',
      header: 'Recipients',
      align: 'right',
      width: '80px',
      cell: (c) =>
        c.stats.recipients > 0 ? (
          <span className="text-[13px] tabular-nums text-ovs-crm-text-primary">{c.stats.recipients.toLocaleString('en-IN')}</span>
        ) : (
          <span className="text-ovs-crm-text-muted">—</span>
        ),
    },
    {
      key: 'delivered',
      header: 'Delivered',
      align: 'right',
      width: '72px',
      hideOnMobile: true,
      cell: (c) => <RateCell value={pct(c.stats.delivered, c.stats.sent)} hue="#0E8793" />,
    },
    {
      key: 'read',
      header: 'Read',
      align: 'right',
      width: '72px',
      hideOnMobile: true,
      cell: (c) => <RateCell value={pct(c.stats.read, c.stats.delivered)} hue="#235496" />,
    },
    {
      key: 'replied',
      header: 'Replied',
      align: 'right',
      width: '72px',
      cell: (c) => <RateCell value={pct(c.stats.replied, c.stats.delivered)} hue="#2FA96B" />,
    },
    {
      key: 'cost',
      header: 'Est. cost',
      align: 'right',
      width: '72px',
      hideOnMobile: true,
      cell: (c) =>
        c.stats.cost > 0 ? (
          <div className="text-right">
            <p className="text-[13px] tabular-nums text-ovs-crm-text-primary">₹{c.stats.cost.toLocaleString('en-IN', { maximumFractionDigits: 2 })}</p>
            {c.stats.leads > 0 && (
              <p className="text-[11px] tabular-nums text-ovs-crm-text-muted">₹{Math.round(c.stats.cost / c.stats.leads).toLocaleString('en-IN')}/lead</p>
            )}
          </div>
        ) : (
          <span className="text-ovs-crm-text-muted">—</span>
        ),
    },
    {
      key: 'leads',
      header: 'Leads',
      align: 'right',
      width: '72px',
      cell: (c) =>
        c.stats.leads > 0 ? (
          <div className="text-right">
            <p className="text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">{c.stats.leads}</p>
            {c.stats.won > 0 && <p className="text-[11px] font-medium text-ovs-crm-success">{c.stats.won} won</p>}
          </div>
        ) : (
          <span className="text-ovs-crm-text-muted">—</span>
        ),
    },
  ];

  const tabs: { key: StatusKey; label: string; count: number }[] = [
    { key: 'all', label: 'All', count: metrics.total },
    { key: 'draft', label: 'Draft', count: metrics.drafts },
    { key: 'scheduled', label: 'Scheduled', count: metrics.scheduled },
    { key: 'sending', label: 'Sending', count: metrics.sending },
    { key: 'completed', label: 'Completed', count: metrics.completed },
    { key: 'stopped', label: 'Stopped', count: metrics.stopped },
  ];

  const filtered = Boolean(search) || status !== 'all';

  return (
    <MarketingShell title="Campaigns">
      <CrmPageHead
        eyebrow="Marketing"
        title="Campaigns"
        stats={
          <>
            <CrmPageStat
              icon={Send}
              value={last30.sent.toLocaleString('en-IN')}
              caption="Messages sent, last 30 days"
            />
            <CrmPageStat
              icon={MessageSquare}
              value={pct(last30.replied, last30.delivered) === null ? '—' : `${pct(last30.replied, last30.delivered)}%`}
              caption="Reply rate, last 30 days"
            />
            <CrmPageStat icon={Target} value={last30.leads} caption="Leads from campaigns" />
          </>
        }
        actions={
          <CrmButton tone="primary" icon={Plus} href="/company/marketing/campaigns/create">
            New campaign
          </CrmButton>
        }
      />

      {/* One strip of status filters with their counts — it replaced five tall cards that only repeated the numbers. */}
      <CrmTabs
        className="mb-4"
        value={status}
        onChange={(key) => applyFilters({ status: key })}
        tabs={tabs.map((t) => ({ key: t.key, label: t.label, count: t.count }))}
      />

      <CrmSection
        step={1}
        icon={Megaphone}
        hue="#235496"
        title="All campaigns"
        description={`${campaigns.total} campaign${campaigns.total === 1 ? '' : 's'}${filtered ? ' matching' : ''}`}
        actions={
          <div className="relative">
            <Search
              className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ovs-crm-text-muted"
              aria-hidden="true"
            />
            <CrmInput
              type="search"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                applyFilters({ search: e.target.value });
              }}
              placeholder="Search campaign names"
              aria-label="Search campaigns"
              className="w-full pl-9 sm:w-72"
            />
          </div>
        }
      >
        <CrmTable
          variant="ruled"
          columns={columns}
          rows={campaigns.data}
          rowKey={(c) => c.id}
          onRowClick={(c) => router.visit(`/company/marketing/campaigns/${c.id}`)}
          isFiltered={filtered}
          empty={{
            icon: Megaphone,
            title: 'No campaigns yet',
            description: 'A campaign sends one approved template to one segment.',
            action: (
              <CrmButton tone="primary" icon={Plus} href="/company/marketing/campaigns/create">
                Build the first one
              </CrmButton>
            ),
          }}
          emptyFiltered={{ title: 'Nothing matches these filters', description: 'Try another status or clear the search.' }}
          actionsWidth="72px"
          rowActions={(c) => (
            <CrmButton
              size="sm"
              icon={Copy}
              aria-label={`Duplicate ${c.name}`}
              title="Duplicate"
              onClick={(e) => {
                e.stopPropagation();
                handleDuplicate(c.id);
              }}
            />
          )}
        />

        <CrmPagination
          links={campaigns.links}
          from={campaigns.from}
          to={campaigns.to}
          total={campaigns.total}
          className="mt-4"
        />
      </CrmSection>
      {confirmDialog}
    </MarketingShell>
  );
}
