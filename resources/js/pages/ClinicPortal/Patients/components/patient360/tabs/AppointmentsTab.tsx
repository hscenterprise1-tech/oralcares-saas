import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { CalendarCheck, CalendarClock, CalendarDays, CalendarPlus, CalendarX2, UserRound } from 'lucide-react';
import { BTN_PRIMARY, BTN_SM, Chip, EmptyBlock, ErrorBlock, Facts, PatientDialog, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { day, Figures, humanize, Loading, Pages, Records, Segments, type Column } from '@/clinic/patients/records';
import { Field, Input } from '@/clinic/ui/controls';
import type { RecordButton } from '../record/actions';
import type { HistoryRow, Patient360Props, VisitsPage } from '../types';
import { useEndpoint } from '../v2/store';

type AppointmentRow = { id: number; date_label: string; time_label: string; duration: number | null; practitioner: string | null; branch: string | null; type: string | null; status: string | null; status_label: string | null; notes: string | null; actions?: { reschedule_url: string | null; cancel_url: string | null; view_url: string } };
type Paged<T> = { data: T[]; meta: { page: number; last_page: number; total: number } };

export const VISIT_STATUS: Record<string, [string, Tone]> = {
  registered: ['Registered', 'slate'],
  completed: ['Completed', 'green'],
  checked_in: ['Checked in', 'blue'],
  in_queue: ['In queue', 'blue'],
  with_doctor: ['With doctor', 'violet'],
  in_progress: ['With doctor', 'violet'],
  waiting: ['Waiting', 'amber'],
  cancelled: ['Cancelled', 'slate'],
  missed: ['Missed', 'rose'],
  not_attended: ['Not attended', 'slate'],
  no_visit_recorded: ['No visit recorded', 'slate'],
};
const CONSULTATION: Record<string, [string, Tone]> = { signed: ['Signed', 'green'], open: ['Open', 'amber'], voided: ['Voided', 'rose'] };
const visitStatus = (status: string): [string, Tone] => VISIT_STATUS[status] ?? [humanize(status), 'slate'];
const appointmentTone = (status: string | null): Tone => (status === 'cancelled' ? 'slate' : status === 'no_show' ? 'rose' : status === 'completed' ? 'green' : 'blue');

type Part = 'upcoming' | 'past' | 'visits';

/** A patient's bookings and attended visits: what is coming, what was booked, and who saw them and why. */
export function AppointmentsTab({ props, sections, book }: { props: Patient360Props; sections: string[]; book: RecordButton | null }) {
  const { endpoints, state, overview } = props;
  const hasBookings = sections.includes('appointments') && Boolean(endpoints.appointments);
  const hasVisits = sections.includes('visits') && Boolean(endpoints.visits);
  const [part, setPart] = useState<Part>(hasBookings ? 'upcoming' : 'visits');
  const counts = useEndpoint<VisitsPage>(hasVisits ? endpoints.visits : null);
  const upcoming = overview?.summary.appointments?.upcoming;
  const next = state.next_appointment;

  const booking = book && (
    <button type="button" onClick={book.run} className={BTN_PRIMARY}>
      <CalendarPlus className="h-4 w-4" aria-hidden="true" /> {book.label}
    </button>
  );

  return (
    <div className="space-y-4">
      <Figures
        label="Visit figures"
        items={[
          { label: 'Next booking', value: next ? (next.is_today ? 'Today' : next.date_label) : 'None', note: next ? [next.time_label, upcoming && upcoming > 1 ? `${upcoming} booked` : null].filter(Boolean).join(' · ') : 'Nothing booked', icon: CalendarClock, tone: 'blue', onClick: hasBookings ? () => setPart('upcoming') : undefined },
          { label: 'Visits', value: counts.data ? counts.data.counts.visits : '—', note: 'Came in', icon: CalendarCheck, tone: 'teal', onClick: hasVisits ? () => setPart('visits') : undefined },
          { label: 'Not attended', value: counts.data ? counts.data.counts.not_attended : '—', note: 'Missed or cancelled', icon: CalendarX2, tone: 'amber' },
          { label: 'Last visit', value: state.last_visit ? day(state.last_visit) : '—', note: null, icon: UserRound, tone: 'violet' },
        ]}
      />
      <SectionCard
        title="Appointments and visits"
        icon={CalendarDays}
        tone="blue"
        actions={booking || undefined}
      >
        <div className="mb-3">
          <Segments
            label="Show"
            value={part}
            onChange={setPart}
            options={[
              ...(hasBookings ? ([{ key: 'upcoming', label: 'Upcoming' }, { key: 'past', label: 'Past bookings' }] as const) : []),
              ...(hasVisits ? ([{ key: 'visits', label: 'Visit history', count: counts.data?.meta.total }] as const) : []),
            ]}
          />
        </div>
        {part === 'visits' && hasVisits ? <Visits endpoint={endpoints.visits as string} /> : hasBookings ? <Bookings key={part} endpoint={endpoints.appointments as string} past={part === 'past'} /> : null}
      </SectionCard>
    </div>
  );
}

function Bookings({ endpoint, past }: { endpoint: string; past: boolean }) {
  const state = useEndpoint<Paged<AppointmentRow>>(endpoint, past ? { scope: 'history' } : undefined);
  const [cancelling, setCancelling] = useState<AppointmentRow | null>(null);
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  const cancel = () => {
    if (!cancelling?.actions?.cancel_url) {
      return;
    }
    router.post(cancelling.actions.cancel_url, { reason: reason.trim() || null }, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => setBusy(true),
      onSuccess: () => {
        setCancelling(null);
        setReason('');
        setProblem(null);
        void state.reload();
      },
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not cancelled.'),
      onFinish: () => setBusy(false),
    });
  };

  if (!state.data) {
    return <Loading error={state.error} onRetry={state.reload} />;
  }
  if (state.data.data.length === 0) {
    return (
      <EmptyBlock icon={CalendarClock} tone="blue" title={past ? 'No past appointments' : 'Nothing booked ahead'}>
        {past ? 'Bookings appear here once their time has passed.' : 'Book the next visit from the button above.'}
      </EmptyBlock>
    );
  }

  const columns: Column<AppointmentRow>[] = [
    { key: 'when', label: 'When', head: true, cell: (row) => `${row.date_label}, ${row.time_label}` },
    { key: 'doctor', label: 'Doctor', cell: (row) => row.practitioner ?? 'Any doctor' },
    { key: 'type', label: 'Type', cell: (row) => [row.type ? humanize(row.type) : null, row.duration ? `${row.duration} min` : null].filter(Boolean).join(' · ') || '—' },
    { key: 'branch', label: 'Branch', cell: (row) => row.branch ?? '—' },
    { key: 'status', label: 'Status', cell: (row) => (row.status_label ? <Chip tone={appointmentTone(row.status)}>{row.status_label}</Chip> : '—') },
    { key: 'notes', label: 'Notes', optional: (row) => !row.notes, cell: (row) => <span className="text-[13px] text-[#6E6E73]">{row.notes ?? '—'}</span> },
  ];

  return (
    <>
      <Records
        label="Appointments"
        rows={state.data.data}
        columns={columns}
        rowKey={(row) => row.id}
        busy={state.loading}
        actions={(row) => (
          <>
            {row.actions?.reschedule_url && (
              <Link href={`${row.actions.view_url}&appointment=${row.id}`} className={BTN_SM}>
                Reschedule
              </Link>
            )}
            {row.actions?.cancel_url && (
              <button
                type="button"
                className={BTN_SM}
                onClick={() => {
                  setProblem(null);
                  setCancelling(row);
                }}
              >
                Cancel
              </button>
            )}
          </>
        )}
      />
      {cancelling && (
        <PatientDialog
          title="Cancel this appointment?"
          description={`${cancelling.date_label}, ${cancelling.time_label}${cancelling.practitioner ? ` · ${cancelling.practitioner}` : ''}`}
          icon={CalendarX2}
          tone="rose"
          size="sm"
          busy={busy}
          onClose={() => setCancelling(null)}
          footer={
            <>
              <PButton variant="ghost" onClick={() => setCancelling(null)} disabled={busy}>
                Keep it
              </PButton>
              <PButton variant="danger" loading={busy} onClick={cancel}>
                Cancel appointment
              </PButton>
            </>
          }
        >
          {problem && <ErrorBlock>{problem}</ErrorBlock>}
          <Field label="Why (optional)" htmlFor="appt-cancel-reason">
            <Input id="appt-cancel-reason" value={reason} maxLength={500} onChange={(event) => setReason(event.target.value)} />
          </Field>
        </PatientDialog>
      )}
    </>
  );
}

