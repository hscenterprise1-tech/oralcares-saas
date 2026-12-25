import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { BellRing, CalendarCheck, CalendarPlus, CalendarX2, CheckCircle2, ChevronLeft, ChevronRight, ClipboardList, History, Hourglass,ListChecks, Search, Settings2, SlidersHorizontal, Stethoscope, UserCheck, UserX, X, type LucideIcon } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { BTN, ErrorBlock, FOCUS, Hero, Notice, PButton } from '@/clinic/patients/kit';
import { Segments } from '@/clinic/patients/records';
import { AppleStat, type AppleTone } from '@/clinic/ui/AppleStat';
import { Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { ReceptionIntakeDialog, type IntakeMode, type PatientIdentity } from '@/pages/Clinic/Reception/intake/ReceptionIntakeDialog';
import { BookingDialog } from './components/BookingDialog';
import { CaseButtons } from './components/CaseButtons';
import { CancelDialog, MoveScopeDialog, RescheduleDialog } from './components/ChangeDialogs';
import { ContextPanel } from './components/ContextPanel';
import { DayList } from './components/DayList';
import { DetailDialog } from './components/DetailDialog';
import { DoctorBoard } from './components/DoctorBoard';
import { EditDialog } from './components/EditDialog';
import { activeFilterCount, FiltersDialog } from './components/FiltersDialog';
import { FindNextDialog } from './components/FindNextDialog';
import { LeaveReviewDialog } from './components/LeaveReviewDialog';
import { ListView } from './components/ListView';
import { MonthGrid } from './components/MonthGrid';
import { RoomBoard } from './components/RoomBoard';
import { SettingsDialog } from './components/SettingsDialog';
import { breakFrom, TimeGrid, type MoveRequest } from './components/TimeGrid';
import { WaitlistDialog } from './components/WaitlistDialog';
import { daysBetween, dayNumber, rangeLabel, shiftDate, toMinutes, weekdayShort } from './lib/dates';
import { visit } from './lib/navigation';
import { STATUS_STYLE } from './lib/status';
import type { AppointmentItem, BookingDraft, CalendarProps, CalendarView, Filters, Kpis, StatusValue } from './lib/types';

const VIEWS: { key: CalendarView; label: string }[] = [
  { key: 'day', label: 'Day' },
  { key: 'week', label: 'Week' },
  { key: 'month', label: 'Month' },
];

/** How the chosen dates are drawn. It changes nothing that is loaded, so it is not part of the address. */
type Layout = 'calendar' | 'list' | 'doctors' | 'chairs';

const FIGURES: { key: keyof Kpis; label: string; status: StatusValue | null; icon: LucideIcon; tone: AppleTone }[] = [
  { key: 'today', label: 'Booked today', status: null, icon: CalendarCheck, tone: 'teal' },
  { key: 'confirmed', label: 'Confirmed', status: 'confirmed', icon: CheckCircle2, tone: 'blue' },
  { key: 'arrived', label: 'Arrived', status: 'arrived', icon: UserCheck, tone: 'amber' },
  { key: 'waiting', label: 'Waiting', status: 'waiting', icon: Hourglass, tone: 'amber' },
  { key: 'in_consultation', label: 'With doctor', status: 'in_consultation', icon: Stethoscope, tone: 'violet' },
  { key: 'completed', label: 'Completed', status: 'completed', icon: ClipboardList, tone: 'green' },
  { key: 'cancelled', label: 'Cancelled', status: 'cancelled', icon: CalendarX2, tone: 'slate' },
  { key: 'no_show', label: 'No-show', status: 'no_show', icon: UserX, tone: 'rose' },
];

const LEGEND: StatusValue[] = ['scheduled', 'confirmed', 'arrived', 'waiting', 'in_consultation', 'completed', 'cancelled', 'no_show'];

const ROUND = cn('grid h-11 w-11 place-items-center rounded-full border border-[#D6E7E4] bg-white hover:bg-[#F6FDFB] sm:h-10 sm:w-10', FOCUS);

function useIsPhone(): boolean {
  const query = '(max-width: 639px)';
  const [matches, setMatches] = useState(() => typeof window !== 'undefined' && window.matchMedia(query).matches);

  useEffect(() => {
    const list = window.matchMedia(query);
    const update = () => setMatches(list.matches);
    list.addEventListener('change', update);

    return () => list.removeEventListener('change', update);
  }, []);

  return matches;
}

/**
 * The branch's appointment calendar, with every authorised doctor's and
 * therapist's appointments together. Narrowing to one doctor is a filter.
 * Everything comes from the server for the visible range, and the URL holds
 * the view, date and filters.
 */
export default function AppointmentsIndex(props: CalendarProps) {
  const { view, date, today, now, range, filters, appointments, providers, settings, can, links } = props;
  const isPhone = useIsPhone();
  const [search, setSearch] = useState(filters.q);
  const [layout, setLayout] = useState<Layout>('calendar');
  const [room, setRoom] = useState('');
  const [booking, setBooking] = useState<BookingDraft | null>(null);
  const [selected, setSelected] = useState<AppointmentItem | null>(null);
  const [intake, setIntake] = useState<{ mode: IntakeMode; patient: PatientIdentity | null; appointmentId: number | null } | null>(null);
  const [editing, setEditing] = useState<AppointmentItem | null>(null);
  const [rescheduling, setRescheduling] = useState<AppointmentItem | null>(null);
  const [scopedMove, setScopedMove] = useState<MoveRequest | null>(null);
  const [cancelling, setCancelling] = useState<AppointmentItem | null>(null);
  const [findNext, setFindNext] = useState(false);
  const [waitlistOpen, setWaitlistOpen] = useState(props.openWaitlist);
  const [settingsOpen, setSettingsOpen] = useState(false);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [leaveOpen, setLeaveOpen] = useState(false);
  const [moveError, setMoveError] = useState<string | null>(null);
  const [phoneDay, setPhoneDay] = useState(today >= range.start && today <= range.end ? today : range.start);
  const firstSearch = useRef(true);

  useEffect(() => setPhoneDay(today >= range.start && today <= range.end ? today : range.start), [range.start, range.end, today]);

  // Opened from leave review with `?appointment=ID`: show that appointment.
  // Opened from a "New appointment" quick action with `?book=1`: start a booking.
  useEffect(() => {
    const query = new URLSearchParams(window.location.search);
    const wanted = Number(query.get('appointment'));
    if (wanted) {
      setSelected(appointments.find((appointment) => appointment.id === wanted) ?? null);
    } else if (query.get('book') === '1' && can.create) {
      // Sent from Patient 360: the patient to book is handed over in this tab, never in the address.
      let patient = null;
      try {
        patient = JSON.parse(window.sessionStorage.getItem('oralcares:book-patient') ?? 'null');
        window.sessionStorage.removeItem('oralcares:book-patient');
      } catch {
        patient = null;
      }
      setBooking(patient ? { patient } : {});
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const go = (next: Partial<{ view: CalendarView; date: string; filters: Filters }>) => visit(links.index, { view: next.view ?? view, date: next.date ?? date, filters: next.filters ?? filters });

  // Server-side search, a moment after typing stops.
  useEffect(() => {
    if (firstSearch.current) {
      firstSearch.current = false;

      return;
    }
    const timer = window.setTimeout(() => {
      if (search.trim() !== filters.q) {
        visit(links.index, { view, date, filters: { ...filters, q: search.trim() } }, { replace: true });
      }
    }, 400);

    return () => window.clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search]);

  // Keep the open detail in step with fresh data after an action.
  useEffect(() => {
    if (selected) {
      setSelected(appointments.find((appointment) => appointment.id === selected.id) ?? props.context?.onLeave.find((a) => a.id === selected.id) ?? null);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [appointments]);

  const dates = useMemo(() => (view === 'day' ? [date] : daysBetween(range.start, range.end)), [view, date, range.start, range.end]);
  const openBooking = (draft: BookingDraft) => {
    setSelected(null);
    setFindNext(false);
    setBooking(draft);
  };

  const move = (request: MoveRequest) => {
    if (request.appointment.series_id) {
      setScopedMove(request);

      return;
    }
    setMoveError(null);
    router.patch(
      `${links.index}/${request.appointment.id}/reschedule`,
      { scheduled_at: request.start.replace('T', ' '), duration_minutes: request.duration, scope: 'this' },
      { preserveScroll: true, preserveState: true, onError: (errors) => setMoveError(Object.values(errors)[0] ?? 'This appointment could not be moved.') },
    );
  };

  // A layout that needs one day or a chair falls back to the calendar when the dates or branch no longer offer it.
  const layouts: { key: Layout; label: string }[] = [
    { key: 'calendar', label: 'Calendar' },
    { key: 'list', label: 'List' },
    ...(view === 'day' ? [{ key: 'doctors' as const, label: 'By doctor' }] : []),
    ...(view === 'day' && props.chairs.length > 0 ? [{ key: 'chairs' as const, label: 'By chair' }] : []),
  ];
  const shownLayout: Layout = layouts.some((item) => item.key === layout) ? layout : 'calendar';
  const roomFilter = view === 'day' && props.chairs.includes(room) ? room : '';
  const visible = roomFilter ? appointments.filter((appointment) => appointment.resource?.name === roomFilter) : appointments;

  const statusFilter = filters.statuses.length === 1 ? filters.statuses[0] : null;
  const filterCount = activeFilterCount(filters);
  const onLeave = props.context?.onLeave ?? [];
  const providerFilter = filters.providers.length === 1 ? String(filters.providers[0]) : filters.providers.length > 1 ? 'some' : '';
  const shownProviders = filters.providers.length > 0 ? providers.filter((provider) => filters.providers.includes(provider.id)) : providers;
  const showingToday = view === 'day' && date === today;
  const title = can.brief ? 'My schedule' : 'Appointments';

  return (
    <ClinicPortalShell title={title}>
      <div className="space-y-4 pb-8">
        <Hero
          eyebrow={props.branch.name}
          title={title}
          description={rangeLabel(view, range.start, range.end, date)}
          actions={
            <>
              {can.check_in && <CaseButtons canRegister={can.register_patient} onNewCase={() => setIntake({ mode: 'new', patient: null, appointmentId: null })} onRepeatCase={() => setIntake({ mode: 'repeat', patient: null, appointmentId: null })} />}
              {(can.create || props.waitlist.length > 0) && (
                <PButton icon={Hourglass} onClick={() => setWaitlistOpen(true)}>
                  Waiting list
                  {props.waitlist.length > 0 && <span className="rounded-full bg-[#0F766E] px-2 text-[12px] font-bold tabular-nums text-white">{props.waitlist.length}</span>}
                </PButton>
              )}
              <Link href={links.reminders} className={BTN}>
                <BellRing className="h-4 w-4" aria-hidden="true" /> Reminders
              </Link>
              <Link href={links.history} className={BTN}>
                <History className="h-4 w-4" aria-hidden="true" /> Changes
              </Link>
              {can.settings && (
                <button type="button" onClick={() => setSettingsOpen(true)} aria-label="Appointment settings" className={ROUND}>
                  <Settings2 className="h-4 w-4" aria-hidden="true" />
                </button>
              )}
              {can.create && (
                <PButton variant="primary" icon={CalendarPlus} onClick={() => openBooking({})}>
                  Book appointment
                </PButton>
              )}
            </>
          }
        />

        <ul aria-label="Today’s figures" className="grid grid-cols-2 gap-2.5 sm:grid-cols-4 2xl:grid-cols-8">
          {FIGURES.map((figure) => {
            const active = figure.status === null ? showingToday && statusFilter === null : showingToday && statusFilter === figure.status;

            return (
              <li key={figure.key} className="min-w-0">
                <AppleStat
                  className="h-full w-full"
                  tone={figure.tone}
                  icon={figure.icon}
                  label={figure.label}
                  value={props.kpis[figure.key]}
                  active={active}
                  description={`${figure.label}: show in today’s calendar`}
                  onClick={() => go({ view: 'day', date: today, filters: { ...filters, statuses: figure.status && !active ? [figure.status] : [] } })}
                />
              </li>
            );
          })}
        </ul>

        {onLeave.length > 0 && (
          <div className="flex flex-wrap items-center justify-between gap-2">
            <Notice tone="amber">
              {onLeave.length} upcoming {onLeave.length === 1 ? 'appointment is' : 'appointments are'} with a doctor on approved leave.
            </Notice>
            <PButton onClick={() => setLeaveOpen(true)}>Review</PButton>
          </div>
        )}
        {moveError && (
          <div className="flex items-center gap-2">
            <div className="min-w-0 flex-1">
              <ErrorBlock>Not moved. {moveError}</ErrorBlock>
            </div>
            <button type="button" aria-label="Dismiss" onClick={() => setMoveError(null)} className={ROUND}>
              <X className="h-4 w-4" aria-hidden="true" />
            </button>
          </div>
        )}
        {props.truncated && <Notice tone="amber">This range has more appointments than one view shows. Narrow it with Day view or a doctor.</Notice>}

        <section aria-label="Calendar" className="apple-card min-w-0 overflow-hidden rounded-[22px]">
          <div className="space-y-3 border-b border-[#E6EFED] p-3 sm:p-4">
            <div className="flex flex-wrap items-center gap-2">
              <button type="button" aria-label="Previous" onClick={() => go({ date: shiftDate(date, view, -1) })} className={ROUND}>
                <ChevronLeft className="h-4 w-4" aria-hidden="true" />
              </button>
              <PButton onClick={() => go({ date: today })}>Today</PButton>
              <button type="button" aria-label="Next" onClick={() => go({ date: shiftDate(date, view, 1) })} className={ROUND}>
                <ChevronRight className="h-4 w-4" aria-hidden="true" />
              </button>
              <input
                type="date"
                aria-label="Go to date"
                value={date}
                onChange={(event) => event.target.value && go({ date: event.target.value })}
                className={cn('h-11 rounded-full border border-[#D6E7E4] bg-white px-3.5 text-[13.5px] font-bold sm:h-10', FOCUS)}
              />
              <Segments label="Range" value={view} onChange={(next) => go({ view: next })} options={VIEWS} />
              <div className="sm:ml-auto">
                <Segments label="Drawn as" value={shownLayout} onChange={setLayout} options={layouts} />
              </div>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <label className="relative min-w-0 flex-1 basis-[220px]">
                <span className="sr-only">Search appointments</span>
                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[#0F766E]" aria-hidden="true" />
                <input
                  type="search"
                  value={search}
                  onChange={(event) => setSearch(event.target.value)}
                  placeholder="Name, mobile or APT number"
                  className={cn('h-11 w-full rounded-full border border-[#D6E7E4] bg-white pl-10 pr-4 text-[14px] placeholder:text-[#64748B]', FOCUS)}
                />
              </label>
              <div className="basis-[200px]">
                <Select
                  aria-label="Doctor"
                  value={providerFilter}
                  onChange={(event) => go({ filters: { ...filters, providers: event.target.value && event.target.value !== 'some' ? [Number(event.target.value)] : [] } })}
                  options={[
                    { value: '', label: 'All doctors' },
                    ...(providerFilter === 'some' ? [{ value: 'some', label: 'Several doctors' }] : []),
                    ...providers.map((provider) => ({ value: String(provider.id), label: `${provider.name}${provider.is_me ? ' (you)' : ''}` })),
                  ]}
                />
              </div>
              {view === 'day' && props.chairs.length > 0 && (
                <div className="basis-[170px]">
                  <Select aria-label="Chair or room" value={roomFilter} onChange={(event) => setRoom(event.target.value)} options={[{ value: '', label: 'All chairs and rooms' }, ...props.chairs.map((name) => ({ value: name, label: name }))]} />
                </div>
              )}
              <PButton icon={SlidersHorizontal} onClick={() => setFiltersOpen(true)} aria-haspopup="dialog">
                Filters
                {filterCount > 0 && <span className="rounded-full bg-[#0F766E] px-2 text-[12px] font-bold tabular-nums text-white">{filterCount}</span>}
              </PButton>
            </div>
          </div>

          {shownLayout === 'list' ? (
            <ListView appointments={visible} onSelect={setSelected} />
          ) : shownLayout === 'doctors' ? (
            <DoctorBoard providers={shownProviders} appointments={visible} onSelect={setSelected} onBook={can.create && date >= today ? (providerId) => openBooking({ providerId, start: `${date}T${settings.day_start}:00` }) : undefined} />
          ) : shownLayout === 'chairs' ? (
            <RoomBoard rooms={roomFilter ? [roomFilter] : props.chairs} appointments={visible} onSelect={setSelected} />
          ) : isPhone && view !== 'month' ? (
            <div>
              {view === 'week' && (
                <div className="grid grid-cols-7 gap-1 border-b border-[#E6EFED] p-2">
                  {dates.map((key) => {
                    const count = visible.filter((appointment) => appointment.start.startsWith(key)).length;

                    return (
                      <button
                        key={key}
                        type="button"
                        aria-pressed={key === phoneDay}
                        onClick={() => setPhoneDay(key)}
                        className={cn('flex min-h-[60px] flex-col items-center justify-center rounded-2xl', FOCUS, key === phoneDay ? 'bg-[#0F766E] text-white' : key === today ? 'bg-[#F0FDFA] text-[#0F766E]' : '')}
                      >
                        <span className="text-[12px] font-bold">{weekdayShort(key).slice(0, 2)}</span>
                        <span className="text-[15px] font-bold tabular-nums">{dayNumber(key)}</span>
                        <span className={cn('mt-0.5 h-1.5 w-1.5 rounded-full', count ? (key === phoneDay ? 'bg-white' : 'bg-[#2563EB]') : 'bg-transparent')} />
                      </button>
                    );
                  })}
                </div>
              )}
              {(() => {
                const shown = view === 'day' ? date : phoneDay;

                return (
                  <DayList
                    date={shown}
                    today={today}
                    day={props.days[shown]}
                    appointments={visible.filter((appointment) => appointment.start.startsWith(shown))}
                    onSelect={setSelected}
                    onCreate={can.create ? () => openBooking({ start: `${shown}T${settings.day_start}:00` }) : undefined}
                  />
                );
              })()}
            </div>
          ) : view === 'month' ? (
            <MonthGrid date={date} today={today} days={props.days} appointments={visible} onOpenDay={(key) => go({ view: 'day', date: key })} onSelect={setSelected} />
          ) : (
            <TimeGrid
              dates={dates}
              today={today}
              days={props.days}
              dayWindows={props.dayWindows}
              appointments={visible}
              // A chair's free times are not known, so none are offered while one is picked.
              freeTimes={view === 'day' && !roomFilter ? props.freeTimes : undefined}
              slotMinutes={settings.slot_minutes}
              dayStart={toMinutes(settings.day_start)}
              dayEnd={toMinutes(settings.day_end)}
              breakWindow={breakFrom(settings.break_start, settings.break_end)}
              now={now}
              canCreate={can.create}
              canMove={can.manage}
              onSelect={setSelected}
              onCreate={(start) => openBooking({ start })}
              onMove={move}
            />
          )}

          <div className="flex flex-wrap items-center gap-x-4 gap-y-1.5 border-t border-[#E6EFED] px-4 py-3">
            {LEGEND.map((status) => (
              <span key={status} className="inline-flex items-center gap-1.5 text-[12px] font-semibold text-[#475569]">
                <span className={cn('h-2.5 w-2.5 rounded-full', STATUS_STYLE[status].dot)} aria-hidden="true" />
                {STATUS_STYLE[status].label}
              </span>
            ))}
            {visible.length === 0 && (
              <span className="ml-auto inline-flex items-center gap-1.5 text-[13px] font-bold text-[#6E6E73]">
                <ListChecks className="h-4 w-4" aria-hidden="true" />
                {filters.q || filterCount > 0 || filters.providers.length > 0 || roomFilter ? 'No appointments match.' : 'Nothing booked in these dates.'}
              </span>
            )}
          </div>
        </section>

        <ContextPanel context={props.context} can={can} onBook={openBooking} onFindNext={() => setFindNext(true)} />
      </div>

      {can.create && <BookingDialog open={booking !== null} onOpenChange={(open) => !open && setBooking(null)} draft={booking ?? {}} props={props} />}
      <EditDialog appointment={editing} props={props} onClose={() => setEditing(null)} />
      <DetailDialog
        appointment={selected}
        onOpenChange={(open) => !open && setSelected(null)}
        props={props}
        onEdit={(appointment) => {
          setSelected(null);
          setEditing(appointment);
        }}
        onReschedule={(appointment) => {
          setSelected(null);
          setRescheduling(appointment);
        }}
        onCancel={(appointment) => {
          setSelected(null);
          setCancelling(appointment);
        }}
        onCheckIn={(appointment) => {
          setSelected(null);
          setIntake(appointment.patient ? { mode: 'repeat', patient: appointment.patient, appointmentId: null } : { mode: 'new', patient: null, appointmentId: appointment.id });
        }}
      />
      {can.check_in && (
        <ReceptionIntakeDialog
          open={intake !== null}
          mode={intake?.mode ?? 'repeat'}
          initialPatient={intake?.patient ?? null}
          appointmentId={intake?.appointmentId ?? null}
          branchKey={String(props.branch.id)}
          onOpenChange={(open) => {
            if (!open) {
              setIntake(null);
              router.reload();
            }
          }}
        />
      )}
      <RescheduleDialog appointment={rescheduling} props={props} onClose={() => setRescheduling(null)} />
      <MoveScopeDialog move={scopedMove} props={props} onClose={() => setScopedMove(null)} />
      <CancelDialog appointment={cancelling} props={props} onClose={() => setCancelling(null)} />
      {can.create && <FindNextDialog open={findNext} onOpenChange={setFindNext} props={props} onBook={openBooking} />}
      <WaitlistDialog open={waitlistOpen} onOpenChange={setWaitlistOpen} props={props} onBook={openBooking} />
      {can.settings && <SettingsDialog open={settingsOpen} onOpenChange={setSettingsOpen} props={props} />}
      <FiltersDialog
        open={filtersOpen}
        onOpenChange={setFiltersOpen}
        props={props}
        onApply={(next) => {
          setFiltersOpen(false);
          go({ filters: { ...next, providers: filters.providers, q: filters.q } });
        }}
      />
      <LeaveReviewDialog
        open={leaveOpen}
        onOpenChange={setLeaveOpen}
        appointments={onLeave}
        canManage={can.manage}
        onOpen={(appointment) => {
          setLeaveOpen(false);
          setSelected(appointment);
        }}
      />
    </ClinicPortalShell>
  );
}
