import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Activity, ClipboardCheck, FolderHeart, ListChecks, Package, Smile, Stethoscope } from 'lucide-react';
import { BTN_SM, Chip, EmptyBlock, Facts, FOCUS, PatientDialog, PButton, SectionCard, Tile, type Tone } from '@/clinic/patients/kit';
import { day, humanize, Loading, money, Pages, Records, RunHeading, type Column } from '@/clinic/patients/records';
import { Field, Textarea } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import type { ActiveCase, CaseStatus } from '../types';
import { useEndpoint } from '../v2/store';
import { ProgressBar } from './TreatmentPlans';

/*
 * The patient's episodes of care, open ones first. Each says who leads the
 * case and, separately, who treated the patient on its visits; for clinical
 * members, the treatments started in its consultations. The lifecycle
 * (recommend completion, close, reopen) is offered only as the server allows.
 * The internal case number is never shown.
 */

type Treatment = {
  id: number;
  title: string;
  status: string;
  practitioner: { id: number; name: string } | null;
  progress: { done: number; total: number | null; unit: string };
  agreed_amount?: number | null;
  amount_scope?: 'own_estimate';
  packages?: { name: string; sessions_total: number; remaining: number; status: string }[];
};
type CaseRow = {
  id: number;
  module: ActiveCase['module'];
  module_offered: boolean;
  specialty: string;
  title: string;
  complaint: string | null;
  status: CaseStatus;
  lead: string | null;
  branch: string | null;
  opened_at: string | null;
  closed_at: string | null;
  discharge_summary: string | null;
  visits: { count: number; last: string | null; treated_by: string[] };
  treatments: Treatment[] | null;
  actions: { recommend: string | null; close: string | null; reopen: string | null };
};
type CasesPayload = { data: CaseRow[]; other_treatments: Treatment[] | null; statuses: Record<CaseStatus, string> };
type ProcedureRow = { id: number; name: string; quantity: number; tooth: number | string | null; notes: string | null; date: string | null; practitioner: string | null; consultation: string | null; consultation_url: string | null; billed: boolean };
type TreatmentItem = { id: number; title: string; specialty: string | null; status: string; practitioner: { id: number; name: string } | null; progress: { done: number; total: number | null; unit: string }; next_stage: { id: number; name: string; status: string } | null; started_at: string | null };
type TreatmentPage = { data: ProcedureRow[]; meta: { page: number; last_page: number; total: number }; treatments: TreatmentItem[] };
type Step = { kind: 'recommend' | 'close' | 'reopen'; url: string; title: string };

export const CASE_STATUS: Record<CaseStatus, { label: string; tone: Tone }> = {
  active: { label: 'Active', tone: 'teal' },
  completion_recommended: { label: 'Completion recommended', tone: 'amber' },
  closed: { label: 'Closed', tone: 'slate' },
};
export const MODULE_LOOK = { dental: { icon: Smile, tone: 'blue' as Tone }, physio: { icon: Activity, tone: 'violet' as Tone }, general: { icon: Stethoscope, tone: 'teal' as Tone } };
const TREATMENT_TONE: Record<string, Tone> = { planned: 'slate', active: 'blue', in_progress: 'blue', paused: 'amber', completed: 'green', cancelled: 'slate', declined: 'slate' };

const statusOf = (status: CaseStatus) => CASE_STATUS[status] ?? CASE_STATUS.active;

