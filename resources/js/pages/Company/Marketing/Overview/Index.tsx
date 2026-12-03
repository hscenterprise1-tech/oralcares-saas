import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import {
  CrmCard,
  CrmFigureCard,
  CrmCardIcon,
  CrmOpenButton,
  CrmHairlineBar,
  CrmStatusPill,
  CrmGradientCard,
  CrmPageHead,
  CrmButton,
  CrmEmpty,
  CrmFacts,
  CrmItem,
  CrmNotice,
  CrmTile,
  washStyle,
  type CrmStatusTone,
} from '@/pages/Company/design';
import {
  Users,
  UserPlus,
  Megaphone,
  MessageSquare,
  Send,
  Ban,
  AlertTriangle,
  AlertCircle,
  CheckCircle2,
  Clock,
  Upload,
  FileSpreadsheet,
  Camera,
  Snowflake,
  Activity,
} from 'lucide-react';

/* ─────────────────────────────────────────────────── palette */

const HUE = {
  blue: '#2F6BE4',
  teal: '#3E93A3',
  violet: '#7C6FE0',
  green: '#2FA96B',
  yellow: '#E0B21E',
  orange: '#F59245',
  coral: '#EF5B39',
} as const;

/* ─────────────────────────────────────────────────── interfaces */

interface OperationalMetrics {
  contacts: { total: number; today_new: number; untouched: number };
  campaigns: { total_active: number; sending: number; scheduled: number };
  messages_today: { sent: number; delivered: number; failed: number };
  replies: { awaiting_action: number; action_url: string };
  compliance: { opted_out: number; suppressed: number };
}

interface ActivityItem {
  id: string;
  type: 'import' | 'campaign' | 'reply' | 'failed' | 'opt_out';
  title: string;
  detail: string;
  timestamp: string | null;
  status: string;
  action_url?: string;
}

interface ActiveCampaignItem {
  id: number;
  name: string;
  audience_name: string;
  sender_number: string;
  status: string;
  recipients_count: number;
  sent_count: number;
  delivered_count: number;
  failed_count: number;
  replied_count: number;
  progress_percent: number;
  scheduled_at: string | null;
  updated_at: string | null;
}

interface AttentionItem {
  id: string;
  level: 'critical' | 'high' | 'medium';
  title: string;
  description: string;
  action_label: string;
  action_url: string;
  badge: string;
  tone: CrmStatusTone;
}

interface ImportBatchItem {
  id: number;
  original_filename: string;
  created_at: string | null;
  status: string;
  total_rows: number;
  imported_count: number;
  duplicate_count: number;
  invalid_count: number;
  created_by: string;
}

interface InstagramStatus {
  summary: {
    has_connected_account: boolean;
    pending_approval: number;
    scheduled: number;
    publishing_today: number;
    failed: number;
  };
  next_scheduled_post: {
    id: number;
    topic: string;
    caption: string;
    scheduled_at: string | null;
    image_url: string | null;
  } | null;
}

interface SafetyGovernance {
  emergency_freeze_enabled: boolean;
  quiet_hours_enabled: boolean;
  quiet_hours_start: string;
  quiet_hours_end: string;
  suppressed_contacts: number;
  opted_out_contacts: number;
  auto_suppress_on_failures: boolean;
  max_consecutive_failures: number;
}

interface IndexProps {
  operationalMetrics: OperationalMetrics;
  todayActivity: ActivityItem[];
  activeCampaigns: ActiveCampaignItem[];
  needsAttention: AttentionItem[];
  recentImports: ImportBatchItem[];
  instagramStatus: InstagramStatus;
  safetyGovernance: SafetyGovernance;
}

/* ─────────────────────────────────────────────────── helpers */

const CAMPAIGN_TONE: Record<string, CrmStatusTone> = {
  draft: 'neutral',
  scheduled: 'warn',
  preparing: 'warn',
  sending: 'warn',
  completed: 'good',
  paused: 'warn',
  failed: 'bad',
  cancelled: 'neutral',
};

const formatTime = (iso: string | null) => {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  return d.toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit', hour12: true });
};

const formatDateTime = (iso: string | null) => {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  return d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
};

const humanize = (str: string) => str.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

/* ─────────────────────── CardHead — exact CRM Dashboard pattern */

