import React from 'react';
import { Deferred, Link, router } from '@inertiajs/react';
import {
  CrmAvatar,
  CrmShell,
  CrmPageHead,
  CrmCard,
  CrmFigureCard,
  CrmSection,
  CrmButton,
  CrmDataState,
  CrmEmpty,
  CrmLine,
  CrmNotice,
  CrmOpenButton,
  CrmGradientCard,
  inr,
  stageTone,
  toneHex,
} from '@/pages/Company/design';
import {
  ArrowRight,
  Briefcase,
  CheckCircle2,
  IndianRupee,
  Rocket,
  Stethoscope,
  Target,
  TrendingUp,
  Video,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { Blocks, DayRing, Gauge, Podium, Poster, POSTER_TONES, posterColumns, SectionTitle, Skyline, type PosterTone } from '@/pages/Company/design';

/*
 * The CRM Overview — the company's command centre, not a personal dashboard.
 *
 * Built to answer four questions in this order: what needs a person right now,
 * what is my own day, where is the pipeline, and how is each part of the
 * machine performing. Everything below "needs attention" is context for that
 * first answer.
 *
 * Two rules from the audit are enforced structurally here rather than by
 * discipline:
 *
 *   1. A figure appears once per screen. The worst alarm is on the gradient
 *      card and the others are on the posters; your own day is one band that
 *      leads to My work, not a copy of it.
 *   2. A metric renders only when it is non-zero, or when zero is itself the
 *      alarming answer. An empty CRM gets one sentence, not a wall of noughts.
 *
 * The heavy aggregates arrive as deferred props in three parallel groups, so
 * the reader sees their own queue immediately and the analysis fills in behind
 * it. Every deferred block declares a loading state — the first use of one
 * anywhere in this module.
 */

// ── Payload ────────────────────────────────────────────────────────────

interface ScopePayload {
  level: string;
  is_manager: boolean;
  can_view_team_performance: boolean;
}

interface PeriodPayload {
  current: string;
  options: { value: string; label: string }[];
}

interface KpisPayload {
  new_leads: number;
  active_pipeline_count: number;
  /** Every deal in view, won and lost included. */
  total_deal_count?: number;
  active_pipeline_valued_count: number;
  active_pipeline_value: number;
  weighted_pipeline_value: number;
  demos_today: number;
  /** Of today's demos, how many have already happened. */
  demos_today_conducted: number;
  /** Booked for today with no meeting link or address — nobody can join. */
  demos_today_missing_link: number;
  active_trials: number;
  /** Three or more prescriptions printed. See CrmMetricsService. */
  trials_healthy: number;
  trials_at_risk: number;
  trials_expiring_48h: number;
  open_quotations: number;
  won_this_period: number;
  lost_this_period: number;
}

interface AttentionItem {
  key: string;
  title: string;
  count: number;
  value: number;
  severity: 'high' | 'medium' | 'low';
  link: string;
  description: string;
}

interface AttentionPayload {
  overdue_followups: number;
  unassigned_leads: number;
  stale_leads: number;
  demos_missing_link: number;
  trials_expiring_48h: number;
  items: AttentionItem[];
}

interface PipelineStage {
  key: string;
  label: string;
  count: number;
  value: number;
  weighted_value: number;
  average_duration_days: number | null;
  sample_size: number;
  is_terminal: boolean;
}

interface PipelinePayload {
  stages: PipelineStage[];
  funnel: { stage: string; count: number; conversion: number | null; of: string | null }[];
  biggest_drop: { from: string; to: string; conversion: number; reached: number; of: number } | null;
}

interface VelocityPayload {
  bottleneck_stage: { stage: string; label: string; average_days: number | null; sample_size: number } | null;
}

interface ForecastPayload {
  open_deal_count: number;
  expected_pipeline: number;
  weighted_pipeline: number;
  by_stage: { stage: string; label: string; count: number; expected_value: number; weighted_value: number }[];
  by_rep: { user_id: number; name: string; count: number; expected_value: number; weighted_value: number }[];
  by_period: { period: string; count: number; expected_value: number; weighted_value: number }[];
}

interface TrialsPayload {
  running: number;
  ending_soon: number;
  undecided: number;
  converted_this_period: number;
  lapsed_this_period: number;
  conversion_rate: number | null;
  decided_sample_size: number;
}

interface CommercialsPayload {
  open_count: number;
  open_value: number;
  drafts: number;
  expiring_soon: number;
  awaiting_approval: number;
  approval_threshold_percent: number | null;
  approved_count_this_period: number;
  approved_value_this_period: number;
  settled_count_this_period: number;
  settled_value_this_period: number;
  payments_received_this_period: number;
}

/**
 * One rep's day, as three things somebody can act on.
 *
 * Distinct from {@link RepRow}, which is the cross-rep leaderboard still
 * rendered on Sales Teams. This is triage — who is behind, and on what.
 */
interface RepTriageRow {
  user_id: number;
  name: string;
  initials: string;
  demos_today: number;
  demos_conducted: number;
  overdue_followups: number;
  /** Open ARR riding on this rep. */
  pipeline_value: number;
}

interface RepRow {
  user_id: number;
  name: string;
  leads_assigned: number;
  demos_scheduled: number;
  trials_active: number;
  quotations_sent: number;
  wins: number;
  losses: number;
  conversion_rate: number | null;
  average_cycle_time_days: number | null;
  overdue_followups: number;
  active_weighted_pipeline: number;
}

interface TopDealRow {
  id: number;
  company_name: string;
  stage: string;
  stage_label: string;
  value: number;
  probability: number;
  next_action: string | null;
  owner: string | null;
}

/**
 * One badge on a deal row, resolved through the specialty catalogue.
 *
 * Shared shape with the Deals list and Deal 360 — the tone is the category's
 * colour role, decided server-side, so the same specialty cannot be coloured
 * two ways across three pages.
 */
interface SpecialtyBadge {
  key: string;
  name: string;
  category: string | null;
  category_label: string | null;
  tone: string;
}

interface FacilityArchetype {
  archetype: string;
  label: string;
  site_count: number;
  is_multi_site: boolean;
}

/** Open pipeline, split by what the practice actually does. */
interface SpecialtyRevenueRow {
  key: string;
  label: string;
  tone: string;
  count: number;
  value: number;
  /** Share of the open pipeline, so a row reads without dividing in your head. */
  share: number;
}

/** A deal that has sat in one stage past the stale threshold. */
interface StalledRow {
  id: number;
  company_name: string;
  contact_name: string | null;
  stage: string;
  stage_label: string;
  stage_age_days: number;
  owner: string | null;
  value: number;
  specialties: SpecialtyBadge[];
  facility: FacilityArchetype | null;
}

interface StalledPayload {
  threshold_days: number;
  total: number;
  oldest: StalledRow[];
}

interface FocusItem {
  kind: string;
  title: string;
  reason: string;
  detail: string;
  lead_id: number | null;
}

interface TaskItem {
  id: number;
  title: string;
  type: string;
  due_label: string;
  is_overdue: boolean;
  is_due_today: boolean;
}

interface PersonalPayload {
  todays_focus?: { items: FocusItem[]; total: number; is_clear: boolean };
  tasks?: TaskItem[];
  unclaimed?: { leads: { id: number; company_name: string; contact_name: string; assigned_ago: string }[]; total: number };
  /*
   * `counts` used to be declared here. The server has no top-level `counts` in
   * this payload — the figures live at `workload.counts`, which My work reads
   * and this page does not — and nothing here ever read it. Type-only removal:
   * no prop changes hands.
   */
}

interface OverviewProps {
  scope: ScopePayload;
  period: PeriodPayload;
  kpis: KpisPayload;
  attention: AttentionPayload;
  personal: PersonalPayload;
  pipeline?: PipelinePayload;
  velocity?: VelocityPayload;
  forecast?: ForecastPayload;
  trials?: TrialsPayload;
  commercials?: CommercialsPayload;
  rep_triage?: RepTriageRow[] | null;
  top_deals?: TopDealRow[];
  specialty_revenue?: SpecialtyRevenueRow[];
  stalled?: StalledPayload;
}
// ── Colour system ──────────────────────────────────────────────────────

/*
 * One hue per CRM area, drawn from the product's own tone palette rather than
 * invented for this page. The hue is an identity, not a decoration: the same
 * colour marks pipeline wherever pipeline appears, so the eye learns the page
 * once. Status inside a card — good, warning, critical — is a separate scale
 * and never borrows an area hue, because a red card and a red number would
 * then mean two different things.
 */
const AREA = {
  attention: '#E8593C', // coral   — something is wrong
  personal: '#2563EB', // blue    — your own work
  pipeline: '#8B7FE8', // violet  — the deal ladder
  forecast: '#4A9DAB', // teal    — projected money
  trials: '#F5A623', // amber   — time-limited
  commercial: '#2FA96B', // green   — contracted money
  people: '#6B7488', // slate   — reporting on people
} as const;


const money = (n: number) => inr(n, { compact: true });

// ── Building blocks ────────────────────────────────────────────────────

/**
 * The headline card.
 *
 * Fixed minimum height with the figure pinned to the bottom, so a row of these
 * forms a baseline the eye can read across instead of a ragged edge. Frosted
 * in the area's hue — the tint is what separates "pipeline" from "trials" at a
 * glance, before either label is read.
 */
function StatCard({
  icon: Icon,
  label,
  value,
  hint,
  href,
  hue,
  spark,
  sparkVariant = 'bars',
  step = 0,
}: {
  icon: React.ComponentType<{ className?: string }>;
  label: string;
  value: React.ReactNode;
  hint?: string;
  href?: string;
  hue: string;
  spark?: number[];
  sparkVariant?: 'line' | 'bars';
  step?: number;
}) {
  return (
    <CrmFigureCard icon={Icon as never} label={label} value={value} hint={hint} href={href} hue={hue} spark={spark} sparkVariant={sparkVariant} step={step} />
  );
}

/** Each alarm keeps its own colour, so it is found again by colour tomorrow. */
const ALARM_TONE: Record<string, PosterTone> = {
  overdue_followups: 'coral',
  unassigned_leads: 'violet',
  stale_leads: 'amber',
  deals_missing_value: 'teal',
  demos_missing_link: 'blue',
  trials_expiring_48h: 'green',
};

const focusHref = (item: FocusItem) => (item.lead_id ? `/company/crm/leads/${item.lead_id}` : '/company/crm/my-workspace');

/**
 * Your own queue has a page: My work. Here it is one band, with the first thing
 * to do and how much follows it, so the company's figures are not pushed down
 * by a second copy of that page.
 */
function YourDay({ items, total, tasks }: { items: FocusItem[]; total: number; tasks: TaskItem[] }) {
  const first = items[0];
  const late = tasks.filter((task) => task.is_overdue).length;
  const rest = [
    total > 1 ? `${total - 1} more waiting on you` : null,
    tasks.length > 0 ? `${tasks.length} open ${tasks.length === 1 ? 'task' : 'tasks'}${late > 0 ? `, ${late} overdue` : ''}` : null,
  ].filter(Boolean).join(' · ');

  return (
    <section aria-label="Your day" className="flex min-w-0 flex-col gap-4 rounded-[28px] bg-white p-3 shadow-ovs-crmPanel sm:flex-row sm:items-center">
      <span className="crm-hero grid shrink-0 place-items-center rounded-[22px] px-6 py-4 text-center">
        <span className="text-[28px] font-light leading-none tracking-[-0.04em] tabular-nums">{total}</span>
        <span className="mt-1 text-[12px] font-semibold">in your day</span>
      </span>
      <div className="min-w-0 flex-1 px-2 sm:px-0">
        {first ? (
          <>
            <p className="text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">Do this first</p>
            <p className="mt-0.5 break-words text-[19px] font-light leading-[1.25] tracking-[-0.025em] text-ovs-crm-text-primary">{first.title}</p>
            <p className="mt-0.5 text-[12.5px] text-ovs-crm-text-secondary">{[first.reason, first.detail].filter(Boolean).join(' · ')}</p>
          </>
        ) : (
          <p className="text-[19px] font-light tracking-[-0.025em] text-ovs-crm-text-primary">Your queue is clear</p>
        )}
        {rest && <p className="mt-1 text-[12px] font-semibold text-ovs-crm-text-secondary">{rest}</p>}
      </div>
      <div className="flex shrink-0 flex-wrap gap-2 px-1 pb-1 sm:p-0 sm:pr-2">
        {first && (
          <CrmButton tone="primary" icon={ArrowRight} href={focusHref(first)}>
            Open it
          </CrmButton>
        )}
        <CrmButton href="/company/crm/my-workspace">My work</CrmButton>
      </div>
    </section>
  );
}

/** A card's own heading, with its way in at the right. */
function CardHeading({ title, hint, href, label }: { title: string; hint?: string; href?: string; label?: string }) {
  return (
    <div className="mb-4 flex items-start justify-between gap-3">
      <div className="min-w-0">
        <h3 className="text-[19px] font-light tracking-[-0.025em] text-ovs-crm-text-primary">{title}</h3>
        {hint && <p className="mt-0.5 text-[12px] leading-[17px] text-ovs-crm-text-secondary">{hint}</p>}
      </div>
      {href && <CrmOpenButton href={href} label={label ?? `Open ${title}`} className="!h-8 !w-8" />}
    </div>
  );
}

// ── Page ───────────────────────────────────────────────────────────────

export default function CrmOverview({
  scope,
  period,
  kpis,
  attention,
  personal,
  pipeline,
  velocity,
  forecast,
  trials,
  commercials,
  rep_triage,
  top_deals,
  specialty_revenue,
  stalled,
}: OverviewProps) {
  const focus = personal?.todays_focus;
  const myTasks = personal?.tasks ?? [];

  const attentionItems = (attention?.items ?? []).filter((item) => item.count > 0);

  /* The gradient card carries the worst one; the posters below carry the others, so no count is said twice. */
  const worst = attentionItems.find((item) => item.severity === 'high') ?? attentionItems[0];
  const otherAttention = attentionItems.filter((item) => item.key !== worst?.key);
  const closed = kpis.won_this_period + kpis.lost_this_period;
  const winRate = closed > 0 ? Math.round((kpis.won_this_period / closed) * 100) : null;
  const coverage =
    kpis.active_pipeline_value > 0
      ? Math.round((kpis.weighted_pipeline_value / kpis.active_pipeline_value) * 100)
      : null;

  /*
   * The stage shape, borrowed for the headline sparkline. It is the same data
   * the pipeline section charts in full — used here as a silhouette, so the
   * top card hints at the shape and the section below explains it.
   */
  const openStages = (pipeline?.stages ?? []).filter((s) => ! s.is_terminal);
  const stageSpark = openStages.map((s) => s.count);

  const setPeriod = (value: string) =>
    router.get(route('company.crm.overview'), { period: value }, { preserveState: true, preserveScroll: true });

  return (
    <CrmShell title="CRM overview">

      {/*
        * Tighter masthead on a phone. The shared `mb-7` plus `gap-y-6` spent
        * most of the first screen on whitespace before a single figure
        * appeared; overridden here rather than in CrmPageHead, which every
        * other page depends on.
        */}
      <CrmPageHead
        className="mb-4 gap-y-3 sm:mb-7 sm:gap-y-6"
        eyebrow="CRM"
        title="CRM overview"
        actions={
          <div className="flex items-center gap-1 rounded-full border border-ovs-crm-line bg-white p-1 shadow-ovs-crmPanel">
            {period.options.map((option) => (
              <button
                key={option.value}
                type="button"
                onClick={() => setPeriod(option.value)}
                aria-pressed={period.current === option.value}
                className={cn(
                  'rounded-full px-3.5 py-1.5 text-[12px] font-medium transition',
                  period.current === option.value
                    ? 'bg-ovs-crm-ink text-white shadow-ovs-crmInk'
                    : 'text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary'
                )}
              >
                {option.label}
              </button>
            ))}
          </div>
        }
      />

      <div className="space-y-4 pb-16">

        {/*
          * The headline band: the state of the business in one row, and beside
          * it the single most urgent thing, given the weight of a gradient
          * card. Emphasis only works while it is rare, so exactly one thing on
          * this page gets that treatment.
          */}
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
          {/*
            * Two across on a phone, not one.
            *
            * Stacked, four cards at 168px each pushed the funnel and everything
            * below it roughly three screens down — the page became a scroll
            * before it became a dashboard. Two-up with a tighter gutter fits
            * all four above the fold at 375px. The desktop layout is unchanged.
            */}
          <div className="grid grid-cols-2 gap-2 sm:gap-4 lg:col-span-8">
            <StatCard
              step={0}
              icon={IndianRupee}
              hue={AREA.pipeline}
              label="Open pipeline"
              value={kpis.active_pipeline_value > 0 ? money(kpis.active_pipeline_value) : '—'}
              hint={
                kpis.active_pipeline_valued_count < kpis.active_pipeline_count
                  ? `${kpis.active_pipeline_count} deals · ${kpis.active_pipeline_count - kpis.active_pipeline_valued_count} with no value set`
                  : `Across ${kpis.active_pipeline_count} deals`
              }
              href="/company/crm/deals"
              spark={stageSpark}
            />

            {/*
              * Demos today, as progress through the day rather than a count.
              *
              * "4 demos today" reads identically at nine in the morning and at
              * six in the evening. Conducted against scheduled says how much of
              * the day is left to run, which is the thing a sales manager is
              * actually asking. The weighted forecast this replaced still has
              * its own section below, where it has room to be explained.
              */}
            <StatCard
              step={1}
              icon={Video}
              hue={AREA.people}
              label="Demos today"
              value={
                kpis.demos_today > 0
                  ? `${kpis.demos_today_conducted}/${kpis.demos_today}`
                  : '—'
              }
              hint={
                kpis.demos_today === 0
                  ? 'Nothing booked for today'
                  : kpis.demos_today_missing_link > 0
                    ? `${kpis.demos_today_missing_link} with no way to join`
                    : `${kpis.demos_today - kpis.demos_today_conducted} still to run`
              }
              href="/company/crm/my-workspace"
            />

            <StatCard
              step={2}
              icon={CheckCircle2}
              hue={AREA.commercial}
              label="Won this period"
              value={kpis.won_this_period}
              hint={
                winRate != null
                  ? `${winRate}% win rate · ${kpis.lost_this_period} lost`
                  : 'Nothing closed yet this period'
              }
              href="/company/crm/deals?stage=won"
            />

            {/*
              * Active trials, split by whether anyone is using them.
              *
              * This replaced "new deals this period" — a vanity counter, in the
              * sense that it goes up whether or not anything good happens and
              * nobody does anything differently because of it. A trial nobody
              * has opened is the opposite: it is the most perishable thing in
              * the pipeline and the number moves only when somebody acts.
              */}
            <StatCard
              step={3}
              icon={Rocket}
              hue={AREA.trials}
              label="Active trials"
              value={kpis.active_trials > 0 ? `${kpis.trials_healthy}/${kpis.active_trials}` : '—'}
              hint={
                kpis.active_trials === 0
                  ? 'No evaluations running'
                  : kpis.trials_at_risk > 0
                    ? `${kpis.trials_healthy} healthy · ${kpis.trials_at_risk} at risk`
                    : `${kpis.trials_healthy} using it daily`
              }
              href="/company/crm/trials"
            />
          </div>

          <div className="lg:col-span-4">
            {worst ? (
              <CrmGradientCard
                eyebrow="Needs a person"
                headline={`${worst.count} `}
                /* "1 demos without a link" reads as a mistake. */
                emphasis={(worst.count === 1 ? worst.title.replace(/\b(follow-up|deal|demo|trial|quotation)s\b/i, '$1') : worst.title).toLowerCase()}
                href={worst.link}
                label="Open them"
                tone={worst.severity === 'high' ? 'urgent' : 'calm'}
                timestamp={worst.value > 0 ? `${money(worst.value)} affected` : undefined}
                className="h-full"
              />
            ) : (
              <CrmCard plain className="flex h-full flex-col justify-center !p-3">
                <CrmEmpty icon={CheckCircle2} hue={AREA.commercial} title="Nothing needs chasing" description="No overdue follow-ups, unowned deals or stalled work." />
              </CrmCard>
            )}
          </div>
        </div>

        {/*
          * What is wrong right now, one poster each. A card at zero is left out:
          * an empty queue is not information.
          */}
        {otherAttention.length > 0 && (
          <>
            <SectionTitle
              strong="Also"
              trail="needs a person"
              hint="Each card opens the deals behind it."
            />
            <ul className={posterColumns(otherAttention.length)}>
              {otherAttention.map((item, index) => (
                <li key={item.key} className="flex min-w-0 [&>a]:w-full">
                  <Poster
                    tone={ALARM_TONE[item.key] ?? POSTER_TONES[index % POSTER_TONES.length]}
                    label={item.title}
                    value={item.count}
                    title={item.value > 0 ? `${money(item.value)} affected` : item.description}
                    note={item.value > 0 ? item.description : undefined}
                    href={item.link}
                  />
                </li>
              ))}
            </ul>
          </>
        )}

        {/* Under the company's alarms and above the analysis, because analysis is not work. */}
        <YourDay items={focus && ! focus.is_clear ? focus.items : []} total={focus && ! focus.is_clear ? focus.total : 0} tasks={myTasks} />

        {/*
          * Everything below arrives after the first paint, in three parallel
          * groups, each with a loading state of its own.
          */}
        <Deferred
          data={['pipeline', 'velocity', 'forecast', 'specialty_revenue']}
          fallback={
            <div className="space-y-3 pt-4">
              <CrmSection title="Pipeline" icon={Briefcase} hue={AREA.pipeline}>
                <CrmDataState kind="loading" shape="cards" rows={4} />
              </CrmSection>
              <CrmSection title="Forecast" icon={TrendingUp} hue={AREA.forecast}>
                <CrmDataState kind="loading" shape="list" rows={4} />
              </CrmSection>
            </div>
          }
        >
          <div className="space-y-3">
            <SectionTitle
              lead="The"
              strong="pipeline"
              hint="Bar size is value, the circle is how many deals."
              action={<CrmOpenButton href="/company/crm/deals" label="Open deals" className="!h-8 !w-8" />}
            />
            <CrmCard plain>
              {openStages.filter((stage) => stage.count > 0).length === 0 ? (
                <CrmEmpty icon={Briefcase} title="No open deals" description="Stages appear here as deals move into them." />
              ) : (
                <>
                  <Skyline
                    points={openStages
                      .filter((stage) => stage.count > 0)
                      .map((stage) => ({
                        key: stage.key,
                        label: stage.label,
                        count: stage.count,
                        value: stage.value,
                        display: stage.value > 0 ? money(stage.value) : '—',
                        href: `/company/crm/deals?stage=${stage.key}`,
                      }))}
                  />

                  {/* Two diagnoses, as sentences: a percentage with no subject tells nobody what to do. */}
                  <div className="mt-4 flex flex-wrap gap-2.5">
                    {pipeline?.biggest_drop && (
                      <div className="min-w-0 flex-1 basis-[240px] rounded-[20px] px-4 py-3 text-white" style={{ background: 'linear-gradient(110deg, #BC2C44, #7E3292)' }}>
                        <p className="text-[12px]">Biggest drop · {pipeline.biggest_drop.reached} of {pipeline.biggest_drop.of} got through</p>
                        <p className="mt-0.5 text-[19px] font-light tracking-[-0.025em]">{pipeline.biggest_drop.from} → {pipeline.biggest_drop.to}</p>
                      </div>
                    )}
                    {velocity?.bottleneck_stage?.average_days != null && (
                      <div className="min-w-0 flex-1 basis-[240px] rounded-[20px] px-4 py-3 text-white" style={{ background: 'linear-gradient(110deg, #2858C4, #5436B0)' }}>
                        <p className="text-[12px]">Slowest stage · {velocity.bottleneck_stage.sample_size} deals</p>
                        <p className="mt-0.5 text-[19px] font-light tracking-[-0.025em]">
                          {velocity.bottleneck_stage.label} · {velocity.bottleneck_stage.average_days} days
                        </p>
                      </div>
                    )}
                  </div>
                </>
              )}
            </CrmCard>

            <div className="grid grid-cols-1 gap-3 lg:grid-cols-[360px_minmax(0,1fr)]">
              <CrmCard plain>
                <CardHeading title="Forecast" hint="Weighted by the probability on each deal" />
                {forecast && forecast.open_deal_count > 0 ? (
                  <>
                    <Gauge
                      share={coverage ?? 0}
                      value={money(kpis.weighted_pipeline_value)}
                      caption={coverage != null ? `${coverage}% of ${money(kpis.active_pipeline_value)} open` : undefined}
                    />
                    <ul className="mt-4 grid grid-cols-1 gap-2 sm:flex sm:flex-wrap sm:justify-center">
                      {forecast.by_stage
                        .filter((row) => row.weighted_value > 0)
                        .sort((a, b) => b.weighted_value - a.weighted_value)
                        .slice(0, 4)
                        .map((row) => (
                          <li key={row.stage} className="flex items-center gap-2 rounded-full bg-[#F3F4FA] px-3 py-2 text-[12px] text-ovs-crm-text-primary">
                            <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: toneHex(stageTone(row.stage)) }} aria-hidden="true" />
                            <span className="min-w-0 flex-1 truncate">{row.label}</span>
                            <b className="shrink-0 font-semibold tabular-nums">{money(row.weighted_value)}</b>
                          </li>
                        ))}
                    </ul>
                    {/* by_period groups on expected go-live date; naming the empty field says what to start filling in. */}
                    {forecast.by_period.length === 0 && (
                      <p className="mt-3 text-center text-[11.5px] leading-[16px] text-ovs-crm-text-secondary">
                        No deal has an expected go-live date, so this cannot yet be broken down by month.
                      </p>
                    )}
                  </>
                ) : (
                  <CrmEmpty compact icon={TrendingUp} title="Nothing to forecast" description="Open deals with a value appear here." />
                )}
              </CrmCard>

              {/* Each deal counts once, under its primary specialty, so the blocks add up to the pipeline. */}
              <CrmCard plain>
                <CardHeading title="Who is buying" hint="Open value by speciality — the bigger the block, the bigger the value" />
                {(specialty_revenue ?? []).length === 0 ? (
                  <CrmEmpty compact icon={Stethoscope} title="Nothing to split yet" description="Open deals with a value appear here, grouped by specialty." />
                ) : (
                  <Blocks
                    items={(specialty_revenue ?? []).map((row) => ({
                      key: row.key,
                      label: row.label,
                      value: row.value,
                      display: money(row.value),
                      hint: `${row.count} ${row.count === 1 ? 'deal' : 'deals'} · ${row.share}%`,
                    }))}
                  />
                )}
              </CrmCard>
            </div>
          </div>
        </Deferred>

        {/* Trials and quotations — the two stages with machinery of their own. */}
        <Deferred
          data={['trials', 'commercials']}
          fallback={
            <CrmSection title="Trials and quotes" icon={Rocket} hue={AREA.trials}>
              <CrmDataState kind="loading" shape="cards" rows={4} />
            </CrmSection>
          }
        >
          <div className="space-y-3">
            <SectionTitle strong="Trials" trail="and quotes" hint="What is running, quoted, blocked and signed" />
            {(() => {
              const posters: Array<{ key: string; tone: PosterTone; label: string; value: React.ReactNode; title: string; note?: string; href: string }> = [];

              if (trials && trials.running > 0) {
                posters.push({ key: 'running', tone: 'teal', label: 'Trials running', value: trials.running, title: trials.ending_soon > 0 ? `${trials.ending_soon} end within a week` : 'All with time left', href: '/company/crm/trials' });
              }
              if (trials && trials.undecided > 0) {
                posters.push({ key: 'undecided', tone: 'coral', label: 'Past their end date', value: trials.undecided, title: 'Nobody recorded a decision', href: '/company/crm/trials' });
              }
              if (trials && trials.decided_sample_size > 0) {
                posters.push({ key: 'converted', tone: 'green', label: 'Converted', value: `${trials.conversion_rate ?? 0}%`, title: `${trials.converted_this_period} of ${trials.decided_sample_size} decided`, href: '/company/crm/trials' });
              }
              if (commercials && commercials.open_count > 0) {
                posters.push({ key: 'open', tone: 'blue', label: 'On the table', value: money(commercials.open_value), title: `${commercials.open_count} open quotation${commercials.open_count === 1 ? '' : 's'}`, note: `${commercials.drafts} never sent`, href: '/company/crm/quotations' });
              }
              if (commercials && commercials.awaiting_approval > 0) {
                posters.push({ key: 'approval', tone: 'violet', label: 'Awaiting approval', value: commercials.awaiting_approval, title: commercials.approval_threshold_percent != null ? `Discounted past ${commercials.approval_threshold_percent}%` : 'Discounted past the limit', href: '/company/crm/quotations' });
              }
              if (commercials && commercials.expiring_soon > 0) {
                posters.push({ key: 'lapsing', tone: 'amber', label: 'Lapsing', value: commercials.expiring_soon, title: 'Within a week', href: '/company/crm/quotations' });
              }
              if (commercials && commercials.settled_count_this_period > 0) {
                posters.push({ key: 'settled', tone: 'green', label: 'Settled', value: money(commercials.settled_value_this_period), title: `${commercials.settled_count_this_period} invoiced this period`, href: '/company/crm/quotations' });
              }

              if (posters.length === 0) {
                return (
                  <CrmCard plain className="!p-3">
                    <CrmEmpty icon={Rocket} hue={AREA.trials} title="No trials or quotations open" description="A trial starts from a deal after the demo; a proposal is written once the plan is agreed." />
                  </CrmCard>
                );
              }

              return (
                <ul className={posterColumns(posters.length)}>
                  {posters.map(({ key, ...poster }) => (
                    <li key={key} className="flex min-w-0 [&>a]:w-full">
                      <Poster compact {...poster} />
                    </li>
                  ))}
                </ul>
              );
            })()}

            {/* Settlement is the end of the chain: quoted money is not money. */}
            {commercials && commercials.approved_count_this_period > 0 && commercials.settled_count_this_period === 0 && (
              <CrmNotice tone="warn" title="Approved, not collected">
                {commercials.approved_count_this_period} quotation
                {commercials.approved_count_this_period === 1 ? ' has' : 's have'} been approved this period
                and none has settled. A deal closes on payment, not on approval.
              </CrmNotice>
            )}
          </div>
        </Deferred>

        {/* The last wave: biggest deals, what went quiet, and — gated — each rep. */}
        <Deferred
          data={['top_deals', 'stalled', 'rep_triage']}
          fallback={
            <CrmSection title="Deals to watch" icon={Target} hue={AREA.forecast}>
              <CrmDataState kind="loading" shape="list" rows={4} />
            </CrmSection>
          }
        >
          <div className="space-y-3">
            {((top_deals ?? []).length > 0 || (stalled?.oldest ?? []).length > 0) && (
              <>
                <SectionTitle strong="Deals" trail="to watch" />
                <div className={cn('grid grid-cols-1 gap-3', (top_deals ?? []).length > 0 && (stalled?.oldest ?? []).length > 0 && 'lg:grid-cols-2')}>
                  {(top_deals ?? []).length > 0 && (
                    <CrmCard plain>
                      <CardHeading title="Biggest open deals" hint="Largest by expected annual value" href="/company/crm/deals" label="Open deals" />
                      <Podium
                        items={(top_deals ?? []).map((deal) => ({
                          key: deal.id,
                          name: deal.company_name,
                          display: money(deal.value),
                          hint: `${deal.probability}% likely`,
                          href: `/company/crm/leads/${deal.id}`,
                        }))}
                      />
                      {(top_deals ?? []).length > 3 && (
                        <ul className="mt-3 space-y-1.5">
                          {(top_deals ?? []).slice(3).map((deal) => (
                            <li key={deal.id}>
                              <CrmLine
                                hue={toneHex(stageTone(deal.stage))}
                                leading={<CrmAvatar name={deal.company_name} size="sm" />}
                                title={deal.company_name}
                                sub={`${deal.stage_label} · ${deal.next_action ?? deal.owner ?? 'No next action set'}`}
                                end={money(deal.value)}
                                endSub={`${deal.probability}% likely`}
                                href={`/company/crm/leads/${deal.id}`}
                              />
                            </li>
                          ))}
                        </ul>
                      )}
                    </CrmCard>
                  )}

                  {(stalled?.oldest ?? []).length > 0 && (
                    <CrmCard plain>
                      <CardHeading title="Going quiet" hint={`Days without a stage change, ${stalled?.threshold_days ?? 14} or more`} href="/company/crm/deals?stalled_only=1" label="Open all quiet deals" />
                      <ul className="grid grid-cols-3 gap-2 sm:gap-2.5">
                        {(stalled?.oldest ?? []).slice(0, 6).map((row) => (
                          <li key={row.id} className="min-w-0">
                            <DayRing
                              days={row.stage_age_days}
                              longest={Math.max(...(stalled?.oldest ?? []).map((item) => item.stage_age_days), 1)}
                              title={row.contact_name ?? row.company_name}
                              sub={row.stage_label}
                              href={`/company/crm/leads/${row.id}`}
                            />
                          </li>
                        ))}
                      </ul>
                    </CrmCard>
                  )}
                </div>
              </>
            )}

            {/*
              * Cross-rep numbers are the only thing here that shows one person's
              * work to another, so this stays the only gated section. Every
              * figure links to the rows behind it, filtered to that rep.
              */}
            {scope.can_view_team_performance && (rep_triage ?? []).length > 0 && (
              <>
                <SectionTitle lead="The" strong="team" hint="Who is behind, and on what. Most behind first." />
                <ul className="grid auto-rows-fr grid-cols-2 gap-2.5 sm:gap-3 md:grid-cols-3 xl:grid-cols-4">
                  {(rep_triage ?? []).map((rep) => {
                    const topValue = Math.max(...(rep_triage ?? []).map((row) => row.pipeline_value), 1);

                    return (
                      <li key={rep.user_id} className="flex min-w-0 flex-col items-center rounded-[24px] bg-white px-3 py-4 text-center shadow-ovs-crmPanel">
                        <CrmAvatar name={rep.name} size="lg" />
                        <p className="mt-2 w-full truncate text-[13px] font-semibold text-ovs-crm-text-primary">{rep.name}</p>

                        <Link href={`/company/crm/deals?assigned_user_id=${rep.user_id}&overdue_only=1`} className="mt-2 rounded-[14px] px-3 py-1 transition hover:bg-[#F6F7FC]">
                          <span className={cn('block text-[30px] font-light leading-none tracking-[-0.04em] tabular-nums', rep.overdue_followups > 0 ? 'text-[#C62F36]' : 'text-[#12805A]')}>
                            {rep.overdue_followups}
                          </span>
                          <span className="text-[11.5px] text-ovs-crm-text-secondary">overdue</span>
                        </Link>

                        <Link href={`/company/crm/deals?assigned_user_id=${rep.user_id}&stage=demo_scheduled`} className="mt-2 rounded-full bg-[#F3F4FA] px-3 py-1 text-[11.5px] text-ovs-crm-text-primary">
                          Demos today <b className="font-semibold tabular-nums">{rep.demos_today === 0 ? '—' : `${rep.demos_conducted}/${rep.demos_today}`}</b>
                        </Link>

                        <Link href={`/company/crm/deals?assigned_user_id=${rep.user_id}`} className="mt-3 block w-full">
                          <span className="block h-2 overflow-hidden rounded-full bg-[#EEF0F6]">
                            <span className="block h-full rounded-full bg-gradient-to-r from-[#9D8FF5] to-[#4F3FC4]" style={{ width: `${(rep.pipeline_value / topValue) * 100}%` }} />
                          </span>
                          <span className="mt-1.5 block text-[11.5px] text-ovs-crm-text-secondary">
                            <b className="font-semibold tabular-nums text-ovs-crm-text-primary">{rep.pipeline_value > 0 ? money(rep.pipeline_value) : '—'}</b> pipeline
                          </span>
                        </Link>
                      </li>
                    );
                  })}
                </ul>
              </>
            )}
          </div>
        </Deferred>

        {/*
          * The whole-page empty state. A brand-new CRM should read as an
          * invitation, not as a grid of noughts.
          */}
        {kpis.active_pipeline_count === 0 && attentionItems.length === 0 && (kpis.total_deal_count ?? 0) > 0 && (
          <CrmSection title="No open deals" icon={Briefcase} hue={AREA.pipeline}>
            <CrmEmpty
              icon={Briefcase}
              hue={AREA.pipeline}
              title="Every deal so far is closed"
              description="Nothing is in flight right now. New leads appear here as they arrive; closed deals are in the archive."
              action={
                <CrmButton tone="primary" icon={ArrowRight} href="/company/crm/deals?queue=archive">
                  Open the archive
                </CrmButton>
              }
            />
          </CrmSection>
        )}
        {kpis.active_pipeline_count === 0 && attentionItems.length === 0 && (kpis.total_deal_count ?? 0) === 0 && (
          <CrmSection title="Nothing in the pipeline yet" icon={Briefcase} hue={AREA.pipeline}>
            <CrmEmpty
              icon={Briefcase}
              hue={AREA.pipeline}
              title="Waiting for the first deal"
              description="Deals appear here as leads arrive and get worked. Everything on this page is derived from them."
              action={
                <CrmButton tone="primary" icon={ArrowRight} href="/company/crm/deals">
                  Go to deals
                </CrmButton>
              }
            />
          </CrmSection>
        )}

      </div>
    </CrmShell>
  );
}