function Visits({ endpoint }: { endpoint: string }) {
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState<HistoryRow | null>(null);
  const state = useEndpoint<VisitsPage>(endpoint, page > 1 ? { page } : undefined);

  if (!state.data) {
    return <Loading error={state.error} onRetry={state.reload} />;
  }
  if (state.data.data.length === 0) {
    return (
      <EmptyBlock icon={CalendarDays} tone="teal" title="No visits yet">
        A visit is recorded when the patient is checked in.
      </EmptyBlock>
    );
  }

  const columns: Column<HistoryRow>[] = [
    { key: 'when', label: 'Date', head: true, cell: (row) => [day(row.date), row.time_label].filter(Boolean).join(' · ') },
    { key: 'why', label: 'Reason', cell: (row) => (row.kind === 'visit' ? row.reason : row.type) ?? '—' },
    { key: 'doctor', label: 'Seen by', cell: (row) => row.practitioner ?? '—' },
    { key: 'branch', label: 'Branch', cell: (row) => row.branch ?? '—' },
    {
      key: 'status',
      label: 'Status',
      cell: (row) => {
        const [label, tone] = visitStatus(row.status);

        return (
          <span className="flex flex-wrap gap-1">
            <Chip tone={tone}>{label}</Chip>
            {row.kind === 'visit' && row.registration_type && <Chip tone={row.registration_type === 'new' ? 'blue' : 'violet'}>{row.registration_type === 'new' ? 'New' : 'Repeat'}</Chip>}
          </span>
        );
      },
    },
  ];

  return (
    <>
      <Records
        label="Visit history"
        rows={state.data.data}
        columns={columns}
        rowKey={(row) => `${row.kind}-${row.id}`}
        busy={state.loading}
        actions={(row) => (
          <button type="button" className={BTN_SM} onClick={() => setOpen(row)}>
            Details
          </button>
        )}
      />
      <Pages page={state.data.meta.page} last={state.data.meta.last_page} onPage={setPage} busy={state.loading} />
      {open && <VisitDialog row={open} onClose={() => setOpen(null)} />}
    </>
  );
}

