import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Eye, Pill as PillIcon, Play, Printer, RotateCcw, ShieldAlert } from 'lucide-react';
import { Modal } from '@/clinic/ui/Modal';
import { cn } from '@/lib/utils';
import type { Patient360Props } from '../types';
import { useEndpoint } from '../v2/store';
import { BTN, BTN_PRIMARY, BTN_SM, Pager, day, humanize, type Paged } from '../v2/ui';
import { Chip, Empty, Icon, NAVY, Section, Waiting } from './kit';
import type { VisitActions } from './visit';
import { medicalRecordOf } from './record';

/* Prescriptions: what was signed, to read, print and repeat into today's visit. Writing one happens in the consultation. */

type PrescriptionRow = {
  id: number;
  number: string | null;
  status: string;
  date: string | null;
  practitioner: string | null;
  cancellation_reason: string | null;
  consultation: string | null;
  repeated_from?: string | null;
  allergy?: string | null;
  items: { name: string; strength: string | null; form: string | null; dosage: string | null; frequency: string | null; duration: string | null; quantity?: string | null; timing: string | null; instructions: string | null }[];
  view_url: string | null;
  print_url: string | null;
  pdf_url: string | null;
};

/** The visit screen offers its six newest earlier prescriptions to repeat (`DentalConsultation::previousPrescriptions`); so does this list. */
const REPEATABLE_NEWEST = 6;

