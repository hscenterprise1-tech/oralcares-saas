import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { CalendarCheck, CalendarDays, CalendarOff, Hourglass, Plus, TriangleAlert } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { BTN_PRIMARY, Chip, EmptyBlock, ErrorBlock, FOCUS, Hero, Notice, PatientDialog, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { day, Figures, humanize, Records, type Column } from '@/clinic/patients/records';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { cn } from '@/lib/utils';
import { LeaveLeft, type Balances } from './LeaveLeft';

interface LeaveRow {
  id: number;
  employee: { id: number; name: string | null; staff_type: string | null };
  type: string;
  type_label: string;
  status: 'requested' | 'approved' | 'rejected' | 'cancelled';
  start_date: string;
  end_date: string;
  days: number;
  reason: string | null;
  note: string | null;
  decision_note: string | null;
  decided_by: string | null;
  requested_by: string | null;
  affected: number;
  is_mine: boolean;
}

interface Affected {
  id: number;
  start: string;
  patient: string;
  phone: string | null;
  service: string | null;
  branch: string | null;
  status: string;
}

/** `LeaveController::index`: the server is the contract. */
interface Props {
  leaves: LeaveRow[];
  affected: Affected[] | null;
  focus: number | null;
  filters: { status: string | null };
  staff: { id: number; name: string }[];
  me: { id: number; name: string } | null;
  balances: Balances;
  leaveTypes: Record<string, string>;
  can: { approve: boolean; request: boolean; manageAppointments: boolean };
  links: { index: string; store: string; appointments: string };
}

const STATUS: Record<string, [string, Tone]> = {
  requested: ['Waiting for a decision', 'amber'],
  approved: ['Approved', 'green'],
  rejected: ['Rejected', 'rose'],
  cancelled: ['Cancelled', 'slate'],
};
const FILTERS: { key: string; label: string; status: string | null }[] = [
  { key: 'all', label: 'All', status: null },
  { key: 'requested', label: 'To decide', status: 'requested' },
  { key: 'upcoming', label: 'Upcoming', status: 'upcoming' },
  { key: 'approved', label: 'Approved', status: 'approved' },
  { key: 'rejected', label: 'Rejected', status: 'rejected' },
];
/** Today as the person sees it (not UTC, which is a day behind in the early hours). */
const localToday = () => {
  const now = new Date();

  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};
const range = (leave: LeaveRow) => (leave.start_date === leave.end_date ? (day(leave.start_date) ?? '') : `${day(leave.start_date)} to ${day(leave.end_date)}`);

export default function LeaveIndex(props: Props) {
  return (
    <ClinicPortalShell title="Leave">
      <LeavePage {...props} />
    </ClinicPortalShell>
  );
}

/** Time off: staff ask for it, whoever may approve decides, and each leave shows the booked appointments it affects. Approving never moves an appointment. */
function LeavePage({ leaves, affected, focus, filters, staff, me, balances, leaveTypes, can, links }: Props) {
  const [requesting, setRequesting] = useState(false);
  const [deciding, setDeciding] = useState<{ leave: LeaveRow; action: 'approve' | 'reject' } | null>(null);
  const [cancelling, setCancelling] = useState<LeaveRow | null>(null);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const focused = leaves.find((leave) => leave.id === focus) ?? null;
  const toDecide = leaves.filter((leave) => leave.status === 'requested').length;
  const today = localToday();
  const upcoming = leaves.filter((leave) => leave.status === 'approved' && leave.end_date >= today).length;
  const hit = leaves.filter((leave) => leave.status !== 'rejected' && leave.status !== 'cancelled').reduce((sum, leave) => sum + leave.affected, 0);
  const href = (status: string | null) => (status ? `${links.index}?status=${status}` : links.index);
  const request = can.request ? (
    <PButton variant="primary" icon={Plus} onClick={() => setRequesting(true)}>
      Request leave
    </PButton>
  ) : null;

  const cancel = () => {
    if (!cancelling) {
      return;
    }
    router.post(`${links.index}/${cancelling.id}/cancel`, {}, {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: () => setCancelling(null),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not cancelled.'),
    });
  };

  const columns: Column<LeaveRow>[] = [
    {
      key: 'who',
      label: 'Who',
      head: true,
      className: 'lg:w-[24%]',
      cell: (leave) => (
        <span className="flex items-center gap-2.5">
          <PersonAvatar name={leave.employee.name ?? '?'} />
          <span className="min-w-0">
            <span className="block break-words">{leave.employee.name}</span>
            {leave.is_mine && <span className="block text-[12px] font-semibold text-[#6E6E73]">You</span>}
          </span>
        </span>
      ),
    },
    {
      key: 'dates',
      label: 'Dates',
      cell: (leave) => (
        <span>
          <span className="block font-bold">{range(leave)}</span>
          <span className="block text-[12.5px] text-[#6E6E73]">
            {leave.type_label} · {leave.days} {leave.days === 1 ? 'day' : 'days'}
          </span>
        </span>
      ),
    },
    { key: 'why', label: 'Reason or decision', optional: (leave) => !leave.reason && !leave.decision_note, cell: (leave) => <span className="text-[13px] text-[#475569]">{leave.decision_note ? `${leave.decided_by ?? 'Decision'}: ${leave.decision_note}` : (leave.reason ?? '—')}</span> },
    {
      key: 'status',
      label: 'Status',
      cell: (leave) => {
        const [label, tone] = STATUS[leave.status] ?? [humanize(leave.status), 'slate' as Tone];

        return (
          <span className="flex flex-col items-start gap-1">
            <Chip tone={tone} className="whitespace-normal">
              {label}
            </Chip>
            {leave.affected > 0 && leave.status !== 'rejected' && leave.status !== 'cancelled' && (
              <Link href={`${links.index}?leave=${leave.id}${filters.status ? `&status=${filters.status}` : ''}`} preserveScroll className={cn('text-[12.5px] font-bold text-[#B45309] underline', FOCUS)}>
                {leave.affected} {leave.affected === 1 ? 'appointment' : 'appointments'} affected
              </Link>
            )}
          </span>
        );
      },
    },
  ];

  return (
    <div className="space-y-4 pb-10">
      <Hero eyebrow="Appointments" title="Leave" description={can.approve ? 'Time off across the team, and the bookings it affects.' : 'Your time off.'} actions={request} />

      <Figures
        label="Leave figures"
        items={[
          { label: 'To decide', value: toDecide, note: 'Waiting for a decision', icon: Hourglass, tone: 'amber' },
          { label: 'Upcoming', value: upcoming, note: 'Approved, not over', icon: CalendarCheck, tone: 'teal' },
          { label: 'Appointments affected', value: hit, note: 'Need moving or cancelling', icon: TriangleAlert, tone: hit > 0 ? 'rose' : 'green' },
        ]}
      />

      <LeaveLeft balances={balances} leaveTypes={leaveTypes} />

      <SectionCard title="Leave requests" icon={CalendarDays} tone="blue" count={leaves.length || null}>
        {can.approve && (
          <nav aria-label="Leave filter" className="mb-3 flex flex-wrap gap-1.5">
            {FILTERS.map((filter) => {
              const active = (filters.status ?? null) === filter.status;

              return (
                <Link key={filter.key} href={href(filter.status)} aria-current={active ? 'page' : undefined} className={cn('inline-flex min-h-10 items-center rounded-full border px-4 text-[13px] font-bold', FOCUS, active ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7E4] hover:bg-[#F0FDFA]')}>
                  {filter.label}
                </Link>
              );
            })}
          </nav>
        )}
        {problem && <ErrorBlock>{problem}</ErrorBlock>}
        {leaves.length === 0 ? (
          <EmptyBlock icon={CalendarOff} tone="blue" title="No leave" action={request}>
            {filters.status ? 'Nothing matches this filter.' : 'Nobody has asked for time off yet.'}
          </EmptyBlock>
        ) : (
          <Records
            label="Leave requests"
            rows={leaves}
            columns={columns}
            rowKey={(leave) => leave.id}
            actions={(leave) => {
              const open = leave.status === 'requested' || (leave.status === 'approved' && leave.end_date >= today);

              return (
                <>
                  {can.approve && leave.status === 'requested' && (
                    <>
                      <PButton variant="small" className="text-[#047857]" onClick={() => setDeciding({ leave, action: 'approve' })}>
                        Approve
                      </PButton>
                      <PButton variant="small" className="text-[#BE123C]" onClick={() => setDeciding({ leave, action: 'reject' })}>
                        Reject
                      </PButton>
                    </>
                  )}
                  {open && (leave.is_mine || can.approve) && (
                    <PButton variant="small" onClick={() => setCancelling(leave)}>
                      Cancel leave
                    </PButton>
                  )}
                </>
              );
            }}
          />
        )}
      </SectionCard>

      {requesting && <RequestDialog staff={staff} me={me} leaveTypes={leaveTypes} canChoose={can.approve} url={links.store} onClose={() => setRequesting(false)} />}
      {deciding && <DecisionDialog {...deciding} base={links.index} onClose={() => setDeciding(null)} />}
      {cancelling && (
        <PatientDialog
          title="Cancel this leave?"
          description={`${cancelling.employee.name} · ${range(cancelling)}`}
          icon={CalendarOff}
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
                Cancel leave
              </PButton>
            </>
          }
        >
          <p className="text-[13.5px] text-[#475569]">The days become working days again.</p>
        </PatientDialog>
      )}
      {focused && affected && focused.affected > 0 && (
        <PatientDialog
          title={`Appointments affected by ${focused.employee.name}’s leave`}
          description="These stay booked. Move or cancel each one yourself."
          icon={TriangleAlert}
          tone="amber"
          size="lg"
          onClose={() => router.get(links.index, filters.status ? { status: filters.status } : {}, { preserveScroll: true })}
          footer={
            <>
              <PButton onClick={() => router.get(links.index, filters.status ? { status: filters.status } : {}, { preserveScroll: true })}>Close</PButton>
              {can.manageAppointments && (
                <Link href={links.appointments} className={BTN_PRIMARY}>
                  Open calendar
                </Link>
              )}
            </>
          }
        >
          {affected.length === 0 ? (
            <p className="text-[13px] text-[#6E6E73]">None that you can see are booked.</p>
          ) : (
            <ul className="space-y-2">
              {affected.map((row) => (
                <li key={row.id} className="flex flex-wrap items-center justify-between gap-2 rounded-[18px] border border-[#E6EFED] p-3 text-[13.5px]">
                  <span className="min-w-0">
                    <span className="block font-bold">{row.patient}</span>
                    <span className="block text-[12.5px] text-[#6E6E73]">{[row.service, row.branch, row.phone].filter(Boolean).join(' · ')}</span>
                  </span>
                  <span className="font-bold text-[#475569]">{new Date(row.start).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}</span>
                </li>
              ))}
            </ul>
          )}
        </PatientDialog>
      )}
    </div>
  );
}

function RequestDialog({ staff, me, leaveTypes, canChoose, url, onClose }: { staff: Props['staff']; me: Props['me']; leaveTypes: Record<string, string>; canChoose: boolean; url: string; onClose: () => void }) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const today = localToday();
  const [form, setForm] = useState({ employee_id: String(me?.id ?? ''), leave_type: Object.keys(leaveTypes)[0] ?? 'casual', start_date: today, end_date: today, reason: '' });
  const [busy, setBusy] = useState(false);
  const people = me && !staff.some((person) => person.id === me.id) ? [me, ...staff] : staff;
  const problem = errors.start_date ?? errors.end_date ?? errors.employee_id;

  return (
    <PatientDialog
      title="Request leave"
      icon={CalendarOff}
      tone="blue"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton
            variant="primary"
            loading={busy}
            disabled={form.employee_id === '' || form.end_date < form.start_date}
            onClick={() => router.post(url, { ...form, employee_id: Number(form.employee_id), reason: form.reason || null } as never, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose })}
          >
            Send request
          </PButton>
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      {canChoose && people.length > 0 && (
        <Field label="For" htmlFor="lv-who">
          <Select id="lv-who" value={form.employee_id} onChange={(event) => setForm({ ...form, employee_id: event.target.value })} options={people.map((person) => ({ value: String(person.id), label: person.name }))} />
        </Field>
      )}
      <Field label="Kind of leave" htmlFor="lv-type">
        <Select id="lv-type" value={form.leave_type} onChange={(event) => setForm({ ...form, leave_type: event.target.value })} options={Object.entries(leaveTypes).map(([value, label]) => ({ value, label }))} />
      </Field>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="From" htmlFor="lv-from">
          <Input id="lv-from" type="date" min={today} value={form.start_date} onChange={(event) => setForm({ ...form, start_date: event.target.value, end_date: event.target.value > form.end_date ? event.target.value : form.end_date })} />
        </Field>
        <Field label="To" htmlFor="lv-to">
          <Input id="lv-to" type="date" min={form.start_date} value={form.end_date} onChange={(event) => setForm({ ...form, end_date: event.target.value })} />
        </Field>
      </div>
      <Field label="Reason" htmlFor="lv-reason">
        <Textarea id="lv-reason" value={form.reason} maxLength={500} onChange={(event) => setForm({ ...form, reason: event.target.value })} />
      </Field>
    </PatientDialog>
  );
}