function PlanCard({ treatment }: { treatment: Treatment }) {
  const pack = (treatment.packages ?? []).find((item) => item.status !== 'cancelled');

  return (
    <li className="flex min-w-0 flex-col gap-2 rounded-[18px] border border-[#E6EFED] p-3.5">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <p className="min-w-0 break-words text-[14px] font-bold">{treatment.title}</p>
        <Chip tone={TREATMENT_TONE[treatment.status] ?? 'slate'}>{humanize(treatment.status)}</Chip>
      </div>
      <p className="text-[12.5px] text-[#6E6E73]">
        {[
          treatment.practitioner ? `by ${treatment.practitioner.name}` : null,
          treatment.progress.total ? `${treatment.progress.done} of ${treatment.progress.total} ${treatment.progress.unit}` : null,
          treatment.agreed_amount !== undefined && treatment.agreed_amount !== null ? `${treatment.amount_scope === 'own_estimate' ? 'Your estimate ' : ''}${money(treatment.agreed_amount)}` : null,
        ]
          .filter(Boolean)
          .join(' · ')}
      </p>
      {treatment.progress.total ? <ProgressBar done={treatment.progress.done} total={treatment.progress.total} label={`${treatment.title} progress`} /> : null}
      {pack && (
        <p className="flex items-center gap-1.5 text-[12.5px] font-semibold text-[#6D28D9]">
          <Package className="h-3.5 w-3.5" aria-hidden="true" />
          {pack.name}: {pack.remaining} of {pack.sessions_total} sessions left
        </p>
      )}
    </li>
  );
}

export function CasesPanel({ endpoint, treatmentEndpoint, selected, onSelect }: { endpoint: string; treatmentEndpoint: string | null; selected: number | null; onSelect: (id: number) => void }) {
  const state = useEndpoint<CasesPayload>(endpoint);
  const [step, setStep] = useState<Step | null>(null);
  const data = state.data;
  const current = data ? (data.data.find((row) => row.id === selected) ?? data.data[0] ?? null) : null;

  return (
    <div className="space-y-4">
      <SectionCard title="Cases" icon={FolderHeart} tone="violet" count={data?.data.length || null}>
        {!data ? (
          <Loading error={state.error} onRetry={state.reload} />
        ) : data.data.length === 0 ? (
          <EmptyBlock icon={FolderHeart} tone="violet" title="No cases yet">
            A case opens when the patient is checked in for a doctor who may lead it.
          </EmptyBlock>
        ) : (
          <ul className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3" aria-label="Choose a case">
            {data.data.map((row) => {
              const look = MODULE_LOOK[row.module] ?? MODULE_LOOK.general;
              const chosen = current?.id === row.id;

              return (
                <li key={row.id} className="min-w-0">
                  <button type="button" aria-current={chosen ? 'true' : undefined} onClick={() => onSelect(row.id)} className={cn('flex h-full w-full items-start gap-3 rounded-[18px] border p-3 text-left', FOCUS, chosen ? 'border-[#0F766E] bg-[#F0FDFA]' : 'border-[#E6EFED] hover:bg-[#FAFDFC]')}>
                    <Tile icon={look.icon} tone={look.tone} size="sm" />
                    <span className="min-w-0 flex-1">
                      <span className="block break-words text-[14px] font-bold">{row.title}</span>
                      <span className="mt-1 flex flex-wrap gap-1">
                        <Chip tone={statusOf(row.status).tone}>{statusOf(row.status).label}</Chip>
                      </span>
                      <span className="mt-1 block text-[12.5px] text-[#6E6E73]">{[row.lead ? `Lead: ${row.lead}` : 'No lead yet', `started ${day(row.opened_at) ?? '—'}`].join(' · ')}</span>
                      {!row.module_offered && <span className="block text-[12px] text-[#6E6E73]">No longer offered here</span>}
                    </span>
                  </button>
                </li>
              );
            })}
          </ul>
        )}
      </SectionCard>

      {current && <CaseDetail row={current} onStep={setStep} />}

      {data?.other_treatments && data.other_treatments.length > 0 && (
        <SectionCard title="Plans not tied to a case" icon={ListChecks} tone="slate" caption="Started outside a case’s consultations">
          <ul className="grid gap-2.5 md:grid-cols-2 xl:grid-cols-3">
            {data.other_treatments.map((treatment) => (
              <PlanCard key={treatment.id} treatment={treatment} />
            ))}
          </ul>
        </SectionCard>
      )}

      {treatmentEndpoint && <Treatments endpoint={treatmentEndpoint} />}

      {step && (
        <StepDialog
          step={step}
          onClose={() => setStep(null)}
          onDone={() => {
            setStep(null);
            void state.reload();
            router.reload({ only: ['active_cases'] });
          }}
        />
      )}
    </div>
  );
}

