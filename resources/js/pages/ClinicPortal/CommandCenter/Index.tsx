import { useMemo, useState, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { BellRing, CalendarCheck2, CalendarOff, CreditCard, HandCoins, HeartPulse, LineChart, PackageSearch, PhoneCall, ReceiptText, Sparkles, Stethoscope, Users, Wallet, type LucideIcon } from 'lucide-react';
import { clinicDisplayName, useClinicShared } from '@/clinic/context';
import { refreshLiveProps, useLiveProps } from '@/clinic/live';
import { BranchSwitcher } from '@/clinic/shell/BranchSwitcher';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { PermissionState } from '@/clinic/ui/states';
import { formatMoney } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { HospitalHero, MoneyCards, MonthStrip, TodayCounts } from './hospital';
import { ExpenseSplit, PatientHealth, PaymentSplit } from './insights';
import { Canvas, ClosureRows, FailedWidget, HUE_OF, MineRow, StockList, TrendBars, Widget, type NeedItem } from './ios';
import { FreeToday, MonthTarget } from './month';
import { NumbersCard, type Numbers } from './numbers';
import { ActionList, CallList, DuesList, ScheduleList, TeamWork } from './owner';
import { decisionItems } from './sections';
import { SetupChecklist } from './setup';
import type { CallbacksSection, ClosuresSection, DecisionsSection, DentalSection, DoctorsSection, DuesSection, Failed, MineSection, MoneySection, PeopleSection, PracticeSection, ScheduleSection, Sections, SetupSection, SpendingSection, StockSection } from './types';

interface Props {
  sections: Sections;
  numbers?: Numbers | null;
  scope: {
    branch: { id: number; name: string } | null;
    all_branches: boolean;
    needs_branch: boolean;
  };
}

/** How often the figures are re-read while the page is visible (`useLiveProps`: one request at a time, paused when hidden). */
const LIVE_EVERY_MS = 30_000;

/**
 * Cards two to a row at equal height, every row split on the same centre line so their edges stack straight. An odd
 * last card takes its whole row.
 */
function Row({ cards }: { cards: { key: string; card: ReactNode }[] }) {
  const shown = cards.filter((item) => item.card);

  return shown.length === 0 ? null : (
    // Side by side only where each half is wide enough to be read; below that, one under the other.
    <div className="grid gap-4 xl:grid-cols-2">
      {shown.map((item, index) => (
        <div key={item.key} className={cn('min-w-0', shown.length % 2 === 1 && index === shown.length - 1 && 'xl:col-span-2')}>
          {item.card}
        </div>
      ))}
    </div>
  );
}

type TabKey = 'patients' | 'money' | 'team';

const TABS: { key: TabKey; label: string; icon: LucideIcon }[] = [
  { key: 'patients', label: 'Patients', icon: Users },
  { key: 'money', label: 'Money', icon: Wallet },
  { key: 'team', label: 'Team', icon: Stethoscope },
];

/**
 * The Owner Command Center: the home of whoever runs the clinic. What matters at a glance comes first (a hospital
 * welcome banner, today's patients and money in figures, what waits on the owner, setup still missing included);
 * everything to look into sits below it behind three tabs: Patients, Money and Team. System matters (plan, seats,
 * sign-in trail) are not shown here. The server sends only what this member may see (`OwnerCommandCenter`); the page
 * decides no access, and re-reads `sections` every 30 seconds while visible.
 */
export default function CommandCenter({ sections, numbers, scope }: Props) {
  const { auth, clinic, portalLinks } = useClinicShared();
  useLiveProps(['sections'], { pollMs: LIVE_EVERY_MS });
  const [picked, setPicked] = useState<TabKey>('patients');

  const visible = Object.keys(sections).length > 0;
  const ready = <T,>(section: T | Failed | undefined): T | null => (section && (section as Failed).state !== 'error' ? (section as T) : null);

  const money = ready<MoneySection>(sections.money);
  const spending = ready<SpendingSection>(sections.spending);
  const dues = ready<DuesSection>(sections.dues);
  const schedule = ready<ScheduleSection>(sections.schedule);
  const doctors = ready<DoctorsSection>(sections.doctors);
  const practice = ready<PracticeSection>(sections.practice);
  const callbacks = ready<CallbacksSection>(sections.callbacks);
  const dental = ready<DentalSection>(sections.dental);
  const decisions = ready<DecisionsSection>(sections.decisions);
  const stock = ready<StockSection>(sections.stock);
  const mine = ready<MineSection>(sections.mine);
  const setup = ready<SetupSection>(sections.setup);
  const people = ready<PeopleSection>(sections.people);
  const closures = ready<ClosuresSection>(sections.closures);
  const teamHref = clinic?.navigation.find((item) => item.key === 'staff' && item.available)?.href;

  // What waits on the owner (follow-ups have their own list below), with stock that has run out first.
  const needs = useMemo<NeedItem[]>(() => {
    const items: NeedItem[] = decisionItems(decisions ?? undefined)
      .filter((item) => !(callbacks && item.id === 'follow_ups_due'))
      .map((item) => ({ id: item.id, hue: HUE_OF[item.tone] ?? 'gray', icon: item.icon, primary: item.primary, secondary: item.secondary, count: item.count, href: item.href }));
    if (stock && stock.out + stock.expired > 0) {
      items.push({ id: 'stock_out', hue: 'red', icon: PackageSearch, primary: 'Stock to reorder', secondary: `${stock.out} out · ${stock.expired} expired`, count: stock.out + stock.expired, href: stock.href });
    }

    return items.sort((a, b) => Number(b.hue === 'red') - Number(a.hue === 'red'));
  }, [decisions, callbacks, stock]);

  // One list of what to do: patients not getting messages first, then what waits on a decision, then the rest of setup.
  // A new clinic sees its setup as numbered steps, so the same things are not listed again below.
  const steps = setup?.steps;
  const setupItems = steps ? [] : (setup?.items ?? []);
  const drop = money?.drop;
  const attention = [
    ...(money && drop
      ? [{ id: 'collection_drop', title: 'Money received has dropped', detail: `${formatMoney(drop.recent, money.currency)} in the last 7 days, ${formatMoney(drop.before, money.currency)} the week before`, href: money.summary_href }]
      : []),
    ...setupItems.filter((item) => item.id === 'whatsapp'),
    ...needs.map((item) => ({ id: item.id, title: item.primary, detail: item.secondary ?? undefined, count: item.count, href: item.href ?? null })),
    ...setupItems.filter((item) => item.id !== 'whatsapp'),
  ];

  const failed = (key: keyof Sections, title: string) => (sections[key] && (sections[key] as Failed).state === 'error' ? <FailedWidget title={title} onRetry={refreshLiveProps} /> : null);

  // A tab is offered only when the server sent something for it (or something for it failed to load).
  const sent: Record<TabKey, (keyof Sections)[]> = {
    patients: ['schedule', 'callbacks', 'practice', 'dental'],
    money: ['money', 'dues', 'spending'],
    team: ['people', 'doctors', 'stock', 'closures'],
  };
  const tabs = TABS.filter((tab) => sent[tab.key].some((key) => sections[key]));
  const open = tabs.some((tab) => tab.key === picked) ? picked : tabs[0]?.key;

  return (
    <ClinicPortalShell title="Command Center">
      <Canvas>
        <div className="space-y-4 pb-6">
          <HospitalHero
            name={auth.user?.name ?? null}
            clinicName={clinic ? clinicDisplayName(clinic) : null}
            waiting={decisions || setup || drop ? attention.length : null}
          />

          {scope.needs_branch && clinic && portalLinks && (
            <div className="flex flex-col gap-3 rounded-[24px] bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
              <p className="text-[14px] text-[#6E6E73]">You work at several branches. Choose one to see its day.</p>
              <BranchSwitcher clinic={clinic} links={portalLinks} variant="block" />
            </div>
          )}

          {!visible ? (
            <PermissionState title="Nothing here for your role yet" description="The Command Center shows what your access allows. Ask the clinic owner if you need more." />
          ) : (
            <>
              {steps && <SetupChecklist steps={steps} />}

              {schedule && <TodayCounts schedule={schedule} />}

              {mine && (
                <Widget id="mine" title="Your own patients" icon={Sparkles} hue="purple" order={1}>
                  <MineRow figures={mine.figures} href={mine.today_href} />
                </Widget>
              )}
              {failed('mine', 'Your own patients')}

              {money && <MoneyCards money={money} spending={spending} owing={dues?.patients ?? null} />}
              {money && <MonthTarget money={money} />}

              {(decisions || setup || drop) && !(steps && attention.length === 0) && (
                // The greeting's "needs your attention" link lands here.
                <div id="attention-title">
                  <Widget id="attention" title="Needs your attention" icon={BellRing} hue="red" order={2}>
                    {attention.length > 0 ? (
                      <ActionList rows={attention} />
                    ) : (
                      <p className="rounded-2xl bg-[#ECFDF5] px-4 py-8 text-center text-[13.5px] font-medium text-[#047857]">All clear. Nothing is waiting on you.</p>
                    )}
                  </Widget>
                </div>
              )}
              {failed('decisions', 'Needs your attention')}
              {failed('setup', 'Setup')}

              {numbers && <NumbersCard numbers={numbers} />}

              {tabs.length > 1 && (
                <div role="group" aria-label="More about the clinic" className="flex gap-1.5 rounded-[22px] bg-white p-1.5 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)]">
                  {tabs.map((tab) => (
                    <button
                      key={tab.key}
                      type="button"
                      aria-pressed={open === tab.key}
                      onClick={() => setPicked(tab.key)}
                      className={cn(
                        'flex min-h-12 flex-1 items-center justify-center gap-2 rounded-2xl text-[15px] font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4]',
                        open === tab.key ? 'bg-gradient-to-r from-[#0F766E] to-[#0891B2] text-white' : 'text-[#334155] hover:bg-[#F0F9FA]',
                      )}
                    >
                      <tab.icon className="h-5 w-5" aria-hidden="true" />
                      {tab.label}
                    </button>
                  ))}
                </div>
              )}

              {open === 'patients' && (
                <>
                  {schedule && <FreeToday schedule={schedule} />}
                  <Row
                    cards={[
                      {
                        key: 'schedule',
                        card: schedule && (
                          <Widget id="schedule" title="Today's patients" icon={CalendarCheck2} hue="teal">
                            <ScheduleList schedule={schedule} />
                          </Widget>
                        ),
                      },
                      {
                        key: 'calls',
                        card: callbacks && callbacks.rows.length > 0 && (
                          <Widget id="callbacks" title="Patients to call" icon={PhoneCall} hue="blue">
                            <CallList callbacks={callbacks} />
                          </Widget>
                        ),
                      },
                    ]}
                  />
                  {failed('schedule', "Today's patients")}
                  {failed('callbacks', 'Patients to call')}
                  {practice && (
                    <Widget id="patients-month" title="Patients this month" icon={HeartPulse} hue="red">
                      <PatientHealth practice={practice} />
                    </Widget>
                  )}
                  {failed('practice', 'Patients this month')}
                  {dental && (
                    <Widget id="dental-cases" title="Dental cases running" icon={Stethoscope} hue="purple">
                      <div className="grid gap-3 sm:grid-cols-3">
                        {dental.cases.map((item, index) => (
                          <Link
                            key={item.key}
                            href={dental.href ?? '#'}
                            className={cn('rounded-2xl p-4 text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4]', ['bg-[linear-gradient(135deg,#6D28D9,#8B5CF6)]', 'bg-[linear-gradient(135deg,#0F766E,#0891B2)]', 'bg-[linear-gradient(135deg,#B45309,#D97706)]'][index])}
                          >
                            <span className="block text-[28px] font-bold tabular-nums leading-none">{item.count}</span>
                            <span className="mt-1.5 block text-[13.5px] font-semibold">{item.label}</span>
                          </Link>
                        ))}
                      </div>
                    </Widget>
                  )}
                </>
              )}

              {open === 'money' && (
                <>
                  <Row
                    cards={[
                      {
                        key: 'dues',
                        card: dues && (
                          <Widget id="dues" title="Money to collect" icon={HandCoins} hue="orange">
                            <DuesList dues={dues} />
                          </Widget>
                        ),
                      },
                      {
                        key: 'spent',
                        card: spending && (
                          <Widget id="spent-on" title="Where money went" icon={ReceiptText} hue="pink">
                            <ExpenseSplit spending={spending} />
                          </Widget>
                        ),
                      },
                    ]}
                  />
                  {failed('dues', 'Money to collect')}
                  {failed('spending', 'Expenses')}
                  {money && (
                    <>
                      <Widget id="trend" title="Bills made and money received, day by day" icon={LineChart} hue="blue">
                        <TrendBars money={money} />
                        <div className="mt-4">
                          <MonthStrip money={money} spending={spending} />
                        </div>
                      </Widget>
                      <Widget id="paid-how" title="How patients paid" icon={CreditCard} hue="green">
                        <PaymentSplit money={money} />
                      </Widget>
                    </>
                  )}
                </>
              )}
              {/* Today's money sits above the tabs, so its failure is told there whichever tab is open. */}
              {failed('money', "Today's money")}

              {open === 'team' && (
                <>
                  {(people || (doctors && doctors.rows.length > 0)) && (
                    <Widget id="team" title="Your team and their work" icon={Stethoscope} hue="teal">
                      <TeamWork doctors={doctors} people={people} href={teamHref} />
                    </Widget>
                  )}
                  {failed('doctors', 'Doctors')}
                  <Row
                    cards={[
                      {
                        key: 'stock',
                        card: stock && stock.items > 0 && (
                          <Widget id="stock" title="Stock" icon={PackageSearch} hue="indigo">
                            <StockList stock={stock} />
                          </Widget>
                        ),
                      },
                      {
                        key: 'holidays',
                        card: closures && closures.items.length > 0 && (
                          <Widget id="holidays" title="Upcoming holidays" icon={CalendarOff} hue="purple">
                            <ClosureRows closures={closures} />
                          </Widget>
                        ),
                      },
                    ]}
                  />
                  {failed('stock', 'Stock')}
                  {failed('closures', 'Holidays')}
                </>
              )}
            </>
          )}
        </div>
      </Canvas>
    </ClinicPortalShell>
  );
}
