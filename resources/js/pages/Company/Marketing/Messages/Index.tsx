import React, { useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import {
  CrmPageHead,
  CrmPageStat,
  CrmSection,
  CrmEmpty,
  CrmButton,
  CrmModal,
  CrmStatusPill,
  CrmInput,
  CrmSelect,
  CrmAvatar,
  CrmPagination,
  type CrmStatusTone,
} from '@/pages/Company/design';
import { ArrowDownLeft, ArrowUpRight, Search, ScrollText, AlertTriangle, Reply, SlidersHorizontal } from 'lucide-react';

interface MessageRow {
  id: number;
  direction: 'inbound' | 'outbound';
  type: string;
  template_name: string | null;
  body: string | null;
  status: string;
  failure_reason: string | null;
  at: string | null;
  delivered_at: string | null;
  read_at: string | null;
  origin: 'campaign' | 'automation' | 'system' | 'manual' | 'reply';
  phone: string | null;
  campaign_id: number | null;
  conversation_id: number;
  contact: {
    id: number;
    name: string;
    phone: string;
    organization: string | null;
    city: string | null;
    interest_status: string;
  } | null;
  lead_id: number | null;
}

interface Props {
  messages: {
    data: MessageRow[];
    total: number;
    from: number | null;
    to: number | null;
    links: Array<{ url: string | null; label: string; active: boolean }>;
  };
  summary: { sent_today: number; replies_today: number; failed_today: number; total: number };
  filters: { search: string; direction: string; status: string; origin: string; from: string; to: string };
}

const STATUS_TONE: Record<string, CrmStatusTone> = {
  sent: 'neutral',
  delivered: 'good',
  read: 'good',
  received: 'info',
  failed: 'bad',
};

const ORIGIN_LABEL: Record<MessageRow['origin'], string> = {
  campaign: 'Campaign',
  automation: 'Automation',
  system: 'Sent automatically',
  manual: 'Sent by hand',
  reply: 'Their reply',
};

const INTEREST_LABEL: Record<string, { label: string; tone: CrmStatusTone }> = {
  interested: { label: 'Interested', tone: 'good' },
  not_interested: { label: 'Not interested', tone: 'bad' },
  converted: { label: 'Became a deal', tone: 'good' },
  contacted: { label: 'Contacted', tone: 'neutral' },
};

const when = (iso: string | null) => {
  if (!iso) return '—';
  const d = new Date(iso);

  return Number.isNaN(d.getTime())
    ? '—'
    : d.toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
};

export default function MessageLog({ messages, summary, filters }: Props) {
  const [search, setSearch] = useState(filters.search);
  const [choosing, setChoosing] = useState(false);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const apply = (next: Partial<Props['filters']>) => {
    const merged = { ...filters, search, ...next };
    router.get(
      '/company/marketing/messages',
      {
        search: merged.search || undefined,
        direction: merged.direction === 'all' ? undefined : merged.direction,
        status: merged.status === 'all' ? undefined : merged.status,
        origin: merged.origin === 'all' ? undefined : merged.origin,
        from: merged.from || undefined,
        to: merged.to || undefined,
      },
      { preserveState: true, preserveScroll: true, replace: true },
    );
  };

  const filtered = filters.search || filters.direction !== 'all' || filters.status !== 'all' || filters.origin !== 'all' || filters.from || filters.to;

  const chosen = [filters.direction !== 'all', filters.origin !== 'all', filters.status !== 'all', Boolean(filters.from || filters.to)].filter(Boolean).length;

  return (
    <MarketingShell title="Message Log">
      <CrmPageHead
        eyebrow="Marketing"
        title="Message Log"
        stats={
          <>
            <CrmPageStat icon={ArrowUpRight} value={summary.sent_today} caption="Sent today" />
            <CrmPageStat icon={ArrowDownLeft} value={summary.replies_today} caption="Replies today" />
            <CrmPageStat icon={AlertTriangle} value={summary.failed_today} caption="Failed today" />
          </>
        }
      />

      <CrmSection
        step={2}
        icon={ScrollText}
        hue="#235496"
        title="Every message"
        description={`${messages.total.toLocaleString('en-IN')} message${messages.total === 1 ? '' : 's'} ${filtered ? 'matching' : 'in all'}`}
      >
        {/* One line: search, and the rest behind a button. */}
        <div className="mb-4 flex items-center gap-2">
          <div className="relative min-w-0 flex-1">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ovs-crm-text-muted" aria-hidden="true" />
            <CrmInput
              type="search"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                if (timer.current) clearTimeout(timer.current);
                const value = e.target.value;
                timer.current = setTimeout(() => apply({ search: value }), 350);
              }}
              placeholder="Name, clinic, number or words"
              aria-label="Search messages"
              className="w-full pl-9"
            />
          </div>
          <CrmButton icon={SlidersHorizontal} onClick={() => setChoosing(true)}>
            {chosen > 0 ? `Filters (${chosen})` : 'Filters'}
          </CrmButton>
        </div>

        <CrmModal
          open={choosing}
          onClose={() => setChoosing(false)}
          title="Filter messages"
          footer={
            <>
              <CrmButton onClick={() => apply({ direction: 'all', origin: 'all', status: 'all', from: '', to: '' })}>Clear</CrmButton>
              <CrmButton tone="primary" onClick={() => setChoosing(false)}>
                Done
              </CrmButton>
            </>
          }
        >
          <div className="grid grid-cols-1 gap-2.5">
          <CrmSelect aria-label="Direction" value={filters.direction} onChange={(e) => apply({ direction: e.target.value })} className="w-full">
            <option value="all">Sent and received</option>
            <option value="outbound">Sent by us</option>
            <option value="inbound">Their replies</option>
          </CrmSelect>
          <CrmSelect aria-label="Where it came from" value={filters.origin} onChange={(e) => apply({ origin: e.target.value })} className="w-full">
            <option value="all">Any source</option>
            <option value="campaign">Campaigns</option>
            <option value="automation">Automations</option>
            <option value="system">Sent automatically</option>
            <option value="manual">Sent by hand</option>
          </CrmSelect>
          <CrmSelect aria-label="Delivery status" value={filters.status} onChange={(e) => apply({ status: e.target.value })} className="w-full">
            <option value="all">Any status</option>
            <option value="sent">Sent</option>
            <option value="delivered">Delivered</option>
            <option value="read">Read</option>
            <option value="failed">Failed</option>
            <option value="received">Received</option>
          </CrmSelect>
          <div className="flex items-center gap-2">
            <CrmInput type="date" aria-label="From date" value={filters.from} onChange={(e) => apply({ from: e.target.value })} className="w-full" />
            <span className="text-[12px] text-ovs-crm-text-muted">to</span>
            <CrmInput type="date" aria-label="To date" value={filters.to} onChange={(e) => apply({ to: e.target.value })} className="w-full" />
          </div>
          </div>
        </CrmModal>

        {messages.data.length === 0 ? (
          <CrmEmpty
            icon={ScrollText}
            title={filtered ? 'No message matches' : 'Nothing sent yet'}
            description={
              filtered
                ? 'Try clearing a filter.'
                : 'Every campaign, automation and reply will be listed here, with who it was and whether it was read.'
            }
          />
        ) : (
          <ul className="divide-y divide-ovs-crm-border">
            {messages.data.map((m) => (
              <MessageItem key={m.id} m={m} />
            ))}
          </ul>
        )}

        <CrmPagination links={messages.links} from={messages.from ?? 0} to={messages.to ?? 0} total={messages.total} className="mt-4" />
      </CrmSection>
    </MarketingShell>
  );
}

