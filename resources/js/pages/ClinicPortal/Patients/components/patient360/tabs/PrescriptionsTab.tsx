import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Eye, FileText, Pill, Play, Printer, RotateCcw, ShieldAlert } from 'lucide-react';
import { BTN_PRIMARY, BTN_SM, Chip, EmptyBlock, ErrorBlock, Notice, PatientDialog, PButton, SectionCard } from '@/clinic/patients/kit';
import { DateTile, day, humanize, Loading, Pages, Records, type Column } from '@/clinic/patients/records';
import { cn } from '@/lib/utils';
import { medicalRecordOf } from '../doctor/record';
import type { VisitActions } from '../doctor/visit';
import type { Patient360Props } from '../types';
import { useEndpoint } from '../v2/store';

type Line = { name: string; strength: string | null; form: string | null; dosage: string | null; frequency: string | null; duration: string | null; quantity?: string | null; timing: string | null; instructions: string | null };
type PrescriptionRow = {
  id: number;
  number: string | null;
  status: string;
  date: string | null;
  practitioner: string | null;
  cancellation_reason: string | null;
  consultation: string | null;
  /** The number of the earlier prescription this one was repeated from. */
  repeated_from?: string | null;
  /** What was known about allergies when it was signed. */
  allergy?: string | null;
  items: Line[];
  view_url?: string | null;
  print_url: string | null;
  pdf_url: string | null;
};
type Paged = { data: PrescriptionRow[]; meta: { page: number; last_page: number; total: number } };

/** The visit screen offers its six newest earlier prescriptions to repeat (`DentalConsultation::previousPrescriptions`); so does this list. */
const REPEATABLE_NEWEST = 6;

const COLUMNS: Column<Line>[] = [
  { key: 'name', label: 'Medicine', head: true, cell: (line) => [line.name, line.strength, line.form].filter(Boolean).join(' ') },
  { key: 'dose', label: 'Dose', cell: (line) => [line.dosage, line.frequency].filter(Boolean).join(' · ') || '—' },
  { key: 'duration', label: 'Duration', cell: (line) => line.duration ?? '—' },
  { key: 'quantity', label: 'Quantity', optional: (line) => !line.quantity, cell: (line) => line.quantity ?? '—' },
  { key: 'how', label: 'How to take', optional: (line) => !line.timing && !line.instructions, cell: (line) => [line.timing ? humanize(line.timing) : null, line.instructions].filter(Boolean).join(' · ') || '—' },
];

