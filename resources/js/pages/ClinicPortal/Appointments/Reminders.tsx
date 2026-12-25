import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { BellRing, CalendarX2, CheckCircle2, Clock, History, RotateCcw, Send, Settings2, TriangleAlert, X } from 'lucide-react';
import { BTN, Chip, EmptyBlock, ErrorBlock, Hero, Notice, PatientDialog, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { Figures, Records, when, type Column } from '@/clinic/patients/records';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Field, Select, Switch } from '@/clinic/ui/controls';
import { shortDate, timeOf } from './lib/dates';

type Status = 'pending' | 'sent' | 'failed' | 'cancelled';

interface Row {
  id: number;
  appointment_id: number;
  reference: string;
  patient: string;
  doctor: string | null;
  appointment_at: string;
  kind: string;
  status: Status;
  due_at: string | null;
  sent_at: string | null;
  reason: string | null;
  sender: 'common' | 'own' | null;
  attempts: number;
  can_cancel: boolean;
  can_retry: boolean;
  can_restore: boolean;
}

interface Config {
  enabled: boolean;
  second: boolean;
  lead_hours: number;
  problem: string | null;
  whatsapp: { label: string; number: string | null; mode: string };
}

/** `AppointmentReminderController::index`. */
interface Props {
  branch: string;
  filters: { status: Status | null };
  counts: Record<Status, number>;
  rows: Row[];
  config: Config;
  lead_hours: number[];
  can: { manage: boolean; configure: boolean };
  links: { index: string; settings: string; calendar: string; history: string; whatsapp: string | null };
}

const STATUS: Record<Status, [string, Tone]> = { pending: ['Pending', 'blue'], sent: ['Sent', 'green'], failed: ['Failed', 'rose'], cancelled: ['Cancelled', 'slate'] };
const moment = (value: string) => `${shortDate(value.slice(0, 10))}, ${timeOf(value)}`;

export default function AppointmentReminders(props: Props) {
  return (
    <ClinicPortalShell title="Reminders">
      <RemindersPage {...props} />
    </ClinicPortalShell>
  );
}

