import { Link } from '@inertiajs/react';
import { Activity, ArrowRight, CalendarClock, CircleCheck, ClipboardCheck, Hourglass, Stethoscope, UserRoundX, type LucideIcon } from 'lucide-react';
import { BTN_SM, EmptyBlock, SectionCard, type Tone } from '@/clinic/patients/kit';
import { Segments } from '@/clinic/patients/records';
import { formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import type { DeskMode } from './desk';
import { BookingRowView, QueueRows, ROW_GRID } from './QueueRow';
import type { BookingRow, DeskBilling, DoctorRow, ListKey, QueueRow } from './types';

/** A list on the board: the server's queue lists, and (a physio desk) today's bookings still to arrive. */
export type BoardLane = ListKey | 'appointments';

interface Lane {
  key: BoardLane;
  label: string;
  tone: Tone;
  icon: LucideIcon;
  empty: { title: string; body: string };
}

export function lanesFor(mode: DeskMode, bookings = false): Lane[] {
  const visits = mode.physio && !mode.dental ? 'sessions' : 'visits';

  const lanes: Lane[] = [
    mode.physioOnly
      ? { key: 'waiting', label: mode.arrived, tone: 'blue', icon: ClipboardCheck, empty: { title: 'Nobody checked in yet', body: 'Patients appear here the moment they are checked in with Registration or Repeat.' } }
      : { key: 'waiting', label: mode.arrived, tone: 'amber', icon: Hourglass, empty: { title: 'Nobody is waiting', body: 'Patients appear here the moment they are checked in with New Case or Repeat Case.' } },
    { key: 'with_doctor', label: mode.active, tone: 'violet', icon: mode.physio && !mode.dental ? Activity : Stethoscope, empty: { title: `Nobody is ${mode.active.toLowerCase()}`, body: `A patient moves here when the ${mode.doctor.toLowerCase()} starts.` } },
    { key: 'done', label: 'Completed', tone: 'green', icon: CircleCheck, empty: { title: `No ${visits} completed yet`, body: `Finished ${visits} collect here through the day.` } },
    { key: 'not_present', label: 'Not present', tone: 'slate', icon: UserRoundX, empty: { title: 'Everyone called was here', body: 'Patients marked not present when called wait here to be put back.' } },
  ];

  // Physiotherapy calls nobody, and a session under way stays with the checked-in patients: two lists only.
  const shown = mode.physioOnly ? lanes.filter((item) => item.key === 'waiting' || item.key === 'done') : lanes;

  return bookings
    ? [{ key: 'appointments', label: 'Appointments', tone: 'blue', icon: CalendarClock, empty: { title: 'No more bookings today', body: 'Booked patients show here until they arrive; check them in from their row.' } }, ...shown]
    : shown;
}

/** Today's queue at this branch, one list at a time, each showing its first rows with a link to the whole list. */
export function QueueBoard({
  mode,
  lane,
  onLaneChange,
  rows,
  counts,
  listHref,
  canQueue,
  longWaitMinutes,
  doctors,
  billing = null,
  bookings = null,
  onRegister,
  calendarHref = null,
}: {
  mode: DeskMode;
  lane: BoardLane;
  onLaneChange: (lane: BoardLane) => void;
  rows: Record<ListKey, QueueRow[]>;
  counts: Record<ListKey, number> & { appointments?: number };
  listHref: (lane: ListKey) => string | null;
  canQueue: boolean;
  longWaitMinutes: number;
  doctors: DoctorRow[];
  billing?: DeskBilling | null;
  /** Today's bookings still to arrive: given, they are the board's first list. */
  bookings?: BookingRow[] | null;
  /** Register a booked new patient (New Case). */
  onRegister?: () => void;
  calendarHref?: string | null;
}) {
  const lanes = lanesFor(mode, bookings !== null);
  const current = lanes.find((item) => item.key === lane) ?? lanes[0];
  const booked = current.key === 'appointments';
  const shown = booked ? [] : rows[current.key as ListKey];
  const size = booked ? (bookings?.length ?? 0) : shown.length;
  const href = booked ? calendarHref : listHref(current.key as ListKey);
  const count = (key: BoardLane) => (key === 'appointments' ? (counts.appointments ?? bookings?.length ?? 0) : counts[key]);

  return (
    <SectionCard
      title={mode.physioOnly ? 'Today’s patients' : 'Today’s patient flow'}
      icon={mode.physioOnly ? ClipboardCheck : Hourglass}
      tone="teal"
      caption={mode.physioOnly ? 'Booked, checked in, completed: each row has its next step.' : 'Who is here, who is next, and who has finished.'}
      actions={<Segments label="Queue status" value={current.key} onChange={onLaneChange} options={lanes.map((item) => ({ key: item.key, label: item.label, count: count(item.key) }))} />}
      flush
    >
      <div aria-live="polite" className="border-t border-[#EEF4F3]">
        {size > 0 && (
          <div aria-hidden="true" className={cn(ROW_GRID, 'hidden border-b border-[#EEF4F3] bg-[#F6F9F9] px-5 py-2 text-[12px] font-bold text-[#6E6E73] md:grid')}>
            <span>{booked ? 'Booked' : 'Patient'}</span>
            <span className="text-right">{booked ? 'At' : current.key === 'done' ? 'Done' : current.key === 'waiting' && !mode.physioOnly ? 'Waiting' : 'At'}</span>
            <span>Status</span>
            <span className="text-right">Next</span>
            <span />
          </div>
        )}
        {size === 0 ? (
          <EmptyBlock icon={current.icon} tone={current.tone} title={current.empty.title}>
            {current.empty.body}
          </EmptyBlock>
        ) : booked ? (
          <ol className="divide-y divide-[#EEF4F3]">
            {(bookings ?? []).map((row) => (
              <li key={row.id}>
                <BookingRowView row={row} onRegister={onRegister} onCheckedIn={() => onLaneChange('waiting')} />
              </li>
            ))}
          </ol>
        ) : (
          <QueueRows rows={shown} mode={mode} numbered={current.key === 'waiting'} canQueue={canQueue} longWaitMinutes={longWaitMinutes} doctors={doctors} billing={billing} />
        )}
      </div>

      {href && size > 0 && (
        <footer className="border-t border-[#EEF4F3] px-5 py-3">
          <Link href={href} className={BTN_SM}>
            {booked ? 'Open the calendar' : count(current.key) > size ? `See all ${formatNumber(count(current.key))} ${current.label.toLowerCase()}` : `Open the ${current.label.toLowerCase()} list`}
            <ArrowRight className="h-4 w-4" aria-hidden="true" />
          </Link>
        </footer>
      )}
    </SectionCard>
  );
}
