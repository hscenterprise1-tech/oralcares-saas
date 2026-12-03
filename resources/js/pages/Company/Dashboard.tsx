import React from 'react';
import { Link, router } from '@inertiajs/react';
import { CheckCircle2, IndianRupee, PiggyBank, Repeat, Wallet } from 'lucide-react';
import {
  CompanyShell,
  CrmBars,
  CrmCard,
  CrmEmpty,
  CrmFigureCard,
  CrmOpenButton,
  CrmProgress,
  CrmTabs,
  Poster,
  POSTER_TONES,
  posterColumns,
  SectionTitle,
  inkOf,
  inr,
  washStyle,
} from '@/pages/Company/design';

/**
 * The dashboard of the person who runs the company.
 *
 * Four questions, in the order they are asked: what is the money doing, what
 * needs my decision, are customers staying, and is sales and the team on track.
 * Day-to-day lists — a rep's agenda, the funnel stage by stage, message counts —
 * live on their own pages and are not repeated here. A block the reader may not
 * open is not sent, so it is never drawn.
 */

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

interface DashboardData {
  user: { name: string };
  period: { key: string; label: string; options: Array<{ value: string; label: string }> };
  kpis: Kpi[];
  queue: QueueItem[];
  finance: { months: Array<{ label: string; value: number }>; collected: number; spent: number; net: number } | null;
  growth: { mrr: number; arr: number; joined: number; left: number; renewed: number } | null;
  collections: { count: number; amount: number; late: number; late_amount: number } | null;
  sales: { new_leads: number; won: number; won_value: number; marketing_leads: number };
  customers: { accounts: number; renewals_due_30: number; renewals_due_value: number; may_leave: number; in_onboarding: number } | null;
  operations: {
    support?: { open: number; opened: number; resolved: number; href: string };
    people?: { active: number; on_leave_today: number; leave_pending: number | null; href: string };
  } | null;
  pulse: { verdict: string; tone: 'good' | 'watch' | 'bad'; departments: Array<{ key: string; name: string; figure: string; caption: string; tone: 'good' | 'watch' | 'bad'; note: string; href: string }> };
  targets: { month: string; has_targets: boolean; target_revenue: number; won_revenue: number; reps_on_track: number; reps_with_target: number } | null;
}

const TONE = { good: '#2FA96B', watch: '#E8912D', bad: '#E8593C' } as const;

const HUE = { money: '#2FA96B', recurring: '#2563EB', owed: '#E8912D', profit: '#7C6FE0', people: '#3E93A3', alert: '#E8593C' } as const;

const greeting = (): string => {
  const hour = new Date().getHours();

  return hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
};

const money = (value: number): string => inr(value, { compact: true });

const count = (value: number): string => new Intl.NumberFormat('en-IN').format(value);