function VisitDialog({ row, onClose }: { row: HistoryRow; onClose: () => void }) {
  const [label, tone] = visitStatus(row.status);
  const consultation = row.kind === 'visit' ? row.consultation : null;
  const [consultationLabel, consultationTone] = consultation ? (CONSULTATION[consultation.status] ?? [humanize(consultation.status), 'slate' as Tone]) : ['', 'slate' as Tone];

  return (
    <PatientDialog
      title={row.kind === 'visit' ? 'Visit' : 'Booking not attended'}
      description={[day(row.date), row.time_label].filter(Boolean).join(' · ')}
      icon={row.kind === 'visit' ? CalendarCheck : CalendarX2}
      tone={row.kind === 'visit' ? 'teal' : 'slate'}
      onClose={onClose}
      footer={
        <>
          {row.calendar_url && (
            <Link href={row.calendar_url} className={BTN_SM}>
              Open the day in Appointments
            </Link>
          )}
          {consultation?.url && (
            <Link href={consultation.url} className={BTN_PRIMARY}>
              Open consultation
            </Link>
          )}
          <PButton onClick={onClose}>Close</PButton>
        </>
      }
    >
      <p className="flex flex-wrap gap-1.5">
        <Chip tone={tone}>{label}</Chip>
        {row.kind === 'visit' && row.registration_type && <Chip tone={row.registration_type === 'new' ? 'blue' : 'violet'}>{row.registration_type === 'new' ? 'New visit' : 'Repeat visit'}</Chip>}
        {consultation && <Chip tone={consultationTone}>Consultation {consultationLabel.toLowerCase()}</Chip>}
      </p>
      <Facts
        className="md:grid-cols-2"
        items={[
          ['Seen by', row.practitioner],
          ['Branch', row.branch],
          ['Visit type', row.kind === 'visit' ? row.visit_type : row.type],
          ['Booked for', row.kind === 'visit' ? row.booked_for : null],
          ['Reason', row.kind === 'visit' ? row.reason : null],
        ]}
      />
      <p className="text-[13px] text-[#6E6E73]">
        {consultation ? 'Notes, diagnosis, procedures, prescriptions and orders of this visit are in its consultation.' : row.kind === 'visit' ? 'No consultation was recorded for this visit.' : 'The patient did not come for this booking.'}
      </p>
    </PatientDialog>
  );
}
