import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import {
  Activity, ArrowRight, CalendarCheck, Check, ChevronRight, ClipboardList, Clock, FlaskConical, FolderHeart, HeartPulse, History,
  MessageSquareText, Play, ScanLine, Smile, Stethoscope, type LucideIcon, Image as ImageIcon,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { isChildTooth } from '@/clinic/ui/Odontogram';
import type { Patient360Props, VisitsPage } from '../types';
import { AdvanceCard } from '../v2/AdvanceCard';
import { BeforeAfterCard } from '../v2/BeforeAfterCard';
import { FamilyCard } from '../v2/FamilyCard';
import { PackageCard } from '../v2/PackageCard';
import { useEndpoint } from '../v2/store';
import { BTN_PRIMARY, BTN_SM, FOCUS, day, humanize } from '../v2/ui';
import { ArchChart } from './ArchChart';
import { CARD, Chip, DateTile, Empty, EYEBROW, Icon, Main, NAVY, Section, Tap, Waiting, type Tint } from './kit';
import { accepted, hasChildTeeth, lookOf, openItems, recordedTeeth, sectionOpen, toothState, useDental, type OpenItem } from './record';
import type { SectionKey } from './Header';
import type { VisitActions } from './visit';

export type Go = (section: SectionKey, part?: string) => void;

const shortDay = (value: string | null | undefined): string => {
  if (!value) {
    return '';
  }
  const at = new Date(value.length === 10 ? `${value}T00:00:00` : value);

  return Number.isNaN(at.getTime()) ? value : at.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', ...(at.getFullYear() === new Date().getFullYear() ? {} : { year: 'numeric' }) });
};

function Molar({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 64 64" aria-hidden="true" className={className}>
      <path d="M14 9C20 3 26 10 32 10S44 3 50 9c6 6 6 15 3 22-3 7-4 8-5 16-1 9-3 14-7 13s-4-9-5-14c-1-5-2-7-4-7s-3 2-4 7c-1 5-1 13-5 14s-6-4-7-13c-1-8-2-9-5-16-3-7-3-16 3-22Z" fill="#EAFAFD" stroke="#0891B2" strokeWidth="2" strokeLinejoin="round" />
      <path d="M26 24c3-3 9-3 12 0M28 25c0 6-4 12-4 24M36 25c0 6 4 12 4 24" fill="none" stroke="#06B6D4" strokeWidth="2.6" strokeLinecap="round" />
    </svg>
  );
}

function Ring({ done, total }: { done: number; total: number }) {
  const around = 2 * Math.PI * 32;

  return (
    <svg viewBox="0 0 80 80" role="img" aria-label={`${done} of ${total} sittings done`} className="h-[76px] w-[76px] shrink-0">
      <circle cx="40" cy="40" r="32" fill="#FFFFFF" stroke="#E5EEF5" strokeWidth="8" />
      {done > 0 && <circle cx="40" cy="40" r="32" fill="none" stroke="#0EA5A0" strokeWidth="8" strokeLinecap="round" strokeDasharray={`${(around * Math.min(done, total)) / total} ${around}`} transform="rotate(-90 40 40)" />}
      <text x="40" y="39" textAnchor="middle" fontSize="19" fontWeight="800" fill="#0B2545">{done}/{total}</text>
      <text x="40" y="53" textAnchor="middle" fontSize="9" fontWeight="700" fill="#7B8CA3">sittings</text>
    </svg>
  );
}

type Sitting = { title: string; when: string; state: 'done' | 'next' | 'later' };

/** Sittings as recorded, then the ones still to come (up to eight shown; the plan lists them all). */
function sittingsOf(item: OpenItem): Sitting[] {
  const log = item.sitting_log ?? [];
  const planned = Math.max(item.sittings ?? 1, log.length);
  const done: Sitting[] = log.map((sitting) => ({ title: sitting.stage, when: sitting.at ? `${shortDay(sitting.at)} · done` : 'Done', state: 'done' }));
  const rest: Sitting[] = Array.from({ length: Math.max(planned - log.length, 0) }, (_, index) => ({
    title: index === 0 && log[log.length - 1]?.next_plan ? (log[log.length - 1].next_plan as string) : `Sitting ${log.length + index + 1}`,
    when: index === 0 ? (log[log.length - 1]?.next_visit_on ? `Due ${shortDay(log[log.length - 1].next_visit_on)}` : 'Next sitting') : 'Later',
    state: index === 0 ? 'next' : 'later',
  }));

  return [...done, ...rest].slice(-8);
}

function Stepper({ sittings, from }: { sittings: Sitting[]; from: number }) {
  return (
    <ol className="flex flex-col gap-2 sm:flex-row sm:gap-0" aria-label="Sittings">
      {sittings.map((sitting, index) => (
        <li key={index} className="relative flex min-w-0 flex-1 items-center gap-2.5 sm:flex-col sm:items-stretch sm:gap-1.5">
          <div className="flex items-center">
            <span aria-hidden="true" className={cn('grid h-9 w-9 shrink-0 place-items-center rounded-full text-[13px] font-extrabold', sitting.state === 'done' ? 'bg-gradient-to-br from-[#22C55E] to-[#0F9D72] text-white shadow-[0_6px_12px_-6px_rgba(22,163,74,0.9)]' : sitting.state === 'next' ? 'bg-white text-[#0E7490] ring-[3px] ring-[#06B6D4]' : 'bg-[#EDF2F8] text-[#64748B]')}>
              {sitting.state === 'done' ? <Check className="h-4 w-4" strokeWidth={3} /> : from + index}
            </span>
            {index < sittings.length - 1 && <span aria-hidden="true" className={cn('mx-2 hidden h-1 flex-1 rounded-full sm:block', sitting.state === 'done' ? 'bg-gradient-to-r from-[#22C55E] to-[#38BDB1]' : 'bg-[#E2E8F0]')} />}
          </div>
          <div className="min-w-0 [overflow-wrap:anywhere] sm:pr-3">
            <p className={cn('line-clamp-2 text-[13px] font-bold leading-5', NAVY)}>{sitting.title}</p>
            <p className={cn('text-[11.5px]', sitting.state === 'next' ? 'font-bold text-[#0E7490]' : 'text-[#7B8CA3]')}>{sitting.when}</p>
          </div>
        </li>
      ))}
    </ol>
  );
}

const itemTitle = (item: OpenItem) => `${item.description}${item.tooth ? ` · tooth ${item.tooth}` : ''}`;

function TreatmentHero({ props, visit, go }: { props: Patient360Props; visit: VisitActions; go: Go }) {
  const dental = useDental(props);
  const [focus, ...others] = openItems(dental.data);

  if (!dental.data) {
    return (
      <Section title="Current treatment" icon={Activity} tint="cyan" className="h-full">
        <Waiting error={dental.error} onRetry={dental.reload} />
      </Section>
    );
  }
  if (!focus) {
    const done = (dental.data.plans ?? []).some((plan) => plan.items.some((item) => item.status === 'completed'));

    return (
      <Section title="Current treatment" icon={Activity} tint="cyan" className="h-full">
        <Empty icon={FolderHeart} title={done ? 'Nothing left on the plan' : 'No treatment yet'} note={done ? 'Every planned procedure is completed. A new one appears here once it is added in a consultation.' : 'A treatment appears here once a procedure is added to a plan in a consultation.'}>
          {visit.openUrl ? (
            <Link href={`${visit.openUrl}#dental`} className={BTN_PRIMARY}>Open the consultation</Link>
          ) : (
            visit.canStart && (
              <button type="button" className={BTN_PRIMARY} disabled={visit.busy} onClick={() => visit.start()}>
                <Play className="h-4 w-4" aria-hidden="true" /> Start consultation
              </button>
            )
          )}
          {done && <button type="button" className={BTN_SM} onClick={() => go('plans')}>See earlier plans</button>}
        </Empty>
      </Section>
    );
  }

  const log = focus.sitting_log ?? [];
  const last = log[log.length - 1];
  const total = Math.max(focus.sittings ?? 1, log.length);
  const sittings = sittingsOf(focus);
  const underWay = ['started', 'resumed', 'paused'].includes(focus.status);
  const status = underWay ? (focus.status === 'paused' ? 'On hold' : 'In progress') : accepted(focus) ? 'Accepted' : 'Proposed';

  return (
    <section aria-label="Current treatment" className={cn(CARD, 'flex h-full flex-col overflow-hidden')}>
      <div className="flex flex-wrap items-center gap-4 border-b border-[#E3F1F4] bg-[linear-gradient(110deg,#DFF6FA_0%,#E9F9F3_50%,#F6F5FF_100%)] px-4 py-3.5 sm:px-5">
        <span className="relative grid h-[68px] w-[68px] shrink-0 place-items-center rounded-[22px] bg-white shadow-[0_12px_20px_-14px_rgba(8,145,178,0.9)]">
          <Molar className="h-12 w-12" />
          {focus.tooth && <span className="absolute -bottom-1.5 rounded-full bg-[#0B2545] px-2 text-[11px] font-extrabold leading-4 text-white">{focus.tooth}</span>}
        </span>
        <div className="min-w-[180px] flex-1">
          <p className="flex flex-wrap items-center gap-2">
            <span className={cn(EYEBROW, 'text-[#0E7490]')}>Current treatment</span>
            <Chip status={underWay ? (focus.status === 'paused' ? 'wait' : 'now') : accepted(focus) ? 'planned' : 'wait'}>{status}</Chip>
            {focus.ready_to_complete && <Chip status="wait">Ready to sign off</Chip>}
          </p>
          <h2 className={cn('mt-0.5 text-[21px] font-extrabold leading-7 tracking-[-0.02em] [overflow-wrap:anywhere]', NAVY)}>{itemTitle(focus)}</h2>
          <p className="text-[12px] text-[#5B6B82]">{[focus.started_at ? `Started ${day(focus.started_at)}` : null, focus.plan.author, focus.diagnosis ? `for ${focus.diagnosis}` : null].filter(Boolean).join(' · ')}</p>
        </div>
        {total > 1 && <Ring done={log.length} total={total} />}
      </div>

      <div className="flex flex-1 flex-col gap-3 px-4 py-3.5 sm:px-5">
        {total > 1 || log.length > 0 ? <Stepper sittings={sittings} from={Math.max(total - sittings.length, 0) + 1} /> : <p className="text-[12.5px] text-[#5B6B82]">No sitting recorded yet.</p>}
        {(last || focus.remarks) && (
          <div className="grid gap-2 sm:grid-cols-2">
            {last && (
              <div className="rounded-2xl bg-[#F5F8FC] px-3.5 py-2.5 [overflow-wrap:anywhere]">
                <p className={cn(EYEBROW, 'text-[#7B8CA3]')}>Last sitting{last.at ? ` · ${shortDay(last.at)}` : ''}</p>
                <p className={cn('mt-0.5 text-[12.5px] leading-[18px]', NAVY)}>{last.note ?? last.stage}</p>
              </div>
            )}
            {(last?.next_plan || last?.next_instructions || focus.remarks) && (
              <div className="rounded-2xl border-l-4 border-[#06B6D4] bg-[#E4F7FA] px-3.5 py-2.5 [overflow-wrap:anywhere]">
                <p className={cn(EYEBROW, 'text-[#0E7490]')}>{last?.next_plan || last?.next_instructions ? 'Left for this sitting' : 'Doctor’s remark'}</p>
                <p className={cn('mt-0.5 text-[12.5px] font-semibold leading-[18px]', NAVY)}>{[last?.next_plan, last?.next_instructions].filter(Boolean).join(' · ') || focus.remarks}</p>
              </div>
            )}
          </div>
        )}
        <div className="mt-auto flex flex-wrap items-center gap-2 border-t border-[#EEF3F8] pt-3">
          {others.length > 0 && <span className="text-[11.5px] font-semibold text-[#7B8CA3]">Also on the plan</span>}
          {others.slice(0, 3).map((item) => (
            <button key={item.id} type="button" onClick={() => go('plans')} className={cn('max-w-full rounded-full', FOCUS)}>
              <Chip status={accepted(item) ? 'planned' : 'wait'}>{`${item.description}${item.tooth ? ` · ${item.tooth}` : ''}${accepted(item) ? '' : ' · to decide'}`}</Chip>
            </button>
          ))}
          {others.length > 3 && <span className="text-[11.5px] text-[#7B8CA3]">+{others.length - 3} more</span>}
          <button type="button" onClick={() => go('plans')} className={cn(BTN_SM, 'ml-auto')}>
            Open plan <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        </div>
      </div>
    </section>
  );
}

const FLOW = ['Checked in', 'Waiting', 'With doctor', 'Done'];

type Todo = { icon: LucideIcon; tint: Tint; title: string; meta: string; open: () => void };

function TodayCard({ props, visit, go }: { props: Patient360Props; visit: VisitActions; go: Go }) {
  const dental = useDental(props);
  const today = props.doctor_visit?.today ?? null;
  const next = props.state.next_appointment;
  const items = openItems(dental.data);
  const focus = items.find((item) => accepted(item));
  const nextPlan = focus?.sitting_log?.[focus.sitting_log.length - 1]?.next_plan ?? null;
  const awaited = props.overview?.next.investigations ?? [];
  const todo: Todo[] = [];

  if (focus) {
    todo.push({ icon: Activity, tint: 'cyan', title: nextPlan ? `${nextPlan}${focus.tooth ? ` · tooth ${focus.tooth}` : ''}` : itemTitle(focus), meta: nextPlan ? 'Left for this sitting' : 'On the accepted plan', open: () => go('plans') });
  }
  awaited.slice(0, 2).forEach((item) => todo.push({ icon: ScanLine, tint: 'violet', title: item.name, meta: `Ordered · ${humanize(item.status)}`, open: () => go('files', 'documents') }));
  const undecided = items.find((item) => !accepted(item));
  if (undecided) {
    todo.push({ icon: MessageSquareText, tint: 'amber', title: `${itemTitle(undecided)}: ask the patient`, meta: 'Proposed, not yet accepted', open: () => go('plans') });
  }
  if (props.context.clinical && (props.context.medical_conditions ?? []).length === 0 && !props.context.medical_notes) {
    todo.push({ icon: ClipboardList, tint: 'rose', title: 'Record medical history', meta: 'Nothing recorded yet', open: () => go('records', 'medical') });
  }
  if (dental.data && recordedTeeth(dental.data).length === 0) {
    todo.push({ icon: Smile, tint: 'cyan', title: 'Examine and chart teeth', meta: 'No tooth charted yet', open: () => go('chart') });
  }

  const step = today ? { waiting: 1, called: 1, in_consultation: 2, completed: 3 }[today.status] : -1;

  return (
    <section aria-label="Today" className={cn(CARD, 'flex h-full flex-col overflow-hidden')}>
      <div className="bg-[linear-gradient(120deg,#FFEFCF_0%,#FFE6DC_60%,#FDE7F1_100%)] px-4 py-3">
        <div className="flex items-center justify-between gap-2">
          <p className={cn(EYEBROW, 'text-[#9A4A06]')}>Today</p>
          {today?.wait_minutes !== null && today?.wait_minutes !== undefined && <span className="rounded-full bg-white px-2.5 py-0.5 text-[11.5px] font-extrabold text-[#B45309] shadow-sm">Waiting {today.wait_minutes} min</span>}
        </div>
        {today ? (
          <>
            <div className="mt-1 flex flex-wrap items-end gap-x-3">
              <p className={cn('text-[31px] font-extrabold leading-9 tracking-[-0.03em]', NAVY)}>Token {today.token}</p>
              {today.checked_in_at && <p className="pb-1 text-[12px] font-medium text-[#7A5B3A]">in at {today.checked_in_at}</p>}
            </div>
            <p className={cn('text-[14px] font-bold leading-5 [overflow-wrap:anywhere]', NAVY)}>{today.reason ?? 'No reason noted at the desk'}</p>
            {today.for_another_doctor && today.doctor && <p className="text-[12px] text-[#7A5B3A]">In {today.doctor}’s queue</p>}
          </>
        ) : (
          <>
            <p className={cn('mt-1 text-[19px] font-extrabold leading-7', NAVY)}>Not checked in today</p>
            <p className="text-[12.5px] font-medium text-[#7A5B3A]">{next ? `Next appointment: ${next.is_today ? 'today' : next.date_label}, ${next.time_label}` : 'No appointment booked'}</p>
          </>
        )}
      </div>

      <div className="flex flex-1 flex-col gap-3 px-4 py-3">
        {today && (
          <ol className="grid grid-cols-4 gap-1" aria-label="Visit progress">
            {FLOW.map((label, index) => (
              <li key={label} aria-current={index === step ? 'step' : undefined} className="min-w-0 text-center">
                <span aria-hidden="true" className={cn('block h-1.5 rounded-full', index < step || step === 3 ? 'bg-[#22C55E]' : index === step ? 'bg-[#F59E0B] motion-safe:animate-pulse' : 'bg-[#E5EBF3]')} />
                <span className={cn('mt-1 block truncate text-[10.5px] font-bold', index <= step ? NAVY : 'text-[#97A6BA]')}>{label}</span>
              </li>
            ))}
          </ol>
        )}
        <div>
          <p className={cn(EYEBROW, 'mb-1.5 text-[#7B8CA3]')}>To do</p>
          {!dental.data && !dental.error ? (
            <Waiting error={null} lines={2} />
          ) : todo.length === 0 ? (
            <p className="rounded-2xl bg-[#F6F9FC] px-3 py-3 text-[12.5px] text-[#5B6B82]">Nothing pending from earlier visits.</p>
          ) : (
            <ul className="space-y-1.5">
              {todo.slice(0, 4).map(({ icon, tint, title, meta, open }) => (
                <li key={title}>
                  <button type="button" onClick={open} className={cn('group flex w-full items-center gap-2.5 rounded-2xl border border-[#EDF2F8] px-2 py-1.5 text-left transition hover:border-[#BFE3EC] hover:bg-[#F6FCFD]', FOCUS)}>
                    <Icon icon={icon} tint={tint} small />
                    <span className="min-w-0 flex-1 [overflow-wrap:anywhere]">
                      <span className={cn('block text-[12.5px] font-bold leading-[17px]', NAVY)}>{title}</span>
                      <span className="block text-[11.5px] leading-4 text-[#7B8CA3]">{meta}</span>
                    </span>
                    <ChevronRight className="h-4 w-4 shrink-0 text-[#A8B7C9] group-hover:text-[#0891B2]" aria-hidden="true" />
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
        {visit.openUrl && <Link href={visit.openUrl} className={cn(BTN_SM, 'mt-auto h-9')}>Open the consultation <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" /></Link>}
      </div>
    </section>
  );
}

function MouthCard({ props, go }: { props: Patient360Props; go: Go }) {
  const dental = useDental(props);
  const data = dental.data;
  const teeth = recordedTeeth(data);
  const states = teeth.reduce<Record<string, number>>((tally, tooth) => {
    const key = toothState(data, tooth);
    if (key !== 'healthy') {
      tally[key] = (tally[key] ?? 0) + 1;
    }

    return tally;
  }, {});
  const childOnly = hasChildTeeth(data) && teeth.every(isChildTooth);

  return (
    <Section title="Mouth at a glance" icon={Smile} tint="cyan" className="h-full" aside={<button type="button" className={BTN_SM} onClick={() => go('chart')}>Open chart <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" /></button>}>
      {!data ? (
        <Waiting error={dental.error} onRetry={dental.reload} />
      ) : (
        <>
          <ArchChart compact dentition={childOnly ? 'child' : 'adult'} look={(tooth) => lookOf(data, tooth)} state={(tooth) => toothState(data, tooth)} selected={null} onSelect={(tooth) => go('chart', String(tooth))} className="max-w-[300px]" />
          {Object.keys(states).length === 0 ? (
            <p className="mt-2 text-center text-[12.5px] text-[#5B6B82]">No tooth charted yet.</p>
          ) : (
            <ul className="mt-2 flex flex-wrap justify-center gap-x-3 gap-y-1">
              {Object.entries(states).map(([key, count]) => (
                <li key={key} className="flex items-center gap-1.5 text-[11.5px] font-semibold text-[#5B6B82]">
                  <span className="h-2.5 w-2.5 rounded-full" style={{ background: data.state_styles[key]?.stroke }} aria-hidden="true" />
                  {data.state_styles[key]?.label ?? humanize(key)} {count}
                </li>
              ))}
            </ul>
          )}
          {!childOnly && teeth.some(isChildTooth) && <p className="mt-1 text-center text-[11.5px] text-[#7B8CA3]">Milk teeth are recorded too; see the chart.</p>}
        </>
      )}
    </Section>
  );
}

export function Journey({ props, go }: { props: Patient360Props; go: Go }) {
  // The accepted work still to come, shown as the stops after the next booking.
  const dental = useDental(props);
  const planned = (props.lens.fields.dental ? openItems(dental.data) : []).filter((item) => accepted(item) && !['started', 'resumed', 'paused'].includes(item.status)).slice(0, 2);
  const visits = useEndpoint<VisitsPage>(sectionOpen(props, 'visits') ? props.endpoints.visits : null);
  const { patient, doctor_visit: record, overview } = props;
  const today = record?.today ?? null;
  const now = new Date();
  const todayKey = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
  const past = (visits.data?.data ?? []).flatMap((row) => (row.kind === 'visit' && row.attended && row.date && row.date.slice(0, 10) !== todayKey ? [row] : []));
  const followUp = overview?.next.follow_up ?? null;
  const appointment = props.state.next_appointment;
  type Stop = { key: string; when: string; what: string; state: 'past' | 'now' | 'next' };
  const stops: Stop[] = [
    ...(patient.registered_on ? [{ key: 'registered', when: shortDay(patient.registered_on), what: 'Registered', state: 'past' as const }] : []),
    ...past.slice(0, 4).reverse().map((row) => ({ key: `visit-${row.id}`, when: shortDay(row.date), what: row.reason ?? row.visit_type ?? 'Visit', state: 'past' as const })),
    ...(today ? [{ key: 'today', when: 'Today', what: today.reason ?? `Token ${today.token}`, state: (today.status === 'completed' ? 'past' : 'now') as 'past' | 'now' }] : []),
    ...[
      ...(followUp ? [{ key: 'follow-up', on: followUp.due_on, what: followUp.reason ?? 'Follow-up' }] : []),
      ...(appointment && !appointment.is_today ? [{ key: 'appointment', on: appointment.date, what: 'Appointment' }] : []),
    ]
      .sort((a, b) => a.on.localeCompare(b.on))
      .map((stop) => ({ key: stop.key, when: shortDay(stop.on), what: stop.what, state: 'next' as const })),
    ...planned.map((item) => ({ key: `plan-${item.id}`, when: 'Later', what: itemTitle(item), state: 'next' as const })),
  ];
  const earlier = Math.max((record?.visits ?? 0) - Math.min(past.length, 4) - (today ? 1 : 0), 0);

  return (
    <Section title="Patient journey" icon={Clock} tint="teal" className="h-full" aside={<button type="button" className={BTN_SM} onClick={() => go('files', 'timeline')}>Full timeline <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" /></button>}>
      {!visits.data && sectionOpen(props, 'visits') ? (
        <Waiting error={visits.error} onRetry={visits.reload} lines={2} />
      ) : stops.length === 0 ? (
        <p className="text-[12.5px] text-[#5B6B82]">Nothing recorded yet.</p>
      ) : (
        <>
          <ol className="flex flex-col md:flex-row md:pt-3">
            {stops.map((stop, index) => (
              <li key={stop.key} aria-current={stop.state === 'now' ? 'step' : undefined} className="relative flex min-w-0 gap-3 pb-3 last:pb-0 md:flex-1 md:flex-col md:items-center md:gap-2 md:pb-0 md:text-center">
                {index < stops.length - 1 && <span aria-hidden="true" className={cn('absolute left-[8px] top-4 h-full w-[3px] md:left-1/2 md:top-[8px] md:h-[3px] md:w-full', stops[index + 1].state === 'next' ? 'bg-[#E2EAF3]' : 'bg-[#8FD9CC]')} />}
                <span aria-hidden="true" className={cn('relative z-10 grid h-[19px] w-[19px] shrink-0 place-items-center rounded-full', stop.state === 'past' ? 'bg-[#0F9D8A]' : stop.state === 'now' ? 'bg-white ring-[5px] ring-[#06B6D4]' : 'border-[3px] border-dashed border-[#A8B7C9] bg-white')}>
                  {stop.state === 'past' && <Check className="h-3 w-3 text-white" strokeWidth={4} />}
                  {stop.state === 'now' && <span className="h-2 w-2 rounded-full bg-[#06B6D4] motion-safe:animate-pulse" />}
                </span>
                <span className="min-w-0 md:px-1">
                  <span className={cn('block text-[11px] font-bold uppercase tracking-wide', stop.state === 'now' ? 'text-[#0E7490]' : 'text-[#97A6BA]')}>{stop.when}</span>
                  <span className={cn('line-clamp-2 text-[12.5px] font-bold leading-[17px] [overflow-wrap:anywhere]', stop.state === 'next' ? 'text-[#64748B]' : NAVY)}>{stop.what}</span>
                </span>
              </li>
            ))}
          </ol>
          {earlier > 0 && <p className="mt-2 text-[11.5px] text-[#7B8CA3]">{earlier} earlier {earlier === 1 ? 'visit is' : 'visits are'} in the timeline.</p>}
        </>
      )}
    </Section>
  );
}

const LAB_DONE = ['fitted', 'completed', 'cancelled'];

/** The newest X-rays and photos; the card is not shown while there is none. */
function RecentImages({ props, go }: { props: Patient360Props; go: Go }) {
  const images = (useDental(props).data?.images ?? []).slice(0, 4);
  if (images.length === 0) {
    return null;
  }

  return (
    <Section title="Recent X-rays and photos" icon={ImageIcon} tint="blue" aside={<button type="button" className={BTN_SM} onClick={() => go('files', 'images')}>View all <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" /></button>}>
      <ul className="grid grid-cols-2 gap-2.5 md:grid-cols-4">
        {images.map((image) => (
          <li key={image.id} className="min-w-0">
            <button type="button" onClick={() => go('files', 'images')} className="block w-full overflow-hidden rounded-2xl border border-[#E7EEF6] bg-[#F9FCFE] text-left hover:border-[#BFE3EC]">
              <span className="grid h-24 place-items-center overflow-hidden bg-[#EDF3F9]">
                {image.preview_url ? <img src={image.preview_url} alt={image.type_label} loading="lazy" className="h-full w-full object-cover" /> : <ImageIcon className="h-6 w-6 text-[#94A3B8]" aria-hidden="true" />}
              </span>
              <span className="block px-2.5 py-2 text-[12px] leading-4">
                <b className={cn('block truncate', NAVY)}>{image.type_label}{image.teeth.length ? ` · ${image.teeth.join(', ')}` : ''}</b>
                <span className="text-[#7B8CA3]">{image.taken_on ? day(image.taken_on) : 'No date'}</span>
              </span>
            </button>
          </li>
        ))}
      </ul>
    </Section>
  );
}

export function Overview({ props, visit, go }: { props: Patient360Props; visit: VisitActions; go: Go }) {
  const dental = useDental(props);
  const { context, overview, doctor_visit: record, state } = props;
  const today = record?.today ?? null;
  const consultation = overview?.recent.consultation ?? null;
  const prescription = overview?.recent.prescription ?? null;
  const complaint = today?.reason ?? consultation?.complaint ?? null;
  const conditions = context.medical_conditions ?? [];
  const reported = context.medications.reported;
  const lab = (dental.data?.lab ?? []).filter((order) => !LAB_DONE.includes(order.status ?? ''));
  const awaited = overview?.next.investigations ?? [];
  const pending = lab.length + awaited.length;
  const followUp = overview?.next.follow_up ?? null;
  const appointment = state.next_appointment;
  const none = (text: string): ReactNode => <span className="text-[#7B8CA3]">{text}</span>;

  return (
    <div className="space-y-4">
      <div className="grid gap-4 xl:grid-cols-12">
        <div className="min-w-0 xl:order-2 xl:col-span-4"><TodayCard props={props} visit={visit} go={go} /></div>
        <div className="min-w-0 xl:order-1 xl:col-span-8"><TreatmentHero props={props} visit={visit} go={go} /></div>
      </div>

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-12">
        <div className="min-w-0 xl:col-span-5"><MouthCard props={props} go={go} /></div>
        <div className="grid min-w-0 gap-4 sm:grid-cols-2 md:grid-cols-1 xl:col-span-7 xl:grid-cols-2">
          <Tap title="Problem" icon={Stethoscope} tint="amber" onOpen={() => go('records', 'visits')}>
            {complaint ? <Main>{complaint}</Main> : none('No complaint noted')}
            {consultation?.diagnosis ? <span>Diagnosis: <b className={NAVY}>{consultation.diagnosis}</b></span> : none('No diagnosis recorded yet')}
            {(consultation?.other_diagnoses?.length ?? 0) > 0 && <span>Also: {consultation!.other_diagnoses!.join(', ')}</span>}
          </Tap>
          <Tap title="Medical history" icon={HeartPulse} tint="rose" onOpen={() => go('records', 'medical')}>
            {!context.clinical ? none('Not shown for your role') : conditions.length === 0 && context.alerts.length === 0 && reported.length === 0 && !context.medical_notes ? (
              <>
                {none('Nothing recorded yet')}
                <span>Ask and record before treatment.</span>
              </>
            ) : (
              <>
                {(conditions.length > 0 || context.alerts.length > 0) && (
                  <span className="flex flex-wrap gap-1.5">
                    {conditions.slice(0, 4).map((condition) => <Chip key={`${condition.key}-${condition.label}`} status="wait">{condition.label}</Chip>)}
                    {context.alerts.slice(0, 2).map((alert) => <Chip key={alert.id} status="urgent">{alert.text}</Chip>)}
                  </span>
                )}
                {reported.length > 0 && <span className="line-clamp-2">Takes {reported.join(', ')}</span>}
                {context.medical_notes && <span className="line-clamp-2">{context.medical_notes}</span>}
              </>
            )}
          </Tap>
          <Tap
            title="Pending"
            icon={FlaskConical}
            tint="violet"
            aside={pending > 0 ? <span className="grid h-6 min-w-6 place-items-center rounded-full bg-[#6D28D9] px-1.5 text-[12px] font-extrabold text-white">{pending}</span> : undefined}
            onOpen={() => (lab.length > 0 ? go('plans', 'lab') : go('files', 'documents'))}
          >
            {pending === 0 ? none('No lab work or report pending') : (
              <>
                {lab.slice(0, 2).map((order, index) => (
                  <span key={order.id ?? index} className="flex flex-col">
                    <span className="flex items-center justify-between gap-2">
                      <Main>{`${order.restoration ?? 'Lab case'}${order.teeth?.length ? ` · ${order.teeth.join(', ')}` : ''}`}</Main>
                      <Chip status="now">{order.status_label ?? humanize(order.status)}</Chip>
                    </span>
                    {(order.due || order.laboratory || order.lab) && <span>{[order.due ? `Due ${day(order.due)}` : null, order.laboratory ?? order.lab].filter(Boolean).join(' · ')}</span>}
                  </span>
                ))}
                {awaited.slice(0, 2).map((item) => (
                  <span key={item.name} className="flex items-center justify-between gap-2">
                    <Main>{item.name}</Main>
                    <Chip status="wait">{humanize(item.status)}</Chip>
                  </span>
                ))}
              </>
            )}
          </Tap>
          <Tap title="Next follow-up" icon={CalendarCheck} tint="green" onOpen={() => go('records', 'follow-ups')}>
            {followUp ? (
              <span className="flex items-center gap-3">
                <DateTile date={followUp.due_on} tint={followUp.overdue ? 'rose' : 'green'} />
                <span className="min-w-0">
                  <Main>{followUp.overdue ? 'Overdue' : day(followUp.due_on)}</Main>
                  {followUp.practitioner && <span className="block">{followUp.practitioner}</span>}
                  {followUp.reason && <span className="block">{followUp.reason}</span>}
                </span>
              </span>
            ) : appointment ? (
              <>
                <Main>{`${appointment.is_today ? 'Today' : appointment.date_label}, ${appointment.time_label}`}</Main>
                <span>Appointment{appointment.practitioner ? ` · ${appointment.practitioner}` : ''}</span>
              </>
            ) : overview ? none('None booked') : <Waiting error={null} lines={1} />}
          </Tap>
        </div>
      </div>

      <div className="grid gap-4 xl:grid-cols-12">
        <div className="min-w-0 xl:col-span-4">
          <Tap title="Last consultation" icon={History} tint="blue" aside={consultation?.date ? <span className="text-[11.5px] font-bold text-[#7B8CA3]">{shortDay(consultation.date)}</span> : undefined} onOpen={() => go('records', 'visits')}>
            {!overview ? <Waiting error={null} lines={2} /> : !consultation ? none('No consultation yet') : (
              <>
                <Main>{consultation.diagnosis ?? consultation.complaint ?? 'No diagnosis recorded'}</Main>
                {consultation.complaint && consultation.diagnosis && <span>{consultation.complaint}</span>}
                {(consultation.procedures?.length ?? 0) > 0 && <span>Done: {consultation.procedures!.join(', ')}</span>}
                {consultation.practitioner && <span>{consultation.practitioner}{consultation.signed ? '' : ' · not signed yet'}</span>}
                {(prescription?.medicines.length ?? 0) > 0 && (
                  <span className="mt-1 flex flex-wrap gap-1.5">
                    {prescription!.medicines.slice(0, 3).map((medicine) => <Chip key={medicine}>{medicine}</Chip>)}
                  </span>
                )}
              </>
            )}
          </Tap>
        </div>
        <div className="min-w-0 xl:col-span-8"><Journey props={props} go={go} /></div>
      </div>

      <RecentImages props={props} go={go} />
      {overview?.before_after && <BeforeAfterCard photos={overview.before_after} onOpenDocs={() => go('files', 'images')} />}
      {overview?.packages && <PackageCard packages={overview.packages} />}
      {overview?.advance && <AdvanceCard advance={overview.advance} />}
      {overview?.family && <FamilyCard family={overview.family} />}
    </div>
  );
}
