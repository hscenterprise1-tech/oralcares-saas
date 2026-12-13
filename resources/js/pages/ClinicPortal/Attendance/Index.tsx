import { useState, type FormEvent } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { CalendarCheck, CalendarOff, ChevronLeft, ChevronRight, CircleHelp, LogIn, LogOut, Pencil, Plus, Trash2, UserCheck, UserX } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button, IconButton } from '@/clinic/ui/Button';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { DatePicker } from '@/clinic/ui/DatePicker';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { EmptyState } from '@/clinic/ui/states';
import { LinkTabs } from '@/clinic/ui/Tabs';
import { cn } from '@/lib/utils';
import { KpiCard } from '../CommandCenter/sections';

type Mark = 'present' | 'half_day' | 'absent';
type State = Mark | 'leave' | 'day_off' | 'not_marked';

interface Day {
  employee_id: number;
  state: State;
  late: boolean;
  check_in: string | null;
  check_out: string | null;
  minutes: number | null;
  note: string | null;
  duty: { from: string; to: string } | null;
}

interface Totals {
  present: number;
  half_day: number;
  absent: number;
  leave: number;
  late: number;
  hours: number;
}

interface Person {
  id: number;
  name: string;
  role: string | null;
  mark_url: string;
  roster_url: string;
}

interface Roster {
  days: number[];
  from: string;
  to: string;
  shift_id: number | null;
}

interface Shift {
  id: number;
  name: string;
  from: string;
  to: string;
  save_url: string;
  delete_url: string;
}