export default function Dashboard({ dashboard }: { dashboard: DashboardData }) {
  const { period, kpis, queue, finance, growth, collections, sales, customers, operations, targets, pulse } = dashboard;
  const firstName = dashboard.user.name.split(' ')[0];
  const pipeline = kpis.find((kpi) => kpi.key === 'pipeline');
  const trials = kpis.find((kpi) => kpi.key === 'trials');
  const collected = kpis.find((kpi) => kpi.key === 'collected');
  /* Matters to look at, not rows behind them: 27 late follow-ups are one thing to raise. */
  const waiting = queue.length;

  return (
    /* No rail here: it listed each module's overview, which the header menu already does. */
    <CompanyShell title="Dashboard" rail={[]}>
      <section className="crm-hero crm-rise mb-3.5 rounded-[26px] p-5 sm:p-7" aria-label="Welcome">
        <div className="[text-shadow:0_1px_10px_rgba(25,12,60,.3)]">
          <p className="inline-block rounded-full bg-black/20 px-3 py-1.5 text-[11.5px] font-semibold backdrop-blur [text-shadow:none]">
            {new Date().toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' })}
          </p>
          <h1 className="mt-3 break-words text-[32px] font-light leading-[1.1] tracking-[-0.045em] sm:text-[50px]">
            {greeting()}, {firstName}
          </h1>
          <p className="mt-2 max-w-[60ch] text-[14px] leading-relaxed sm:text-[15px]">
            {waiting === 0 ? 'Nothing is waiting on you right now.' : `${count(waiting)} ${waiting === 1 ? 'thing needs' : 'things need'} your attention today.`}
          </p>
        </div>
      </section>

      <div className="space-y-3.5 pb-12">
        {/* ═══ The whole company, at a glance ═══════════════════════════ */}
        <section aria-label="Company at a glance">
          <div className="mb-2.5 flex items-center gap-2.5">
            <span className="h-3 w-3 shrink-0 rounded-full" style={{ background: TONE[pulse.tone] }} aria-hidden="true" />
            <h2 className="text-[20px] font-semibold tracking-[-0.02em] text-ovs-crm-text-primary">{pulse.verdict}</h2>
          </div>
          <ul className="grid grid-cols-2 gap-2.5 sm:gap-3.5 lg:grid-cols-3 xl:grid-cols-6">
            {pulse.departments.map((department) => (
              <li key={department.key} className="flex min-w-0">
                <Link href={department.href} className="crm-lift flex w-full min-w-0 flex-col rounded-[22px] p-4" style={washStyle(TONE[department.tone], 12)}>
                  <span className="flex items-center justify-between gap-2">
                    <span className="truncate text-[13px] font-semibold" style={{ color: inkOf(TONE[department.tone]) }}>{department.name}</span>
                    <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: TONE[department.tone] }} aria-hidden="true" />
                  </span>
                  <span className="mt-2 truncate text-[30px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">{department.figure}</span>
                  <span className="mt-1 truncate text-[11.5px] text-ovs-crm-text-secondary">{department.caption}</span>
                  <span className="mt-auto line-clamp-2 min-h-[32px] pt-2 text-[12px] font-medium leading-[16px]" style={{ color: inkOf(TONE[department.tone]) }}>{department.note}</span>
                </Link>
              </li>
            ))}
          </ul>
        </section>

        <div className="flex justify-start sm:justify-end">
          <CrmTabs
            tabs={period.options.map((option) => ({ key: option.value, label: option.label }))}
            value={period.key}
            onChange={(key) => router.get(route('company.dashboard'), { period: key }, { preserveScroll: true, preserveState: true })}
          />
        </div>

        {/* ═══ Money ═════════════════════════════════════════════════════ */}
        <div className="grid grid-cols-2 gap-2.5 sm:gap-3.5 lg:grid-cols-4">
          {growth && <CrmFigureCard icon={Repeat} label="Monthly revenue" value={money(growth.mrr)} hint={`${money(growth.arr)} a year`} href="/company/finance/revenue" hue={HUE.recurring} />}
          {finance && (
            <CrmFigureCard
              icon={IndianRupee}
              label={`Collected ${period.label.toLowerCase()}`}
              value={money(finance.collected)}
              hint={collected?.change !== null && collected?.change !== undefined ? `${collected.change >= 0 ? '+' : ''}${collected.change}% on the period before` : 'Nothing in the period before'}
              href="/company/finance/payments?view=received"
              hue={HUE.money}
            />
          )}
          {collections && (
            <CrmFigureCard
              icon={Wallet}
              label="To collect"
              value={money(collections.amount)}
              hint={collections.late > 0 ? `${money(collections.late_amount)} past its date` : `${collections.count} ${collections.count === 1 ? 'bill' : 'bills'}, none late`}
              href="/company/finance/payments?view=due"
              hue={collections.late > 0 ? HUE.alert : HUE.owed}
            />
          )}
          {finance && <CrmFigureCard icon={PiggyBank} label={`Profit ${period.label.toLowerCase()}`} value={money(finance.net)} hint={`After ${money(finance.spent)} of expenses`} href="/company/finance" hue={finance.net < 0 ? HUE.alert : HUE.profit} />}
        </div>

        {/* ═══ Decisions ═════════════════════════════════════════════════ */}
        <SectionTitle strong="Needs you" hint={queue.length > 0 ? 'Most urgent first. Each card opens the list behind it.' : undefined} />
        {queue.length === 0 ? (
          <CrmCard plain className="!p-3">
            <CrmEmpty icon={CheckCircle2} hue={HUE.money} title="All clear" description="Nothing is waiting on you." />
          </CrmCard>
        ) : (
          <ul className={posterColumns(queue.length)}>
            {queue.map((item, index) => (
              <li key={item.key} className="flex min-w-0 [&>a]:w-full">
                <Poster
                  tone={POSTER_TONES[index % POSTER_TONES.length]}
                  label={item.title}
                  value={item.count}
                  title={item.value > 0 ? money(item.value) : item.description}
                  note={item.value > 0 ? item.description : undefined}
                  href={item.href ?? route('company.dashboard')}
                />
              </li>
            ))}
          </ul>
        )}

        {/* ═══ Money over time and customers ════════════════════════════ */}
        {(finance || customers) && (
          <div className="grid grid-cols-1 gap-3.5 lg:grid-cols-2">
            {finance && (
              <Panel title="Collected, last 6 months" href="/company/finance">
                <div className="mt-auto pt-4">
                  <CrmBars data={finance.months} hue={HUE.money} height={150} format={money} />
                </div>
              </Panel>
            )}
            {customers && (
              <Panel title="Customers" href="/company/customer-success">
                <div className="mt-3 grid auto-rows-fr grid-cols-2 gap-2.5 sm:grid-cols-3">
                  <Tile label="Paying" value={count(customers.accounts)} href="/company/customer-success/customers" hue={HUE.recurring} />
                  <Tile label="Joined" value={count(growth?.joined ?? 0)} href="/company/customer-success/customers" hue={HUE.money} hint={period.label.toLowerCase()} />
                  <Tile label="Left" value={count(growth?.left ?? 0)} href="/company/customer-success/renewals" hue={HUE.alert} hint={period.label.toLowerCase()} />
                  <Tile label="Ending in 30 days" value={count(customers.renewals_due_30)} href="/company/customer-success/renewals?horizon=0-30" hue={HUE.owed} hint={customers.renewals_due_value > 0 ? `${money(customers.renewals_due_value)} a month` : undefined} />
                  <Tile label="May leave" value={count(customers.may_leave)} href="/company/customer-success/customers?view=lane_rescue" hue={HUE.alert} />
                  <Tile label="Setting up" value={count(customers.in_onboarding)} href="/company/customer-success/setup" hue={HUE.profit} />
                </div>
              </Panel>
            )}
          </div>
        )}

        {/* ═══ Sales and the team ═══════════════════════════════════════ */}
        <div className="grid grid-cols-1 gap-3.5 lg:grid-cols-2">
          <Panel title="Sales" href="/company/crm/overview">
            <div className="mt-3 grid auto-rows-fr grid-cols-2 gap-2.5 sm:grid-cols-3">
              <Tile label="New leads" value={count(sales.new_leads)} href="/company/crm/deals" hue={HUE.recurring} hint={sales.marketing_leads > 0 ? `${sales.marketing_leads} from marketing` : period.label.toLowerCase()} />
              <Tile label="Deals won" value={count(sales.won)} href="/company/crm/deals" hue={HUE.money} hint={sales.won_value > 0 ? `${money(sales.won_value)} a year` : period.label.toLowerCase()} />
              <Tile label="Open pipeline" value={money(pipeline?.value ?? 0)} href="/company/crm/deals" hue={HUE.profit} hint="weighted" />
              {trials && <Tile label="Trials running" value={count(trials.value)} href="/company/crm/trials" hue={HUE.people} />}
            </div>
            {targets?.has_targets && (
              <div className="mt-auto pt-4">
                <CrmProgress
                  label={`${targets.month} target`}
                  hint={`${targets.reps_on_track} of ${targets.reps_with_target} people on track`}
                  value={targets.won_revenue}
                  max={Math.max(targets.target_revenue, 1)}
                  display={`${money(targets.won_revenue)} of ${money(targets.target_revenue)}`}
                  hue={HUE.money}
                />
              </div>
            )}
          </Panel>

          {operations && (
            <Panel title="Team and support" href={operations.people?.href ?? operations.support?.href ?? '/company/support'}>
              <div className="mt-3 grid auto-rows-fr grid-cols-2 gap-2.5 sm:grid-cols-3">
                {operations.people && (
                  <>
                    <Tile label="People working" value={count(operations.people.active)} href="/company/people/employees" hue={HUE.recurring} />
                    <Tile label="On leave today" value={count(operations.people.on_leave_today)} href="/company/people/leave" hue={HUE.owed} />
                  </>
                )}
                {operations.support && (
                  <>
                    <Tile label="Open tickets" value={count(operations.support.open)} href="/company/support" hue={HUE.alert} hint={`${operations.support.opened} new ${period.label.toLowerCase()}`} />
                    <Tile label="Tickets solved" value={count(operations.support.resolved)} href="/company/support" hue={HUE.money} hint={period.label.toLowerCase()} />
                  </>
                )}
              </div>
            </Panel>
          )}
        </div>
      </div>
    </CompanyShell>
  );
}

