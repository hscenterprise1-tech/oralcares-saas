import React, { useState } from 'react';
import { inr } from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { KINDS, SURFACE, formatDay, parseDay, styleOf, timeOf, type CalendarEvent, type Outlook } from '../calendar';

/** Rows a panel shows before it offers the rest. */
const ROWS = 4;

function Row({ event, note, onOpen }: { event: CalendarEvent; note: string; onOpen: (event: CalendarEvent) => void }) {
  const style = styleOf(event);

  return (
    <li className="border-t border-[#E9ECF2] first:border-t-0">
      <button
        type="button"
        onClick={() => onOpen(event)}
        className="flex w-full items-center gap-3 rounded-[16px] py-2.5 text-left hover:bg-ovs-crm-surface-inset focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30"
      >
        <span className="flex h-[46px] w-[46px] shrink-0 flex-col items-center justify-center rounded-[16px] leading-none" style={{ backgroundColor: style.soft, color: style.ink }}>
          <span className="text-[17px] font-semibold tabular-nums">{parseDay(event.at).getDate()}</span>
          <span className="mt-0.5 text-[10px] font-semibold">{formatDay(event.at, { month: 'short' })}</span>
        </span>
        <span className="min-w-0 flex-1">
          <span className="line-clamp-2 break-words text-[13px] font-semibold leading-[17.5px] text-ovs-crm-text-primary">{event.title}</span>
          <span className="mt-px block text-[11.5px] leading-[16px] text-ovs-crm-text-secondary">{note}</span>
        </span>
      </button>
    </li>
  );
}

function Panel({
  id,
  title,
  aside,
  events,
  total,
  emptyText,
  note,
  onOpen,
}: {
  id?: string;
  title: string;
  aside: React.ReactNode;
  events: CalendarEvent[];
  /** How many there are altogether, which may be more than were sent. */
  total: number;
  emptyText: string;
  note: (event: CalendarEvent) => string;
  onOpen: (event: CalendarEvent) => void;
}) {
  const [all, setAll] = useState(false);
  const shown = all ? events : events.slice(0, ROWS);

  return (
    <section id={id} aria-label={title} className={cn(SURFACE, 'scroll-mt-24 p-5')}>
      <div className="mb-1.5 flex items-center justify-between gap-2">
        <h2 className="text-[17px] font-semibold tracking-[-0.02em] text-ovs-crm-text-primary">{title}</h2>
        {aside}
      </div>

      {events.length === 0 ? (
        <p className="py-3 text-[12.5px] text-ovs-crm-text-secondary">{emptyText}</p>
      ) : (
        <ul>
          {shown.map((event) => <Row key={event.id} event={event} note={note(event)} onOpen={onOpen} />)}
        </ul>
      )}

      {events.length > ROWS && (
        <button type="button" onClick={() => setAll((current) => !current)} className="mt-1 text-[12px] font-semibold text-ovs-crm-text-primary underline-offset-2 hover:underline">
          {all ? 'Show fewer' : `Show ${events.length - ROWS} more`}
        </button>
      )}
      {all && total > events.length && <p className="mt-1 text-[11.5px] text-ovs-crm-text-muted">The {events.length} most recent of {total}.</p>}
    </section>
  );
}

const daysLate = (event: CalendarEvent, today: string) => Math.max(0, Math.round((parseDay(today).getTime() - parseDay(event.at).getTime()) / 86400000));

export function SidePanels({
  outlook,
  today,
  matches,
  filtered,
  onOpen,
}: {
  outlook: Outlook;
  today: string;
  matches: (event: CalendarEvent) => boolean;
  /** A filtered count is of the rows on hand; an unfiltered one is the server's total. */
  filtered: boolean;
  onOpen: (event: CalendarEvent) => void;
}) {
  const overdue = outlook.overdue.filter(matches);
  const upcoming = outlook.upcoming.filter(matches);
  const overdueTotal = filtered ? overdue.length : outlook.overdue_count;

  return (
    <>
      <Panel
        id="calendar-overdue"
        title="Needs you"
        aside={
          <span className={cn('rounded-full px-2.5 py-1 text-[11.5px] font-semibold tabular-nums', overdueTotal > 0 ? 'bg-[#FFE4E0] text-[#A8221B]' : 'bg-[#E3F6EC] text-[#0F6A44]')}>
            {overdueTotal} overdue
          </span>
        }
        events={overdue}
        total={overdueTotal}
        emptyText="Nothing is overdue."
        note={(event) => {
          const late = daysLate(event, today);
          return [event.amount !== null ? inr(event.amount) : event.owner?.name ?? KINDS[event.kind].one, late === 0 ? 'due today' : `${late} day${late === 1 ? '' : 's'} late`].join(' · ');
        }}
        onOpen={onOpen}
      />
      <Panel
        title="Coming up"
        aside={<span className="text-[12.5px] font-medium text-ovs-crm-text-secondary">7 days</span>}
        events={upcoming}
        total={filtered ? upcoming.length : outlook.upcoming_count}
        emptyText="Nothing in the next 7 days."
        note={(event) => [timeOf(event), event.owner?.name ?? KINDS[event.kind].one].join(' · ')}
        onOpen={onOpen}
      />
    </>
  );
}

export function SideSkeleton() {
  return (
    <section aria-label="Loading what is overdue and coming up" className={cn(SURFACE, 'animate-pulse space-y-3 p-5')}>
      <div className="h-4 w-24 rounded-full bg-ovs-crm-surface-inset" />
      {[0, 1, 2].map((row) => (
        <div key={row} className="flex items-center gap-3">
          <div className="h-[46px] w-[46px] rounded-[16px] bg-ovs-crm-surface-inset" />
          <div className="h-3 flex-1 rounded-full bg-ovs-crm-surface-inset" />
        </div>
      ))}
    </section>
  );
}