/** `AttendanceController::index`: the server is the contract. */
interface Props {
  view: 'day' | 'month' | 'roster';
  date: string;
  today: string;
  earliest: string;
  month: string;
  me: (Day & { name: string }) | null;
  mine: Totals | null;
  people: Person[];
  days: Day[];
  months: Record<string, Totals> | null;
  rosters: Record<string, Roster> | null;
  shifts: Shift[];
  can: { manage: boolean };
  links: { new_shift: string; index: string; check_in: string; check_out: string };
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const MARKS: { key: Mark; label: string; on: string }[] = [
  { key: 'present', label: 'Present', on: 'bg-[#047857] text-white shadow-sm' },
  { key: 'half_day', label: 'Half day', on: 'bg-[#B45309] text-white shadow-sm' },
  { key: 'absent', label: 'Absent', on: 'bg-[#BE123C] text-white shadow-sm' },
];
/** Monday first, as a duty week is read; the numbers are the server's (0 = Sunday). */
const WEEK: [number, string][] = [[1, 'Mon'], [2, 'Tue'], [3, 'Wed'], [4, 'Thu'], [5, 'Fri'], [6, 'Sat'], [0, 'Sun']];

const pad = (value: number) => String(value).padStart(2, '0');
const clock = (time: string) => {
  const [hours = 0, minutes = 0] = time.split(':').map(Number);

  return `${((hours + 11) % 12) + 1}:${pad(minutes)} ${hours < 12 ? 'AM' : 'PM'}`;
};
const longDay = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' });
const longMonth = (month: string) => new Date(`${month}-01T00:00:00`).toLocaleDateString('en-IN', { month: 'long', year: 'numeric' });
const addDays = (iso: string, by: number) => {
  const day = new Date(`${iso}T00:00:00`);
  day.setDate(day.getDate() + by);

  return `${day.getFullYear()}-${pad(day.getMonth() + 1)}-${pad(day.getDate())}`;
};
const addMonths = (month: string, by: number) => {
  const [year = 0, number = 1] = month.split('-').map(Number);
  const day = new Date(year, number - 1 + by, 1);

  return `${day.getFullYear()}-${pad(day.getMonth() + 1)}`;
};
const count = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;
const isMark = (state: State): state is Mark => MARKS.some((mark) => mark.key === state);

/** The day in one line: the times if there are any, else why there are none. */
function story(day: Day): string {
  if (day.check_in) {
    if (!day.check_out) {
      return `Came at ${clock(day.check_in)}`;
    }
    const worked = day.minutes !== null ? ` · ${Math.floor(day.minutes / 60)}h ${day.minutes % 60}m` : '';

    return `${clock(day.check_in)} to ${clock(day.check_out)}${worked}`;
  }

  switch (day.state) {
    case 'present':
      return 'Marked present';
    case 'half_day':
      return 'Marked half day';
    case 'absent':
      return 'Marked absent';
    case 'leave':
      return 'On approved leave';
    case 'day_off':
      return 'Weekly day off';
    default:
      return day.duty ? `Not marked yet · duty ${clock(day.duty.from)} to ${clock(day.duty.to)}` : 'Not marked yet';
  }
}

export default function AttendanceIndex(props: Props) {
  return (
    <ClinicPortalShell title="Attendance">
      <AttendancePage {...props} />
    </ClinicPortalShell>
  );
}

/** Attendance: everyone checks themselves in; whoever manages the team also gets the day, the month and the duty hours. */
function AttendancePage(props: Props) {
  const { view, can, me, mine, people, links, today } = props;

  return (
    <div className="w-full pb-12">
      <PageHeader
        icon={CalendarCheck}
        title="Attendance"
        description={can.manage ? 'Who came, who is away, and when each person is on duty.' : 'Check in when you reach the clinic, check out when you leave.'}
      />

      {me && <MyDay me={me} mine={mine} today={today} links={links} />}

      {can.manage && (
        <>
          <LinkTabs
            label="Attendance views"
            className="mb-4"
            tabs={[
              { key: 'day', label: 'Day by day', href: links.index, active: view === 'day' },
              { key: 'month', label: 'Month', href: `${links.index}?view=month`, active: view === 'month' },
              { key: 'roster', label: 'Shifts (duty hours)', href: `${links.index}?view=roster`, active: view === 'roster' },
            ]}
          />
          {people.length === 0 ? (
            <EmptyState title="No staff yet" description="Add your team on the Staff page, then mark their attendance here." />
          ) : view === 'month' ? (
            <MonthView {...props} />
          ) : view === 'roster' ? (
            <RosterView {...props} />
          ) : (
            <DayView {...props} />
          )}
        </>
      )}
    </div>
  );
}

function MyDay({ me, mine, today, links }: { me: Day & { name: string }; mine: Totals | null; today: string; links: Props['links'] }) {
  const [busy, setBusy] = useState(false);
  const { errors } = usePage().props;
  const send = (url: string) => router.post(url, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

  return (
    <section aria-label="Your attendance today" className={cn(SURFACE, 'mb-5 flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:p-5')}>
      <div className="flex min-w-0 flex-1 items-center gap-3.5">
        <PersonAvatar name={me.name} />
        <div className="min-w-0">
          <p className="text-[12px] font-semibold text-cx-text-3">Your day · {longDay(today)}</p>
          <p className="mt-0.5 text-[17px] font-bold leading-6 text-cx-text">
            {me.state === 'not_marked' ? 'You have not checked in yet' : story(me)}
            {me.late && <span className="ml-2 rounded-full bg-cx-amber-bg px-2 py-0.5 align-middle text-[11.5px] font-bold text-cx-amber-ink">Late</span>}
          </p>
          {mine && (
            <p className="mt-1 text-[12.5px] text-cx-text-2">
              This month: {count(mine.present, 'day present', 'days present')}
              {mine.half_day > 0 && ` · ${count(mine.half_day, 'half day', 'half days')}`}
              {mine.absent > 0 && ` · ${count(mine.absent, 'day absent', 'days absent')}`}
              {mine.leave > 0 && ` · ${count(mine.leave, 'day', 'days')} on leave`}
              {mine.late > 0 && ` · late ${count(mine.late, 'time', 'times')}`}
            </p>
          )}
          {errors.attendance && <p role="alert" className="mt-1 text-[12.5px] font-semibold text-cx-rose-ink">{errors.attendance}</p>}
        </div>
      </div>
      {me.check_out ? (
        <span className="w-fit rounded-full bg-cx-green-bg px-4 py-2 text-[13px] font-bold text-cx-green-ink">Done for today</span>
      ) : me.check_in ? (
        <Button tone="primary" size="lg" icon={LogOut} loading={busy} onClick={() => send(links.check_out)}>Check out</Button>
      ) : (
        <Button tone="primary" size="lg" icon={LogIn} loading={busy} onClick={() => send(links.check_in)}>Check in</Button>
      )}
    </section>
  );
}

type Group = 'came' | 'absent' | 'away' | 'unmarked';

const groupOf = (state: State): Group => {
  if (state === 'present' || state === 'half_day') {
    return 'came';
  }
  if (state === 'absent') {
    return 'absent';
  }

  return state === 'not_marked' ? 'unmarked' : 'away';
};

/** One day for the whole team. The four cards always add up to everyone, and each one filters the list. */
function DayView({ people, days, date, today, earliest, links }: Props) {
  const [group, setGroup] = useState<Group | null>(null);
  const [editing, setEditing] = useState<number | null>(null);
  const [busy, setBusy] = useState<number | null>(null);
  const byId = new Map(days.map((day) => [day.employee_id, day]));
  const rows = people.flatMap((person) => {
    const day = byId.get(person.id);

    return day ? [{ person, day }] : [];
  });
  const totals: Record<Group, number> = { came: 0, absent: 0, away: 0, unmarked: 0 };
  rows.forEach(({ day }) => totals[groupOf(day.state)]++);
  const late = rows.filter(({ day }) => day.late).length;
  const halves = rows.filter(({ day }) => day.state === 'half_day').length;
  const shown = group ? rows.filter(({ day }) => groupOf(day.state) === group) : rows;
  const edited = rows.find(({ person }) => person.id === editing);
  const everyone = `of ${count(rows.length, 'person', 'people')}`;
  const pick = (next: Group) => setGroup(group === next ? null : next);
  const open = (iso: string) => router.get(links.index, { date: iso }, { preserveScroll: true });
  const mark = (person: Person, status: Mark) =>
    router.put(person.mark_url, { date, status }, { preserveScroll: true, onStart: () => setBusy(person.id), onFinish: () => setBusy(null) });

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-2">
        <IconButton icon={ChevronLeft} label="Day before" tone="secondary" disabled={date <= earliest} onClick={() => open(addDays(date, -1))} />
        <div className="w-[165px]">
          <DatePicker aria-label="Day" value={date} min={earliest} max={today} onChange={(value) => value && open(value)} />
        </div>
        <IconButton icon={ChevronRight} label="Day after" tone="secondary" disabled={date >= today} onClick={() => open(addDays(date, 1))} />
        {date !== today && <Button size="sm" onClick={() => open(today)}>Today</Button>}
        <h2 className="w-full text-[15px] font-bold text-cx-text sm:ml-2 sm:w-auto">{date === today ? `Today, ${longDay(date)}` : longDay(date)}</h2>
      </div>

      <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <KpiCard
          tone="mint" icon={UserCheck} label="Came to work" shortLabel="Came" period={everyone} description="People who came to work"
          value={String(totals.came)} note={[halves ? `${halves} on a half day` : null, late ? `${late} came late` : null].filter(Boolean).join(' · ') || 'Nobody was late'}
          href={null} onSelect={() => pick('came')} active={group === 'came'}
        />
        <KpiCard
          tone="rose" icon={UserX} label="Absent" period={everyone} description="People marked absent"
          value={String(totals.absent)} note="Marked as not coming" href={null} onSelect={() => pick('absent')} active={group === 'absent'}
        />
        <KpiCard
          tone="violet" icon={CalendarOff} label="Leave or day off" shortLabel="Away" period={everyone} description="People on leave or on their day off"
          value={String(totals.away)} note="Not expected at work" href={null} onSelect={() => pick('away')} active={group === 'away'}
        />
        <KpiCard
          tone="amber" icon={CircleHelp} label="Not marked" period={everyone} description="People not marked yet"
          value={String(totals.unmarked)} note={totals.unmarked ? 'Mark them in the list below' : 'Everyone is marked'} href={null} onSelect={() => pick('unmarked')} active={group === 'unmarked'}
        />
      </div>

      {shown.length === 0 ? (
        <EmptyState title="Nobody here" description="No one is in this group on this day." action={<Button onClick={() => setGroup(null)}>Show everyone</Button>} />
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-cx-line/60')}>
          {shown.map(({ person, day }) => (
            <li key={person.id} className="flex flex-col gap-3 p-4 md:flex-row md:items-center">
              <div className="flex min-w-0 flex-1 items-center gap-3">
                <PersonAvatar name={person.name} />
                <div className="min-w-0">
                  <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span className="break-words text-[14px] font-bold text-cx-text">{person.name}</span>
                    {person.role && <span className="text-[12px] text-cx-text-3">{person.role}</span>}
                    {day.late && <span className="rounded-full bg-cx-amber-bg px-2 py-0.5 text-[11px] font-bold text-cx-amber-ink">Late</span>}
                  </p>
                  <p className={cn('mt-0.5 text-[12.5px]', day.state === 'not_marked' ? 'font-semibold text-cx-amber-ink' : 'text-cx-text-2')}>{story(day)}</p>
                  {day.note && <p className="mt-0.5 break-words text-[12px] text-cx-text-3">Note: {day.note}</p>}
                </div>
              </div>
              <div className="flex items-center gap-2">
                <div role="group" aria-label={`Mark ${person.name}`} className="grid flex-1 grid-cols-3 gap-1 rounded-full border border-[#D6E7EC] bg-[#F4F9FB] p-1 md:w-[280px] md:flex-none">
                  {MARKS.map((option) => (
                    <button
                      key={option.key}
                      type="button"
                      aria-pressed={day.state === option.key}
                      disabled={busy === person.id}
                      onClick={() => day.state !== option.key && mark(person, option.key)}
                      className={cn(
                        'min-h-9 whitespace-nowrap rounded-full px-2 text-[12.5px] font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0891B2] disabled:opacity-60 [@media(pointer:coarse)]:min-h-11',
                        day.state === option.key ? option.on : 'text-cx-text-2 hover:bg-white hover:text-cx-text',
                      )}
                    >
                      {option.label}
                    </button>
                  ))}
                </div>
                <IconButton icon={Pencil} label={`Times and note for ${person.name}`} tone="secondary" onClick={() => setEditing(person.id)} />
              </div>
            </li>
          ))}
        </ul>
      )}

      {edited && <DayDialog person={edited.person} day={edited.day} date={date} onClose={() => setEditing(null)} />}
    </>
  );
}

/** A day in full: the mark, when they came and left, and a note. */
function DayDialog({ person, day, date, onClose }: { person: Person; day: Day; date: string; onClose: () => void }) {
  const form = useForm({
    date,
    status: (isMark(day.state) ? day.state : 'present') as Mark,
    check_in: day.check_in ?? '',
    check_out: day.check_out ?? '',
    note: day.note ?? '',
  });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.put(person.mark_url, { preserveScroll: true, onSuccess: onClose });
  };
  const remove = () => router.put(person.mark_url, { date, status: null }, { preserveScroll: true, onSuccess: onClose });

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="sm"
      title={person.name}
      description={longDay(date)}
      footer={
        <>
          {isMark(day.state) && <Button tone="ghost" className="mr-auto" onClick={remove}>Remove mark</Button>}
          <Button onClick={onClose}>Cancel</Button>
          <Button tone="primary" type="submit" form="attendance-day" loading={form.processing}>Save</Button>
        </>
      }
    >
      <form id="attendance-day" onSubmit={submit} className="space-y-4">
        <div role="group" aria-label="Attendance" className="grid grid-cols-3 gap-1 rounded-full border border-[#D6E7EC] bg-[#F4F9FB] p-1">
          {MARKS.map((option) => (
            <button
              key={option.key}
              type="button"
              aria-pressed={form.data.status === option.key}
              onClick={() => form.setData('status', option.key)}
              className={cn('min-h-10 rounded-full text-[13px] font-semibold', form.data.status === option.key ? option.on : 'text-cx-text-2 hover:bg-white')}
            >
              {option.label}
            </button>
          ))}
        </div>
        {form.data.status !== 'absent' && (
          <div className="grid grid-cols-2 gap-3">
            <Field label="Came at" htmlFor="check-in" error={form.errors.check_in}>
              <Input id="check-in" type="time" value={form.data.check_in} onChange={(event) => form.setData('check_in', event.target.value)} />
            </Field>
            <Field label="Left at" htmlFor="check-out" error={form.errors.check_out}>
              <Input id="check-out" type="time" value={form.data.check_out} onChange={(event) => form.setData('check_out', event.target.value)} />
            </Field>
          </div>
        )}
        <Field label="Note" htmlFor="attendance-note" error={form.errors.note}>
          <Input id="attendance-note" maxLength={200} placeholder="Optional, e.g. left early for a bank visit" value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
        </Field>
        {form.errors.date && <Notice tone="danger">{form.errors.date}</Notice>}
      </form>
    </Modal>
  );
}