function RemindersPage({ branch, filters, counts, rows, config, lead_hours: leadHours, can, links }: Props) {
  const [busy, setBusy] = useState<number | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [configuring, setConfiguring] = useState(false);
  const show = (status: Status | null) => router.get(links.index, status ? { status } : {}, { preserveState: true, preserveScroll: true });
  const act = (row: Row, action: 'cancel' | 'restore' | 'retry') =>
    router.post(`${links.index}/${row.id}/${action}`, {}, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => {
        setBusy(row.id);
        setProblem(null);
      },
      onFinish: () => setBusy(null),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not done.'),
    });

  const columns: Column<Row>[] = [
    { key: 'patient', label: 'Patient', head: true, className: 'lg:w-[18%]', cell: (row) => row.patient },
    {
      key: 'appointment',
      label: 'Appointment',
      cell: (row) => (
        <span>
          <span className="block font-bold">{moment(row.appointment_at)}</span>
          <span className="block text-[12.5px] text-[#6E6E73]">{[row.doctor, row.reference].filter(Boolean).join(' · ')}</span>
        </span>
      ),
    },
    {
      key: 'when',
      label: 'Reminder',
      cell: (row) => (
        <span>
          <span className="block">{row.kind}</span>
          <span className="block text-[12.5px] text-[#6E6E73]">{row.sent_at ? `Sent ${when(row.sent_at)}` : row.due_at ? `Due ${moment(row.due_at)}` : '—'}</span>
        </span>
      ),
    },
    {
      key: 'status',
      label: 'Status',
      cell: (row) => (
        <span className="block">
          <Chip tone={STATUS[row.status][1]}>{STATUS[row.status][0]}</Chip>
          {row.sender && <span className="mt-1 block text-[12px] text-[#6E6E73]">{row.sender === 'own' ? 'Clinic number' : 'OralCares number'}</span>}
          {row.reason && <span className="mt-1 block text-[12.5px] font-semibold text-[#BE123C]">{row.reason}</span>}
          {row.attempts > 1 && <span className="block text-[12px] text-[#6E6E73]">{row.attempts} attempts</span>}
        </span>
      ),
    },
  ];

  return (
    <div className="space-y-4 pb-10">
      <Hero
        eyebrow={branch}
        title="Appointment reminders"
        description="WhatsApp reminders of the last week’s and the next 30 days’ appointments."
        back={{ href: links.calendar, label: 'Calendar' }}
        actions={
          <>
            <Link href={links.history} className={BTN}>
              <History className="h-4 w-4" aria-hidden="true" /> Changes
            </Link>
            {can.configure && (
              <PButton variant="primary" icon={Settings2} onClick={() => setConfiguring(true)}>
                Reminder settings
              </PButton>
            )}
          </>
        }
      />

      {config.problem && <Notice tone="amber">{config.problem}</Notice>}

      <Figures
        label="Reminder figures"
        items={[
          { label: 'Pending', value: counts.pending, note: 'Waiting for their time', icon: Clock, tone: 'blue', onClick: () => show(filters.status === 'pending' ? null : 'pending'), active: filters.status === 'pending' },
          { label: 'Sent', value: counts.sent, note: 'Handed to WhatsApp', icon: CheckCircle2, tone: 'green', onClick: () => show(filters.status === 'sent' ? null : 'sent'), active: filters.status === 'sent' },
          { label: 'Failed', value: counts.failed, note: 'With the reason', icon: TriangleAlert, tone: 'rose', onClick: () => show(filters.status === 'failed' ? null : 'failed'), active: filters.status === 'failed' },
          { label: 'Cancelled', value: counts.cancelled, note: 'Not going', icon: CalendarX2, tone: 'slate', onClick: () => show(filters.status === 'cancelled' ? null : 'cancelled'), active: filters.status === 'cancelled' },
        ]}
      />

      {problem && <ErrorBlock>{problem}</ErrorBlock>}

      <SectionCard title={filters.status ? `${STATUS[filters.status][0]} reminders` : 'All reminders'} icon={BellRing} tone="teal" count={rows.length || null} caption={`${config.whatsapp.label}${config.whatsapp.number ? ` · ${config.whatsapp.number}` : ''}`}>
        {rows.length === 0 ? (
          <EmptyBlock icon={BellRing} tone="teal" title="No reminders here">
            A reminder is queued when a registered patient is booked far enough ahead. New cases get none until registered.
          </EmptyBlock>
        ) : (
          <Records
            label="Reminders"
            rows={rows}
            columns={columns}
            rowKey={(row) => row.id}
            actions={
              can.manage
                ? (row) => (
                    <>
                      {row.can_cancel && (
                        <PButton variant="small" icon={X} disabled={busy !== null} onClick={() => act(row, 'cancel')}>
                          Don’t send
                        </PButton>
                      )}
                      {row.can_restore && (
                        <PButton variant="small" icon={RotateCcw} disabled={busy !== null} onClick={() => act(row, 'restore')}>
                          Queue again
                        </PButton>
                      )}
                      {row.can_retry && (
                        <PButton variant="small" icon={Send} disabled={busy !== null} onClick={() => act(row, 'retry')}>
                          Retry
                        </PButton>
                      )}
                    </>
                  )
                : undefined
            }
          />
        )}
      </SectionCard>

      {configuring && <ConfigDialog config={config} leadHours={leadHours} url={links.settings} whatsapp={links.whatsapp} onClose={() => setConfiguring(false)} />}
    </div>
  );
}

function ConfigDialog({ config, leadHours, url, whatsapp, onClose }: { config: Config; leadHours: number[]; url: string; whatsapp: string | null; onClose: () => void }) {
  const [form, setForm] = useState({ enabled: config.enabled, second: config.second, lead_hours: config.lead_hours });
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const hours = leadHours.includes(form.lead_hours) ? leadHours : [...leadHours, form.lead_hours].sort((a, b) => a - b);
  const save = () =>
    router.put(url, { ...form, lead_hours: form.lead_hours }, {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: onClose,
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not saved.'),
    });

  return (
    <PatientDialog
      title="Reminder settings"
      description="For the whole clinic. Reminders already queued keep their time."
      icon={Settings2}
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} onClick={save}>
            Save
          </PButton>
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      <Switch checked={form.enabled} onCheckedChange={(enabled) => setForm({ ...form, enabled })} label="Remind patients before an appointment" />
      <Field label="How long before" htmlFor="rm-hours">
        <Select id="rm-hours" value={String(form.lead_hours)} onChange={(event) => setForm({ ...form, lead_hours: Number(event.target.value) })} options={hours.map((value) => ({ value: String(value), label: `${value} hours before` }))} />
      </Field>
      <Switch checked={form.second} onCheckedChange={(second) => setForm({ ...form, second })} label="A second reminder on the day" description="Two hours before." />
      {whatsapp && (
        <Notice tone="slate">
          WhatsApp itself (on or off, which number, patient consent) is on{' '}
          <Link href={whatsapp} className="underline">
            the WhatsApp page
          </Link>
          .
        </Notice>
      )}
    </PatientDialog>
  );
}
