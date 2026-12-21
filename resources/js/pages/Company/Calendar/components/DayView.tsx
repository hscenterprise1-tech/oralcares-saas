import React from 'react';
import { CalendarDays, Check, Plus } from 'lucide-react';
import { inr } from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import {
  GROUPS,
  KINDS,
  clock,
  clockOf,
  formatDay,
  holidayOf,
  longDay,
  minutesUntil,
  parseDay,
  planLabel,
  styleOf,
  timeOf,
  type CalendarEvent,
} from '../calendar';
import { ArrowCircle, KindTile, OwnerBadge, StatusPills, completeTask } from './EventCard';

/** The seven days around the chosen one. */
export function WeekStrip({
  days,
  byDay,
  selected,
  weeklyOff,
  onSelect,
}: {
  days: string[];
  byDay: Map<string, CalendarEvent[]>;
  selected: string;
  weeklyOff: number[];
  onSelect: (day: string) => void;
}) {
  return (
    <div className="mb-3.5 grid grid-cols-7 gap-1.5 sm:gap-2">
      {days.map((day) => {
        const events = byDay.get(day) ?? [];
        const on = day === selected;
        const holiday = holidayOf(events);
        const off = weeklyOff.includes(parseDay(day).getDay());

        return (
          <button
            key={day}
            type="button"
            onClick={() => onSelect(day)}
            aria-pressed={on}
            aria-label={`${longDay(day)}, ${events.length} ${events.length === 1 ? 'entry' : 'entries'}${holiday ? `, ${holiday.title}` : ''}`}
            className={cn(
              'flex min-w-0 flex-col items-center gap-1 rounded-[22px] px-1 pb-2.5 pt-3 shadow-[0_1px_2px_rgba(16,24,40,.04),0_10px_24px_-14px_rgba(16,24,40,.2)] transition hover:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30',
              on ? 'bg-ovs-crm-ink text-white' : holiday ? 'bg-[linear-gradient(160deg,#FFE3EC,#FFF1E3)]' : off ? 'bg-[#F0EEFB]' : 'bg-white/90',
            )}
          >
            <span className={cn('text-[11px] font-semibold', on ? 'text-[#C3C9D8]' : 'text-ovs-crm-text-muted')}>{formatDay(day, { weekday: 'short' })}</span>
            <span className="text-[22px] font-light leading-[26px] tracking-[-0.04em] sm:text-[28px] sm:leading-[32px]">{parseDay(day).getDate()}</span>
            {/* One dot for each kind of thing on the day, never one for each entry, so a day with forty reads the same as a day with two. */}
            <span className="flex h-1.5 gap-[3px]" aria-hidden="true">
              {Array.from(new Set(events.map((event) => KINDS[event.kind].group))).map((group) => <span key={group} className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: GROUPS[group].dot }} />)}
            </span>
          </button>
        );
      })}
    </div>
  );
}

function Entry({ event, today, onOpen }: { event: CalendarEvent; today: string; onOpen: (event: CalendarEvent) => void }) {
  const style = styleOf(event);
  const meta = [...event.facts, event.amount !== null ? inr(event.amount) : null].filter(Boolean).join(' · ');

  return (
    <li className="sm:grid sm:grid-cols-[58px_minmax(0,1fr)] sm:gap-x-3.5">
      {/* A phone gives the card the whole width and writes the time inside it. */}
      <p className="hidden pt-[18px] text-right text-[12px] font-medium leading-[16px] tabular-nums text-ovs-crm-text-muted sm:block">
        {event.all_day ? 'All day' : clockOf(event).time}
        {!event.all_day && <span className="block text-[10px] uppercase">{clockOf(event).half}</span>}
      </p>

      <div className="relative min-w-0 border-[#DDE1EA] pb-2.5 sm:border-l-[1.5px] sm:border-dashed sm:pl-[18px]">
        <span aria-hidden="true" className="absolute -left-[5.5px] top-[21px] hidden h-2.5 w-2.5 rounded-full ring-4 ring-white sm:block" style={{ backgroundColor: style.dot }} />

        <article
          className={cn('min-w-0 rounded-[20px] p-3 sm:p-3.5', event.done && 'opacity-60')}
          style={{ background: `linear-gradient(100deg, ${style.soft}, #FFFFFF 92%)` }}
        >
          <div className="flex items-center gap-3 sm:gap-3.5">
            <KindTile event={event} />

            <button type="button" onClick={() => onOpen(event)} className="block min-w-0 flex-1 rounded-[8px] text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30">
              <span className="block text-[11px] font-semibold leading-[15px] sm:hidden" style={{ color: style.ink }}>
                {timeOf(event)} · {KINDS[event.kind].one}
              </span>
              <span className={cn('block break-words text-[14px] font-semibold leading-[19px] tracking-[-0.01em] text-ovs-crm-text-primary sm:text-[14.5px] sm:leading-[20px]', event.done && 'line-through')}>
                {event.title}
              </span>
              <span className="mt-0.5 hidden break-words text-[12.5px] leading-[18px] text-ovs-crm-text-secondary sm:block">
                {KINDS[event.kind].one}
                {meta && ` · ${meta}`}
              </span>
            </button>

            {event.owner && <div className="hidden sm:block"><OwnerBadge name={event.owner.name} /></div>}
            <ArrowCircle
              href={event.href}
              label={event.href ? `Open ${event.title}` : `Details of ${event.title}`}
              onClick={() => onOpen(event)}
            />
          </div>

          {/* Under the heading, starting where the title starts once there is width for that. */}
          <div className="sm:pl-[58px]">
            {meta && <p className="mt-2 break-words text-[12px] leading-[17px] text-ovs-crm-text-secondary sm:hidden">{meta}</p>}
            {event.notes && (
              <p className="mt-1.5 line-clamp-3 whitespace-pre-line break-words text-[12.5px] leading-[18px] text-ovs-crm-text-primary">{event.notes}</p>
            )}
            <div className="mt-2 flex flex-wrap items-center gap-1.5 empty:hidden">
              <StatusPills event={event} today={today} />
              {event.complete_url && (
                <button
                  type="button"
                  onClick={() => completeTask(event.complete_url as string)}
                  className="inline-flex items-center gap-1 rounded-full bg-ovs-crm-ink px-2.5 py-1 text-[11px] font-semibold leading-[15px] text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30 focus-visible:ring-offset-1"
                >
                  <Check className="h-3 w-3" aria-hidden="true" />
                  Mark done
                </button>
              )}
            </div>
          </div>
        </article>
      </div>
    </li>
  );
}