/**
 * One message: who, what it said, and where it got to — the words in full,
 * because "what did we send them" is the whole point of this page.
 */
function MessageItem({ m }: { m: MessageRow }) {
  const outbound = m.direction === 'outbound';

  return (
    <li className="grid gap-x-4 gap-y-2 py-4 md:grid-cols-[minmax(0,15rem)_minmax(0,1fr)_9.5rem]">
      <div className="min-w-0">
        {m.contact ? (
          <Link href={`/company/marketing/contacts/${m.contact.id}`} className="flex min-w-0 items-center gap-2.5">
            <CrmAvatar name={m.contact.name} size="sm" />
            <span className="min-w-0">
              <span className="block truncate text-[13px] font-medium text-ovs-crm-text-primary">{m.contact.name}</span>
              <span className="block truncate text-[11.5px] text-ovs-crm-text-muted">
                {[m.contact.organization, m.contact.phone].filter(Boolean).join(' · ')}
              </span>
            </span>
          </Link>
        ) : (
          <span className="text-[12.5px] tabular-nums text-ovs-crm-text-secondary">{m.phone ?? 'Unknown number'}</span>
        )}
      </div>

      <div className="min-w-0">
        <p className="flex flex-wrap items-center gap-x-1.5 text-[11.5px] text-ovs-crm-text-muted">
          {outbound ? (
            <ArrowUpRight className="h-3.5 w-3.5 text-[#235496]" aria-label="Sent" />
          ) : (
            <ArrowDownLeft className="h-3.5 w-3.5 text-[#1F9D66]" aria-label="Received" />
          )}
          <span>{ORIGIN_LABEL[m.origin]}</span>
          {m.template_name && <span className="break-all">· {m.template_name}</span>}
          <span className="tabular-nums">· {when(m.at)}</span>
        </p>
        <p className="mt-1 whitespace-pre-line break-words text-[13px] leading-[19px] text-ovs-crm-text-primary">{m.body || `(${m.type})`}</p>
        {m.failure_reason && (
          <p className="mt-1 flex items-center gap-1 text-[11.5px] text-[#C0392B]">
            <AlertTriangle className="h-3 w-3 shrink-0" aria-hidden="true" /> {m.failure_reason}
          </p>
        )}
        {(m.read_at || m.delivered_at) && (
          <p className="mt-1 text-[11px] tabular-nums text-ovs-crm-text-muted">
            {m.read_at ? `Read ${when(m.read_at)}` : `Delivered ${when(m.delivered_at)}`}
          </p>
        )}
      </div>

      <div className="flex flex-wrap items-start gap-1.5 md:flex-col md:items-end">
        <CrmStatusPill tone={STATUS_TONE[m.status] ?? 'neutral'}>{m.status.charAt(0).toUpperCase() + m.status.slice(1)}</CrmStatusPill>
        {m.contact && !outbound && INTEREST_LABEL[m.contact.interest_status] && (
          <CrmStatusPill tone={INTEREST_LABEL[m.contact.interest_status].tone}>{INTEREST_LABEL[m.contact.interest_status].label}</CrmStatusPill>
        )}
        <span className="flex gap-3 text-[12px] md:flex-col md:items-end md:gap-0.5">
          <Link href={`/company/marketing/conversations?conversation_id=${m.conversation_id}`} className="inline-flex items-center gap-1 font-medium text-[#235496] hover:underline">
            <Reply className="h-3 w-3" aria-hidden="true" /> Open chat
          </Link>
          {m.campaign_id && (
            <Link href={`/company/marketing/campaigns/${m.campaign_id}`} className="text-ovs-crm-text-muted hover:underline">
              Campaign
            </Link>
          )}
          {m.lead_id && (
            <Link href={`/company/crm/leads/${m.lead_id}`} className="text-ovs-crm-text-muted hover:underline">
              Deal
            </Link>
          )}
        </span>
      </div>
    </li>
  );
}