/** One of the paired cards: a title that opens its module, and what it holds. */
function Panel({ title, href, children }: { title: string; href: string; children: React.ReactNode }) {
  return (
    <CrmCard plain className="flex h-full min-w-0 flex-col !p-4 sm:!p-5">
      <div className="flex items-center justify-between gap-3">
        <h2 className="min-w-0 truncate text-[17px] font-semibold tracking-[-0.02em] text-ovs-crm-text-primary">{title}</h2>
        <CrmOpenButton href={href} label={`Open ${title.toLowerCase()}`} className="!h-8 !w-8" />
      </div>
      {children}
    </CrmCard>
  );
}

/** A figure that opens the list behind it; every tile in a card is the same size. */
function Tile({ label, value, href, hue, hint }: { label: string; value: string; href: string; hue: string; hint?: string }) {
  return (
    <Link href={href} className="crm-lift flex min-w-0 flex-col rounded-[18px] p-3" style={washStyle(hue, 12)}>
      <span className="truncate text-[11.5px] font-semibold" style={{ color: inkOf(hue) }}>
        {label}
      </span>
      <span className="mt-1.5 truncate text-[26px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">{value}</span>
      <span className="mt-1 block min-h-[15px] truncate text-[11px] leading-[15px] text-ovs-crm-text-secondary">{hint}</span>
    </Link>
  );
}
