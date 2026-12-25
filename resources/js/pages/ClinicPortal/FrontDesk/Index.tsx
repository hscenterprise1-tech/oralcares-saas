import { useEffect, useRef, useState } from 'react';
import { Deferred, Link, router } from '@inertiajs/react';
import { CalendarCheck2, CircleCheck, ClipboardCheck, Hourglass, RotateCcw, Stethoscope, UserPlus, Users, Wallet } from 'lucide-react';
import { clinicDisplayName, useClinic, useClinicShared } from '@/clinic/context';
import { useLiveProps } from '@/clinic/live';
import { BTN_SM, Chip, Hero, PButton } from '@/clinic/patients/kit';
import { Figures, type Figure } from '@/clinic/patients/records';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { useIntake } from '@/clinic/shell/IntakeContext';
import { firstNameOf, formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { deskMode } from './components/desk';
import { QueueBoard, type BoardLane } from './components/QueueBoard';
import { ArrivalsPanel, AttentionPanel, DoctorsPanel, FollowUpsFailed, FollowUpsPanel, LabCasesPanel, PaymentsPanel, attentionTotal } from './components/SidePanels';
import type { BookingRow, Desk, DeskBilling, DeskFollowUps, DeskLab, ListKey } from './components/types';

interface Props {
  branch: { id: number; name: string };
  desk: Desk;
  /** Sent only to members with billing rights (`FrontDesk::billing`). */
  billing: DeskBilling | null;
  /** Deferred: undefined until it arrives; null when this person does not manage follow-ups. */
  follow_ups?: DeskFollowUps | null;
  /** Dental lab cases to send, chase or fit; null when there are none. */
  lab?: DeskLab | null;
  intake: { mode: 'new' | 'repeat'; query: string } | null;
  can: { register: boolean; appointments: boolean; book: boolean; queue: boolean };
  links: { lists: Record<ListKey, string>; intake: string; book: string | null; queue: string | null; appointments: string | null };
}

/** How often the desk re-reads its queue and money (`useLiveProps`: one request at a time, paused while hidden). */
const LIVE_EVERY_MS = 15_000;

/**
 * Reception's workspace for the day at one branch (`ReceptionController@index`,
 * built by `FrontDesk`): start or find a case, work the patient flow lane by
 * lane, and see what else needs the desk. What it shows follows the clinic
 * (Dental, Physio or both), the member's permissions and the data the server
 * sent; every figure and row is the server's, re-read while the page is open.
 */
export default function FrontDeskIndex(props: Props) {
  return (
    <ClinicPortalShell title="Reception" groupTabs={false}>
      <FrontDesk {...props} />
    </ClinicPortalShell>
  );
}

/** The page body; inside the shell, which hosts the intake (`useIntake`). */
function FrontDesk({ desk, billing, follow_ups, lab, intake, can, links }: Props) {
  useLiveProps(['desk', 'billing', 'lab'], { pollMs: LIVE_EVERY_MS });
  const { auth } = useClinicShared();
  const clinic = useClinic();
  const mode = deskMode(clinic);
  const { available: intakeAvailable, canRegister, open } = useIntake();
  const [lane, setLane] = useState<BoardLane>('waiting');
  const queueRef = useRef<HTMLDivElement>(null);

  // A quick action elsewhere that asked for New Case / Repeat Case (`?intake=`) opens it once on arrival.
  const opened = useRef(false);

  // The deferred follow-ups request: when one ends and the prop is still missing (failed or cancelled), say so instead of waiting forever.
  const [followUpsFailed, setFollowUpsFailed] = useState(false);
  // One retry at a time: a second click while one is running would send the same request again.
  const retryingFollowUps = useRef(false);
  useEffect(
    () =>
      router.on('finish', (event) => {
        if (event.detail.visit.only.includes('follow_ups')) {
          retryingFollowUps.current = false;
          setFollowUpsFailed(true);
        }
      }),
    [],
  );
  const retryFollowUps = () => {
    if (retryingFollowUps.current) {
      return;
    }
    retryingFollowUps.current = true;
    setFollowUpsFailed(false);
    router.reload({ only: ['follow_ups'] });
  };
  useEffect(() => {
    if (intake && !opened.current) {
      opened.current = true;
      open(intake.mode);
    }
  }, [intake, open]);

  const counts = desk.counts;
  // A physio desk keeps two lists: the patients checked in (a session under way stays with them) and the completed.
  const arrivedRows = mode.physioOnly ? [...desk.with_doctor, ...desk.waiting] : desk.waiting;
  const arrivedCount = mode.physioOnly ? counts.waiting + counts.with_doctor : counts.waiting;
  const showLane = (next: BoardLane) => {
    setLane(next);
    queueRef.current?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
  };
  const newCase = intakeAvailable && canRegister && can.register;
  const calendar = links.appointments !== null;
  // Today's bookings stay on the side all day (an empty day says so), with the calendar a click away.
  const showArrivals = calendar;
  const showFollowUps = (follow_ups !== null && follow_ups !== undefined && follow_ups.rows.length > 0) || (follow_ups === undefined && followUpsFailed);
  // How many secondary panels have something to show: two or more sit side by side below xl.
  const sidePanels = [attentionTotal(desk.attention, mode) > 0, billing !== null && billing.can.collect, (lab?.rows.length ?? 0) > 0, showArrivals, desk.doctors.length > 0, showFollowUps].filter(Boolean).length;
  const longWaits = desk.attention.long_wait.count;
  // Today's finished visits are collected from their rows; the Payments panel keeps what is left from earlier.
  const onRows = {
    encounters: desk.done.map((row) => row.collect?.encounter_id).filter((id): id is number => id !== undefined),
    bills: desk.done.map((row) => row.collect?.bill_id).filter((id): id is number => typeof id === 'number'),
  };

  const plural = (n: number, one: string, many: string) => `${formatNumber(n)} ${n === 1 ? one : many}`;
  // Who came today: new patients, returning ones, and how many walked in without a booking.
  const arrivals = `${formatNumber(counts.new)} new · ${formatNumber(counts.repeat)} repeat · ${plural(counts.walk_ins, 'walk-in', 'walk-ins')}`;
  const hour = Number(desk.now.slice(11, 13));
  const first = firstNameOf(auth.user?.name);
  const today = new Intl.DateTimeFormat('en-IN', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(desk.now.slice(0, 10) + 'T00:00:00'));
  const greeting = `${hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening'}${first ? `, ${first}` : ''}`;
  // What the desk has to act on now, in one line.
  const line =
    counts.waiting > 0
      ? mode.physioOnly
        ? `${plural(counts.waiting, 'patient is', 'patients are')} checked in; start the session from their row.`
        : `${plural(counts.waiting, 'patient is', 'patients are')} waiting.`
      : mode.physioOnly
        ? 'Nobody is checked in and waiting to start.'
        : 'Nobody is waiting right now.';

  const header = (
    <Hero
      eyebrow={[clinic ? clinicDisplayName(clinic) : null, today].filter(Boolean).join(' · ')}
      title={greeting}
      description={line}
      actions={
        intakeAvailable && (
          <>
            <PButton icon={RotateCcw} onClick={() => open('repeat')}>
              {mode.physioOnly ? 'Repeat' : 'Repeat Case'}
            </PButton>
            {newCase && (
              <PButton variant="primary" icon={UserPlus} onClick={() => open('new')}>
                {mode.physioOnly ? 'Registration' : 'New Case'}
              </PButton>
            )}
          </>
        )
      }
    />
  );

  // The dental desk is Reception: the one Dashboard holds the greeting and the day's figures, so this page has only the desk's work.
  const queueHeader = (
    <Hero
      eyebrow={[clinic ? clinicDisplayName(clinic) : null, today].filter(Boolean).join(' · ')}
      title="Reception"
      description={line}
      actions={header.props.actions}
    />
  );

  // Today's bookings still to come, the late ones first (a physio desk lists them on the board itself).
  const bookings: BookingRow[] = [...desk.attention.late_bookings.rows, ...desk.upcoming.filter((row) => !desk.attention.late_bookings.rows.some((late) => late.id === row.id))];
  const toCollect = desk.done.reduce((sum, row) => sum + (row.collect?.amount ?? 0), 0);
  const collectCount = desk.done.filter((row) => row.collect).length;
  // Balances left from earlier visits (today's are collected from their rows).
  const earlier = billing && billing.can.collect
    ? [
        ...(billing.can.bill ? billing.ready.filter((row) => !onRows.encounters.includes(row.encounter_id)).map((row) => row.total) : []),
        ...billing.unpaid.filter((bill) => !onRows.bills.includes(bill.id)).map((bill) => bill.outstanding),
      ]
    : [];
  const money = (value: number) => formatMoney(value, billing?.currency ?? 'INR');
  const followUpsDue = follow_ups ? follow_ups.count.today + follow_ups.count.overdue : 0;

  const figures: Figure[] = mode.physioOnly
    ? [
        { label: 'Appointments', value: formatNumber(counts.appointments), note: counts.booked_not_arrived > 0 ? `${formatNumber(counts.booked_not_arrived)} still to come` : 'Everyone booked has come', icon: CalendarCheck2, tone: 'blue', onClick: () => showLane('appointments'), active: lane === 'appointments' },
        { label: 'Checked in', value: formatNumber(arrivedCount), note: counts.with_doctor > 0 ? `${formatNumber(counts.with_doctor)} in session` : arrivedCount > 0 ? 'Session to start' : 'Nobody waiting', icon: ClipboardCheck, tone: 'teal', onClick: () => showLane('waiting'), active: lane === 'waiting' },
        { label: 'Completed', value: formatNumber(counts.done), note: collectCount > 0 ? `${formatNumber(collectCount)} to collect` : 'Nothing to collect', icon: CircleCheck, tone: 'green', onClick: () => showLane('done'), active: lane === 'done' },
        billing?.collected_today
          ? { label: 'Collected', value: money(billing.collected_today.total), note: toCollect > 0 ? `${money(toCollect)} still due` : 'Nothing due', icon: Wallet, tone: 'violet' }
          : { label: 'To collect', value: money(toCollect), note: 'From today’s visits', icon: Wallet, tone: 'violet', onClick: collectCount > 0 ? () => showLane('done') : undefined },
      ]
    : [
        { label: 'Patients today', value: formatNumber(counts.today), note: arrivals, icon: Users, tone: 'blue' },
        { label: mode.arrived, value: formatNumber(counts.waiting), note: longWaits > 0 ? `${formatNumber(longWaits)} over ${desk.attention.long_wait.minutes} min` : counts.not_present > 0 ? `${formatNumber(counts.not_present)} not present` : 'In the queue now', icon: Hourglass, tone: 'amber', onClick: () => showLane('waiting'), active: lane === 'waiting' },
        { label: mode.active, value: formatNumber(counts.with_doctor), note: mode.activeCaption, icon: Stethoscope, tone: 'violet', onClick: () => showLane('with_doctor'), active: lane === 'with_doctor' },
        { label: 'Completed today', value: formatNumber(counts.done), note: 'Visits finished', icon: CircleCheck, tone: 'green', onClick: () => showLane('done'), active: lane === 'done' },
      ];

  const board = (
    <div ref={queueRef} className="min-w-0 scroll-mt-20">
      <QueueBoard
        mode={mode}
        lane={lane}
        onLaneChange={setLane}
        rows={{ waiting: arrivedRows, with_doctor: desk.with_doctor, done: desk.done, not_present: desk.attention.not_present.rows }}
        counts={{ waiting: arrivedCount, with_doctor: counts.with_doctor, done: counts.done, not_present: counts.not_present, appointments: bookings.length }}
        listHref={(key) => links.lists[key] ?? null}
        canQueue={can.queue}
        longWaitMinutes={desk.attention.long_wait.minutes}
        doctors={desk.doctors}
        billing={billing}
        bookings={mode.physioOnly && calendar ? bookings : null}
        onRegister={mode.physioOnly && newCase ? () => open('new') : undefined}
        calendarHref={mode.physioOnly ? links.appointments : null}
      />
    </div>
  );

  if (mode.physioOnly) {
    return (
      <div className="space-y-4 pb-10">
        {header}
        <Figures label="Today at this branch" items={figures} />

        {/* Who is working, and what else needs the desk: chips only when there is something. */}
        <div className="flex flex-wrap items-center gap-2 px-1 text-[13px]">
          {desk.doctors.length > 0 && <span className="font-bold text-[#6E6E73]">On duty</span>}
          {desk.doctors.map((doctor) => (
            <Chip key={doctor.id} tone={doctor.with_patient ? 'violet' : 'green'}>
              {doctor.name} · {doctor.with_patient ? 'With patient' : 'Free'}
            </Chip>
          ))}
          <span className="ml-auto flex flex-wrap gap-2">
            {earlier.length > 0 && (
              <a href="#desk-payments" className={BTN_SM}>
                <Wallet className="h-3.5 w-3.5" aria-hidden="true" />
                {formatNumber(earlier.length)} earlier {earlier.length === 1 ? 'balance' : 'balances'} · {money(earlier.reduce((sum, amount) => sum + amount, 0))}
              </a>
            )}
            {follow_ups && followUpsDue > 0 && (
              <Link href={follow_ups.links.all} className={BTN_SM}>
                {formatNumber(followUpsDue)} follow-{followUpsDue === 1 ? 'up' : 'ups'} due
              </Link>
            )}
          </span>
        </div>

        {board}

        {/* Only when there is something left from earlier visits: never an empty box. */}
        {billing && earlier.length > 0 && <PaymentsPanel billing={billing} onRows={onRows} />}
      </div>
    );
  }

  return (
    <div className="space-y-4 pb-10">
      {queueHeader}

      <div className={cn(sidePanels > 0 && 'grid items-start gap-4 2xl:grid-cols-[minmax(0,1fr)_360px]')}>
        {board}

        {sidePanels > 0 && (
          <aside aria-label="More for the desk" className="grid min-w-0 content-start gap-4 md:grid-cols-2 md:items-start 2xl:grid-cols-1">
            {/* Money first: the desk takes the payment as soon as a treatment ends. */}
            {billing && billing.can.collect && <PaymentsPanel billing={billing} onRows={onRows} />}
            <LabCasesPanel lab={lab} />
            {showArrivals && <ArrivalsPanel upcoming={desk.upcoming} stillToArrive={counts.booked_not_arrived} calendarHref={links.appointments} bookHref={links.book && can.book ? links.book : null} />}
            <DoctorsPanel doctors={desk.doctors} mode={mode} />
            <AttentionPanel attention={desk.attention} mode={mode} onShowLane={showLane} />
            {/* Follow-ups arrive in a second request; one that ended without them offers a retry. */}
            {follow_ups !== null && (
              <Deferred data="follow_ups" fallback={() => (followUpsFailed ? <FollowUpsFailed onRetry={retryFollowUps} /> : null)}>
                <FollowUpsPanel followUps={follow_ups ?? null} />
              </Deferred>
            )}
          </aside>
        )}
      </div>
    </div>
  );
}