function CardHead({
  icon,
  title,
  hint,
  href,
  openLabel,
  hue,
}: {
  icon: React.ComponentType<{ className?: string }>;
  title: string;
  hint?: string;
  href?: string;
  openLabel?: string;
  hue?: string;
}) {
  return (
    <div className="mb-5 flex items-start gap-3">
      <div className="min-w-0 flex-1">
        <h2 className="text-[15px] font-semibold tracking-[-0.01em] text-ovs-crm-text-primary">{title}</h2>
        {hint && <p className="mt-0.5 text-[11.5px] text-ovs-crm-text-muted">{hint}</p>}
      </div>
      {hue && <CrmCardIcon icon={icon as never} hue={hue} />}
      {href && openLabel && <CrmOpenButton href={href} label={openLabel} />}
    </div>
  );
}

/* ─────────────────────── StatCard — exact CRM Dashboard pattern */

function StatCard({
  icon: Icon,
  label,
  value,
  hint,
  href,
  spark,
  sparkVariant = 'line',
  color,
  frost = false,
  step = 0,
}: {
  icon: React.ComponentType<{ className?: string }>;
  label: string;
  value: number | null;
  hint?: string;
  href: string;
  spark?: number[];
  sparkVariant?: 'line' | 'bars';
  color: string;
  frost?: boolean;
  step?: number;
}) {
  return (
    <CrmFigureCard icon={Icon as never} label={label} value={value} hint={hint} href={href} hue={color} spark={spark} sparkVariant={sparkVariant} step={step} />
  );
}

/* ═══════════════════════════════════════════════════════════════ page */