/** What was signed, to read and print. A dentist can also open the visit and repeat one into today's; writing happens in the consultation. */
export function PrescriptionsTab({ props, dentist, visit }: { props: Patient360Props; dentist: boolean; visit: VisitActions }) {
  const [page, setPage] = useState(1);
  const [repeating, setRepeating] = useState<PrescriptionRow | null>(null);
  const state = useEndpoint<Paged>(props.endpoints.prescriptions, page > 1 ? { page } : undefined);
  const writeUrl = dentist ? (props.actions.find((action) => action.key === 'prescribe' && action.available)?.url ?? null) : null;
  const canRepeat = dentist && (visit.openUrl !== null || visit.canStart);
  // What the patient reacts to, said beside the medicines. No drug matching is attempted: the clinician judges.
  const allergies = dentist ? medicalRecordOf(props).allergies : [];
  const allergyNote =
    allergies.length > 0 ? (
      <Notice tone="rose">
        <span className="flex items-start gap-2">
          <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /> Recorded allergy: {allergies.join(', ')}. Check the medicines before giving them again.
        </span>
      </Notice>
    ) : null;

  const write = writeUrl ? (
    <Link href={writeUrl} className={BTN_PRIMARY}>
      Write prescription
    </Link>
  ) : dentist && visit.canStart ? (
    <button type="button" className={BTN_PRIMARY} disabled={visit.busy} onClick={() => visit.start({}, 'prescriptions')}>
      <Play className="h-4 w-4" aria-hidden="true" /> Start consultation to prescribe
    </button>
  ) : undefined;

  const repeat = (rx: PrescriptionRow) => {
    setRepeating(null);
    if (visit.openUrl) {
      router.visit(`${visit.openUrl}?repeat=${rx.id}#prescriptions`);
    } else {
      visit.start({ repeat: rx.id });
    }
  };

  if (!state.data) {
    return (
      <SectionCard title="Prescriptions" icon={Pill} tone="amber">
        <Loading error={state.error} onRetry={state.reload} />
      </SectionCard>
    );
  }
  const rows = state.data.data;

  return (
    <div className="space-y-4">
      {visit.problem && <ErrorBlock>{visit.problem}</ErrorBlock>}
      {rows.length > 0 && allergyNote}
      <SectionCard title="Prescriptions" icon={Pill} tone="amber" count={state.data.meta.total || null} actions={rows.length > 0 ? write : undefined}>
        {rows.length === 0 ? (
          <EmptyBlock icon={Pill} tone="amber" title="No prescription yet" action={write}>
            Prescriptions written in a consultation are kept here to read and print.
          </EmptyBlock>
        ) : (
          <ol className={cn('space-y-3', state.loading && 'opacity-60')}>
            {rows.map((rx, index) => (
              <li key={rx.id} className="rounded-[18px] border border-[#E6EFED]">
                <div className="flex flex-wrap items-start gap-3 border-b border-[#EEF4F3] bg-[#FAFDFC] p-3">
                  <DateTile date={rx.date} tone={rx.status === 'cancelled' ? 'slate' : 'amber'} />
                  <div className="min-w-0 flex-1">
                    <p className="flex flex-wrap items-center gap-2 text-[14.5px] font-bold">
                      {rx.number ?? day(rx.date) ?? 'Prescription'}
                      <Chip tone={rx.status === 'cancelled' ? 'slate' : 'green'}>{humanize(rx.status)}</Chip>
                    </p>
                    <p className="break-words text-[12.5px] text-[#6E6E73]">{[rx.practitioner, rx.consultation ? `Consultation ${rx.consultation}` : null, rx.repeated_from ? `Repeat of ${rx.repeated_from}` : null].filter(Boolean).join(' · ')}</p>
                    {rx.allergy && <p className="break-words text-[12.5px] text-[#6E6E73]">{rx.allergy}</p>}
                  </div>
                  <div className="flex flex-wrap gap-1.5">
                    {dentist && rx.view_url && (
                      <Link href={rx.view_url} className={BTN_SM}>
                        <Eye className="h-3.5 w-3.5" aria-hidden="true" /> Visit
                      </Link>
                    )}
                    {rx.pdf_url && (
                      <a href={rx.pdf_url} target="_blank" rel="noopener" className={BTN_SM}>
                        <FileText className="h-3.5 w-3.5" aria-hidden="true" /> PDF
                      </a>
                    )}
                    {rx.print_url && (
                      <a href={rx.print_url} target="_blank" rel="noopener" className={BTN_SM}>
                        <Printer className="h-3.5 w-3.5" aria-hidden="true" /> Print
                      </a>
                    )}
                    {canRepeat && page === 1 && index < REPEATABLE_NEWEST && rx.status === 'finalized' && rx.view_url && (
                      <PButton variant="small" icon={RotateCcw} onClick={() => setRepeating(rx)}>
                        Repeat
                      </PButton>
                    )}
                  </div>
                </div>
                <div className="px-3 py-2">
                  <Records label={`Medicines on ${rx.number ?? 'this prescription'}`} rows={rx.items} columns={COLUMNS} rowKey={(line) => `${line.name}-${line.strength}-${line.dosage}-${line.duration}`} />
                  {rx.cancellation_reason && <p className="mt-2 text-[12.5px] font-semibold text-[#BE123C]">Cancelled: {rx.cancellation_reason}</p>}
                </div>
              </li>
            ))}
          </ol>
        )}
        <Pages page={state.data.meta.page} last={state.data.meta.last_page} onPage={setPage} busy={state.loading} />
      </SectionCard>

      {repeating && (
        <PatientDialog
          title="Repeat this prescription?"
          description={[repeating.number, day(repeating.date)].filter(Boolean).join(' · ')}
          icon={RotateCcw}
          tone="amber"
          size="lg"
          onClose={() => setRepeating(null)}
          footer={
            <>
              <PButton variant="ghost" onClick={() => setRepeating(null)}>
                Cancel
              </PButton>
              <PButton variant="primary" disabled={visit.busy} onClick={() => repeat(repeating)}>
                {visit.openUrl ? 'Add to today’s visit' : 'Start consultation and add'}
              </PButton>
            </>
          }
        >
          {allergyNote}
          <ul className="divide-y divide-[#EEF4F3] rounded-2xl border border-[#E6EFED]">
            {repeating.items.map((line, index) => (
              <li key={index} className="break-words px-3.5 py-2.5 text-[13.5px]">
                <b>{[line.name, line.strength].filter(Boolean).join(' ')}</b> · {[line.dosage, line.frequency, line.duration].filter(Boolean).join(' · ')}
              </li>
            ))}
          </ul>
          <Notice tone="amber">Nothing is prescribed yet. Check each medicine and the patient’s history in the visit before you sign it.</Notice>
        </PatientDialog>
      )}
    </div>
  );
}
