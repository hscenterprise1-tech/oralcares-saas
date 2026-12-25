import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Stethoscope } from 'lucide-react';
import { BTN_SM, Chip, EmptyBlock, SectionCard, type Tone } from '@/clinic/patients/kit';
import { day, DatedRow, humanize, Loading, Pages, Segments } from '@/clinic/patients/records';
import { medicalRecordOf } from '../doctor/record';
import { MedicalProfile } from '../shared/MedicalProfile';
import type { Patient360Props } from '../types';
import { useEndpoint } from '../v2/store';
import { PhysioRecord } from './PhysioRecord';

type EncounterRow = {
  id: number;
  number: string | null;
  date: string | null;
  practitioner: string | null;
  branch: string | null;
  status: string;
  void_reason: string | null;
  complaint: string | null;
  diagnoses: { description: string; code: string | null; primary: boolean }[];
  counts: { procedures: number; prescriptions: number; orders: number };
  follow_up_on: string | null;
  url: string | null;
};
type Paged = { data: EncounterRow[]; meta: { page: number; last_page: number; total: number } };

const ENCOUNTER: Record<string, [string, Tone]> = { signed: ['Signed', 'green'], draft: ['In draft', 'amber'], closed: ['Closed', 'slate'], voided: ['Voided', 'rose'] };

type Part = 'clinical' | 'physio';

/** Medical history, then what was found and done: consultations, and physiotherapy where the clinic has it. */
export function ClinicalTab({ props, sections }: { props: Patient360Props; sections: string[] }) {
  const parts = (['clinical', 'physio'] as const).filter((key) => sections.includes(key) && props.endpoints[key]);
  const persona: Part | null = props.lens.persona === 'physio' ? 'physio' : null;
  const [part, setPart] = useState<Part>((persona && parts.includes(persona) ? persona : parts[0]) ?? 'clinical');

  return (
    <div className="space-y-4">
      {props.context.clinical && <MedicalProfile record={medicalRecordOf(props)} editor={props.patient.status === 'merged' ? null : props.medical_editor} />}
      <Segments
        label="Show"
        value={part}
        onChange={setPart}
        options={parts.map((key) => ({ key, label: key === 'clinical' ? 'Consultations' : 'Physiotherapy' }))}
      />
      {parts.includes(part) && part === 'clinical' && <Consultations endpoint={props.endpoints.clinical as string} />}
      {parts.includes(part) && part === 'physio' && <PhysioRecord endpoint={props.endpoints.physio as string} />}
    </div>
  );
}

function Consultations({ endpoint }: { endpoint: string }) {
  const [page, setPage] = useState(1);
  const state = useEndpoint<Paged>(endpoint, page > 1 ? { page } : undefined);

  return (
    <SectionCard title="Consultations" icon={Stethoscope} tone="blue" count={state.data?.meta.total || null} caption="Diagnoses and what was done, newest first">
      {!state.data ? (
        <Loading error={state.error} onRetry={state.reload} />
      ) : state.data.data.length === 0 ? (
        <EmptyBlock icon={Stethoscope} tone="blue" title="No consultations yet" />
      ) : (
        <ol className="space-y-2.5">
          {state.data.data.map((row) => {
            const [label, tone] = ENCOUNTER[row.status] ?? [humanize(row.status), 'slate' as Tone];
            const counts = [
              row.counts.procedures ? `${row.counts.procedures} ${row.counts.procedures === 1 ? 'procedure' : 'procedures'}` : null,
              row.counts.prescriptions ? `${row.counts.prescriptions} ${row.counts.prescriptions === 1 ? 'prescription' : 'prescriptions'}` : null,
              row.counts.orders ? `${row.counts.orders} ${row.counts.orders === 1 ? 'investigation' : 'investigations'}` : null,
              row.follow_up_on ? `follow-up ${day(row.follow_up_on)}` : null,
            ].filter(Boolean);

            return (
              <DatedRow
                key={row.id}
                date={row.date}
                tone={row.status === 'voided' ? 'rose' : 'blue'}
                title={row.complaint ?? 'No complaint written'}
                meta={[row.practitioner, row.branch, row.number].filter(Boolean).join(' · ') || null}
                chips={<Chip tone={tone}>{label}</Chip>}
                actions={
                  row.url ? (
                    <Link href={row.url} className={BTN_SM}>
                      Open consultation
                    </Link>
                  ) : undefined
                }
              >
                <p className="flex flex-wrap items-center gap-1.5">
                  <span className="text-[12px] font-bold text-[#6E6E73]">Diagnosis</span>
                  {row.diagnoses.length === 0 && <span>—</span>}
                  {row.diagnoses.map((diagnosis, index) => (
                    <Chip key={index} tone={diagnosis.primary ? 'blue' : 'slate'}>
                      {diagnosis.description}
                      {diagnosis.code ? ` · ${diagnosis.code}` : ''}
                    </Chip>
                  ))}
                </p>
                {counts.length > 0 && <p className="mt-1 text-[12.5px] text-[#6E6E73]">{counts.join(' · ')}</p>}
                {row.void_reason && <p className="mt-1 text-[12.5px] font-semibold text-[#BE123C]">Voided: {row.void_reason}</p>}
              </DatedRow>
            );
          })}
        </ol>
      )}
      {state.data && <Pages page={state.data.meta.page} last={state.data.meta.last_page} onPage={setPage} busy={state.loading} />}
    </SectionCard>
  );
}