export default function MarketingOverviewIndex({
  operationalMetrics,
  todayActivity = [],
  activeCampaigns = [],
  needsAttention = [],
  recentImports = [],
  instagramStatus,
  safetyGovernance,
}: IndexProps) {
  const { contacts, campaigns, messages_today, replies, compliance } = operationalMetrics;

  /* Most urgent item drives the gradient hero card */
  const urgentItem = needsAttention[0] ?? null;

  /*
   * What stops if nobody acts. The one on the gradient card is left out, and
   * figures that already have a card of their own are not listed again.
   */
  const attentionRows = [
    {
      key: 'replies',
      icon: MessageSquare,
      label: 'Conversations awaiting reply',
      count: replies.awaiting_action,
      href: replies.action_url,
      tone: 'warn' as CrmStatusTone,
    },
    {
      key: 'failed',
      icon: AlertCircle,
      label: 'Failed message deliveries',
      count: messages_today.failed,
      href: '/company/marketing/campaigns',
      tone: 'bad' as CrmStatusTone,
    },
    {
      key: 'untouched',
      icon: UserPlus,
      label: 'Contacts never messaged',
      count: contacts.untouched,
      href: '/company/marketing/contacts',
      tone: 'warn' as CrmStatusTone,
    },
  ]
    .filter((row) => row.href !== urgentItem?.action_url)
    .sort((a, b) => (a.count > 0) === (b.count > 0) ? b.count - a.count : a.count > 0 ? -1 : 1);

  return (
    <MarketingShell title="Marketing Overview">
      <Head title="Marketing Overview — OralCares" />

      {/* ═══ EMERGENCY FREEZE BANNER ═════════════════════════════════════════ */}
      {safetyGovernance.emergency_freeze_enabled && (
        <CrmNotice
          tone="bad"
          icon={Snowflake}
          className="mb-4"
          title="Emergency Broadcast Freeze is Active"
          actions={<CrmOpenButton href="/company/marketing/settings" label="Manage guardrails" />}
        >
          All outbound marketing sends are paused. Queued messages will resume once lifted.
        </CrmNotice>
      )}

      <CrmPageHead eyebrow="Marketing" title="Marketing overview" />

      {/* ═══ ROW 1 · STAT CARDS (8) + GRADIENT HERO (4) ═════════════════════ */}
      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 sm:gap-3.5 lg:col-span-8 max-sm:[&>*:last-child]:col-span-2">
          <StatCard
            step={1}
            icon={Users}
            label="Total contacts"
            value={contacts.total}
            hint={`${compliance.opted_out.toLocaleString('en-IN')} opted out`}
            href="/company/marketing/contacts"
            spark={[contacts.untouched, contacts.total - contacts.untouched]}
            sparkVariant="bars"
            color={HUE.blue}
          />
          <StatCard
            step={2}
            icon={Megaphone}
            label="Active campaigns"
            value={campaigns.total_active}
            hint={`${campaigns.sending} sending · ${campaigns.scheduled} scheduled`}
            href="/company/marketing/campaigns"
            spark={[campaigns.sending, campaigns.scheduled]}
            sparkVariant="bars"
            color={HUE.orange}
          />
          <StatCard
            step={3}
            icon={Send}
            label="Messages today"
            value={messages_today.sent}
            hint={`${messages_today.delivered} delivered · ${messages_today.failed} failed`}
            href="/company/marketing/messages"
            spark={[messages_today.delivered, messages_today.failed, messages_today.sent]}
            color={HUE.teal}
            frost
          />
        </div>

        {/* Gradient hero — most urgent attention item, or all-clear */}
        {urgentItem ? (
          <CrmGradientCard
            className="lg:col-span-4"
            eyebrow="Needs attention"
            timestamp={`${urgentItem.level} priority`}
            /* The title already carries the count; the badge repeated it ("1 post … 1 Pending"). */
            headline={urgentItem.title}
            href={urgentItem.action_url}
            label={urgentItem.action_label}
          />
        ) : (
          <CrmGradientCard
            className="lg:col-span-4"
            tone="calm"
            eyebrow="Needs attention"
            /*
             * "Nothing outstanding" was printed beside a list showing untouched
             * contacts, and "campaigns running" with none running. This only says
             * what the figures support: no replies waiting, no failures — and, if
             * there are people never messaged, points at them.
             */
            timestamp="Inbox and deliveries are up to date"
            headline="No replies waiting, nothing failed —"
            emphasis="all clear."
            href={contacts.untouched > 0 ? '/company/marketing/campaigns/create' : '/company/marketing/campaigns'}
            label={contacts.untouched > 0 ? 'Start a campaign' : 'Open campaigns'}
          />
        )}
      </div>

      {/* ═══ ROW 2 · CAMPAIGNS (8) + ATTENTION (4) ══════════════════════════ */}
      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        {/* Campaigns — pipeline-style hairline bars (CRM row 2 pattern) */}
        <CrmCard step={7} className="lg:col-span-8">
          <CardHead
            icon={Megaphone}
            hue={HUE.orange}
            title="Active & scheduled campaigns"
            hint="Broadcast queues currently sending or prepared for launch"
            href="/company/marketing/campaigns"
            openLabel="All campaigns"
          />

          {activeCampaigns.length === 0 ? (
            <CrmEmpty
              icon={Megaphone}
              hue={HUE.orange}
              title="No campaign is running"
              description="No campaigns are currently sending or scheduled."
              action={<CrmButton tone="primary" href="/company/marketing/campaigns/create">New campaign</CrmButton>}
            />
          ) : (
            <ul className="space-y-2">
              {activeCampaigns.map((camp) => (
                <CrmItem
                  key={camp.id}
                  as="li"
                  icon={Megaphone}
                  hue={camp.status === 'completed' ? HUE.green : HUE.blue}
                  title={camp.name}
                  href={`/company/marketing/campaigns/${camp.id}`}
                  meta={`${camp.delivered_count.toLocaleString('en-IN')} delivered`}
                  badges={<CrmStatusPill tone={CAMPAIGN_TONE[camp.status] ?? 'neutral'} className="!bg-white">{humanize(camp.status)}</CrmStatusPill>}
                  value={<>{camp.sent_count}<span className="text-[14px] text-ovs-crm-text-muted"> / {camp.recipients_count}</span></>}
                  valueHint="sent"
                >
                  <CrmHairlineBar
                    className="mt-2.5 !bg-white"
                    value={camp.sent_count}
                    max={Math.max(camp.recipients_count, 1)}
                    color={camp.status === 'completed' ? HUE.green : HUE.blue}
                    tooltip={`${camp.name}: ${camp.sent_count} / ${camp.recipients_count} dispatched (${camp.progress_percent}%)`}
                  />
                </CrmItem>
              ))}
            </ul>
          )}

          {/* Recent imports below campaigns — same border-top sub-section as CRM */}
          {recentImports.length > 0 && (
            <div className="mt-5">
              <p className="mb-2 text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">
                Recent contact imports
              </p>
              <ul className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                {recentImports.slice(0, 4).map((imp) => (
                  <CrmItem
                    key={imp.id}
                    as="li"
                    compact
                    icon={FileSpreadsheet}
                    hue={imp.status === 'completed' ? HUE.green : imp.status === 'failed' ? HUE.coral : HUE.yellow}
                    title={<span className="block truncate" title={imp.original_filename}>{imp.original_filename}</span>}
                    meta={
                      <CrmStatusPill tone={imp.status === 'completed' ? 'good' : imp.status === 'failed' ? 'bad' : 'warn'} className="!bg-white">
                        +{imp.imported_count.toLocaleString('en-IN')}
                      </CrmStatusPill>
                    }
                  />
                ))}
              </ul>
            </div>
          )}
        </CrmCard>

        {/* Attention list — exact CRM "Needs attention" card pattern */}
        <CrmCard step={8} className="lg:col-span-4">
          <CardHead
            icon={AlertTriangle}
            title="Needs attention"
            hint="Work that stops if nobody acts on it"
            hue={HUE.coral}
          />

          <ul className="space-y-2">
            {attentionRows.map((row) => {
              const hue = row.count === 0 ? HUE.green : row.tone === 'bad' ? HUE.coral : row.tone === 'warn' ? HUE.yellow : HUE.blue;

              return (
                <li key={row.key}>
                  <Link href={row.href} className="crm-lift flex items-center gap-3 rounded-[18px] p-2.5 hover:shadow-ovs-crmCard" style={washStyle(hue)}>
                    <CrmTile icon={row.icon} hue={hue} size="sm" />
                    <span className="min-w-0 flex-1 text-[13px] font-semibold leading-[17px] text-ovs-crm-text-primary">{row.label}</span>
                    {row.count === 0 ? (
                      <CrmStatusPill tone="good" className="!bg-white">Clear</CrmStatusPill>
                    ) : (
                      <span className="shrink-0 pr-1.5 text-[24px] font-light leading-none tracking-[-0.03em] tabular-nums text-ovs-crm-text-primary">{row.count}</span>
                    )}
                  </Link>
                </li>
              );
            })}
          </ul>
        </CrmCard>
      </div>

      {/* ═══ ROW 3 · INSTAGRAM (4) + ACTIVITY (8) ═══════════════════════════ */}
      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        {/* Instagram — CRM "closed business" cell pattern with accent bars */}
        <CrmCard step={9} className="lg:col-span-4">
          <CardHead
            icon={Camera}
            hue={HUE.violet}
            title="Instagram content"
            hint="AI-generated post queue and publication status"
            href="/company/marketing/instagram"
            openLabel="Open Instagram studio"
          />

          <CrmFacts
            className="lg:!grid-cols-2"
            items={[
              { label: 'Pending review', value: instagramStatus.summary.pending_approval, hue: HUE.yellow },
              { label: 'Scheduled', value: instagramStatus.summary.scheduled, hue: HUE.blue },
              { label: 'Published today', value: instagramStatus.summary.publishing_today, hue: HUE.green },
              { label: 'Failed', value: instagramStatus.summary.failed, hue: HUE.coral },
            ]}
          />

          <div className="mt-3">
            {instagramStatus.next_scheduled_post ? (
              <CrmItem
                icon={Clock}
                hue={HUE.violet}
                kicker="Next scheduled post"
                title={instagramStatus.next_scheduled_post.topic}
                meta={formatDateTime(instagramStatus.next_scheduled_post.scheduled_at)}
              />
            ) : (
              <p className="rounded-[18px] bg-white p-3 text-[12.5px] leading-[18px] text-ovs-crm-text-secondary ring-1 ring-ovs-crm-border/60">
                No future posts scheduled. Generate AI content to start building your queue.
              </p>
            )}
          </div>
        </CrmCard>

        {/* Activity feed — exact CRM "Recent activity" card pattern */}
        <CrmCard step={10} className="lg:col-span-8">
          <CardHead
            icon={Activity}
            hue={HUE.teal}
            title="Today's operational activity"
            hint="Real-time chronological events from campaigns, imports and conversations"
          />

          {todayActivity.length === 0 ? (
            <CrmEmpty icon={Activity} hue={HUE.teal} title="A quiet day so far" description="Nothing logged yet. Import contacts or launch a campaign to get started." />
          ) : (
            <ol className="grid grid-cols-1 gap-2 lg:grid-cols-2">
              {todayActivity.map((event) => {
                const [IconComp, hue] =
                  event.type === 'import' ? [Upload, HUE.blue]
                  : event.type === 'campaign' ? [Megaphone, HUE.orange]
                  : event.type === 'reply' ? [MessageSquare, HUE.teal]
                  : event.type === 'failed' ? [AlertCircle, HUE.coral]
                  : [Ban, HUE.violet];

                return (
                  <CrmItem
                    key={event.id}
                    as="li"
                    compact
                    icon={IconComp}
                    hue={hue}
                    kicker={formatTime(event.timestamp)}
                    title={event.title}
                    meta={event.detail}
                    href={event.action_url ?? undefined}
                  />
                );
              })}
            </ol>
          )}
        </CrmCard>
      </div>
    </MarketingShell>
  );
}