export function Prescriptions({ props, visit }: { props: Patient360Props; visit: VisitActions }) {
  const [page, setPage] = useState(1);
  const [repeating, setRepeating] = useState<PrescriptionRow | null>(null);
  const state = useEndpoint<Paged<PrescriptionRow>>(props.endpoints.prescriptions, page > 1 ? { page } : undefined);
  const writeUrl = props.actions.find((action) => action.key === 'prescribe' && action.available)?.url ?? null;
  const canRepeat = visit.openUrl !== null || visit.canStart;
  // What the patient reacts to, said beside the medicines. No drug matching is attempted: the clinician judges.
  const allergies = medicalRecordOf(props).allergies;
  const allergyNote = allergies.length > 0 && (
    <p className="flex items-start gap-2 rounded-xl bg-[#FFE7EB] px-3 py-2 text-[12.5px] font-semibold text-[#AE1E3A]">
      <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /> Recorded allergy: {allergies.join(', ')}. Check the medicines before giving them again.
    </p>
  );

  if (!state.data) {
    return (
      <Section title="Prescriptions" icon={PillIcon} tint="amber">
        <Waiting error={state.error} onRetry={state.reload} />
      </Section>
    );
  }
  const rows = state.data.data;
  const write = writeUrl ? (
    <Link href={writeUrl} className={BTN_PRIMARY}>Write prescription</Link>
  ) : visit.canStart ? (
    <button type="button" className={BTN_PRIMARY} disabled={visit.busy} onClick={() => visit.start({}, 'prescriptions')}>
      <Play className="h-4 w-4" aria-hidden="true" /> Start consultation to prescribe
    </button>
  ) : null;

  const repeat = (rx: PrescriptionRow) => {
    setRepeating(null);
    if (visit.openUrl) {
      router.visit(`${visit.openUrl}?repeat=${rx.id}#prescriptions`);
    } else {
      visit.start({ repeat: rx.id });
    }
  };

  return (
    <div className="space-y-4">
      {visit.problem && <p role="alert" className="rounded-xl bg-[#FFE7EB] px-4 py-2.5 text-[13px] font-semibold text-[#AE1E3A]">{visit.problem}</p>}
      {rows.length > 0 && allergyNote}
      {rows.length === 0 ? (
        <Section title="Prescriptions" icon={PillIcon} tint="amber">
          <Empty icon={PillIcon} title="No prescription yet" note="Prescriptions written in a consultation are kept here to read, print and repeat.">{write}</Empty>
        </Section>
      ) : (
        <div className="grid gap-4 2xl:grid-cols-2">
          {rows.map((rx, index) => (
            <Section
              key={rx.id}
              title={day(rx.date) ?? 'Undated'}
              icon={PillIcon}
              tint={rx.status === 'cancelled' ? 'slate' : 'amber'}
              aside={
                <div className="flex flex-wrap gap-1.5">
                  {rx.status === 'cancelled' && <Chip>Cancelled</Chip>}
                  {rx.view_url && <Link href={rx.view_url} className={BTN_SM}><Eye className="h-3.5 w-3.5" aria-hidden="true" /> Visit</Link>}
                  {rx.pdf_url && <a href={rx.pdf_url} target="_blank" rel="noopener" className={BTN_SM}>PDF</a>}
                  {rx.print_url && <a href={rx.print_url} target="_blank" rel="noopener" className={BTN_SM}><Printer className="h-3.5 w-3.5" aria-hidden="true" /> Print</a>}
                  {canRepeat && page === 1 && index < REPEATABLE_NEWEST && rx.status === 'finalized' && rx.view_url && (
                    <button type="button" className={BTN_SM} onClick={() => setRepeating(rx)}><RotateCcw className="h-3.5 w-3.5" aria-hidden="true" /> Repeat</button>
                  )}
                </div>
              }
            >
              <p className="-mt-2 mb-2.5 text-[12px] text-[#7B8CA3] [overflow-wrap:anywhere]">
                {[rx.number, rx.practitioner, rx.consultation ? `Consultation ${rx.consultation}` : null, rx.repeated_from ? `Repeat of ${rx.repeated_from}` : null, rx.allergy].filter(Boolean).join(' · ')}
              </p>
              <ul className="space-y-2">
                {rx.items.map((line, k) => (
                  <li key={k} className="flex flex-wrap items-center gap-3 rounded-2xl bg-[#F6F9FD] px-3 py-2.5">
                    <Icon icon={PillIcon} tint="amber" small />
                    <div className="min-w-[150px] flex-1 [overflow-wrap:anywhere]">
                      <p className={cn('text-[13.5px] font-bold', NAVY)}>{[line.name, line.strength, line.form].filter(Boolean).join(' ')}</p>
                      <p className="text-[12px] text-[#5B6B82]">{[line.dosage, line.frequency, line.timing ? humanize(line.timing) : null, line.instructions].filter(Boolean).join(' · ')}</p>
                    </div>
                    <span className="flex flex-wrap gap-1.5">
                      {line.duration && <Chip status="now">{line.duration}</Chip>}
                      {line.quantity && <Chip>Qty {line.quantity}</Chip>}
                    </span>
                  </li>
                ))}
              </ul>
              {rx.cancellation_reason && <p className="mt-2 text-[12px] text-[#7B8CA3]">Cancelled: {rx.cancellation_reason}</p>}
            </Section>
          ))}
        </div>
      )}
      <Pager page={state.data.meta.page} last={state.data.meta.last_page} onPage={setPage} busy={state.loading} />

      {repeating && (
        <Modal
          open
          onOpenChange={(open) => !open && setRepeating(null)}
          title="Repeat this prescription?"
          description={[repeating.number, day(repeating.date)].filter(Boolean).join(' · ')}
          size="lg"
          footer={
            <>
              <button type="button" className={BTN} onClick={() => setRepeating(null)}>Cancel</button>
              <button type="button" className={BTN_PRIMARY} disabled={visit.busy} onClick={() => repeat(repeating)}>{visit.openUrl ? 'Add to today’s visit' : 'Start consultation and add'}</button>
            </>
          }
        >
          {allergyNote && <div className="mb-3">{allergyNote}</div>}
          <ul className="space-y-1.5">
            {repeating.items.map((line, k) => (
              <li key={k} className="rounded-xl bg-[#F6F9FD] px-3 py-2 text-[13px] [overflow-wrap:anywhere]">
                <b className={NAVY}>{[line.name, line.strength].filter(Boolean).join(' ')}</b> · {[line.dosage, line.frequency, line.duration].filter(Boolean).join(' · ')}
              </li>
            ))}
          </ul>
          <p className="mt-3 flex items-start gap-2 rounded-xl bg-[#FFF0D9] px-3 py-2 text-[12.5px] font-semibold text-[#92500A]">
            <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" /> Nothing is prescribed yet. Check each medicine and the patient’s history in the visit before you sign it.
          </p>
        </Modal>
      )}
    </div>
  );
}
