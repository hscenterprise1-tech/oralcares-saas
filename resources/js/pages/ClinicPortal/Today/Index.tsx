import { FilterSelect } from '@/pages/ClinicPortal/Patients/components/patient360/v2/ui';
import { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { AlertTriangle, BellRing, CalendarDays, CheckCircle2, ChevronLeft, ChevronRight, ClipboardList, Clock, Clock3, FileText, FlaskConical, HeartPulse, PhoneCall, Pill, ScanLine, Search, Stethoscope, Users, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { BTN_PRIMARY, BTN_SM, Chip } from '@/clinic/patients/kit';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { useLiveProps } from '@/clinic/live';
import { CountsCard, HospitalHero } from '@/pages/ClinicPortal/CommandCenter/hospital';
import { Canvas, Widget } from '@/pages/ClinicPortal/CommandCenter/ios';
import { ActionList, Face } from '@/pages/ClinicPortal/CommandCenter/owner';
import { floorLabel } from '@/clinic/ui/visuals';
import { StatusCard } from '@/clinic/ui/dashboard';
import { DoctorDay, type Availability, type Brief, type DayMoney } from './DoctorDay';

/*
 * The Doctor Dashboard (Today), the doctor's clinical command centre, built from the same parts as the owner's
 * Home so both read as one product. It shows the logged-in doctor's own work and no clinic money: the day's
 * counts (each one filters the patient queue below it), the patient queue, the booked day, the treatments in
 * progress, unfinished clinical work, follow-ups due, lab cases and the doctor's own output.
 * Starting a consultation always goes through the queue entry, so the visit, its check-in charge and the
 * queue stay one record.
 */

type Safety = { kind: string; label: string; severity: string };
export type QueueRow = {
  key: string;
  queue_item_id: number | null;
  status: 'waiting' | 'called' | 'in_consultation' | 'completed' | string;
  priority: string;
  patient: { id: number; name: string; uhid: string | null; age: number | null; gender: string | null } | null;
  visit: { specialty: string | null; type: string | null; reason: string | null };
  doctor: string | null;
  floor?: string | null;
  /** The desk's own record of the visit: a first case or a returning one. */
  registration?: 'new' | 'repeat' | null;
  booked_for: string | null;
  checked_in_at: string | null;
  started_at: string | null;
  completed_at: string | null;
  wait_minutes: number | null;
  safety: Safety[];
  safety_more: number;
  treatments: { id: number; title: string; progress: { done: number; total: number | null; unit: string } }[];
  treatments_more: number;
  encounter: { id: number; number: string | null; status: 'signed' | 'draft'; url: string } | null;
  links: { start: string | null; patient: string | null };
};
export type Booking = {
  id: number;
  start: string | null;
  end: string | null;
  patient: { id: number; name: string; uhid: string | null } | null;
  new_case: { name: string } | null;
  service: string | null;
  status: string;
  safety: Safety[];
  patient_url: string | null;
};
export type Treatment = {
  id: number;
  patient: { id: number; name: string; uhid: string | null } | null;
  title: string;
  teeth: number[];
  status: string;
  progress: { done: number; total: number | null; unit: string };
  last_visit: string | null;
  next: string | null;
  /** Every sitting planned is done; the doctor has yet to sign the treatment off. */
  ready_to_complete?: boolean;
  url: string | null;
};
export type PendingLabCase = {
  id: number;
  patient: { name: string; uhid: string | null } | null;
  work: string;
  teeth: string | null;
  status: string;
  due_on: string | null;
  delayed: boolean;
  url: string;
};
export interface TodayProps {
  branch: { id: number; name: string };
  is_doctor: boolean;
  doctor: { name: string; practice: string | null } | null;
  /** The signed-in member, greeted when they are not a practitioner (a nurse or assistant). */
  me: { name: string };
  today?: { waiting: QueueRow[]; in_consultation: QueueRow[]; completed: QueueRow[] };
  schedule: { date: string; today: string; appointments: Booking[] } | null;
  /** Today's bookings who have not arrived yet; null when the clinic does not use the calendar. */
  scheduled_today?: Booking[] | null;
  /** Results back for orders this doctor placed, waiting for their review; null for non-practitioners. */
  results?: { total: number; rows: { id: number; test: string; category: string | null; patient: { name: string; uhid: string | null } | null; resulted_at: string | null; waiting_days: number | null; url: string }[] } | null;
  /** The doctor's unfinished clinical work, each with the page that holds it; null for non-practitioners. */
  pending_work?: { key: string; label: string; count: number; url: string | null }[] | null;
  active_treatments?: { total: number; rows: Treatment[] } | null;
  follow_ups?: { today: number; overdue: number; upcoming: number; rows: { id: number; patient: { id: number; name: string; uhid: string | null } | null; reason: string | null; due_on: string | null; overdue: boolean; url: string | null }[] } | null;
  lab_cases?: { pending: number; ready: number; received: number; delayed: number } | null;
  /** Another doctor's patients this doctor covers right now; null when there is no cover. */
  covering?: { id: number; patient: { name: string; uhid: string | null; url: string } | null; for: string | null; until: string | null }[] | null;
  /** A dentist's open lab cases, one by one; null for everyone else. */
  lab_pending?: PendingLabCase[] | null;
  /** The patients this dentist has seen most recently at this branch; null for everyone else. */
  recent_patients?: { key: string; name: string; uhid: string | null; what: string; at: string | null; url: string }[] | null;
  performance?: { consultations_week: number; consultations_month: number; treatments_month: number } | null;
  /** What a dentist reads before calling each patient in; null for everyone else. */
  briefs?: Record<number, Brief> | null;
  availability?: Availability | null;
  money?: DayMoney | null;
  tomorrow?: Booking[] | null;
  dental_support?: boolean;
  encounter_label: string;
  links: { self: string; call_next: string | null; calendar: string | null; follow_ups: string | null; patients?: string | null; treatment_plans?: string | null; lab?: string | null; queue?: string | null; check_in?: string | null };
}

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0B7A75]/35 focus-visible:ring-offset-1';
const EMPTY = 'rounded-2xl bg-[#F5F9FB] px-4 py-8 text-center text-[13.5px] text-[#5B6478]';

/** Queue and booking times are the clinic's wall clock with no offset: read the digits as they are. */
function clock(value: string | null): string | null {
  const match = value?.match(/T(\d{2}):(\d{2})/) ?? value?.match(/ (\d{2}):(\d{2})/);
  if (!match) {
    return null;
  }
  const hour = Number(match[1]);

  return `${hour % 12 || 12}:${match[2]} ${hour < 12 ? 'am' : 'pm'}`;
}

/** Minutes between two wall-clock times of one day. */
function minutesBetween(start: string | null, end: string | null): number | null {
  const read = (value: string | null) => {
    const match = value?.match(/T(\d{2}):(\d{2})/) ?? value?.match(/ (\d{2}):(\d{2})/);

    return match ? Number(match[1]) * 60 + Number(match[2]) : null;
  };
  const from = read(start);
  const to = read(end);

  return from !== null && to !== null && to > from ? to - from : null;
}

function shortDate(iso: string | null): string | null {
  if (!iso) {
    return null;
  }
  const date = new Date(iso.length > 10 ? iso : `${iso}T00:00:00`);

  return Number.isNaN(date.getTime()) ? null : date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
}

/** The week (Monday first) holding an ISO date, as ISO dates. */
function weekOf(iso: string): string[] {
  const [y, m, d] = iso.split('-').map(Number);
  const day = new Date(Date.UTC(y, m - 1, d));
  const monday = new Date(day);
  monday.setUTCDate(day.getUTCDate() - ((day.getUTCDay() + 6) % 7));

  return Array.from({ length: 7 }, (_, index) => {
    const next = new Date(monday);
    next.setUTCDate(monday.getUTCDate() + index);

    return next.toISOString().slice(0, 10);
  });
}

function shiftDays(iso: string, days: number): string {
  const [y, m, d] = iso.split('-').map(Number);
  const day = new Date(Date.UTC(y, m - 1, d + days));

  return day.toISOString().slice(0, 10);
}

const BOOKING_STATUS: Record<string, { label: string; tone: string }> = {
  scheduled: { label: 'To arrive', tone: 'bg-cx-slate-bg text-cx-slate-ink' },
  confirmed: { label: 'To arrive', tone: 'bg-cx-slate-bg text-cx-slate-ink' },
  arrived: { label: 'Arrived', tone: 'bg-cx-blue-bg text-cx-blue-ink' },
  checked_in: { label: 'Checked in', tone: 'bg-cx-blue-bg text-cx-blue-ink' },
  waiting: { label: 'Waiting', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
  in_consultation: { label: 'With you', tone: 'bg-cx-violet-bg text-cx-violet-ink' },
  completed: { label: 'Seen', tone: 'bg-cx-green-bg text-cx-green-ink' },
  no_show: { label: 'Did not come', tone: 'bg-cx-rose-bg text-cx-rose-ink' },
};

function SafetyChips({ flags, more = 0 }: { flags: Safety[]; more?: number }) {
  if (flags.length === 0) {
    return null;
  }

  return (
    <span className="flex flex-wrap gap-1">
      {flags.map((flag) => (
        <Chip key={`${flag.kind}-${flag.label}`} tone="rose">
          <AlertTriangle className="h-3 w-3" strokeWidth={2} aria-hidden="true" />
          {flag.label}
        </Chip>
      ))}
      {more > 0 && <Chip tone="rose">+{more}</Chip>}
    </span>
  );
}

/** Scroll to a widget by its id (clear of the top bar, which each widget allows for with `scroll-mt`). */
function jumpTo(widget: string): void {
  window.requestAnimationFrame(() => document.getElementById(`${widget}-title`)?.closest('section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
}

/** Start (through the queue entry) or resume (the open consultation): never a second consultation. */
export function useStart() {
  const [busy, setBusy] = useState<string | null>(null);
  const start = (row: QueueRow) => {
    if (row.encounter && row.encounter.status === 'draft') {
      router.visit(row.encounter.url);

      return;
    }
    if (!row.links.start || busy) {
      return;
    }
    setBusy(row.key);
    router.post(row.links.start, {}, { preserveScroll: true, onFinish: () => setBusy(null) });
  };

  return { busy, start };
}

/* ------------------------------------------------------------------ patient queue */

type Filter = 'all' | 'waiting' | 'consulting' | 'scheduled' | 'completed';

/** One line of the queue: a patient in the room, with the doctor, still to arrive, or seen. */
export type Entry = {
  key: string;
  kind: Exclude<Filter, 'all'>;
  name: string;
  uhid: string | null;
  time: string | null;
  walkIn: boolean;
  type: string | null;
  complaint: string | null;
  treatment: string | null;
  wait: number | null;
  priority: string;
  safety: Safety[];
  safetyMore: number;
  floor: string | null;
  registration: 'new' | 'repeat' | null;
  row: QueueRow | null;
  patientUrl: string | null;
  bookingId?: number;
};

const KIND: Record<Entry['kind'], { label: string; tone: string }> = {
  consulting: { label: 'In progress', tone: 'bg-cx-violet-bg text-cx-violet-ink' },
  waiting: { label: 'Waiting', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
  scheduled: { label: 'Scheduled', tone: 'bg-cx-slate-bg text-cx-slate-ink' },
  completed: { label: 'Completed', tone: 'bg-cx-green-bg text-cx-green-ink' },
};

export function fromRow(row: QueueRow, kind: Entry['kind']): Entry {
  const [lead] = row.treatments;
  const treatments = lead ? [`${lead.title}${lead.progress.total ? ` · sitting ${Math.min(lead.progress.done + 1, lead.progress.total)} of ${lead.progress.total}` : ''}`] : [];

  return {
    key: row.key,
    kind,
    name: row.patient?.name ?? 'Patient',
    uhid: row.patient?.uhid ?? null,
    time: clock(row.booked_for) ?? clock(row.checked_in_at),
    walkIn: !row.booked_for,
    type: row.visit.type,
    complaint: row.visit.reason,
    treatment: treatments.length > 0 ? `${treatments[0]}${row.treatments.length - 1 + row.treatments_more > 0 ? ` · +${row.treatments.length - 1 + row.treatments_more} more` : ''}` : null,
    wait: row.wait_minutes,
    priority: row.priority,
    safety: row.safety,
    safetyMore: row.safety_more,
    floor: row.floor ?? null,
    registration: row.registration ?? null,
    row,
    patientUrl: row.links.patient,
  };
}

function fromBooking(booking: Booking): Entry {
  return {
    key: `b${booking.id}`,
    bookingId: booking.id,
    kind: 'scheduled',
    name: booking.patient?.name ?? booking.new_case?.name ?? 'Patient',
    uhid: booking.patient?.uhid ?? (booking.new_case ? 'New patient' : null),
    time: clock(booking.start),
    walkIn: false,
    type: booking.new_case ? 'New case' : null,
    complaint: null,
    treatment: booking.service,
    wait: null,
    priority: 'normal',
    safety: booking.safety,
    safetyMore: 0,
    floor: null,
    registration: booking.new_case ? 'new' : null,
    row: null,
    patientUrl: booking.patient_url,
  };
}

/** The queue opens on the first few patients, so the treatments and work below stay near the top of the page. */
const SHOWN = 4;

function PatientQueue({ entries, filter, onFilter, isDoctor, waitingCount, longest, onStart, busy }: { entries: Entry[]; filter: Filter; onFilter: (filter: Filter) => void; isDoctor: boolean; waitingCount: number; longest: number; onStart: (row: QueueRow) => void; busy: string | null }) {
  const [expanded, setExpanded] = useState(false);
  const count = (kind: Exclude<Filter, 'all'>) => entries.filter((entry) => entry.kind === kind).length;
  const chips: { key: Filter; label: string; count: number }[] = [
    { key: 'all', label: 'All today', count: entries.length },
    { key: 'waiting', label: 'Waiting', count: count('waiting') },
    { key: 'consulting', label: 'In consultation', count: count('consulting') },
    { key: 'scheduled', label: 'Scheduled', count: count('scheduled') },
    { key: 'completed', label: 'Completed', count: count('completed') },
  ];
  const visible = filter === 'all' ? entries : entries.filter((entry) => entry.kind === filter);
  const shown = expanded ? visible : visible.slice(0, SHOWN);
  // Only patients still to be seen are numbered, in the order they are to be seen; finished visits carry a tick instead.
  let place = 0;

  return (
    <Widget
      id="queue"
      title={isDoctor ? 'My patient queue' : 'Patients today'}
      icon={Users}
      hue="teal"
      className="order-1 scroll-mt-24 xl:order-none"
      aside={<span className="hidden text-[13px] text-[#6E6E73] sm:block">{waitingCount > 0 ? `${waitingCount} waiting${longest > 0 ? ` · longest ${longest} min` : ''}` : 'Nobody is waiting'}</span>}
    >
      {!isDoctor && <p className="mb-3 text-[12.5px] text-[#5B6478]">Everyone at this branch today. Open a patient to see their record and safety alerts; the dentist starts the visit.</p>}
      <div className="mb-3">
        <FilterSelect
          label="Show"
          value={filter}
          onChange={(key) => {
            onFilter(key as typeof filter);
            setExpanded(false);
          }}
          options={chips.map((chip) => ({ value: chip.key, label: `${chip.label} (${chip.count})` }))}
        />
      </div>

      {visible.length === 0 ? (
        <p className={EMPTY}>{filter !== 'all' ? 'No patients in this list right now.' : isDoctor ? 'No patients for you yet today. New check-ins appear here on their own.' : 'Nobody has checked in yet today. New check-ins appear here on their own.'}</p>
      ) : (
        <ol className="space-y-2.5">
          {shown.map((entry) => (
            <QueueLine key={entry.key} entry={entry} position={entry.kind === 'completed' ? null : ++place} onStart={onStart} busy={busy === entry.row?.key} readOnly={!isDoctor} />
          ))}
        </ol>
      )}
      {visible.length > SHOWN && (
        <button type="button" onClick={() => setExpanded((open) => !open)} className={cn('mt-3 flex min-h-11 w-full items-center justify-center rounded-2xl bg-[#F0F9FA] text-[13.5px] font-semibold text-[#0A6C75] hover:bg-[#E2F3F5]', FOCUS)}>
          {expanded ? 'Show fewer' : `Show all ${visible.length}`}
        </button>
      )}
    </Widget>
  );
}

export function QueueLine({ entry, position, onStart, busy, detailed = false, readOnly = false }: { entry: Entry; position: number | null; onStart: (row: QueueRow) => void; busy: boolean; detailed?: boolean; readOnly?: boolean }) {
  const row = entry.row;
  const resumable = row?.encounter?.status === 'draft';
  const canStart = !readOnly && entry.kind !== 'completed' && !!row && (resumable || !!row.links.start);
  const kind = KIND[entry.kind];
  const note = entry.kind === 'completed' ? row?.encounter : null;

  return (
    <li className={cn('flex flex-wrap items-start gap-x-3 gap-y-2 rounded-2xl border p-3.5', entry.kind === 'consulting' ? 'border-[#DDD6FE] bg-[#F5F3FF]' : entry.kind === 'completed' ? 'border-black/[0.05] bg-[#FAFCFB]' : 'border-black/[0.06] bg-white', entry.priority === 'emergency' && 'ring-1 ring-inset ring-[#FDA4AF]')}>
      {position === null ? (
        <span className="mt-1 grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#DCFCE7] text-[#166534]" role="img" aria-label="Seen">
          <CheckCircle2 className="h-4 w-4" aria-hidden="true" />
        </span>
      ) : (
        <span className="mt-1 grid h-7 w-7 shrink-0 place-items-center rounded-full bg-[#EEF2F7] text-[12px] font-bold tabular-nums text-[#475569]" aria-label={`Number ${position}`}>
          {String(position).padStart(2, '0')}
        </span>
      )}
      <Face name={entry.name} />
      <div className="min-w-0 flex-1 basis-[210px] space-y-1">
        <p className="flex flex-wrap items-baseline gap-x-2">
          <span className="text-[15px] font-semibold text-cx-nav-ink [overflow-wrap:anywhere]">{entry.name}</span>
          <span className="text-[12.5px] text-cx-text-2">{entry.uhid}</span>
        </p>
        <p className="flex flex-wrap gap-1.5 text-[12px]">
          {entry.priority === 'emergency' && <Chip tone="rose">Emergency</Chip>}
          {entry.priority === 'urgent' && <Chip tone="amber">Urgent</Chip>}
          {entry.registration && <Chip tone={entry.registration === 'new' ? 'blue' : 'teal'}>{entry.registration === 'new' ? 'New patient' : 'Repeat patient'}</Chip>}
          {!detailed && entry.time && <span className="rounded-full bg-cx-slate-bg px-2 py-0.5 font-medium text-cx-slate-ink">{entry.walkIn ? `Walk-in ${entry.time}` : entry.time}</span>}
          {detailed && <span className="rounded-full bg-cx-slate-bg px-2 py-0.5 font-medium text-cx-slate-ink">{row ? (row.booked_for ? `Appointment ${clock(row.booked_for)}` : 'Walk-in') : `Appointment ${entry.time ?? ''}`}</span>}
          {detailed && row?.checked_in_at && <span className="rounded-full bg-cx-slate-bg px-2 py-0.5 font-medium text-cx-slate-ink">Arrived {clock(row.checked_in_at)}</span>}
          {entry.type && <span className={cn('rounded-full px-2 py-0.5 font-medium', /new/i.test(entry.type) ? 'bg-cx-blue-bg text-cx-blue-ink' : 'bg-cx-teal-bg text-cx-teal-ink')}>{entry.type}</span>}
          {entry.floor && <span className="rounded-full bg-cx-slate-bg px-2 py-0.5 font-medium text-cx-slate-ink">{floorLabel(entry.floor)}</span>}
          {entry.wait !== null && (
            <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold', entry.wait >= 20 ? 'bg-cx-amber-bg text-cx-amber-ink' : 'bg-cx-slate-bg text-cx-slate-ink')}>
              <Clock className="h-3 w-3" strokeWidth={2} aria-hidden="true" />
              {entry.wait} min waiting
            </span>
          )}
        </p>
        {entry.complaint && <p className="text-[13px] text-cx-text [overflow-wrap:anywhere]">{entry.complaint}</p>}
        {detailed && row && <p className="text-[12.5px] text-cx-text-2">{row.doctor ? `Doctor: ${row.doctor}` : 'Waiting for any doctor'}</p>}
        {entry.treatment && <p className="text-[12.5px] text-cx-text-2 [overflow-wrap:anywhere]">{entry.treatment}</p>}
        <SafetyChips flags={entry.safety} more={entry.safetyMore} />
      </div>
      <div className="ml-auto flex shrink-0 flex-col items-end gap-2">
        <span className={cn('rounded-full px-2.5 py-1 text-[12px] font-bold', note?.status === 'draft' ? 'bg-[#FFFBEB] text-[#B45309]' : kind.tone)}>{note?.status === 'draft' ? 'Note in draft' : kind.label}</span>
        <div className="flex flex-wrap justify-end gap-2">
          {entry.patientUrl && (
            <Link href={entry.patientUrl} className={BTN_SM} aria-label={`Open ${entry.name}'s record`}>
              Open patient
            </Link>
          )}
          {canStart && row && (
            <button type="button" onClick={() => onStart(row)} disabled={busy} className={BTN_PRIMARY}>
              <Stethoscope className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
              {resumable ? 'Resume' : entry.kind === 'consulting' ? 'Continue' : 'Start consultation'}
            </button>
          )}
          {note && (
            <Link href={note.url} className={BTN_SM}>
              {note.status === 'draft' && !readOnly ? 'Finish note' : 'Open note'}
            </Link>
          )}
        </div>
      </div>
    </li>
  );
}

/* ------------------------------------------------------------------ today's schedule */

function SchedulePanel({ schedule, calendarUrl, selfUrl, startable, onStart, busy }: { schedule: NonNullable<TodayProps['schedule']>; calendarUrl: string | null; selfUrl: string; startable: Map<number, QueueRow>; onStart: (row: QueueRow) => void; busy: string | null }) {
  const [loading, setLoading] = useState(false);
  const week = useMemo(() => weekOf(schedule.date), [schedule.date]);
  const go = (date: string) => {
    setLoading(true);
    router.get(selfUrl, date === schedule.today ? {} : { date }, { only: ['schedule', 'links'], preserveState: true, preserveScroll: true, replace: true, onFinish: () => setLoading(false) });
  };
  const label = (iso: string, part: 'weekday' | 'day') => {
    const [y, m, d] = iso.split('-').map(Number);
    const date = new Date(Date.UTC(y, m - 1, d));

    return part === 'weekday' ? date.toLocaleDateString('en-IN', { weekday: 'short', timeZone: 'UTC' }).toUpperCase() : String(d);
  };
  const upcoming = schedule.appointments.filter((booking) => ['scheduled', 'confirmed'].includes(booking.status)).length;
  const isToday = schedule.date === schedule.today;

  return (
    <Widget
      id="appointments"
      title={isToday ? "Today's schedule" : 'Schedule'}
      icon={CalendarDays}
      hue="purple"
      className="order-2 xl:order-none"
      aside={
        calendarUrl ? (
          <Link href={calendarUrl} className={cn('inline-flex min-h-11 items-center rounded-lg text-[13px] font-medium text-cx-primary hover:text-cx-primary-strong', FOCUS)}>
            Open calendar
          </Link>
        ) : undefined
      }
    >
      <div className="flex items-center gap-1">
        <button type="button" onClick={() => go(shiftDays(week[0], -7))} className={cn('grid h-9 w-9 shrink-0 place-items-center rounded-full text-cx-text-2 hover:bg-cx-slate-bg', FOCUS)} aria-label="Previous week">
          <ChevronLeft className="h-4 w-4" aria-hidden="true" />
        </button>
        <ol className="grid min-w-0 flex-1 grid-cols-7 gap-1" aria-label="Choose a day">
          {week.map((iso) => {
            const current = iso === schedule.date;

            return (
              <li key={iso}>
                <button
                  type="button"
                  onClick={() => go(iso)}
                  aria-pressed={current}
                  className={cn(
                    'flex w-full flex-col items-center rounded-xl py-1.5 text-[10.5px] font-semibold transition-colors',
                    FOCUS,
                    current ? 'bg-gradient-to-b from-[#2B86D6] to-[#6B48DE] text-white shadow-cx-card' : 'text-cx-text-2 hover:bg-cx-slate-bg',
                    iso === schedule.today && !current && 'text-cx-blue-ink',
                  )}
                >
                  <span>{label(iso, 'weekday')}</span>
                  <span className="text-[14px] tabular-nums">{label(iso, 'day')}</span>
                </button>
              </li>
            );
          })}
        </ol>
        <button type="button" onClick={() => go(shiftDays(week[6], 1))} className={cn('grid h-9 w-9 shrink-0 place-items-center rounded-full text-cx-text-2 hover:bg-cx-slate-bg', FOCUS)} aria-label="Next week">
          <ChevronRight className="h-4 w-4" aria-hidden="true" />
        </button>
      </div>

      <div className={cn('mt-4', loading && 'opacity-60 motion-safe:transition-opacity')} aria-busy={loading || undefined} aria-live="polite">
        {schedule.appointments.length === 0 ? (
          <p className="rounded-xl bg-cx-slate-bg px-4 py-6 text-center text-[13px] text-cx-text-2">No appointments booked with you on this day.</p>
        ) : (
          <ol className="space-y-1">
            {schedule.appointments.map((booking) => {
              const status = BOOKING_STATUS[booking.status] ?? { label: booking.status, tone: 'bg-cx-slate-bg text-cx-slate-ink' };
              const name = booking.patient?.name ?? booking.new_case?.name ?? 'Patient';
              const minutes = minutesBetween(booking.start, booking.end);
              const waitingRow = isToday && booking.patient ? startable.get(booking.patient.id) : undefined;

              return (
                <li key={booking.id} className="flex items-start gap-2 rounded-xl px-2 py-2 hover:bg-[#F8FAFC]">
                  <span className="w-[62px] shrink-0 pt-0.5 text-[12px] font-semibold tabular-nums text-cx-text-2">
                    {clock(booking.start)}
                    {minutes && <span className="block text-[11px] font-normal">{minutes} min</span>}
                  </span>
                  <span className="min-w-0 flex-1">
                    {booking.patient_url ? (
                      <Link href={booking.patient_url} className={cn('block text-[13.5px] font-semibold text-cx-nav-ink [overflow-wrap:anywhere] hover:underline', FOCUS)}>
                        {name}
                      </Link>
                    ) : (
                      <span className="block text-[13.5px] font-semibold text-cx-nav-ink [overflow-wrap:anywhere]">{name}</span>
                    )}
                    <span className="block text-[12px] text-cx-text-2">{[booking.service ?? 'Consultation', booking.patient?.uhid ?? (booking.new_case ? 'New patient' : null)].filter(Boolean).join(' · ')}</span>
                    {booking.safety.length > 0 && (
                      <span className="mt-1 block">
                        <SafetyChips flags={booking.safety} />
                      </span>
                    )}
                  </span>
                  <span className="flex shrink-0 flex-col items-end gap-1.5">
                    <span className={cn('rounded-full px-2 py-0.5 text-[11.5px] font-semibold', status.tone)}>{status.label}</span>
                    {waitingRow && (
                      <button type="button" onClick={() => onStart(waitingRow)} disabled={busy === waitingRow.key} className={cn('inline-flex h-8 items-center rounded-full bg-[#0B7A75] px-3 text-[12px] font-semibold text-white hover:bg-[#085F5B] disabled:opacity-60', FOCUS)}>
                        Start
                      </button>
                    )}
                  </span>
                </li>
              );
            })}
          </ol>
        )}
        {upcoming > 0 && (
          <p className="mt-3 text-[12.5px] text-cx-text-2">
            {upcoming} {upcoming === 1 ? 'booking' : 'bookings'} still to arrive
          </p>
        )}
      </div>
    </Widget>
  );
}

/* ------------------------------------------------------------------ treatments, work, follow-ups, lab */

const TREATMENT_STATUS: Record<string, { label: string; tone: string }> = {
  in_progress: { label: 'In progress', tone: 'bg-cx-violet-bg text-cx-violet-ink' },
  planned: { label: 'Planned', tone: 'bg-cx-blue-bg text-cx-blue-ink' },
  paused: { label: 'On hold', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
};

function ActiveTreatments({ data, url }: { data: NonNullable<TodayProps['active_treatments']>; url: string | null }) {
  return (
    <Widget
      id="treatments"
      title="Active treatments"
      icon={HeartPulse}
      hue="purple"
      className="order-3 xl:order-none"
      aside={
        url && data.total > 0 ? (
          <Link href={url} className={cn('inline-flex min-h-11 items-center rounded-lg text-[13px] font-semibold text-cx-primary hover:text-cx-primary-strong', FOCUS)}>
            View all {data.total}
          </Link>
        ) : undefined
      }
    >
      {data.rows.length === 0 ? (
        <p className={EMPTY}>No treatment is running. Plans you start from a consultation appear here.</p>
      ) : (
        <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-1">
          {data.rows.map((treatment) => {
            const status = TREATMENT_STATUS[treatment.status] ?? { label: treatment.status, tone: 'bg-cx-slate-bg text-cx-slate-ink' };
            const { done, total } = treatment.progress;
            const unit = treatment.progress.unit === 'sessions' ? 'session' : 'sitting';
            const percent = total ? Math.min(100, Math.round((done / total) * 100)) : null;
            const tooth = treatment.teeth.length > 0 ? `Tooth ${treatment.teeth.join(', ')} · ` : '';
            const body = (
              <>
                <span className="flex items-start justify-between gap-2">
                  <span className="min-w-0">
                    <span className="block text-[14.5px] font-semibold text-cx-nav-ink [overflow-wrap:anywhere]">{treatment.patient?.name ?? 'Patient'}</span>
                    <span className="block text-[12px] text-cx-text-2">{treatment.patient?.uhid}</span>
                  </span>
                  <span className={cn('shrink-0 rounded-full px-2.5 py-1 text-[11.5px] font-semibold', status.tone)}>{status.label}</span>
                </span>
                <span className="mt-2 block text-[13.5px] font-medium text-cx-nav-ink [overflow-wrap:anywhere]">
                  {tooth}
                  {treatment.title}
                </span>
                <span className="mt-2 flex items-center justify-between text-[12.5px] text-cx-text-2">
                  <span>{total ? `${done} of ${total} ${unit}s done` : `${done} ${unit}s done`}</span>
                  {percent !== null && <span className="tabular-nums">{percent}% of planned</span>}
                </span>
                {percent !== null && (
                  <span className="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-[#E5E7EF]" role="img" aria-label={`${done} of ${total} planned ${unit}s done (an estimate)`}>
                    <span className="block h-full rounded-full bg-gradient-to-r from-[#8B5CF6] to-[#3B82F6]" style={{ width: `${percent}%` }} />
                  </span>
                )}
                <span className="mt-2 flex flex-wrap gap-x-4 gap-y-0.5 text-[12.5px] text-cx-text-2">
                  <span>{shortDate(treatment.last_visit) ? `Last visit ${shortDate(treatment.last_visit)}` : 'Not started yet'}</span>
                  {treatment.ready_to_complete ? (
                    <span>
                      <b className="font-semibold text-[#9A4A06]">Ready to complete</b>: all sittings are done
                    </span>
                  ) : (
                    treatment.next && (
                      <span>
                        Next: <b className="font-semibold text-cx-nav-ink">{treatment.next}</b>
                      </span>
                    )
                  )}
                </span>
              </>
            );

            return (
              <li key={treatment.id}>
                {treatment.url ? (
                  <Link href={treatment.url} className={cn('block h-full rounded-2xl border border-black/[0.06] bg-white p-4 transition-colors hover:border-[#C4B5FD] hover:bg-[#FBFAFF]', FOCUS)}>
                    {body}
                  </Link>
                ) : (
                  <div className="h-full rounded-2xl border border-black/[0.06] bg-white p-4">{body}</div>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {data.rows.length > 0 && <p className="mt-3 text-[12px] text-cx-text-2">Progress counts the sittings planned. It is an estimate, not a sign that the treatment is clinically complete.</p>}
    </Widget>
  );
}

/** Each kind of unfinished work has its own icon and colour, as the owner's "needs your attention" rows do. */
const PENDING_LOOK: Record<string, { icon: LucideIcon; tint: string }> = {
  drafts: { icon: FileText, tint: 'bg-[#FFE4E6] text-[#BE123C]' },
  results: { icon: FlaskConical, tint: 'bg-[#FEF3C7] text-[#92400E]' },
  plans: { icon: ClipboardList, tint: 'bg-[#DBEAFE] text-[#1D4ED8]' },
  xrays: { icon: ScanLine, tint: 'bg-[#CCFBF1] text-[#0F766E]' },
  prescriptions: { icon: Pill, tint: 'bg-[#EDE9FE] text-[#6D28D9]' },
};

function FollowUpsDue({ data, url }: { data: NonNullable<TodayProps['follow_ups']>; url: string | null }) {
  const boxes: { key: string; label: string; value: number; tint: string }[] = [
    { key: 'today', label: 'Today', value: data.today, tint: 'bg-[#DBEAFE] text-[#1E40AF]' },
    { key: 'overdue', label: 'Overdue', value: data.overdue, tint: 'bg-[#FFE4E6] text-[#9F1239]' },
    { key: 'upcoming', label: 'Next 7 days', value: data.upcoming, tint: 'bg-[#DCFCE7] text-[#166534]' },
  ];

  return (
    <Widget id="follow-ups" title="Follow-ups due" icon={PhoneCall} hue="pink" className="order-5 xl:order-none">
      <div className="grid grid-cols-3 gap-2">
        {boxes.map((box) => {
          const cell = (
            <>
              <span className="block text-[22px] font-bold leading-none tabular-nums">{box.value}</span>
              <span className="mt-1 block text-[12px] font-semibold">{box.label}</span>
            </>
          );

          return url ? (
            <Link key={box.key} href={url} data={{ tab: box.key, mine: '1' }} className={cn('rounded-2xl px-3 py-3 text-center transition-shadow hover:shadow-md', box.tint, FOCUS)}>
              {cell}
            </Link>
          ) : (
            <div key={box.key} className={cn('rounded-2xl px-3 py-3 text-center', box.tint)}>
              {cell}
            </div>
          );
        })}
      </div>
      {data.rows.length === 0 ? (
        <p className={cn(EMPTY, 'mt-3 py-5')}>No follow-up is due in the next week.</p>
      ) : (
        <ul className="mt-2 divide-y divide-black/[0.06]">
          {data.rows.map((row) => {
            const line = (
              <>
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-[13.5px] font-semibold text-cx-nav-ink">{row.patient?.name ?? 'Patient'}</span>
                  <span className="block truncate text-[12px] text-cx-text-2">{row.reason || 'Follow-up'}</span>
                </span>
                <span className={cn('shrink-0 rounded-full px-2 py-0.5 text-[11.5px] font-semibold', row.overdue ? 'bg-cx-rose-bg text-cx-rose-ink' : 'bg-cx-blue-bg text-cx-blue-ink')}>{row.overdue ? `Overdue · ${shortDate(row.due_on)}` : (shortDate(row.due_on) ?? 'Due')}</span>
              </>
            );

            return (
              <li key={row.id}>
                {row.url ? (
                  <Link href={row.url} className={cn('flex min-h-[52px] items-center gap-3 rounded-lg py-2 hover:bg-[#F8FAFC]', FOCUS)}>
                    {line}
                  </Link>
                ) : (
                  <div className="flex min-h-[52px] items-center gap-3 py-2">{line}</div>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </Widget>
  );
}

function LabCases({ data, url }: { data: NonNullable<TodayProps['lab_cases']>; url: string | null }) {
  const boxes = [
    { key: 'pending', label: 'At the lab', value: data.pending, tint: 'bg-[#FFEDD5] text-[#C2410C]' },
    { key: 'ready', label: 'Ready at the lab', value: data.ready, tint: 'bg-[#DBEAFE] text-[#1D4ED8]' },
    { key: 'received', label: 'Received, not fitted', value: data.received, tint: 'bg-[#DCFCE7] text-[#166534]' },
    { key: 'delayed', label: 'Delayed', value: data.delayed, tint: 'bg-[#FFE4E6] text-[#9F1239]' },
  ];

  return (
    <Widget id="lab-cases" title="Lab cases" icon={FlaskConical} hue="orange" className="order-6 xl:order-none">
      <div className="grid grid-cols-2 gap-2">
        {boxes.map((box) => {
          const cell = (
            <>
              <span className="block text-[22px] font-bold leading-none tabular-nums">{box.value}</span>
              <span className="mt-1 block text-[12px] font-semibold leading-4">{box.label}</span>
            </>
          );

          return url ? (
            <Link key={box.key} href={url} className={cn('rounded-2xl px-3.5 py-3 transition-shadow hover:shadow-md', box.tint, FOCUS)}>
              {cell}
            </Link>
          ) : (
            <div key={box.key} className={cn('rounded-2xl px-3.5 py-3', box.tint)}>
              {cell}
            </div>
          );
        })}
      </div>
      <p className="mt-3 text-[12px] text-cx-text-2">Only the lab cases you requested.</p>
    </Widget>
  );
}

/** A dentist's open lab cases: one line each, opening the case on the patient's own record. */
function PendingLab({ rows, delayed }: { rows: PendingLabCase[]; delayed: number }) {
  return (
    <Widget
      id="lab-cases"
      title="Pending lab cases"
      icon={FlaskConical}
      hue="orange"
      className="order-6 xl:order-none"
      aside={delayed > 0 ? <span className="rounded-full bg-cx-rose-bg px-2.5 py-1 text-[11.5px] font-semibold text-cx-rose-ink">{delayed} delayed</span> : undefined}
    >
      {rows.length === 0 ? (
        <p className={cn(EMPTY, 'py-5')}>No lab case is waiting. Cases you order from a visit stay here until they are fitted.</p>
      ) : (
        <ul className="divide-y divide-black/[0.06]">
          {rows.map((row) => (
            <li key={row.id}>
              <Link href={row.url} className={cn('flex min-h-[56px] items-center gap-3 rounded-lg py-2 hover:bg-[#F8FAFC]', FOCUS)}>
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-[13.5px] font-semibold text-cx-nav-ink">{row.patient?.name ?? 'Patient'}</span>
                  <span className="block truncate text-[12px] text-cx-text-2">{[row.work, row.teeth ? `tooth ${row.teeth}` : null].filter(Boolean).join(' · ')}</span>
                </span>
                <span className="flex shrink-0 flex-col items-end gap-0.5">
                  <span className="rounded-full bg-cx-amber-bg px-2 py-0.5 text-[11.5px] font-semibold text-cx-amber-ink">{row.status}</span>
                  {row.due_on && <span className={cn('text-[11.5px] font-medium', row.delayed ? 'text-cx-rose-ink' : 'text-cx-text-2')}>{row.delayed ? 'Was due' : 'Due'} {shortDate(row.due_on)}</span>}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Widget>
  );
}

function RecentPatients({ rows }: { rows: NonNullable<TodayProps['recent_patients']> }) {
  return (
    <Widget id="recent-patients" title="Recent patient activity" icon={Clock3} hue="teal" className="order-7 xl:order-none">
      {rows.length === 0 ? (
        <p className={cn(EMPTY, 'py-5')}>Patients you consult appear here.</p>
      ) : (
        <ul className="divide-y divide-black/[0.06]">
          {rows.map((row) => (
            <li key={row.key}>
              <Link href={row.url} className={cn('flex min-h-[52px] items-center gap-3 rounded-lg py-2 hover:bg-[#F8FAFC]', FOCUS)}>
                <Face name={row.name} />
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-[13.5px] font-semibold text-cx-nav-ink">{row.name}</span>
                  <span className="block truncate text-[12px] text-cx-text-2">{[row.what, row.uhid].filter(Boolean).join(' · ')}</span>
                </span>
                <span className="shrink-0 text-[12px] font-medium tabular-nums text-cx-text-2">{shortDate(row.at)}</span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Widget>
  );
}

function Performance({ data }: { data: NonNullable<TodayProps['performance']> }) {
  const figures = [
    { label: 'Signed this week', value: data.consultations_week, tint: 'bg-[#EFF6FF] text-[#1D4ED8]' },
    { label: 'Signed this month', value: data.consultations_month, tint: 'bg-[#F5F3FF] text-[#6D28D9]' },
    { label: 'Treatments finished this month', value: data.treatments_month, tint: 'bg-[#ECFDF5] text-[#047857]' },
  ];

  return (
    <Widget id="performance" title="My clinical work" icon={CheckCircle2} hue="green" className="order-7 xl:order-none" aside={<span className="hidden text-[13px] text-[#6E6E73] sm:block">Consultations and treatments</span>}>
      <dl className="grid gap-3 sm:grid-cols-3">
        {figures.map((figure) => (
          <div key={figure.label} className={cn('rounded-2xl px-4 py-3.5', figure.tint)}>
            <dt className="text-[12.5px] font-semibold leading-4">{figure.label}</dt>
            <dd className="mt-2 text-[26px] font-bold leading-none tabular-nums">{figure.value}</dd>
          </div>
        ))}
      </dl>
    </Widget>
  );
}

function QuickActions({ links, next, canStart, onStart, busy }: { links: TodayProps['links']; next: QueueRow | undefined; canStart: boolean; onStart: (row: QueueRow) => void; busy: boolean }) {
  const tile = 'flex min-h-[76px] flex-col items-start justify-center gap-0.5 rounded-2xl border border-black/[0.06] bg-white px-4 py-3 text-left transition-colors hover:border-[#9CC9D3] hover:bg-[#F2FAFB] disabled:opacity-50';
  const text = (icon: LucideIcon, title: string, hint: string) => {
    const Icon = icon;

    return (
      <>
        <span className="flex items-center gap-2 text-[14px] font-semibold text-cx-nav-ink">
          <Icon className="h-4 w-4 text-[#0F766E]" aria-hidden="true" />
          {title}
        </span>
        <span className="text-[12px] text-cx-text-2">{hint}</span>
      </>
    );
  };

  return (
    <Widget id="quick-actions" title="Quick actions" icon={Stethoscope} hue="teal" className="order-8 xl:order-none">
      <div className="grid grid-cols-2 gap-2.5">
        {links.patients && (
          <Link href={links.patients} className={cn(tile, FOCUS)}>
            {text(Search, 'Open patient', 'Find an existing patient')}
          </Link>
        )}
        {canStart && (
          <button type="button" disabled={!next || busy} onClick={() => next && onStart(next)} className={cn(tile, FOCUS)}>
            {text(Stethoscope, 'Start consultation', next ? `Next: ${next.patient?.name ?? 'patient'}` : 'No one is waiting')}
          </button>
        )}
        {links.treatment_plans && (
          <Link href={links.treatment_plans} className={cn(tile, FOCUS)}>
            {text(ClipboardList, 'Treatment plans', 'Review and propose plans')}
          </Link>
        )}
        {links.follow_ups && (
          <Link href={links.follow_ups} data={{ mine: '1' }} className={cn(tile, FOCUS)}>
            {text(PhoneCall, 'Follow-ups', 'Plan the next visit')}
          </Link>
        )}
      </div>
    </Widget>
  );
}

/* ------------------------------------------------------------------ the page */

export default function TodayIndex(props: TodayProps) {
  return (
    <ClinicPortalShell title="My Day">
      <DoctorDashboard {...props} />
    </ClinicPortalShell>
  );
}

function DoctorDashboard({ branch, is_doctor: isDoctor, doctor, me, today, schedule, scheduled_today: scheduledToday, results, pending_work: pendingWork, active_treatments: activeTreatments, follow_ups: followUps, lab_cases: labCases, covering, lab_pending: labPending, recent_patients: recentPatients, performance, briefs, availability, money, tomorrow, dental_support: dentalSupport, links }: TodayProps) {
  // New arrivals and the desk's changes come in without a reload.
  useLiveProps(['today', 'briefs', 'schedule', 'money', 'tomorrow'], { pollMs: 30_000 });
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const { busy, start } = useStart();
  const [filter, setFilter] = useState<Filter>('all');

  const waiting = today?.waiting ?? [];
  const withMe = today?.in_consultation ?? [];
  const seen = today?.completed ?? [];
  const toArrive = scheduledToday ?? [];
  const todayDrafts = seen.filter((row) => row.encounter?.status === 'draft');
  const signed = seen.length - todayDrafts.length;
  const [next] = waiting;
  const longest = waiting.reduce((max, row) => Math.max(max, row.wait_minutes ?? 0), 0);
  const total = waiting.length + withMe.length + seen.length + toArrive.length;

  // The queue in the order the doctor works it: who is inside, who waits (calling order), who is still to come, who is done.
  const entries: Entry[] = [
    ...withMe.map((row) => fromRow(row, 'consulting')),
    ...waiting.map((row) => fromRow(row, 'waiting')),
    ...toArrive.map(fromBooking),
    ...seen.map((row) => fromRow(row, 'completed')),
  ];
  const startable = new Map<number, QueueRow>();
  waiting.forEach((row) => row.patient && row.links.start && startable.set(row.patient.id, row));

  const pick = (next: Filter) => {
    setFilter(next);
    jumpTo('queue');
  };

  // Unfinished clinical work: today's unsigned notes join the older drafts the server counts; each row opens where it is done.
  const serverDrafts = pendingWork?.find((item) => item.key === 'drafts');
  const draftCount = todayDrafts.length + (serverDrafts?.count ?? 0);
  const pending = [
    ...(draftCount > 0 ? [{ id: 'drafts', title: 'Draft consultations', detail: 'Notes waiting to be signed', count: draftCount, href: todayDrafts[0]?.encounter?.url ?? serverDrafts?.url ?? null }] : []),
    ...(results && results.total > 0 ? [{ id: 'results', title: 'Test results to review', detail: 'Lab and imaging for your orders, oldest first', count: results.total, href: results.rows[0]?.url ?? null }] : []),
    ...(pendingWork ?? []).filter((item) => item.key !== 'drafts' && item.count > 0).map((item) => ({ id: item.key, title: item.label, count: item.count, href: item.url, detail: undefined as string | undefined })),
  ].map((item) => ({ ...item, ...PENDING_LOOK[item.id] }));

  const note = today ? (
    <>
      {waiting.length > 0 ? `${waiting.length} ${waiting.length === 1 ? 'patient is' : 'patients are'} waiting${isDoctor ? ' for you' : ''}` : `nobody is waiting${isDoctor ? ' for you' : ''} right now`}
      {isDoctor && pending.length > 0 && (
        <>
          {' · '}
          <button type="button" onClick={() => jumpTo('pending')} className="font-semibold underline underline-offset-4">
            {pending.length} {pending.length === 1 ? 'kind of work is' : 'kinds of work are'} pending
          </button>
        </>
      )}
    </>
  ) : null;

  // A dentist gets the Clinical Command Center: the same records, laid out around their patient queue.
  if (briefs) {
    // What is still the dentist's to do; shown in the header only while there is something.
    const late = (labPending ?? []).filter((row) => row.delayed);
    // Notes to sign and late lab work are the header's reminders; the rest of the doctor's work sits in the sections below the day.
    const reminders = [
      todayDrafts.length > 0 ? { label: `${todayDrafts.length} ${todayDrafts.length === 1 ? 'note' : 'notes'} to sign`, href: todayDrafts[0].encounter!.url } : null,
      late.length > 0 ? { label: `${late.length} lab ${late.length === 1 ? 'case' : 'cases'} late`, href: late[0].url } : null,
    ].filter((item): item is { label: string; href: string } => item !== null);

    return (
      <Canvas>
        <div className="mx-auto w-full max-w-[1440px] space-y-4 pb-6">
          {errors?.consultation && (
            <p role="alert" className="rounded-xl bg-cx-rose-bg px-4 py-3 text-[13px] font-medium text-cx-rose-ink">
              {errors.consultation}
            </p>
          )}
          <DoctorDay
            doctor={doctor?.name ?? me.name}
            branch={branch.name}
            availability={availability ?? null}
            appointments={schedule?.appointments ?? null}
            tomorrow={tomorrow ?? null}
            reminders={reminders}
            money={money ?? null}
            entries={entries}
            briefs={briefs}
            links={links}
            onStart={start}
            busy={busy}
          />

          <h2 className="px-1 text-[13px] font-bold uppercase tracking-[0.06em] text-[#475569]">Pending work and treatments</h2>
          <div className="grid items-stretch gap-4 lg:grid-cols-2 lg:[&>:last-child:nth-child(odd)]:col-span-2 [&>*]:min-w-0 [&>*>*]:h-full">
            {[
              pendingWork || pending.length > 0 ? (
                <div key="pending">
                  <Widget id="pending" title="Pending clinical work" icon={BellRing} hue="red" className="scroll-mt-24">
                    {pending.length > 0 ? <ActionList rows={pending} single /> : <p className="rounded-2xl bg-[#ECFDF5] px-4 py-8 text-center text-[13.5px] font-medium text-[#047857]">All clear. Nothing is waiting for you.</p>}
                  </Widget>
                </div>
              ) : null,
              followUps ? (
                <div key="follow-ups">
                  <FollowUpsDue data={followUps} url={links.follow_ups} />
                </div>
              ) : null,
              labPending || labCases ? (
                <div key="lab">{labPending ? <PendingLab rows={labPending} delayed={labCases?.delayed ?? 0} /> : <LabCases data={labCases!} url={links.lab ?? null} />}</div>
              ) : null,
              (covering ?? []).length > 0 ? (
                <div key="covering">
                  <Widget id="covering" title="Covering for another doctor" icon={Users} hue="teal">
                    <ul className="divide-y divide-[#EEF4F3]">
                      {covering!.map((cover) => (
                        <li key={cover.id} className="py-2.5">
                          {cover.patient?.url ? <Link href={cover.patient.url} className={cn('block break-words text-[14px] font-semibold text-[#1D1D1F] hover:text-[#0F766E]', FOCUS)}>{cover.patient.name}</Link> : <span className="text-[14px] font-semibold">{cover.patient?.name ?? 'Patient'}</span>}
                          <span className="block text-[12.5px] text-[#6E6E73]">{[cover.for ? `${cover.for}'s patient` : null, cover.until ? `until ${shortDate(cover.until) ?? cover.until}` : null].filter(Boolean).join(' · ')}</span>
                        </li>
                      ))}
                    </ul>
                  </Widget>
                </div>
              ) : null,
              activeTreatments ? (
                <div key="treatments">
                  <ActiveTreatments data={activeTreatments} url={links.treatment_plans ?? null} />
                </div>
              ) : null,
              recentPatients ? (
                <div key="recent">
                  <RecentPatients rows={recentPatients} />
                </div>
              ) : null,
              performance ? (
                <div key="performance">
                  <Performance data={performance} />
                </div>
              ) : null,
            ].filter(Boolean)}
          </div>
        </div>
      </Canvas>
    );
  }

  return (
    <Canvas>
      <div className="mx-auto w-full max-w-[1400px] space-y-4 pb-6">
        <HospitalHero name={me.name} clinicName={[doctor?.practice, branch.name].filter(Boolean).join(' · ')} waiting={null} note={note}>
          {((next && isDoctor) || links.calendar) && (
            <div className="mt-4 flex flex-wrap items-center gap-3">
              {next && isDoctor && (
                <p className="basis-full text-[14px] font-medium text-white [overflow-wrap:anywhere]">
                  Next patient: <b className="font-bold">{next.patient?.name ?? 'Patient'}</b>
                  {next.wait_minutes !== null && ` · waiting ${next.wait_minutes} min`}
                  {next.visit.reason && ` · ${next.visit.reason}`}
                </p>
              )}
              {next && isDoctor && (
                <button type="button" onClick={() => start(next)} disabled={busy === next.key} className={cn('inline-flex h-11 items-center gap-2 rounded-full bg-white px-5 text-[14px] font-bold text-[#0B5F5B] shadow-[0_10px_24px_-12px_rgba(0,0,0,0.45)] transition-colors hover:bg-[#F2FAFB] disabled:opacity-60', FOCUS)}>
                  <Users className="h-4 w-4" aria-hidden="true" />
                  Start next patient
                </button>
              )}
              {links.queue && (
                <Link href={links.queue} className={cn('inline-flex h-11 items-center gap-2 rounded-full border border-white/60 bg-white/15 px-5 text-[14px] font-semibold text-white transition-colors hover:bg-white/25', FOCUS)}>
                  <ClipboardList className="h-4 w-4" aria-hidden="true" />
                  Open my queue
                </Link>
              )}
              {links.calendar && (
                <Link href={links.calendar} className={cn('inline-flex h-11 items-center gap-2 rounded-full border border-white/60 bg-white/15 px-5 text-[14px] font-semibold text-white transition-colors hover:bg-white/25', FOCUS)}>
                  <CalendarDays className="h-4 w-4" aria-hidden="true" />
                  View my schedule
                </Link>
              )}
            </div>
          )}
        </HospitalHero>

        {errors?.consultation && (
          <p role="alert" className="rounded-xl bg-cx-rose-bg px-4 py-3 text-[13px] font-medium text-cx-rose-ink">
            {errors.consultation}
          </p>
        )}

        {today && dentalSupport && (
          <Widget id="your-day" title="Today" icon={CalendarDays} hue="teal">
            <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
              <StatusCard tone="info" icon={Users} label="Total patients" value={total} note="Checked in at this branch" onClick={() => pick('all')} active={filter === 'all'} />
              <StatusCard tone="warning" icon={Clock3} label="Waiting" value={waiting.length} note={longest > 0 ? `Longest wait ${longest} min` : 'Ready for consultation'} onClick={() => pick('waiting')} active={filter === 'waiting'} />
              <StatusCard tone="progress" icon={Stethoscope} label="In consultation" value={withMe.length} note={withMe[0]?.patient?.name ?? 'Nobody is with a dentist'} onClick={() => pick('consulting')} active={filter === 'consulting'} />
              <StatusCard tone="done" icon={CheckCircle2} label="Completed" value={seen.length} note="Today's finished visits" onClick={() => pick('completed')} active={filter === 'completed'} />
            </div>
          </Widget>
        )}
        {today && !dentalSupport && (
          <CountsCard
            compact
            title="Today"
            cells={[
              { label: 'Total patients', value: total, note: isDoctor ? 'Booked and walk-in for you' : 'Checked in at this branch', icon: Users, tint: 'bg-[#DBEAFE] text-[#1E40AF]', onClick: () => pick('all'), active: filter === 'all' },
              { label: 'Waiting', value: waiting.length, note: longest > 0 ? `Longest wait ${longest} min` : 'Ready for consultation', icon: Clock3, tint: 'bg-[#FEF3C7] text-[#92400E]', onClick: () => pick('waiting'), active: filter === 'waiting' },
              { label: 'In consultation', value: withMe.length, note: withMe[0]?.patient?.name ?? (isDoctor ? 'No one with you now' : 'Nobody is with a dentist'), icon: Stethoscope, tint: 'bg-[#EDE9FE] text-[#5B21B6]', onClick: () => pick('consulting'), active: filter === 'consulting' },
              { label: 'Completed', value: seen.length, note: seen.length > 0 ? `${signed} signed${todayDrafts.length > 0 ? `, ${todayDrafts.length} in draft` : ''}` : "Today's finished visits", icon: CheckCircle2, tint: 'bg-[#DCFCE7] text-[#166534]', onClick: () => pick('completed'), active: filter === 'completed' },
            ]}
          />
        )}

        {/* The page is two columns on a wide screen, and one list in the order of the work on a phone. */}
        <div className={cn('flex flex-col gap-4', isDoctor && 'xl:grid xl:grid-cols-[minmax(0,1fr)_380px] xl:items-start')}>
          <div className="contents xl:flex xl:min-w-0 xl:flex-col xl:gap-4">
            <PatientQueue entries={entries} filter={filter} onFilter={setFilter} isDoctor={isDoctor} waitingCount={waiting.length} longest={longest} onStart={start} busy={busy} />
            {isDoctor && (pendingWork || pending.length > 0) && (
              <Widget id="pending" title="Pending clinical work" icon={BellRing} hue="red" className="order-4 scroll-mt-24 xl:order-none">
                {pending.length > 0 ? <ActionList rows={pending} single /> : <p className="rounded-2xl bg-[#ECFDF5] px-4 py-8 text-center text-[13.5px] font-medium text-[#047857]">All clear. Nothing is waiting on you.</p>}
              </Widget>
            )}
            {followUps && <FollowUpsDue data={followUps} url={links.follow_ups} />}
            {labPending ? <PendingLab rows={labPending} delayed={labCases?.delayed ?? 0} /> : labCases && <LabCases data={labCases} url={links.lab ?? null} />}
            {recentPatients && <RecentPatients rows={recentPatients} />}
          </div>

          {/* On a wide screen the treatments sit at the top of this column, beside the queue, so both are in view when the page opens. */}
          <div className="contents xl:flex xl:min-w-0 xl:flex-col xl:gap-4">
            {activeTreatments && <ActiveTreatments data={activeTreatments} url={links.treatment_plans ?? null} />}
            {schedule ? (
              <SchedulePanel schedule={schedule} calendarUrl={links.calendar} selfUrl={links.self} startable={startable} onStart={start} busy={busy} />
            ) : (
              isDoctor && (
                <Widget id="appointments" title="Today's schedule" icon={CalendarDays} hue="purple" className="order-2 xl:order-none">
                  <p className="text-[13px] text-[#5B6478]">Appointments are shown here when the clinic uses the calendar.</p>
                </Widget>
              )
            )}
            {performance && <Performance data={performance} />}
            {isDoctor && <QuickActions links={links} next={next} canStart={isDoctor} onStart={start} busy={busy === next?.key} />}
          </div>
        </div>
      </div>
    </Canvas>
  );
}