function DecisionDialog({ leave, action, base, onClose }: { leave: LeaveRow; action: 'approve' | 'reject'; base: string; onClose: () => void }) {
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  return (
    <PatientDialog
      title={`${action === 'approve' ? 'Approve' : 'Reject'} ${leave.employee.name}’s leave?`}
      description={`${leave.type_label} · ${range(leave)}`}
      icon={CalendarCheck}
      tone={action === 'approve' ? 'green' : 'rose'}
      size="sm"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton
            variant={action === 'approve' ? 'primary' : 'danger'}
            loading={busy}
            onClick={() =>
              router.post(`${base}/${leave.id}/${action}`, { note: note || null } as never, {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: onClose,
                onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not saved.'),
              })
            }
          >
            {action === 'approve' ? 'Approve' : 'Reject'}
          </PButton>
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      {action === 'approve' && leave.affected > 0 && (
        <Notice tone="amber">
          {leave.affected} booked {leave.affected === 1 ? 'appointment falls' : 'appointments fall'} in these days. They stay booked until you move them.
        </Notice>
      )}
      <Field label="Note (optional)" htmlFor="lv-note">
        <Textarea id="lv-note" value={note} maxLength={500} onChange={(event) => setNote(event.target.value)} />
      </Field>
    </PatientDialog>
  );
}
