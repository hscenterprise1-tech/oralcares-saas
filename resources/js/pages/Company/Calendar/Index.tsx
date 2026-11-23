import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { CrmButton, CrmCard, CrmPageHead } from '@/pages/Company/design';
import { OperationsShell } from '@/pages/Company/Operations/components/OperationsShell';

/**
 * Company → Calendar
 *
 * Demos, tasks, follow-ups, trial endings and renewals on one calendar, as a
 * month, a week or a day. Read-only: every item links to the page that owns it.
 *
 * Dates are taken from the server's own timestamps rather than converted in the
 * browser, so an all-day renewal never slips a day for someone whose computer is
 * set to another time zone.
 */

type Kind = 'demo' | 'task' | 'follow_up' | 'trial' | 'renewal';
type View = 'month' | 'week' | 'day';

interface CalendarEvent {
  id: string;
  kind: Kind;
  title: string;
  detail: string | null;
  at: string;
  all_day: boolean;
  href: string;
  done: boolean;
}

interface Props {
  view: View;
  date: string;
  from: string;
  to: string;
  today: string;
  events: CalendarEvent[];
  truncated: boolean;
}

const KINDS: Record<Kind, { label: string; hue: string }> = {
  demo: { label: 'Demos', hue: '#7C6FE0' },
  task: { label: 'Tasks', hue: '#2AA79B' },
  follow_up: { label: 'Follow-ups', hue: '#F59245' },
  trial: { label: 'Trials ending', hue: '#E0B21E' },
  renewal: { label: 'Renewals', hue: '#2F6BE4' },
};

const parseDay = (value: string) => {
  const [y, m, d] = value.slice(0, 10).split('-').map(Number);
  return new Date(y, m - 1, d);
};

const dayKey = (date: Date) =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

const addDays = (date: Date, days: number) => {
  const next = new Date(date);
  next.setDate(next.getDate() + days);
  return next;
};

const timeOf = (event: CalendarEvent) => (event.all_day ? 'All day' : event.at.slice(11, 16));

const longDay = (key: string) =>
  parseDay(key).toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' });

function EventChip({ event, compact = false }: { event: CalendarEvent; compact?: boolean }) {
  const { hue } = KINDS[event.kind];

  return (
    <Link
      href={event.href}
      title={`${timeOf(event)} · ${event.title}${event.detail ? ` · ${event.detail}` : ''}`}
      className={`flex min-w-0 items-center gap-1.5 rounded-[10px] px-1.5 py-1 text-left hover:bg-ovs-crm-surface-inset ${event.done ? 'opacity-55' : ''}`}
    >
      <span className="h-2 w-2 shrink-0 rounded-full" style={{ backgroundColor: hue }} aria-hidden />
      {! compact && <span className="w-12 shrink-0 text-[11px] tabular-nums text-ovs-crm-text-muted">{timeOf(event)}</span>}
      <span className={`min-w-0 truncate text-[12px] text-ovs-crm-text-primary ${event.done ? 'line-through' : ''}`}>{event.title}</span>
    </Link>
  );
}