function CaseDetail({ row, onStep }: { row: CaseRow; onStep: (step: Step) => void }) {
  const look = MODULE_LOOK[row.module] ?? MODULE_LOOK.general;

  return (
    <SectionCard
      title={row.title}
      icon={look.icon}
      tone={look.tone}
      caption={[row.specialty, row.branch].filter(Boolean).join(' · ')}
      actions={
        <>
          <Chip tone={statusOf(row.status).tone}>{statusOf(row.status).label}</Chip>
          {row.actions.recommend && (
            <PButton variant="small" onClick={() => onStep({ kind: 'recommend', url: row.actions.recommend as string, title: 'Recommend completing this case' })}>
              Recommend completion
            </PButton>
          )}
          {row.actions.close && (
            <PButton variant="primary" onClick={() => onStep({ kind: 'close', url: row.actions.close as string, title: 'Close this case' })}>
              Close case
            </PButton>
          )}
          {row.actions.reopen && (
            <PButton variant="small" onClick={() => onStep({ kind: 'reopen', url: row.actions.reopen as string, title: 'Reopen this case' })}>
              Reopen
            </PButton>
          )}
        </>
      }
    >
      <Facts
        items={[
          ['Complaint', row.complaint && row.complaint !== row.title ? row.complaint : null],
          ['Lead', row.lead ?? '—'],
          ['Treated by', row.visits.treated_by.join(', ') || 'No one yet'],
          ['Started', day(row.opened_at) ?? '—'],
          ['Linked visits', String(row.visits.count)],
          [row.closed_at ? 'Closed' : 'Last visit', day(row.closed_at ?? row.visits.last) ?? '—'],
        ]}
      />
      {row.status === 'completion_recommended' && <p className="mt-3 rounded-2xl bg-[#FFFBEB] px-4 py-3 text-[13px] font-semibold text-[#92500A]">Completion has been recommended. The case closes once an authorised member closes it.</p>}
      {row.discharge_summary && (
        <div className="mt-3 rounded-2xl bg-[#ECFDF5] px-4 py-3 text-[13px]">
          <p className="text-[12px] font-bold text-[#047857]">Closure summary</p>
          <p className="mt-1 whitespace-pre-line break-words">{row.discharge_summary}</p>
        </div>
      )}
      {row.treatments !== null && (
        <>
          <RunHeading>Treatment in this case</RunHeading>
          {row.treatments.length === 0 ? (
            <p className="text-[13px] text-[#6E6E73]">No treatment started in this case’s consultations yet.</p>
          ) : (
            <ul className="grid gap-2.5 md:grid-cols-2">
              {row.treatments.map((treatment) => (
                <PlanCard key={treatment.id} treatment={treatment} />
              ))}
            </ul>
          )}
        </>
      )}
    </SectionCard>
  );
}

