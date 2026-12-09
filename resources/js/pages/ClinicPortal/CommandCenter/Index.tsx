import { useMemo, type ReactNode } from 'react';
import { CalendarCheck2, HandCoins, LineChart, PackageSearch, PhoneCall, Sparkles, Stethoscope } from 'lucide-react';
import { clinicDisplayName, useClinicShared } from '@/clinic/context';
import { refreshLiveProps, useLiveProps } from '@/clinic/live';
import { BranchSwitcher } from '@/clinic/shell/BranchSwitcher';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { PermissionState } from '@/clinic/ui/states';
import { Canvas, FailedWidget, HUE_OF, LargeTitle, MineRow, NeedsYou, TrendBars, Widget, type NeedItem } from './ios';
import { CallList, DoctorWork, DuesList, MonthFigures, ScheduleList, TodayMoney } from './owner';
import { decisionItems } from './sections';
import type { CallbacksSection, DecisionsSection, DoctorsSection, DuesSection, Failed, MineSection, MoneySection, PracticeSection, ScheduleSection, Sections, SpendingSection, StockSection } from './types';

interface Props {
  sections: Sections;
  scope: {
    branch: { id: number; name: string } | null;
    all_branches: boolean;
    needs_branch: boolean;
  };
}

/** How often the figures are re-read while the page is visible (`useLiveProps`: one request at a time, paused when hidden). */
const LIVE_EVERY_MS = 30_000;

function Heading({ children }: { children: ReactNode }) {
  return <h2 className="mb-2.5 px-1 text-[20px] font-semibold tracking-[-0.025em] text-[#10132B]">{children}</h2>;
}

/**
 * The Owner Command Center: the home of whoever runs the clinic, in the order the owner reads it: today's money, who
 * owes money, today's patients, each doctor's work, whom to call, the month, and only then the alerts. System
 * matters (plan, seats, sign-in trail) are not shown here. The server sends only what this member may see
 * (`OwnerCommandCenter`); the page decides no access, and re-reads `sections` every 30 seconds while visible.
 */
export default function CommandCenter({ sections, scope }: Props) {
  const { auth, clinic, portalLinks } = useClinicShared();
  useLiveProps(['sections'], { pollMs: LIVE_EVERY_MS });

  const visible = Object.keys(sections).length > 0;
  const ready = <T,>(section: T | Failed | undefined): T | null => (section && (section as Failed).state !== 'error' ? (section as T) : null);

  const money = ready<MoneySection>(sections.money);
  const spending = ready<SpendingSection>(sections.spending);
  const dues = ready<DuesSection>(sections.dues);
  const schedule = ready<ScheduleSection>(sections.schedule);
  const doctors = ready<DoctorsSection>(sections.doctors);
  const practice = ready<PracticeSection>(sections.practice);
  const callbacks = ready<CallbacksSection>(sections.callbacks);
  const decisions = ready<DecisionsSection>(sections.decisions);
  const stock = ready<StockSection>(sections.stock);
  const mine = ready<MineSection>(sections.mine);

  // Alerts: what waits on a decision (follow-ups have their own list above), then stock that has run out.
  const needs = useMemo<NeedItem[]>(() => {
    const items: NeedItem[] = decisionItems(decisions ?? undefined)
      .filter((item) => !(callbacks && item.id === 'follow_ups_due'))
      .map((item) => ({ id: item.id, hue: HUE_OF[item.tone] ?? 'gray', icon: item.icon, primary: item.primary, secondary: item.secondary, count: item.count, href: item.href }));
    if (stock && stock.out + stock.expired > 0) {
      items.push({ id: 'stock_out', hue: 'red', icon: PackageSearch, primary: 'Stock to reorder', secondary: `${stock.out} out · ${stock.expired} expired`, count: stock.out + stock.expired, href: stock.href });
    }

    return items.sort((a, b) => Number(b.hue === 'red') - Number(a.hue === 'red'));
  }, [decisions, callbacks, stock]);

  const failed = (key: keyof Sections, title: string) => (sections[key] && (sections[key] as Failed).state === 'error' ? <FailedWidget title={title} onRetry={refreshLiveProps} /> : null);

  return (
    <ClinicPortalShell title="Command Center">
      <Canvas>
        <div className="space-y-5 pb-6 xl:space-y-6">
          <LargeTitle name={auth.user?.name ?? null} clinicName={clinic ? clinicDisplayName(clinic) : null} waiting={decisions ? needs.length : null} />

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
              {mine && (
                <Widget id="mine" title="Your own patients" icon={Sparkles} hue="purple" order={1}>
                  <MineRow figures={mine.figures} href={mine.today_href} />
                </Widget>
              )}
              {failed('mine', 'Your own patients')}

              {money && (
                <section aria-label="Today's money">
                  <Heading>Today's money</Heading>
                  <TodayMoney money={money} spending={spending} />
                </section>
              )}
              {failed('money', "Today's money")}

              {(dues || schedule) && (
                <div className="grid items-start gap-5 xl:grid-cols-2 xl:gap-6">
                  {dues && (
                    <Widget id="dues" title="Money to collect" icon={HandCoins} hue="orange" order={2}>
                      <DuesList dues={dues} />
                    </Widget>
                  )}
                  {schedule && (
                    <Widget id="schedule" title="Today's patients" icon={CalendarCheck2} hue="blue" order={3}>
                      <ScheduleList schedule={schedule} />
                    </Widget>
                  )}
                </div>
              )}
              {failed('dues', 'Money to collect')}
              {failed('schedule', "Today's patients")}

              {(doctors || callbacks) && (
                <div className="grid items-start gap-5 xl:grid-cols-2 xl:gap-6">
                  {doctors && (
                    <Widget id="doctors" title="Doctors" icon={Stethoscope} hue="purple" order={4}>
                      <DoctorWork doctors={doctors} />
                    </Widget>
                  )}
                  {callbacks && (
                    <Widget id="callbacks" title="Patients to call" icon={PhoneCall} hue="pink" order={5}>
                      <CallList callbacks={callbacks} />
                    </Widget>
                  )}
                </div>
              )}
              {failed('doctors', 'Doctors')}
              {failed('callbacks', 'Patients to call')}

              {money && (
                <section aria-label="This month" className="space-y-3">
                  <Heading>This month</Heading>
                  <MonthFigures money={money} spending={spending} practice={practice} />
                  <Widget id="trend" title="Billed and collected" icon={LineChart} hue="blue" order={6}>
                    <TrendBars money={money} />
                  </Widget>
                </section>
              )}
              {failed('spending', 'Expenses')}
              {failed('practice', 'New patients')}

              {(decisions || stock) && <NeedsYou items={needs} />}
              {failed('decisions', 'Needs you today')}
              {failed('stock', 'Stock')}
            </>
          )}
        </div>
      </Canvas>
    </ClinicPortalShell>
  );
}
