import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowRight, Download, History as HistoryIcon, X } from 'lucide-react';
import { PatientPicker, type PickedPatient } from '@/clinic/patients/PatientPicker';
import { BTN, BTN_SM, Chip, EmptyBlock, FOCUS, Hero, Notice, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { Pages, when } from '@/clinic/patients/records';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { shortDate, timeOf } from './lib/dates';

interface Row {
  key: string;
  action: 'rescheduled' | 'edited' | 'cancelled';
  at: string;
  by: string;
  reason: string | null;
  appointment_id: number;
  reference: string;
  patient: string;
  patient_id: number | null;
  scheduled_at: string;
  changes: { label: string; before: string; after: string }[];
}

interface Filters {
  appointment: number | null;
  patient_id: number | null;
  practitioner_id: number | null;
  action: string | null;
  from: string;
  to: string;
}

/** `AppointmentHistoryController::index`. */
interface Props {
  branch: string;
  filters: Filters;
  rows: Row[];
  meta: { page: number; last_page: number; total: number; capped: boolean };
  providers: { id: number; name: string }[];
  can: { export: boolean };
  links: { index: string; export: string; calendar: string; patientSearch: string };
}

const ACTION: Record<Row['action'], [string, Tone]> = { rescheduled: ['Rescheduled', 'amber'], edited: ['Edited', 'blue'], cancelled: ['Cancelled', 'rose'] };

export default function AppointmentHistory(props: Props) {
  return (
    <ClinicPortalShell title="Appointment history">
      <HistoryPage {...props} />
    </ClinicPortalShell>
  );
}

function HistoryPage({ branch, filters, rows, meta, providers, can, links }: Props) {
  const [patient, setPatient] = useState<PickedPatient | null>(() => (filters.patient_id ? { id: filters.patient_id, name: rows[0]?.patient ?? 'Chosen patient', uhid: null, phone: null } : null));
  const query = (next: Partial<Filters>) => Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, value]) => value !== null && value !== '')) as Record<string, string | number>;
  const go = (next: Partial<Filters>, page = 1) => router.get(links.index, { ...query(next), ...(page > 1 ? { page } : {}) }, { preserveState: true, preserveScroll: true });
  const exportUrl = `${links.export}?${new URLSearchParams(Object.entries(query({})).map(([key, value]) => [key, String(value)])).toString()}`;

  return (
    <div className="space-y-4 pb-10">
      <Hero
        eyebrow={branch}
        title="Cancellations and changes"
        description="Which bookings were moved, edited or cancelled, by whom and why."
        back={{ href: links.calendar, label: 'Calendar' }}
        actions={
          can.export && rows.length > 0 ? (
            <a href={exportUrl} className={BTN}>
              <Download className="h-4 w-4" aria-hidden="true" /> Export CSV
            </a>
          ) : undefined
        }
      />

      <div className="apple-card space-y-3 rounded-[22px] p-4">
        {filters.appointment !== null && (
          <p className="flex flex-wrap items-center gap-2 text-[13px] font-bold">
            Showing one appointment
            <PButton variant="small" icon={X} onClick={() => go({ appointment: null })}>
              Show all
            </PButton>
          </p>
        )}
        <div className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Field label="Doctor" htmlFor="h-doctor">
            <Select id="h-doctor" value={filters.practitioner_id === null ? '' : String(filters.practitioner_id)} onChange={(event) => go({ practitioner_id: event.target.value ? Number(event.target.value) : null })} options={[{ value: '', label: 'All doctors' }, ...providers.map((row) => ({ value: String(row.id), label: row.name }))]} />
          </Field>
          <Field label="What happened" htmlFor="h-action">
            <Select id="h-action" value={filters.action ?? ''} onChange={(event) => go({ action: event.target.value || null })} options={[{ value: '', label: 'Everything' }, { value: 'rescheduled', label: 'Rescheduled' }, { value: 'edited', label: 'Edited' }, { value: 'cancelled', label: 'Cancelled' }]} />
          </Field>
          <Field label="Changed from" htmlFor="h-from">
            <Input id="h-from" type="date" value={filters.from} max={filters.to} onChange={(event) => event.target.value && go({ from: event.target.value })} />
          </Field>
          <Field label="Changed up to" htmlFor="h-to">
            <Input id="h-to" type="date" value={filters.to} min={filters.from} onChange={(event) => event.target.value && go({ to: event.target.value })} />
          </Field>
        </div>
        <div className="max-w-[420px]">
          <p className="mb-1.5 text-[13px] font-bold">Patient</p>
          <PatientPicker
            searchUrl={links.patientSearch}
            value={patient}
            onChange={(next) => {
              setPatient(next);
              // One patient is shown whole, not only the last 90 days.
              go({ patient_id: next?.id ?? null, from: '', to: '' });
            }}
          />
        </div>
      </div>

      {meta.capped && <Notice tone="amber">Only the latest 500 changes are gathered. Narrow the dates to see earlier ones.</Notice>}

      <SectionCard title="Changes" icon={HistoryIcon} tone="violet" count={meta.total || null}>
        {rows.length === 0 ? (
          <EmptyBlock icon={HistoryIcon} tone="violet" title="Nothing changed here">
            Try other dates, another doctor or another patient.
          </EmptyBlock>
        ) : (
          <ol className="space-y-3">
            {rows.map((row) => {
              const [label, tone] = ACTION[row.action];

              return (
                <li key={row.key} className="rounded-[18px] border border-[#E6EFED] p-3.5">
                  <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="flex flex-wrap items-center gap-2 text-[14.5px] font-bold">
                        {row.patient} <Chip tone={tone}>{label}</Chip>
                      </p>
                      <p className="text-[12.5px] text-[#6E6E73]">
                        {row.reference} · appointment on {shortDate(row.scheduled_at.slice(0, 10))}, {timeOf(row.scheduled_at)}
                      </p>
                    </div>
                    <p className="text-[12.5px] font-semibold text-[#475569]">
                      {when(row.at)} · {row.by}
                    </p>
                  </div>
                  <dl className="mt-2.5 grid gap-2 md:grid-cols-2">
                    {row.changes.map((change) => (
                      <div key={change.label} className="min-w-0 rounded-2xl bg-[#F6F9F9] px-3 py-2">
                        <dt className="text-[12px] font-bold text-[#6E6E73]">{change.label}</dt>
                        <dd className="flex flex-wrap items-center gap-2 break-words text-[13px]">
                          <span className="text-[#6E6E73]">{change.before}</span>
                          <ArrowRight className="h-3.5 w-3.5 shrink-0 text-[#0F766E]" aria-hidden="true" />
                          <span className="font-bold">{change.after}</span>
                        </dd>
                      </div>
                    ))}
                  </dl>
                  {row.reason && <p className="mt-2 break-words text-[13px]"><b>Reason:</b> {row.reason}</p>}
                  <div className="mt-2.5 flex flex-wrap gap-1.5">
                    {filters.appointment === null && (
                      <Link href={links.index} data={{ appointment: row.appointment_id }} className={BTN_SM}>
                        This appointment’s history
                      </Link>
                    )}
                    <Link href={`${links.calendar}?view=day&date=${row.scheduled_at.slice(0, 10)}`} className={cn(BTN_SM, FOCUS)}>
                      Open day in calendar
                    </Link>
                  </div>
                </li>
              );
            })}
          </ol>
        )}
        <Pages page={meta.page} last={meta.last_page} onPage={(page) => go({}, page)} />
      </SectionCard>
    </div>
  );
}