function Treatments({ endpoint }: { endpoint: string }) {
  const [page, setPage] = useState(1);
  const state = useEndpoint<TreatmentPage>(endpoint, page > 1 ? { page } : undefined);
  const data = state.data;

  if (!data) {
    return (
      <SectionCard title="Treatment and procedures" icon={ClipboardCheck} tone="green">
        <Loading error={state.error} onRetry={state.reload} />
      </SectionCard>
    );
  }

  const treatments: Column<TreatmentItem>[] = [
    { key: 'title', label: 'Treatment', head: true, cell: (row) => row.title },
    { key: 'doctor', label: 'Doctor', cell: (row) => row.practitioner?.name ?? '—' },
    { key: 'started', label: 'Started', cell: (row) => day(row.started_at) ?? '—' },
    { key: 'progress', label: 'Progress', cell: (row) => [row.progress.total ? `${row.progress.done} of ${row.progress.total} ${row.progress.unit}` : null, row.next_stage ? `next: ${row.next_stage.name}` : null].filter(Boolean).join(' · ') || '—' },
    { key: 'status', label: 'Status', cell: (row) => <Chip tone={TREATMENT_TONE[row.status] ?? 'slate'}>{humanize(row.status)}</Chip> },
  ];
  const procedures: Column<ProcedureRow>[] = [
    { key: 'name', label: 'Procedure', head: true, cell: (row) => `${row.name}${row.quantity > 1 ? ` × ${row.quantity}` : ''}` },
    { key: 'tooth', label: 'Tooth', cell: (row) => row.tooth ?? '—' },
    { key: 'date', label: 'Date', cell: (row) => [day(row.date), row.practitioner].filter(Boolean).join(' · ') || '—' },
    { key: 'notes', label: 'Notes', optional: (row) => !row.notes, cell: (row) => <span className="text-[13px] text-[#6E6E73]">{row.notes ?? '—'}</span> },
    { key: 'billed', label: 'Billing', cell: (row) => (row.billed ? <Chip tone="green">Billed</Chip> : '—') },
  ];

  return (
    <>
      <SectionCard title="All treatments" icon={ListChecks} tone="violet" caption="Every treatment for this patient, across cases" count={data.treatments.length || null}>
        {data.treatments.length === 0 ? (
          <EmptyBlock icon={ListChecks} tone="violet" title="No treatment started for this patient" />
        ) : (
          <Records label="All treatments" rows={data.treatments} columns={treatments} rowKey={(row) => row.id} />
        )}
      </SectionCard>
      <SectionCard title="Procedures done" icon={ClipboardCheck} tone="green" caption="Newest first">
        {data.data.length === 0 ? (
          <EmptyBlock icon={ClipboardCheck} tone="green" title="No procedures recorded yet" />
        ) : (
          <Records
            label="Procedures done"
            rows={data.data}
            columns={procedures}
            rowKey={(row) => row.id}
            busy={state.loading}
            actions={(row) =>
              row.consultation_url ? (
                <Link href={row.consultation_url} className={BTN_SM}>
                  {row.consultation ?? 'Open'}
                </Link>
              ) : null
            }
          />
        )}
        <Pages page={data.meta.page} last={data.meta.last_page} onPage={setPage} busy={state.loading} />
      </SectionCard>
    </>
  );
}

function StepDialog({ step, onClose, onDone }: { step: Step; onClose: () => void; onDone: () => void }) {
  const [note, setNote] = useState('');
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const required = step.kind === 'reopen';
  const submit = () => {
    if (required && note.trim().length < 3) {
      setProblem('Say why the case is reopened.');

      return;
    }
    router.post(step.url, { note: note.trim() || null }, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => setBusy(true),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'That was not done.'),
      onSuccess: () => onDone(),
      onFinish: () => setBusy(false),
    });
  };
  const label = { recommend: 'Note (optional)', close: 'Discharge summary (optional)', reopen: 'Why is it reopened?' }[step.kind];
  const help = {
    recommend: 'The case stays open until it is approved and closed.',
    close: 'The case’s visits, treatments, packages and history are kept.',
    reopen: 'The case becomes active again; its earlier closure stays in the timeline.',
  }[step.kind];

  return (
    <PatientDialog
      title={step.title}
      description={help}
      icon={FolderHeart}
      tone="violet"
      size="sm"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} onClick={submit}>
            {{ recommend: 'Recommend', close: 'Close case', reopen: 'Reopen case' }[step.kind]}
          </PButton>
        </>
      }
    >
      <Field label={label} htmlFor="case-step-note" required={required} error={problem}>
        <Textarea id="case-step-note" value={note} maxLength={2000} onChange={(event) => setNote(event.target.value)} invalid={!!problem} />
      </Field>
    </PatientDialog>
  );
}
