import React, { useEffect, useState } from 'react';
import { Deferred, Head, router, usePoll } from '@inertiajs/react';
import { CompanyShell } from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import {
  GROUPS,
  KINDS,
  SURFACE,
  addDays,
  dayKey,
  daysBetween,
  formatDay,
  groupByDay,
  isToDo,
  parseDay,
  type CalendarEvent,
  type Group,
  type Kind,
  type Outlook,
  type View,
} from './calendar';
import { CalendarHeader } from './components/CalendarHeader';
import { FilterPanel } from './components/FilterPanel';
import { DayHighlights, HighlightsSkeleton, PeriodHighlights } from './components/Highlights';
import { Timeline, WeekStrip } from './components/DayView';
import { WeekView } from './components/WeekView';
import { MonthView } from './components/MonthView';
import { SidePanels, SideSkeleton } from './components/SidePanels';
import { AddHolidayDialog, AddTaskDialog, DayListDialog, EventDialog } from './components/Dialogs';

/**
 * Company → Calendar
 *
 * Everything with a date, for one person: work, sales dates, money, holidays and
 * leave, as a day, a week or a month. The server decides what each person may
 * see; this page only arranges and filters it.
 *
 * Every view opens on the same three cards, then shows its own shape of time.
 * Beside them sit "Needs you" and "Coming up", so nothing depends on the period
 * somebody happens to be looking at.
 */

/** What changes when somebody adds or finishes something elsewhere. */
const LIVE_PROPS = ['events', 'truncated', 'outlook'];

const REFRESH_EVERY = 60_000;

interface Props {
  view: View;
  date: string;
  from: string;
  to: string;
  today: string;
  events: CalendarEvent[];
  truncated: boolean;
  kinds: Kind[];
  weeklyOff: number[];
  me: number;
  assignees: { id: number; name: string }[];
  can: { addTask: boolean; addHoliday: boolean };
  outlook?: Outlook;
}

const plural = (count: number, one: string, many = `${one}s`) => `${count} ${count === 1 ? one : many}`;

/** Seven days to a bar, in the order the month grid shows them. */
const weeksOf = (days: string[]) => Array.from({ length: Math.ceil(days.length / 7) }, (_, index) => days.slice(index * 7, index * 7 + 7));

