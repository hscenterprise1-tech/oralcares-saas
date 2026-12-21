import React from 'react';
import { cn } from '@/lib/utils';
import { GROUPS, KINDS, holidayOf, longDay, parseDay, styleOf, timeOf, type CalendarEvent } from '../calendar';

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

/** Names a cell writes out on a wide screen; narrower ones show one fewer. */
const NAMES = 3;

/* The fuller a day, the deeper its tint, so a busy stretch shows from across the room. */
const heat = (count: number) => (count >= 5 ? 'bg-[#DDD6FF]' : count >= 3 ? 'bg-[#E9E4FF]' : count >= 1 ? 'bg-[#F4F1FF]' : 'bg-[#F7F8FB]');

export function MonthView({
  days,
  month,
  byDay,
  today,
  selected,
  weeklyOff,
  onSelect,
  onOpen,
}: {
  days: string[];
  /** `YYYY-MM` of the month on screen; days outside it are faded. */
  month: string;
  byDay: Map<string, CalendarEvent[]>;
  today: string;
  /** The day written out under the grid. */
  selected: string;
  weeklyOff: number[];
  onSelect: (day: string) => void;
  onOpen: (event: CalendarEvent) => void;
}) {
  return (
    <div className="grid grid-cols-7 gap-1 sm:gap-1.5">
      {WEEKDAYS.map((name) => (
        <div key={name} aria-hidden="true" className="pb-1 text-center text-[11px] font-semibold text-ovs-crm-text-muted sm:pl-2.5 sm:text-left">{name}</div>
      ))}

      {days.map((day) => {
        const events = byDay.get(day) ?? [];
        const outside = day.slice(0, 7) !== month;
        const holiday = holidayOf(events);
        const on = day === selected;
        const isToday = day === today;
        const off = weeklyOff.includes(parseDay(day).getDay());
        const others = events.filter((event) => event !== holiday);
        /* A wide screen names NAMES entries, a narrower one names one fewer; the holiday takes a line of its own. */
        const namedWide = Math.min(others.length, holiday ? NAMES - 1 : NAMES);
        const namedNarrow = Math.min(others.length, holiday ? NAMES - 2 : NAMES - 1);
        const hiddenWide = others.length - namedWide;
        const hiddenNarrow = others.length - namedNarrow;

        return (
          <div
            key={day}
            onClick={() => onSelect(day)}
            className={cn(
              'flex min-h-[54px] min-w-0 cursor-pointer flex-col items-center gap-1 rounded-[15px] px-0.5 py-1.5 transition sm:min-h-[112px] sm:items-stretch sm:rounded-[20px] sm:p-1.5',
              on
                ? 'bg-ovs-crm-ink shadow-[0_16px_30px_-16px_rgba(14,17,22,.75)]'
                : outside
                  ? 'bg-transparent'
                  : holiday
                    ? 'bg-[linear-gradient(160deg,#FFD9E6,#FFEBDA)]'
                    : off && events.length === 0
                      ? 'bg-[#F0EEFB]'
                      : heat(events.length),
              !on && 'hover:-translate-y-0.5 hover:shadow-[0_12px_26px_-16px_rgba(16,24,40,.45)]',
              isToday && !on && 'ring-2 ring-ovs-crm-ink',
            )}
          >
            <button
              type="button"
              onClick={(e) => {
                e.stopPropagation();
                onSelect(day);
              }}
              aria-pressed={on}
              aria-label={`${longDay(day)}, ${events.length} ${events.length === 1 ? 'entry' : 'entries'}${holiday ? `, ${holiday.title}` : ''}`}
              className="flex items-center justify-center gap-1 rounded-full focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/40 sm:justify-between sm:px-1"
            >
              <span className={cn('text-[17px] font-light leading-[22px] tracking-[-0.03em] tabular-nums sm:text-[21px] sm:leading-[26px]', on ? 'text-white' : outside ? 'text-ovs-crm-text-muted' : 'text-ovs-crm-text-primary')}>
                {parseDay(day).getDate()}
              </span>
              {events.length > 0 && !outside && (
                <span className={cn('hidden h-[19px] min-w-[19px] place-items-center rounded-full px-1 text-[10.5px] font-semibold tabular-nums sm:grid', on ? 'bg-white text-ovs-crm-ink' : 'bg-ovs-crm-ink text-white')}>
                  {events.length}
                </span>
              )}
            </button>

            {/* A phone shows a dot for each entry; the names are written under the grid. */}
            <span className="flex h-1.5 justify-center gap-[3px] sm:hidden" aria-hidden="true">
              {Array.from(new Set(events.map((event) => KINDS[event.kind].group))).map((group) => <span key={group} className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: GROUPS[group].dot }} />)}
            </span>

            <div className={cn('hidden min-w-0 space-y-[3px] sm:block', outside && 'opacity-55')}>
              {holiday && (
                <p className={cn('truncate rounded-[9px] px-1.5 py-[3px] text-[11px] font-semibold leading-[14px]', on ? 'bg-[#E04C82] text-white' : 'bg-[#AC1F55] text-white')} title={holiday.title}>
                  {holiday.title}
                </p>
              )}
              {others.slice(0, holiday ? NAMES - 1 : NAMES).map((event, index) => (
                <button
                  key={event.id}
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation();
                    onOpen(event);
                  }}
                  title={`${timeOf(event)} · ${event.title}${event.warnings.length ? ` · ${event.warnings.join(', ')}` : ''}`}
                  className={cn(
                    'flex w-full min-w-0 items-center gap-1 rounded-[9px] bg-white px-1.5 py-[3px] text-left shadow-[0_2px_6px_-3px_rgba(16,24,40,.25)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/40',
                    index >= (holiday ? NAMES - 2 : NAMES - 1) && 'hidden xl:flex',
                    event.done && 'opacity-60',
                    event.warnings.length > 0 && 'ring-1 ring-[#E5484D]',
                  )}
                >
                  <span className="h-1.5 w-1.5 shrink-0 rounded-full" style={{ backgroundColor: styleOf(event).dot }} aria-hidden="true" />
                  <span className={cn('truncate text-[11px] font-semibold leading-[14px] text-ovs-crm-text-primary', event.done && 'line-through')}>{event.title}</span>
                </button>
              ))}
              {[
                { hidden: hiddenWide, only: 'hidden xl:block' },
                { hidden: hiddenNarrow, only: 'block xl:hidden' },
              ].map(({ hidden, only }) => hidden > 0 && (
                <button
                  key={only}
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation();
                    onSelect(day);
                  }}
                  aria-label={`${hidden} more on ${longDay(day)}`}
                  className={cn(only, 'w-full rounded-[9px] px-1.5 py-[2px] text-left text-[11px] font-semibold leading-[14px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/40', on ? 'text-white' : 'text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary')}
                >
                  +{hidden} more
                </button>
              ))}
            </div>
          </div>
        );
      })}
    </div>
  );
}