export default function CalendarIndex({ view, date, from, to, today, events, truncated }: Props) {
  const [hidden, setHidden] = useState<Set<Kind>>(new Set());

  const visible = useMemo(() => events.filter((event) => ! hidden.has(event.kind)), [events, hidden]);

  const byDay = useMemo(() => {
    const map = new Map<string, CalendarEvent[]>();
    for (const event of visible) {
      const key = event.at.slice(0, 10);
      map.set(key, [...(map.get(key) ?? []), event]);
    }
    return map;
  }, [visible]);

  const go = (nextDate: string, nextView: View = view) =>
    router.get(route('company.calendar'), { view: nextView, date: nextDate }, { preserveState: true, preserveScroll: true, replace: true });

  const anchor = parseDay(date);

  const step = (direction: 1 | -1) => {
    if (view === 'day') return go(dayKey(addDays(anchor, direction)));
    if (view === 'week') return go(dayKey(addDays(anchor, 7 * direction)));
    return go(dayKey(new Date(anchor.getFullYear(), anchor.getMonth() + direction, 1)));
  };

  const title =
    view === 'month'
      ? anchor.toLocaleDateString('en-IN', { month: 'long', year: 'numeric' })
      : view === 'week'
        ? `${parseDay(from).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' })} – ${parseDay(to).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' })}`
        : longDay(date);

  const days: string[] = [];
  for (let cursor = parseDay(from); dayKey(cursor) <= to.slice(0, 10); cursor = addDays(cursor, 1)) days.push(dayKey(cursor));

  const toggle = (kind: Kind) =>
    setHidden((current) => {
      const next = new Set(current);
      if (next.has(kind)) next.delete(kind);
      else next.add(kind);
      return next;
    });

  const agenda = (keys: string[]) => {
    const withEvents = keys.filter((key) => (byDay.get(key) ?? []).length > 0);

    if (withEvents.length === 0) {
      return <p className="py-12 text-center text-[13px] text-ovs-crm-text-muted">Nothing scheduled in this period.</p>;
    }

    return (
      <div className="space-y-4">
        {withEvents.map((key) => (
          <div key={key}>
            <p className={`mb-1 text-[12px] font-semibold ${key === today ? 'text-ovs-crm-text-primary' : 'text-ovs-crm-text-secondary'}`}>
              {longDay(key)}{key === today && ' · today'}
            </p>
            <div className="space-y-0.5">
              {(byDay.get(key) ?? []).map((event) => <EventChip key={event.id} event={event} />)}
            </div>
          </div>
        ))}
      </div>
    );
  };

  return (
    <OperationsShell title="Calendar">
      <Head title="Calendar | Company" />

      <CrmPageHead
        eyebrow="Operations"
        title="Calendar"
        actions={
          <div className="flex flex-wrap items-center gap-2">
            <div className="flex overflow-hidden rounded-full border border-ovs-crm-border" role="group" aria-label="View">
              {(['month', 'week', 'day'] as View[]).map((option) => (
                <button
                  key={option}
                  type="button"
                  onClick={() => go(date, option)}
                  aria-pressed={view === option}
                  className={`px-3.5 py-1.5 text-[12px] font-medium capitalize ${view === option ? 'bg-ovs-crm-ink text-white' : 'bg-white text-ovs-crm-text-secondary hover:bg-ovs-crm-surface-inset'}`}
                >
                  {option}
                </button>
              ))}
            </div>
            <CrmButton size="sm" tone="secondary" onClick={() => go(today)}>Today</CrmButton>
          </div>
        }
      />

      <CrmCard className="p-5">
        <div className="mb-4 flex flex-wrap items-center gap-3">
          <button type="button" aria-label="Previous" onClick={() => step(-1)} className="flex h-8 w-8 items-center justify-center rounded-full border border-ovs-crm-border hover:bg-ovs-crm-surface-inset">
            <ChevronLeft className="h-4 w-4" />
          </button>
          <button type="button" aria-label="Next" onClick={() => step(1)} className="flex h-8 w-8 items-center justify-center rounded-full border border-ovs-crm-border hover:bg-ovs-crm-surface-inset">
            <ChevronRight className="h-4 w-4" />
          </button>
          <h2 className="text-[17px] font-semibold tracking-[-0.01em] text-ovs-crm-text-primary">{title}</h2>

          <div className="ml-auto flex flex-wrap gap-1.5">
            {(Object.keys(KINDS) as Kind[]).map((kind) => (
              <button
                key={kind}
                type="button"
                onClick={() => toggle(kind)}
                aria-pressed={! hidden.has(kind)}
                className={`flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11.5px] ${hidden.has(kind) ? 'border-ovs-crm-border text-ovs-crm-text-muted' : 'border-ovs-crm-border-strong text-ovs-crm-text-primary'}`}
              >
                <span className="h-2 w-2 rounded-full" style={{ backgroundColor: hidden.has(kind) ? '#C9CED8' : KINDS[kind].hue }} aria-hidden />
                {KINDS[kind].label}
              </button>
            ))}
          </div>
        </div>

        {truncated && (
          <p className="mb-3 text-[12px] text-ovs-crm-text-muted">
            This period has more items than can be shown. Narrow it to a week or a day to see everything.
          </p>
        )}

        {view === 'month' && (
          <>
            <div className="hidden md:block">
              <div className="grid grid-cols-7 border-b border-ovs-crm-border pb-1.5 text-center text-[11px] font-semibold uppercase tracking-[0.08em] text-ovs-crm-text-muted">
                {['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].map((name) => <div key={name}>{name}</div>)}
              </div>
              <div className="grid grid-cols-7">
                {days.map((key) => {
                  const dayEvents = byDay.get(key) ?? [];
                  const outside = key.slice(0, 7) !== date.slice(0, 7);

                  return (
                    <div key={key} className={`min-h-[104px] border-b border-r border-ovs-crm-border p-1.5 ${outside ? 'bg-ovs-crm-surface-inset/50' : ''}`}>
                      <button
                        type="button"
                        onClick={() => go(key, 'day')}
                        className={`mb-1 flex h-6 min-w-6 items-center justify-center rounded-full px-1 text-[12px] tabular-nums ${key === today ? 'bg-ovs-crm-ink font-semibold text-white' : outside ? 'text-ovs-crm-text-muted' : 'text-ovs-crm-text-primary'}`}
                        aria-label={`Open ${longDay(key)}`}
                      >
                        {parseDay(key).getDate()}
                      </button>
                      <div className="space-y-0.5">
                        {dayEvents.slice(0, 3).map((event) => <EventChip key={event.id} event={event} compact />)}
                        {dayEvents.length > 3 && (
                          <button type="button" onClick={() => go(key, 'day')} className="px-1.5 text-[11px] text-ovs-crm-text-muted hover:underline">
                            +{dayEvents.length - 3} more
                          </button>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            </div>

            {/* Below tablet width a seven-column grid is unreadable; the agenda is the same data. */}
            <div className="md:hidden">{agenda(days.filter((key) => key.slice(0, 7) === date.slice(0, 7)))}</div>
          </>
        )}

        {view === 'week' && agenda(days)}
        {view === 'day' && agenda([date.slice(0, 10)])}
      </CrmCard>
    </OperationsShell>
  );
}
