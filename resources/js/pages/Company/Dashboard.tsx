import React from 'react';
import { Link, router } from '@inertiajs/react';
import {
  AlertTriangle,
  ArrowUpRight,
  BarChart3,
  CalendarDays,
  CheckCircle2,
  FlaskConical,
  Handshake,
  LifeBuoy,
  Megaphone,
  Plus,
  Repeat,
  Target,
  TrendingUp,
  Trophy,
  Users,
  Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { moduleRail, moduleSettingsHref } from '@/ovs/layouts/sidebar-configs';
import {
  CompanyShell,
  CrmCard,
  CrmCardIcon,
  CrmSection,
  CrmTabs,
  CrmValue,
  CrmHairlineBar,
  CrmHalftone,
  CrmStatusPill,
  inr,
} from '@/pages/Company/design';

/**
 * The Company portal's home.
 *
 * It opens with a welcome that says what the day looks like, then answers four
 * questions in the order a person asks them: how is the business doing (the
 * figures), what needs me today (the queue and the agenda), where is the money
 * and the pipeline going, and how are customers and marketing holding up.
 *
 * Colour carries meaning here, the same way it does on the CRM overview: green
 * is money earned, blue is recurring revenue, violet is the deal ladder, amber
 * is anything on a clock, teal is projections, coral is something wrong.
 *
 * Every figure links to the page that holds the rows behind it, and a block the
 * signed-in person may not open is not sent, so it is never drawn.
 */

const HUE = {
  money: '#2FA96B',
  recurring: '#2563EB',
  pipeline: '#8B7FE8',
  clock: '#F5A623',
  forecast: '#4A9DAB',
  alert: '#E8593C',
  people: '#6B7488',
} as const;

interface Kpi {
  key: string;
  label: string;
  value: number;
  format: 'money' | 'number';
  change: number | null;
  caption: string;
  href: string;
}

interface QueueItem {
  key: string;
  title: string;
  count: number;
  value: number;
  severity: 'high' | 'medium' | 'low';
  description: string;
  href: string | null;
}

interface AgendaItem {
  id: string;
  kind: string;
  title: string;
  detail: string | null;
  at: string;
  href: string | null;
  done: boolean;
}

interface DashboardData {
  user: { name: string };
  period: { key: string; label: string; options: Array<{ value: string; label: string }> };
  kpis: Kpi[];
  queue: QueueItem[];
  agenda: AgendaItem[];
  funnel: Array<{ stage: string; count: number }>;
  finance: {
    months: Array<{ label: string; value: number }>;
    collected: number;
    spent: number;
    net: number;
    outstanding: number;
    ageing: Array<{ label: string; value: number }>;
    refunded: number;
  } | null;
  growth: {
    mrr: number;
    arr: number;
    arpu: number;
    growth_rate: number | null;
    history: Array<{ label: string; value: number }>;
    joined: number;
    left: number;
    renewed: number;
    unrecorded: number;
  } | null;
  operations: {
    support?: { open: number; opened: number; resolved: number; href: string };
    people?: { active: number; on_leave_today: number; leave_pending: number | null; href: string };
  } | null;
  targets: {
    month: string;
    has_targets: boolean;
    target_revenue: number;
    won_revenue: number;
    forecast_revenue: number;
    reps_on_track: number;
    reps_with_target: number;
    behind: Array<{ name: string; percent: number | null }>;
  } | null;
  customers: {
    accounts: number;
    renewals_due_30: number;
    renewals_due_value: number;
    renewals_overdue: number;
    at_risk: number;
    in_onboarding: number;
    href: string;
  } | null;
  marketing: {
    sent: number;
    replies: number;
    leads: number;
    waiting: number;
    number_warnings: Array<{ name: string; rating: string }>;
    href: string;
  } | null;
}

const KPI_STYLE: Record<string, { hue: string; icon: LucideIcon }> = {
  collected: { hue: HUE.money, icon: Wallet },
  mrr: { hue: HUE.recurring, icon: Repeat },
  pipeline: { hue: HUE.pipeline, icon: TrendingUp },
  won: { hue: HUE.clock, icon: Trophy },
  trials: { hue: HUE.forecast, icon: FlaskConical },
};

const SEVERITY_HUE = { high: HUE.alert, medium: HUE.clock, low: HUE.people } as const;
const SEVERITY_TONE = { high: 'bad', medium: 'warn', low: 'neutral' } as const;

const AGENDA_HUE: Record<string, string> = {
  demo: HUE.pipeline,
  follow_up: HUE.clock,
  task: HUE.recurring,
  trial: HUE.forecast,
  renewal: HUE.money,
};

const STAGE_HUES = ['#8B7FE8', '#6F8DEE', '#4A9DAB', '#3FB08A', '#2FA96B', '#1F8F5A'];

const greeting = (): string => {
  const hour = new Date().getHours();
  return hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
};

const formatValue = (kpi: Kpi): string =>
  kpi.format === 'money' ? inr(kpi.value, { compact: true }) : new Intl.NumberFormat('en-IN').format(kpi.value);

const time = (iso: string): string => new Date(iso).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' });

const money = (value: number): string => inr(value, { compact: true });

const sectionLink = 'text-[12px] font-medium text-ovs-crm-text-secondary underline-offset-2 hover:underline';

export default function Dashboard({ dashboard }: { dashboard: DashboardData }) {
  const { period, kpis, queue, agenda, funnel, finance, growth, operations, targets, customers, marketing } = dashboard;
  const firstName = dashboard.user.name.split(' ')[0];
  const bestMonth = Math.max(...(finance?.months.map((m) => m.value) ?? [0]), 1);
  const bestMrr = Math.max(...(growth?.history.map((m) => m.value) ?? [0]), 1);
  const topStage = Math.max(...funnel.map((s) => s.count), 1);
  const owed = Math.max(finance?.outstanding ?? 0, 1);
  const collectedKpi = kpis.find((kpi) => kpi.key === 'collected');
  const pipelineKpi = kpis.find((kpi) => kpi.key === 'pipeline');

  return (
    <CompanyShell title="Dashboard" rail={moduleRail('home')} settingsHref={moduleSettingsHref('home')}>
      {/* ═══ Welcome ════════════════════════════════════════════════════ */}
      <section
        className="crm-rise relative mb-4 overflow-hidden rounded-[28px] p-6 text-white sm:p-8"
        style={{ background: 'linear-gradient(125deg, #1E3A8A 0%, #2563EB 36%, #4A9DAB 70%, #6FCB9B 100%)' }}
        aria-label="Welcome"
      >
        <div
          aria-hidden="true"
          className="pointer-events-none absolute -right-16 -top-20 h-64 w-64 rounded-full bg-white/10 blur-2xl"
        />
        <div
          aria-hidden="true"
          className="pointer-events-none absolute -bottom-24 left-1/3 h-56 w-56 rounded-full bg-[#F5C64B]/20 blur-3xl"
        />
        <CrmHalftone className="opacity-40" />

        <div className="relative">
          <p className="text-[12px] font-medium uppercase tracking-[0.14em] text-white/70">
            {new Date().toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' })}
          </p>
          <h1 className="mt-2 text-[32px] font-light leading-[1.1] tracking-[-0.02em] sm:text-[44px]">
            {greeting()}, <span className="font-semibold">{firstName}</span> 👋
          </h1>
          <p className="mt-3 max-w-[60ch] text-[14px] leading-relaxed text-white/85 sm:text-[15px]">
            {queue.length > 0
              ? `${queue[0].count} ${queue[0].title.toLowerCase()}${queue[1] ? ` and ${queue[1].count} ${queue[1].title.toLowerCase()}` : ''} need${queue.length === 1 && queue[0].count === 1 ? 's' : ''} you first`
              : 'Nothing is waiting on you right now'}
            {agenda.length > 0 ? `, and ${agenda.length} ${agenda.length === 1 ? 'item is' : 'items are'} on today's agenda.` : ', and the agenda is clear.'}
          </p>

          <div className="mt-5 flex flex-wrap gap-2">
            {[
              collectedKpi && { label: 'Collected', value: formatValue(collectedKpi) },
              pipelineKpi && { label: 'Weighted pipeline', value: formatValue(pipelineKpi) },
              queue[0] && { label: queue[0].title, value: String(queue[0].count) },
            ]
              .filter(Boolean)
              .map((chip) => (
                <span
                  key={(chip as { label: string }).label}
                  className="inline-flex items-baseline gap-2 rounded-full bg-white/15 px-3.5 py-1.5 text-[12.5px] backdrop-blur-sm"
                >
                  <span className="text-white/70">{(chip as { label: string }).label}</span>
                  <span className="font-semibold tabular-nums">{(chip as { value: string }).value}</span>
                </span>
              ))}
          </div>

          <div className="mt-6 flex flex-wrap gap-2">
            {[
              { label: 'New deal', icon: Plus, href: route('company.crm.deals.index') },
              { label: 'Calendar', icon: CalendarDays, href: route('company.calendar') },
              { label: 'Reports', icon: BarChart3, href: route('company.reports.index') },
            ].map((action) => (
              <Link
                key={action.label}
                href={action.href}
                className="inline-flex min-h-10 items-center gap-2 rounded-full bg-white px-4 text-[13px] font-medium text-[#1E3A8A] transition-transform hover:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white/70"
              >
                <action.icon className="h-4 w-4" aria-hidden="true" />
                {action.label}
              </Link>
            ))}
          </div>
        </div>
      </section>

      <div className="mb-4 flex justify-start sm:justify-end">
        <CrmTabs
          tabs={period.options.map((option) => ({ key: option.value, label: option.label }))}
          value={period.key}
          onChange={(key) => router.get(route('company.dashboard'), { period: key }, { preserveScroll: true, preserveState: true })}
        />
      </div>

      {/* ═══ The figures ═══════════════════════════════════════════════ */}
      <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-5">
        {kpis.map((kpi, index) => {
          const style = KPI_STYLE[kpi.key] ?? { hue: HUE.people, icon: Handshake };

          return (
            <CrmCard key={kpi.key} step={index} frostHue={style.hue} className="!p-0">
              <Link
                href={kpi.href}
                className="block h-full rounded-[24px] p-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/20 sm:p-5"
              >
                <div className="flex items-center justify-between gap-2">
                  <CrmCardIcon icon={style.icon} hue={style.hue} />
                  {kpi.change !== null && (
                    <CrmStatusPill tone={kpi.change >= 0 ? 'good' : 'bad'}>
                      {kpi.change >= 0 ? '+' : ''}
                      {kpi.change}%
                    </CrmStatusPill>
                  )}
                </div>
                <p className="mt-4 text-[11px] font-bold uppercase tracking-[0.12em]" style={{ color: style.hue }}>
                  {kpi.label}
                </p>
                <div className="mt-1">
                  <CrmValue value={formatValue(kpi)} size="major" />
                </div>
                <p className="mt-1.5 text-[11.5px] text-ovs-crm-text-muted">{kpi.caption}</p>
              </Link>
            </CrmCard>
          );
        })}
      </div>

      {/* ═══ What needs a person ═══════════════════════════════════════ */}
      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        <CrmSection
          step={1}
          title="Needs you"
          description="Most urgent first. Each one opens the list behind it."
          className="lg:col-span-7"
        >
          {queue.length === 0 ? (
            <div className="flex flex-col items-center gap-2 py-10 text-center">
              <CrmCardIcon icon={CheckCircle2} hue={HUE.money} />
              <p className="text-[13px] font-medium text-ovs-crm-text-primary">All clear</p>
              <p className="text-[12.5px] text-ovs-crm-text-muted">Nothing is waiting on you.</p>
            </div>
          ) : (
            <ul className="divide-y divide-ovs-crm-border">
              {queue.map((item) => (
                <li key={item.key}>
                  <Link
                    href={item.href ?? '#'}
                    className="flex items-center gap-3 py-3 transition-colors hover:bg-ovs-crm-surface-inset focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/20 sm:-mx-2.5 sm:rounded-[14px] sm:px-2.5"
                  >
                    <CrmCardIcon icon={AlertTriangle} hue={SEVERITY_HUE[item.severity]} />
                    <span className="min-w-0 flex-1">
                      <span className="block truncate text-[13px] font-medium text-ovs-crm-text-primary">{item.title}</span>
                      <span className="block truncate text-[11.5px] text-ovs-crm-text-muted">
                        {item.description}
                        {item.value > 0 ? ` · ${money(item.value)}` : ''}
                      </span>
                    </span>
                    <CrmStatusPill tone={SEVERITY_TONE[item.severity]}>{item.count}</CrmStatusPill>
                    <ArrowUpRight className="h-4 w-4 shrink-0 text-ovs-crm-text-muted" aria-hidden="true" />
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </CrmSection>

        <CrmSection
          step={2}
          title="Today"
          description="Demos, follow-ups, trial endings and renewals."
          className="lg:col-span-5"
          actions={
            <Link href={route('company.calendar')} className={sectionLink}>
              Calendar
            </Link>
          }
        >
          {agenda.length === 0 ? (
            <div className="flex flex-col items-center gap-2 py-10 text-center">
              <CrmCardIcon icon={CalendarDays} hue={HUE.recurring} />
              <p className="text-[13px] text-ovs-crm-text-muted">Nothing is scheduled for today.</p>
            </div>
          ) : (
            <ul className="space-y-1">
              {agenda.map((item) => {
                const hue = AGENDA_HUE[item.kind] ?? HUE.people;

                return (
                  <li key={item.id}>
                    <Link
                      href={item.href ?? '#'}
                      className="flex items-center gap-3 rounded-[14px] px-2.5 py-2.5 hover:bg-ovs-crm-surface-inset focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/20"
                    >
                      <span className="h-9 w-1 shrink-0 rounded-full" style={{ backgroundColor: hue }} aria-hidden="true" />
                      <span className="w-16 shrink-0 text-[12px] tabular-nums text-ovs-crm-text-muted">{time(item.at)}</span>
                      <span className="min-w-0 flex-1">
                        <span
                          className={`block truncate text-[13px] ${item.done ? 'text-ovs-crm-text-muted line-through' : 'font-medium text-ovs-crm-text-primary'}`}
                        >
                          {item.title}
                        </span>
                        {item.detail && <span className="block truncate text-[11.5px] text-ovs-crm-text-muted">{item.detail}</span>}
                      </span>
                    </Link>
                  </li>
                );
              })}
            </ul>
          )}
        </CrmSection>
      </div>

      {/* ═══ Money and pipeline ════════════════════════════════════════ */}
      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        {finance && (
          <CrmCard step={3} frostHue={HUE.money} className="lg:col-span-7">
            <div className="mb-4 flex items-center justify-between gap-2">
              <div className="flex items-center gap-3">
                <CrmCardIcon icon={Wallet} hue={HUE.money} />
                <div>
                  <p className="text-[15px] font-semibold text-ovs-crm-text-primary">Money</p>
                  <p className="text-[11.5px] text-ovs-crm-text-muted">In, out and still owed · {period.label.toLowerCase()}</p>
                </div>
              </div>
              <Link href={route('company.reports.index')} className={sectionLink}>
                Reports
              </Link>
            </div>

            <dl className="mb-5 grid grid-cols-3 gap-3">
              {[
                { label: 'Collected', value: finance.collected, hue: HUE.money },
                { label: 'Spent', value: finance.spent, hue: HUE.clock },
                { label: 'Net', value: finance.net, hue: finance.net < 0 ? HUE.alert : HUE.recurring },
              ].map((item) => (
                <div key={item.label} className="rounded-[16px] bg-white/70 px-3 py-2.5">
                  <dt className="text-[11px] font-bold uppercase tracking-[0.12em]" style={{ color: item.hue }}>
                    {item.label}
                  </dt>
                  <dd className="mt-1 text-[20px] font-medium tabular-nums text-ovs-crm-text-primary">{money(item.value)}</dd>
                </div>
              ))}
            </dl>

            <p className="mb-2 text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">Collected, last six months</p>
            <div className="flex h-36 items-end gap-2 sm:gap-4" role="img" aria-label="Money collected in each of the last six months">
              {finance.months.map((month) => (
                <div key={month.label} className="flex min-w-0 flex-1 flex-col items-center gap-2">
                  <span className="text-[11px] tabular-nums text-ovs-crm-text-muted">{month.value > 0 ? money(month.value) : '—'}</span>
                  <div
                    className="w-full rounded-t-[10px]"
                    style={{
                      height: `${Math.max((month.value / bestMonth) * 70, month.value > 0 ? 4 : 1)}px`,
                      background: 'linear-gradient(to top, #2FA96B, #7FD6A9)',
                    }}
                  />
                  <span className="text-[11.5px] text-ovs-crm-text-secondary">{month.label}</span>
                </div>
              ))}
            </div>

            <div className="mt-6 border-t border-ovs-crm-border pt-4">
              <div className="mb-2 flex items-baseline justify-between gap-2">
                <p className="text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">Still owed</p>
                <Link href={route('company.finance.invoices.index')} className="text-[13px] font-medium tabular-nums text-ovs-crm-text-primary hover:underline">
                  {money(finance.outstanding)}
                </Link>
              </div>
              <ul className="space-y-2.5">
                {finance.ageing.map((bucket, index) => (
                  <li key={bucket.label}>
                    <div className="mb-1 flex justify-between text-[12px]">
                      <span className="text-ovs-crm-text-secondary">{bucket.label}</span>
                      <span className="tabular-nums text-ovs-crm-text-primary">{money(bucket.value)}</span>
                    </div>
                    <CrmHairlineBar value={bucket.value} max={owed} color={['#2FA96B', '#F5A623', '#E8593C'][index]} />
                  </li>
                ))}
              </ul>
            </div>
          </CrmCard>
        )}

        <CrmCard step={4} frostHue={HUE.pipeline} className={finance ? 'lg:col-span-5' : 'lg:col-span-12'}>
          <div className="mb-4 flex items-center justify-between gap-2">
            <div className="flex items-center gap-3">
              <CrmCardIcon icon={TrendingUp} hue={HUE.pipeline} />
              <div>
                <p className="text-[15px] font-semibold text-ovs-crm-text-primary">Pipeline</p>
                <p className="text-[11.5px] text-ovs-crm-text-muted">Deals that have reached each stage.</p>
              </div>
            </div>
            <Link href={route('company.crm.deals.index')} className={sectionLink}>
              All deals
            </Link>
          </div>
          <ul className="space-y-3.5">
            {funnel.map((stage, index) => (
              <li key={stage.stage}>
                <div className="mb-1 flex items-baseline justify-between text-[12.5px]">
                  <span className="text-ovs-crm-text-secondary">{stage.stage}</span>
                  <span className="font-medium tabular-nums text-ovs-crm-text-primary">{stage.count}</span>
                </div>
                <CrmHairlineBar value={stage.count} max={topStage} color={STAGE_HUES[index % STAGE_HUES.length]} />
              </li>
            ))}
          </ul>
        </CrmCard>
      </div>

      {/* ═══ Growth and operations ═════════════════════════════════════ */}
      {(growth || operations) && (
        <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
          {growth && (
            <CrmCard step={5} frostHue={HUE.recurring} className={operations ? 'lg:col-span-7' : 'lg:col-span-12'}>
              <div className="mb-4 flex items-center justify-between gap-2">
                <div className="flex items-center gap-3">
                  <CrmCardIcon icon={Repeat} hue={HUE.recurring} />
                  <div>
                    <p className="text-[15px] font-semibold text-ovs-crm-text-primary">Growth</p>
                    <p className="text-[11.5px] text-ovs-crm-text-muted">Recurring revenue, and who joined and left.</p>
                  </div>
                </div>
                <Link href={route('company.customer-success.subscriptions.index')} className={sectionLink}>
                  Subscriptions
                </Link>
              </div>

              <div className="mb-1 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <CrmValue value={money(growth.mrr)} unit="a month" size="major" />
                {growth.growth_rate !== null && (
                  <CrmStatusPill tone={growth.growth_rate >= 0 ? 'good' : 'bad'}>
                    {growth.growth_rate >= 0 ? '+' : ''}
                    {growth.growth_rate}% on last month
                  </CrmStatusPill>
                )}
              </div>
              <p className="mb-4 text-[11.5px] text-ovs-crm-text-muted">
                {money(growth.arr)} a year · {money(growth.arpu)} per customer a month
                {growth.unrecorded > 0 ? ` · ${growth.unrecorded} subscriptions have no price recorded` : ''}
              </p>

              {growth.history.length >= 2 ? (
                <div className="mb-4 flex h-24 items-end gap-2 sm:gap-4" role="img" aria-label="Monthly recurring revenue by month">
                  {growth.history.map((month) => (
                    <div key={month.label} className="flex min-w-0 flex-1 flex-col items-center gap-1.5">
                      <div
                        className="w-full rounded-t-[8px]"
                        style={{
                          height: `${Math.max((month.value / bestMrr) * 64, 3)}px`,
                          background: 'linear-gradient(to top, #2563EB, #8DB1F7)',
                        }}
                      />
                      <span className="text-[11px] text-ovs-crm-text-muted">{month.label}</span>
                    </div>
                  ))}
                </div>
              ) : (
                <p className="mb-4 rounded-[12px] bg-white/70 px-3 py-2 text-[12px] text-ovs-crm-text-muted">
                  The month-by-month trend appears once two months have been recorded.
                </p>
              )}

              <dl className="grid grid-cols-3 gap-3 border-t border-ovs-crm-border pt-4">
                {[
                  { label: 'Joined', value: growth.joined, hue: HUE.money },
                  { label: 'Renewed', value: growth.renewed, hue: HUE.recurring },
                  { label: 'Left', value: growth.left, hue: HUE.alert },
                ].map((item) => (
                  <div key={item.label} className="rounded-[16px] bg-white/70 px-3 py-2.5">
                    <dt className="text-[11px] font-bold uppercase tracking-[0.12em]" style={{ color: item.hue }}>
                      {item.label}
                    </dt>
                    <dd className="mt-1 text-[20px] font-medium tabular-nums text-ovs-crm-text-primary">{item.value}</dd>
                  </div>
                ))}
              </dl>
            </CrmCard>
          )}

          {operations && (
            <CrmCard step={6} frostHue={HUE.people} className={growth ? 'lg:col-span-5' : 'lg:col-span-12'}>
              <div className="mb-4 flex items-center gap-3">
                <CrmCardIcon icon={Users} hue={HUE.people} />
                <div>
                  <p className="text-[15px] font-semibold text-ovs-crm-text-primary">Operations</p>
                  <p className="text-[11.5px] text-ovs-crm-text-muted">Support and the team.</p>
                </div>
              </div>
              <ul className="space-y-3">
                {operations.support && (
                  <li>
                    <Link
                      href={operations.support.href}
                      className="flex items-center gap-3 rounded-[16px] bg-white/70 p-3 hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/20"
                    >
                      <CrmCardIcon icon={LifeBuoy} hue={operations.support.open > 0 ? HUE.clock : HUE.money} />
                      <span className="min-w-0 flex-1">
                        <span className="block text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">Support</span>
                        <span className="block text-[13px] text-ovs-crm-text-primary">
                          <span className="text-[20px] font-medium tabular-nums">{operations.support.open}</span> open
                        </span>
                        <span className="block text-[11.5px] text-ovs-crm-text-muted">
                          {operations.support.opened} opened · {operations.support.resolved} resolved in {period.label.toLowerCase()}
                        </span>
                      </span>
                    </Link>
                  </li>
                )}
                {operations.people && (
                  <li>
                    <Link
                      href={operations.people.href}
                      className="flex items-center gap-3 rounded-[16px] bg-white/70 p-3 hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/20"
                    >
                      <CrmCardIcon icon={Users} hue={HUE.recurring} />
                      <span className="min-w-0 flex-1">
                        <span className="block text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">Team</span>
                        <span className="block text-[13px] text-ovs-crm-text-primary">
                          <span className="text-[20px] font-medium tabular-nums">{operations.people.active}</span> active
                        </span>
                        <span className="block text-[11.5px] text-ovs-crm-text-muted">
                          {operations.people.on_leave_today} on leave today
                          {operations.people.leave_pending !== null ? ` · ${operations.people.leave_pending} requests waiting` : ''}
                        </span>
                      </span>
                    </Link>
                  </li>
                )}
              </ul>
            </CrmCard>
          )}
        </div>
      )}

      {/* ═══ Targets, customers, marketing ═════════════════════════════ */}
      {(targets || customers || marketing) && (
        <div className="mb-4 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {targets && (
            <CrmCard step={7} frostHue={HUE.clock}>
              <div className="mb-3 flex items-center justify-between gap-2">
                <div className="flex items-center gap-3">
                  <CrmCardIcon icon={Target} hue={HUE.clock} />
                  <p className="text-[14px] font-semibold text-ovs-crm-text-primary">Targets · {targets.month}</p>
                </div>
                <Link href={route('company.crm.targets.index')} className={sectionLink}>
                  Open
                </Link>
              </div>
              {targets.has_targets ? (
                <>
                  <CrmValue
                    value={`${targets.target_revenue > 0 ? Math.round((targets.won_revenue / targets.target_revenue) * 100) : 0}%`}
                    size="major"
                  />
                  <p className="mt-1 text-[11.5px] text-ovs-crm-text-muted">
                    {money(targets.won_revenue)} of {money(targets.target_revenue)} · forecast {money(targets.forecast_revenue)}
                  </p>
                  <CrmHairlineBar
                    className="mt-3"
                    value={Math.min(targets.won_revenue, targets.target_revenue)}
                    max={Math.max(targets.target_revenue, 1)}
                    color={HUE.clock}
                  />
                  <p className="mt-3 text-[12px] text-ovs-crm-text-secondary">
                    {targets.reps_on_track} of {targets.reps_with_target} reps on track
                  </p>
                  {targets.behind.length > 0 && (
                    <ul className="mt-2 space-y-1 text-[12px] text-ovs-crm-text-muted">
                      {targets.behind.map((rep) => (
                        <li key={rep.name} className="flex justify-between gap-3">
                          <span className="truncate">{rep.name}</span>
                          <span className="tabular-nums text-ovs-semantic-danger">{rep.percent ?? 0}%</span>
                        </li>
                      ))}
                    </ul>
                  )}
                </>
              ) : (
                <p className="text-[13px] text-ovs-crm-text-muted">No targets are set for this month yet.</p>
              )}
            </CrmCard>
          )}

          {customers && (
            <CrmCard step={8} frostHue={HUE.forecast}>
              <div className="mb-3 flex items-center justify-between gap-2">
                <div className="flex items-center gap-3">
                  <CrmCardIcon icon={Handshake} hue={HUE.forecast} />
                  <p className="text-[14px] font-semibold text-ovs-crm-text-primary">Customers</p>
                </div>
                <Link href={customers.href} className={sectionLink}>
                  Open
                </Link>
              </div>
              <CrmValue value={customers.accounts} size="major" />
              <dl className="mt-3 space-y-2 text-[12.5px]">
                {[
                  { label: 'Renewals in 30 days', value: `${customers.renewals_due_30} · ${money(customers.renewals_due_value)}/mo` },
                  { label: 'Renewals overdue', value: customers.renewals_overdue, warn: customers.renewals_overdue > 0 },
                  { label: 'At risk of leaving', value: customers.at_risk, warn: customers.at_risk > 0 },
                  { label: 'Still being set up', value: customers.in_onboarding },
                ].map((row) => (
                  <div key={row.label} className="flex items-center justify-between gap-3">
                    <dt className="text-ovs-crm-text-muted">{row.label}</dt>
                    <dd className={`tabular-nums ${row.warn ? 'font-semibold text-ovs-semantic-danger' : 'text-ovs-crm-text-primary'}`}>{row.value}</dd>
                  </div>
                ))}
              </dl>
            </CrmCard>
          )}

          {marketing && (
            <CrmCard step={9} frostHue={HUE.alert}>
              <div className="mb-3 flex items-center justify-between gap-2">
                <div className="flex items-center gap-3">
                  <CrmCardIcon icon={Megaphone} hue={HUE.alert} />
                  <p className="text-[14px] font-semibold text-ovs-crm-text-primary">Marketing · {period.label.toLowerCase()}</p>
                </div>
                <Link href={marketing.href} className={sectionLink}>
                  Open
                </Link>
              </div>
              <CrmValue value={marketing.leads} unit={marketing.leads === 1 ? 'lead' : 'leads'} size="major" />
              <dl className="mt-3 space-y-2 text-[12.5px]">
                {[
                  { label: 'Messages sent', value: marketing.sent },
                  { label: 'Replies received', value: marketing.replies },
                  { label: 'Waiting on a reply', value: marketing.waiting, warn: marketing.waiting > 0 },
                ].map((row) => (
                  <div key={row.label} className="flex items-center justify-between gap-3">
                    <dt className="text-ovs-crm-text-muted">{row.label}</dt>
                    <dd className={`tabular-nums ${row.warn ? 'font-semibold text-ovs-semantic-danger' : 'text-ovs-crm-text-primary'}`}>{row.value}</dd>
                  </div>
                ))}
              </dl>
              {marketing.number_warnings.length > 0 && (
                <p className="mt-3 rounded-[12px] bg-white/70 px-3 py-2 text-[12px] text-ovs-crm-text-secondary">
                  {marketing.number_warnings.map((w) => `${w.name} is rated ${w.rating.toLowerCase()}`).join(' · ')}
                </p>
              )}
            </CrmCard>
          )}
        </div>
      )}
    </CompanyShell>
  );
}