const COLUMNS: { key: keyof Totals; label: string; ink: string }[] = [
  { key: 'present', label: 'Present', ink: 'text-cx-green-ink' },
  { key: 'half_day', label: 'Half days', ink: 'text-cx-amber-ink' },
  { key: 'absent', label: 'Absent', ink: 'text-cx-rose-ink' },
  { key: 'leave', label: 'On leave', ink: 'text-cx-violet-ink' },
  { key: 'late', label: 'Late', ink: 'text-cx-amber-ink' },
  { key: 'hours', label: 'Hours', ink: 'text-cx-text' },
];

function MonthView({ people, months, month, today, links }: Props) {
  const open = (value: string) => router.get(links.index, { view: 'month', month: value }, { preserveScroll: true });
  const grid = 'lg:grid-cols-[minmax(0,2fr)_repeat(6,minmax(0,1fr))]';

  return (
    <>
      <div className="mb-3 flex items-center gap-2">
        <IconButton icon={ChevronLeft} label="Month before" tone="secondary" onClick={() => open(addMonths(month, -1))} />
        <h2 className="min-w-[140px] text-center text-[15px] font-bold text-cx-text">{longMonth(month)}</h2>
        <IconButton icon={ChevronRight} label="Month after" tone="secondary" disabled={month >= today.slice(0, 7)} onClick={() => open(addMonths(month, 1))} />
      </div>

      <div className={cn(SURFACE, 'overflow-hidden')}>
        <div aria-hidden="true" className={cn('hidden gap-2 border-b border-cx-line/60 bg-[#F4F9FB] px-5 py-2.5 text-[12px] font-bold text-cx-text-3 lg:grid', grid)}>
          <span>Staff</span>
          {COLUMNS.map((column) => (
            <span key={column.key} className="text-center">{column.label}</span>
          ))}
        </div>
        <ul className="divide-y divide-cx-line/60">
          {people.map((person) => (
            <li key={person.id} className={cn('grid grid-cols-3 items-center gap-2 px-4 py-3 lg:px-5', grid)}>
              <div className="col-span-3 flex min-w-0 items-center gap-3 lg:col-span-1">
                <PersonAvatar name={person.name} />
                <span className="min-w-0 break-words text-[13.5px] font-bold text-cx-text">{person.name}</span>
              </div>
              {COLUMNS.map((column) => {
                const value = months?.[person.id]?.[column.key] ?? 0;

                return (
                  <div key={column.key} className="rounded-xl bg-[#F4F9FB] px-2 py-1.5 text-center lg:bg-transparent lg:p-0">
                    <span className="block text-[11px] text-cx-text-3 lg:sr-only">{column.label}</span>
                    <span className={cn('block text-[15px] font-bold tabular-nums', value ? column.ink : 'text-cx-text-3')}>{value}</span>
                  </div>
                );
              })}
            </li>
          ))}
        </ul>
      </div>
      <p className="mt-3 text-[12.5px] text-cx-text-2">Payroll takes absent days and half days off the pay. A day nobody marked is not counted as absent.</p>
    </>
  );
}

