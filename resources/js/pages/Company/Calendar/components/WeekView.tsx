import React from 'react';
import { Plus } from 'lucide-react';
import { cn } from '@/lib/utils';
import { KINDS, formatDay, holidayOf, longDay, parseDay, styleOf, timeOf, type CalendarEvent } from '../calendar';
import { KindTile, StatusPills } from './EventCard';
import { DAY_LIMIT, hiddenSummary } from './DayView';

function Card({ event, today, onOpen }: { event: CalendarEvent; today: string; onOpen: (event: CalendarEvent) => void }) {
  const style = styleOf(event);

  return (
    <button
      type="button"
      onClick={() => onOpen(event)}
      className={cn(
        'flex h-full w-full min-w-0 items-center gap-3 rounded-[18px] p-3 text-left transition hover:-translate-y-px hover:shadow-[0_12px_26px_-16px_rgba(16,24,40,.45)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30',
        event.done && 'opacity-60',
      )}
      style={{ background: `linear-gradient(105deg, ${style.soft}, #FFFFFF 95%)` }}
    >
      <KindTile event={event} small />
      <span className="min-w-0 flex-1">
        <span className="block text-[11px] font-semibold leading-[15px]" style={{ color: style.ink }}>
          {timeOf(event)} · {KINDS[event.kind].one}
        </span>
        <span className={cn('line-clamp-2 break-words text-[13px] font-semibold leading-[18px] text-ovs-crm-text-primary', event.done && 'line-through')}>
          {event.title}
        </span>
        <span className="mt-1.5 flex flex-wrap gap-1 empty:hidden">
          <StatusPills event={event} today={today} />
        </span>
      </span>
    </button>
  );
}

/**
 * A week, a day to a row: the date on the left, what is on it beside it. A day
 * with nothing keeps its row, so the shape of the week is still visible.
 */
export function WeekView({
  days,
  byDay,
  today,
  weeklyOff,
  onSelect,
  onOpen,
  onShowAll,
  onAddTask,
}: {
  days: string[];
  byDay: Map<string, CalendarEvent[]>;
  today: string;
  weeklyOff: number[];
  onSelect: (day: string) => void;
  onOpen: (event: CalendarEvent) => void;
  /** Opens one day in a popup, for a day with more entries than the row shows. */
  onShowAll: (day: string) => void;
  onAddTask?: (day: string) => void;
}) {
  return (
    <ol className="space-y-2.5">
      {days.map((day) => {
        const events = byDay.get(day) ?? [];
        const holiday = holidayOf(events);
        const off = weeklyOff.includes(parseDay(day).getDay());
        const isToday = day === today;

        return (
          <li key={day} className="flex gap-2 sm:gap-3">
            <button
              type="button"
              onClick={() => onSelect(day)}
              aria-label={`Open ${longDay(day)}`}
              className={cn(
                'sticky top-2 flex w-[56px] shrink-0 flex-col items-center justify-center self-start rounded-[18px] transition hover:-translate-y-px focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30 sm:w-[74px]',
                /* A free day takes half the height, so the busy ones are what the eye lands on. */
                events.length > 0 ? 'py-2.5' : 'self-stretch py-1',
                isToday
                  ? 'bg-ovs-crm-ink text-white shadow-[0_12px_24px_-12px_rgba(14,17,22,.6)]'
                  : holiday
                    ? 'bg-[linear-gradient(160deg,#FFD9E6,#FFEBDA)] text-ovs-crm-text-primary'
                    : off
                      ? 'bg-[#F0EEFB] text-ovs-crm-text-primary'
                      : 'bg-[#F5F6FA] text-ovs-crm-text-primary',
              )}
            >
              <span className={cn('text-[11px] font-semibold', isToday ? 'text-[#C3C9D8]' : 'text-ovs-crm-text-muted')}>{formatDay(day, { weekday: 'short' })}</span>
              <span className={cn('font-light tracking-[-0.04em]', events.length > 0 ? 'text-[26px] leading-[30px] sm:text-[32px] sm:leading-[36px]' : 'text-[22px] leading-[26px]')}>
                {parseDay(day).getDate()}
              </span>
            </button>

            {events.length > 0 ? (
              <ul className="grid min-w-0 flex-1 grid-cols-1 gap-2 md:grid-cols-2 2xl:grid-cols-3">
                {events.slice(0, DAY_LIMIT).map((event) => (
                  <li key={event.id} className="min-w-0">
                    <Card event={event} today={today} onOpen={onOpen} />
                  </li>
                ))}
                {events.length > DAY_LIMIT && (
                  <li className="min-w-0 md:col-span-2 2xl:col-span-3">
                    <button
                      type="button"
                      onClick={() => onShowAll(day)}
                      aria-haspopup="dialog"
                      className="flex w-full flex-wrap items-center justify-center gap-x-2 rounded-[18px] bg-ovs-crm-surface-inset px-4 py-3 text-[13px] font-semibold text-ovs-crm-text-primary transition hover:bg-[#E9ECF4] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30"
                    >
                      See all {events.length}
                      <span className="text-[12px] font-medium text-ovs-crm-text-secondary">+{events.length - DAY_LIMIT} more · {hiddenSummary(events.slice(DAY_LIMIT))}</span>
                    </button>
                  </li>
                )}
              </ul>
            ) : (
              <div className="flex min-h-[48px] min-w-0 flex-1 items-center justify-between gap-2 rounded-[18px] border border-dashed border-[#DDE1EA] pl-4 pr-2">
                <span className="text-[12.5px] font-medium text-ovs-crm-text-muted">{off ? 'Weekly off' : 'Free'}</span>
                {onAddTask && (
                  <button
                    type="button"
                    onClick={() => onAddTask(day)}
                    aria-label={`Add a task on ${longDay(day)}`}
                    className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-white text-ovs-crm-text-primary shadow-[0_6px_16px_-8px_rgba(16,24,40,.35)] transition hover:bg-ovs-crm-ink hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30"
                  >
                    <Plus className="h-4 w-4" aria-hidden="true" />
                  </button>
                )}
              </div>
            )}
          </li>
        );
      })}
    </ol>
  );
}