/** Entries a day shows before the rest wait behind a button, so a day with forty does not make the page forty cards long. */
export const DAY_LIMIT = 6;

/** What is waiting behind the button, in words: "34 Leads, 1 Payment". */
export const hiddenSummary = (events: CalendarEvent[]) =>
  Array.from(
    events.reduce((counts, event) => counts.set(event.kind, (counts.get(event.kind) ?? 0) + 1), new Map<CalendarEvent['kind'], number>()),
  )
    .sort((a, b) => b[1] - a[1])
    .slice(0, 3)
    .map(([kind, count]) => `${count} ${count === 1 ? KINDS[kind].one : KINDS[kind].label}`)
    .join(', ');

/** The chosen day, hour by hour. */
export function Timeline({
  day,
  today,
  events,
  weeklyOff,
  filtered,
  onOpen,
  onShowAll,
  onAddTask,
}: {
  day: string;
  today: string;
  events: CalendarEvent[];
  weeklyOff: number[];
  filtered: boolean;
  onOpen: (event: CalendarEvent) => void;
  /** Opens the whole day in a popup, for a day with more entries than the page shows. */
  onShowAll: () => void;
  onAddTask?: () => void;
}) {
  const now = new Date();
  const shown = events.slice(0, DAY_LIMIT);
  const hidden = events.slice(DAY_LIMIT);
  /* The line sits above the first timed entry still to come; after all of them, at the end. */
  const nowAt = day === today ? shown.findIndex((event) => !event.all_day && minutesUntil(event, now) >= 0) : -1;
  const showNowLast = day === today && nowAt === -1 && hidden.length === 0 && shown.some((event) => !event.all_day);
  const { time, half } = clock(now.getHours(), now.getMinutes());

  const nowLine = (
    <li className="mb-2.5 flex items-center gap-2 whitespace-nowrap text-[11.5px] font-semibold text-[#C62F23]">
      Now {time} {half}
      <span aria-hidden="true" className="h-[1.5px] flex-1 bg-[linear-gradient(90deg,#E5484D,transparent)]" />
    </li>
  );

  return (
    <section aria-label={longDay(day)} id="calendar-day" className="scroll-mt-24">
      <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2 px-1 sm:px-0">
        <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ovs-crm-text-primary sm:text-[17px]">{longDay(day)}</h2>
        <div className="flex flex-wrap items-center gap-2">
          {weeklyOff.includes(parseDay(day).getDay()) && (
            <span className="rounded-full px-2.5 py-1 text-[11px] font-semibold" style={{ backgroundColor: GROUPS.work.soft, color: GROUPS.work.ink }}>Weekly off</span>
          )}
          <span className="text-[12.5px] font-medium text-ovs-crm-text-secondary">{planLabel(events.length, day, today)}</span>
        </div>
      </div>

      {events.length === 0 ? (
        <div className="flex flex-col items-center gap-3 py-12 text-center">
          <span className="grid h-14 w-14 place-items-center rounded-[20px] text-white" style={{ background: `linear-gradient(145deg, ${GROUPS.work.from}, ${GROUPS.work.to})` }}>
            <CalendarDays className="h-6 w-6" aria-hidden="true" />
          </span>
          <p className="text-[14px] font-medium text-ovs-crm-text-secondary">{filtered ? 'Nothing matches these filters.' : 'This day is free.'}</p>
          {onAddTask && !filtered && (
            <button type="button" onClick={onAddTask} className="inline-flex items-center gap-1.5 rounded-full bg-ovs-crm-ink px-4 py-2 text-[12.5px] font-medium text-white">
              <Plus className="h-4 w-4" aria-hidden="true" />
              Add a task
            </button>
          )}
        </div>
      ) : (
        <ol>
          {shown.map((event, index) => (
            <React.Fragment key={event.id}>
              {index === nowAt && nowLine}
              <Entry event={event} today={today} onOpen={onOpen} />
            </React.Fragment>
          ))}
          {showNowLast && nowLine}
        </ol>
      )}

      {hidden.length > 0 && (
        <button
          type="button"
          onClick={onShowAll}
          aria-haspopup="dialog"
          className="mt-1 flex w-full flex-wrap items-center justify-center gap-x-2 rounded-[18px] bg-ovs-crm-surface-inset px-4 py-3 text-[13px] font-semibold text-ovs-crm-text-primary transition hover:bg-[#E9ECF4] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30"
        >
          See all {events.length}
          <span className="text-[12px] font-medium text-ovs-crm-text-secondary">+{hidden.length} more · {hiddenSummary(hidden)}</span>
        </button>
      )}
    </section>
  );
}