function RosterView({ people, rosters, shifts, links }: Props) {
  const [editing, setEditing] = useState<Person | null>(null);
  const [shiftDialog, setShiftDialog] = useState<Shift | 'new' | null>(null);

  return (
    <>
      <section aria-label="Shifts" className={cn(SURFACE, 'mb-4 p-4')}>
        <div className="flex items-center justify-between gap-3">
          <div>
            <h2 className="text-[14px] font-bold text-cx-text">Shifts</h2>
            <p className="mt-0.5 text-[12.5px] text-cx-text-2">Name a shift once, then put people on it. Changing a shift changes the hours of everyone on it.</p>
          </div>
          <Button size="sm" icon={Plus} onClick={() => setShiftDialog('new')}>Add shift</Button>
        </div>
        {shifts.length === 0 ? (
          <p className="mt-3 text-[12.5px] text-cx-text-2">No shifts yet, for example Morning 09:00 to 14:00 and Evening 14:00 to 20:00.</p>
        ) : (
          <ul className="mt-3 flex flex-wrap gap-2">
            {shifts.map((shift) => (
              <li key={shift.id} className="flex items-center gap-2 rounded-xl bg-cx-slate-bg py-1.5 pl-3 pr-1.5">
                <span className="text-[13px] font-bold text-cx-text">{shift.name}</span>
                <span className="text-[12.5px] text-cx-text-2">{clock(shift.from)} to {clock(shift.to)}</span>
                <IconButton label={`Change ${shift.name}`} icon={Pencil} onClick={() => setShiftDialog(shift)} />
                <IconButton label={`Remove ${shift.name}`} icon={Trash2} onClick={() => window.confirm(`Remove the shift ${shift.name}? People on it keep their hours.`) && router.delete(shift.delete_url, { preserveScroll: true })} />
              </li>
            ))}
          </ul>
        )}
      </section>
      <ul className={cn(SURFACE, 'divide-y divide-cx-line/60')}>
        {people.map((person) => {
          const roster = rosters?.[person.id];

          return (
            <li key={person.id} className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center">
              <div className="flex min-w-0 flex-1 items-center gap-3">
                <PersonAvatar name={person.name} />
                <div className="min-w-0">
                  <p className="break-words text-[14px] font-bold text-cx-text">{person.name}</p>
                  <p className="mt-0.5 text-[12.5px] text-cx-text-2">{roster ? `${shifts.find((shift) => shift.id === roster.shift_id)?.name ?? 'Own hours'}: ${clock(roster.from)} to ${clock(roster.to)}` : 'Duty hours not set'}</p>
                </div>
              </div>
              <div className="flex flex-wrap items-center gap-3">
                <ul aria-label={`Days ${person.name} works`} className="flex gap-1">
                  {WEEK.map(([number, label]) => {
                    const works = roster?.days.includes(number) ?? false;

                    return (
                      <li key={number} className={cn('grid h-8 w-9 place-items-center rounded-lg text-[11.5px] font-bold', works ? 'bg-[#0F766E] text-white' : 'bg-cx-slate-bg text-cx-text-3')}>
                        <span aria-hidden="true">{label}</span>
                        <span className="sr-only">{`${label}: ${works ? 'works' : 'off'}`}</span>
                      </li>
                    );
                  })}
                </ul>
                <Button size="sm" icon={Pencil} onClick={() => setEditing(person)}>{roster ? 'Change' : 'Set hours'}</Button>
              </div>
            </li>
          );
        })}
      </ul>
      <p className="mt-3 text-[12.5px] text-cx-text-2">Anyone who checks in more than 15 minutes after their duty starts is shown as late.</p>
      {editing && <RosterDialog person={editing} roster={rosters?.[editing.id]} shifts={shifts} onClose={() => setEditing(null)} />}
      {shiftDialog && <ShiftDialog shift={shiftDialog === 'new' ? null : shiftDialog} newUrl={links.new_shift} onClose={() => setShiftDialog(null)} />}
    </>
  );
}