export default function CalendarIndex({ view, date, from, to, today, events, truncated, kinds, weeklyOff, me, assignees, can, outlook }: Props) {
  const [hidden, setHidden] = useState<Set<Kind>>(new Set());
  const [search, setSearch] = useState('');
  const [person, setPerson] = useState('all');
  const [filterOpen, setFilterOpen] = useState(false);
  const [picked, setPicked] = useState<string | null>(null);
  const [opened, setOpened] = useState<CalendarEvent | null>(null);
  const [listing, setListing] = useState<string | null>(null);
  const [adding, setAdding] = useState<{ what: 'task' | 'holiday'; day: string } | null>(null);

  /* Whatever anyone adds appears by itself: each minute, and as soon as this window is looked at again. */
  usePoll(REFRESH_EVERY, { only: LIVE_PROPS });

  useEffect(() => {
    const refresh = () => router.reload({ only: LIVE_PROPS });
    window.addEventListener('focus', refresh);

    return () => window.removeEventListener('focus', refresh);
  }, []);

  const month = date.slice(0, 7);
  const days = daysBetween(from, to);
  const periodDays = view === 'month' ? days.filter((day) => day.slice(0, 7) === month) : view === 'week' ? days : [date];

  const needle = search.trim().toLowerCase();
  const filtered = hidden.size > 0 || needle !== '' || person !== 'all';

  const matches = (event: CalendarEvent) => {
    if (hidden.has(event.kind)) return false;
    /* A holiday is everyone's, whoever's calendar is being read. */
    if (person !== 'all' && event.kind !== 'holiday' && String(event.owner?.id ?? '') !== person) return false;

    return needle === '' || [event.title, event.notes, event.owner?.name, ...event.facts].some((text) => text?.toLowerCase().includes(needle));
  };

  const byDay = groupByDay(events.filter(matches));
  const inPeriod = events.filter((event) => periodDays.includes(event.at.slice(0, 10)));
  const shown = periodDays.flatMap((day) => byDay.get(day) ?? []);
  const toDo = shown.filter(isToDo);

  /* The day written out under the month: the one pressed, else today, else the first with anything on it. */
  const monthDay =
    picked && periodDays.includes(picked)
      ? picked
      : periodDays.includes(today)
        ? today
        : (periodDays.find((day) => (byDay.get(day) ?? []).length > 0) ?? periodDays[0]);

  const onDay = (day: string) => (byDay.get(day) ?? []).length;
  const bars = view === 'month' ? weeksOf(days).map((week) => week.filter((day) => periodDays.includes(day)).reduce((sum, day) => sum + onDay(day), 0)) : periodDays.map(onDay);
  const peak = Math.max(0, ...bars);
  const busiest =
    peak === 0
      ? null
      : view === 'month'
        ? `in week ${bars.indexOf(peak) + 1} · ${peak}`
        : `on ${formatDay(periodDays[bars.indexOf(peak)], { weekday: 'long' })} · ${peak}`;

  const summary =
    view === 'day'
      ? `${formatDay(date, { weekday: 'long', day: 'numeric' })}${date === today ? ' · today' : ''} · ${
          toDo.length === 0 ? 'nothing to do' : `${plural(toDo.length, 'thing')} to do, ${toDo.filter((event) => event.done).length} already done`
        }`
      : view === 'week'
        ? `${formatDay(from, { day: 'numeric', month: 'short' })} – ${formatDay(to, { day: 'numeric', month: 'short' })} · ${plural(shown.length, 'entry', 'entries')}`
        : `${plural(shown.length, 'entry', 'entries')} this month`;

  const people = Array.from(
    new Map([...events, ...(outlook?.overdue ?? []), ...(outlook?.upcoming ?? [])].flatMap((event) => (event.owner ? [[event.owner.id, event.owner.name] as const] : []))),
  )
    .filter(([id]) => id !== me)
    .sort((a, b) => a[1].localeCompare(b[1]));

  /* A dialog follows the live entry, so it updates after "Mark done". */
  const dialogEvent = opened ? (events.find((event) => event.id === opened.id) ?? opened) : null;

  const go = (nextDate: string, nextView: View) =>
    router.get(route('company.calendar'), { view: nextView, date: nextDate }, { preserveState: true, preserveScroll: true, replace: true });

  const step = (direction: 1 | -1) => {
    const anchor = parseDay(date);

    if (view === 'day') return go(dayKey(addDays(anchor, direction)), view);
    if (view === 'week') return go(dayKey(addDays(anchor, 7 * direction)), view);
    return go(dayKey(new Date(anchor.getFullYear(), anchor.getMonth() + direction, 1)), view);
  };

  /* "Today" always means today; the other two keep the date being looked at. */
  const changeView = (next: View) => go(next === 'day' ? today : date, next);

  /* A faded day belongs to the next or last month, so pressing it turns the page. */
  const selectInMonth = (day: string) => {
    setPicked(day);
    if (day.slice(0, 7) !== month) go(day, 'month');
  };

  const toggle = (...wanted: Kind[]) =>
    setHidden((current) => {
      const next = new Set(current);
      const showing = wanted.some((kind) => !next.has(kind));

      for (const kind of wanted) {
        if (showing) next.add(kind);
        else next.delete(kind);
      }

      return next;
    });

  const clearFilters = () => {
    setHidden(new Set());
    setSearch('');
    setPerson('all');
  };

  /* A new entry starts on the day being looked at. */
  const chosen = view === 'day' ? date : view === 'month' ? monthDay : periodDays.includes(today) ? today : date;
  const addTaskOn = can.addTask ? (day: string) => setAdding({ what: 'task', day }) : undefined;
  const addTask = addTaskOn ? () => addTaskOn(chosen) : undefined;
  const addHoliday = can.addHoliday ? () => setAdding({ what: 'holiday', day: chosen }) : undefined;

  /* The key to the colours, and the quickest way to put one family away. */
  const legend = (
    <div className="mt-4 flex flex-wrap gap-x-4 gap-y-1 px-1 sm:px-0" role="group" aria-label="Show or hide">
      {(Object.keys(GROUPS) as Group[]).map((group) => {
        const members = kinds.filter((kind) => KINDS[kind].group === group);
        const on = members.some((kind) => !hidden.has(kind));

        if (members.length === 0) return null;

        return (
          <button
            key={group}
            type="button"
            aria-pressed={on}
            onClick={() => toggle(...members)}
            className={cn('flex items-center gap-1.5 rounded-full py-1 text-[12px] font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30', on ? 'text-ovs-crm-text-secondary' : 'text-ovs-crm-text-muted line-through')}
          >
            <span className="h-[9px] w-[9px] rounded-full" style={{ backgroundColor: on ? GROUPS[group].dot : '#C9CED8' }} aria-hidden="true" />
            {GROUPS[group].label}
          </button>
        );
      })}
    </div>
  );

  const card = cn(SURFACE, 'min-w-0 p-3 sm:p-5');

  return (
    <CompanyShell title="Calendar" rail={[]}>
      <Head title="Calendar — OralCares" />

      <div className="mx-auto max-w-[1360px]">
        <CalendarHeader
          date={date}
          view={view}
          summary={summary}
          search={search}
          filterOpen={filterOpen}
          filtered={filtered}
          onSearch={setSearch}
          onToggleFilter={() => setFilterOpen((current) => !current)}
          onView={changeView}
          onStep={step}
          onAddTask={addTask}
          onAddHoliday={addHoliday}
        />

        {filterOpen && (
          <FilterPanel
            kinds={kinds}
            hidden={hidden}
            inPeriod={inPeriod}
            people={people}
            me={me}
            person={person}
            filtered={filtered}
            onPerson={setPerson}
            onToggle={(kind) => toggle(kind)}
            onClear={clearFilters}
          />
        )}

        {view === 'day' ? (
          <>
            <Deferred data="outlook" fallback={<HighlightsSkeleton />}>
              {outlook ? (
                <DayHighlights
                  outlook={outlook}
                  date={date}
                  today={today}
                  entries={byDay.get(date) ?? []}
                  onOpen={setOpened}
                  onShowDay={() => document.getElementById('calendar-day')?.scrollIntoView({ behavior: 'smooth', block: 'start' })}
                  onShowOverdue={() => document.getElementById('calendar-overdue')?.scrollIntoView({ behavior: 'smooth', block: 'start' })}
                  onAddTask={addTask}
                />
              ) : (
                <HighlightsSkeleton />
              )}
            </Deferred>
            <WeekStrip days={days} byDay={byDay} selected={date} weeklyOff={weeklyOff} onSelect={(day) => go(day, 'day')} />
          </>
        ) : (
          <PeriodHighlights period={view} entries={shown} bars={bars} busiest={busiest} onAddTask={addTask} />
        )}

        {truncated && (
          <p className="mb-3 text-[12px] text-ovs-crm-text-secondary">
            This period has more entries than can be shown. Narrow it to a week or a day to see everything.
          </p>
        )}

        <div className={cn('grid grid-cols-1 items-start gap-3.5', view !== 'month' && 'min-[1080px]:grid-cols-[minmax(0,1fr)_340px]')}>
          <div className="min-w-0 space-y-3.5">
            {view === 'day' && (
              <div className={card}>
                <Timeline day={date} today={today} events={byDay.get(date) ?? []} weeklyOff={weeklyOff} filtered={filtered} onOpen={setOpened} onShowAll={() => setListing(date)} onAddTask={addTask} />
                {legend}
              </div>
            )}

            {view === 'week' && (
              <div className={card}>
                <WeekView days={days} byDay={byDay} today={today} weeklyOff={weeklyOff} onSelect={(day) => go(day, 'day')} onOpen={setOpened} onShowAll={setListing} onAddTask={addTaskOn} />
                {legend}
              </div>
            )}

            {view === 'month' && (
              <>
                <div className={card}>
                  <MonthView days={days} month={month} byDay={byDay} today={today} selected={monthDay} weeklyOff={weeklyOff} onSelect={selectInMonth} onOpen={setOpened} />
                  {legend}
                </div>
                <div className={card}>
                  <Timeline day={monthDay} today={today} events={byDay.get(monthDay) ?? []} weeklyOff={weeklyOff} filtered={filtered} onOpen={setOpened} onShowAll={() => setListing(monthDay)} onAddTask={addTaskOn ? () => addTaskOn(monthDay) : undefined} />
                </div>
              </>
            )}
          </div>

          <aside className={cn('grid min-w-0 grid-cols-1 items-start gap-3.5 sm:grid-cols-2 sm:items-stretch', view !== 'month' && 'min-[1080px]:grid-cols-1 min-[1080px]:items-start')} aria-label="Overdue and coming up">
            <Deferred data="outlook" fallback={<SideSkeleton />}>
              {outlook ? <SidePanels outlook={outlook} today={today} matches={matches} filtered={filtered} onOpen={setOpened} /> : <SideSkeleton />}
            </Deferred>
          </aside>
        </div>
      </div>

      <DayListDialog day={listing} events={listing ? (byDay.get(listing) ?? []) : []} today={today} onOpen={setOpened} onClose={() => setListing(null)} />
      <EventDialog event={dialogEvent} today={today} onClose={() => setOpened(null)} />
      {adding?.what === 'task' && <AddTaskDialog day={adding.day} me={me} assignees={assignees} onClose={() => setAdding(null)} />}
      {adding?.what === 'holiday' && <AddHolidayDialog day={adding.day} onClose={() => setAdding(null)} />}
    </CompanyShell>
  );
}