function RosterDialog({ person, roster, shifts, onClose }: { person: Person; roster: Roster | undefined; shifts: Shift[]; onClose: () => void }) {
  const form = useForm<{ days: number[]; from: string; to: string; shift_id: number | null }>({
    days: roster?.days ?? [1, 2, 3, 4, 5, 6], from: roster?.from ?? '10:00', to: roster?.to ?? '19:00', shift_id: roster?.shift_id ?? null,
  });
  const chosen = shifts.find((shift) => shift.id === form.data.shift_id) ?? null;
  const pick = (value: string) => {
    const shift = shifts.find((item) => String(item.id) === value) ?? null;
    form.setData((data) => ({ ...data, shift_id: shift?.id ?? null, from: shift?.from ?? data.from, to: shift?.to ?? data.to }));
  };
  const toggle = (number: number) =>
    form.setData('days', form.data.days.includes(number) ? form.data.days.filter((day) => day !== number) : [...form.data.days, number]);
  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.put(person.roster_url, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="sm"
      title={`Duty hours: ${person.name}`}
      description="The days they work, and when they start and finish."
      footer={
        <>
          <Button onClick={onClose}>Cancel</Button>
          <Button tone="primary" type="submit" form="duty-hours" loading={form.processing}>Save</Button>
        </>
      }
    >
      <form id="duty-hours" onSubmit={submit} className="space-y-4">
        <div role="group" aria-label="Working days" className="flex flex-wrap gap-1.5">
          {WEEK.map(([number, label]) => {
            const works = form.data.days.includes(number);

            return (
              <button
                key={number}
                type="button"
                aria-pressed={works}
                onClick={() => toggle(number)}
                className={cn('h-11 w-12 rounded-xl border text-[13px] font-bold', works ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7EC] bg-white text-cx-text-2')}
              >
                {label}
              </button>
            );
          })}
        </div>
        {shifts.length > 0 && (
          <Field label="Shift" htmlFor="duty-shift">
            <Select
              id="duty-shift"
              value={String(form.data.shift_id ?? '')}
              onChange={(event) => pick(event.target.value)}
              options={[{ value: '', label: 'Own hours' }, ...shifts.map((shift) => ({ value: String(shift.id), label: `${shift.name} (${clock(shift.from)} to ${clock(shift.to)})` }))]}
            />
          </Field>
        )}
        {form.data.days.length === 0 ? (
          <p className="text-[12.5px] text-cx-text-2">No day chosen: saving removes the duty hours.</p>
        ) : (
          <div className="grid grid-cols-2 gap-3">
            <Field label="Starts" htmlFor="duty-from" error={form.errors.from}>
              <Input id="duty-from" type="time" required disabled={chosen !== null} value={form.data.from} onChange={(event) => form.setData('from', event.target.value)} />
            </Field>
            <Field label="Finishes" htmlFor="duty-to" error={form.errors.to}>
              <Input id="duty-to" type="time" required disabled={chosen !== null} value={form.data.to} onChange={(event) => form.setData('to', event.target.value)} />
            </Field>
          </div>
        )}
      </form>
    </Modal>
  );
}

function ShiftDialog({ shift, newUrl, onClose }: { shift: Shift | null; newUrl: string; onClose: () => void }) {
  const form = useForm({ name: shift?.name ?? '', from: shift?.from ?? '09:00', to: shift?.to ?? '14:00' });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, onSuccess: onClose };
    if (shift) {
      form.put(shift.save_url, options);
    } else {
      form.post(newUrl, options);
    }
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="sm"
      title={shift ? `Change ${shift.name}` : 'Add a shift'}
      description="A name and the hours it runs."
      footer={
        <>
          <Button onClick={onClose}>Cancel</Button>
          <Button tone="primary" type="submit" form="shift-form" loading={form.processing}>Save</Button>
        </>
      }
    >
      <form id="shift-form" onSubmit={submit} className="space-y-4">
        <Field label="Name" htmlFor="shift-name" error={form.errors.name}>
          <Input id="shift-name" required maxLength={60} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
        </Field>
        <div className="grid grid-cols-2 gap-3">
          <Field label="Starts" htmlFor="shift-from" error={form.errors.from}>
            <Input id="shift-from" type="time" required value={form.data.from} onChange={(event) => form.setData('from', event.target.value)} />
          </Field>
          <Field label="Finishes" htmlFor="shift-to" error={form.errors.to}>
            <Input id="shift-to" type="time" required value={form.data.to} onChange={(event) => form.setData('to', event.target.value)} />
          </Field>
        </div>
      </form>
    </Modal>
  );
}
