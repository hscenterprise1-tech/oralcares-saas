import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { Anchor, Cable, Syringe } from 'lucide-react';
import { BTN_SM, Chip, Facts, SectionCard, type Tone } from '@/clinic/patients/kit';
import { day, humanize, Records, type Column } from '@/clinic/patients/records';
import { cn } from '@/lib/utils';
import type { EndoRecord, ImplantRecordRow, OrthoCaseRow } from './dentalTypes';

/* Root canal, implants and braces as the patient's record. They are written in a dental visit and only read here. */

const ENDO_STAGES = ['diagnosis', 'access', 'cleaning_shaping', 'obturation', 'restoration', 'review'];
const ENDO_LABEL: Record<string, string> = { diagnosis: 'Diagnosis', access: 'Access opened', cleaning_shaping: 'Cleaning and shaping', obturation: 'Filling the canals', restoration: 'Restoration', review: 'Review' };
const STATUS_TONE: Record<string, Tone> = { planned: 'slate', in_progress: 'blue', completed: 'green', abandoned: 'rose', placed: 'blue', integrating: 'amber', restored: 'green', failed: 'rose', removed: 'slate', active: 'blue' };

const Status = ({ value }: { value: string }) => <Chip tone={STATUS_TONE[value] ?? 'slate'}>{humanize(value)}</Chip>;

function ToothCard({ tooth, title, meta, status, children }: { tooth: number; title: string; meta: string; status: string; children: ReactNode }) {
  return (
    <li className="flex min-w-0 flex-col gap-3 rounded-[18px] border border-[#E6EFED] p-4">
      <div className="flex items-start gap-3">
        <span className="grid h-11 min-w-11 place-items-center rounded-2xl bg-[#EFF6FF] px-1 text-[14px] font-bold tabular-nums text-[#1D4ED8]">{tooth}</span>
        <div className="min-w-0 flex-1">
          <p className="break-words text-[14.5px] font-bold">{title}</p>
          <p className="text-[12.5px] text-[#6E6E73]">{meta}</p>
        </div>
        <Status value={status} />
      </div>
      {children}
    </li>
  );
}

export function SpecialtyRecords({ endodontic, implants, orthodontic, visitUrl }: { endodontic?: EndoRecord[]; implants?: ImplantRecordRow[]; orthodontic?: OrthoCaseRow | null; visitUrl: string | null }) {
  const caption = visitUrl ? undefined : 'Written in a dental visit';
  const record = visitUrl ? (
    <Link href={visitUrl} className={BTN_SM}>
      Record in today’s visit
    </Link>
  ) : undefined;
  const wires: Column<OrthoCaseRow['visits'][number]>[] = [
    { key: 'date', label: 'Visit', head: true, cell: (visit) => day(visit.date) ?? '—' },
    { key: 'wires', label: 'Wires', cell: (visit) => [visit.upper_wire && `upper ${visit.upper_wire}`, visit.lower_wire && `lower ${visit.lower_wire}`].filter(Boolean).join(' · ') || '—' },
    { key: 'done', label: 'Done', cell: (visit) => [visit.phase && humanize(visit.phase), visit.adjustments, visit.elastics && `elastics: ${visit.elastics}`].filter(Boolean).join(' · ') || '—' },
    { key: 'next', label: 'Next', cell: (visit) => (visit.next_visit_weeks ? `in ${visit.next_visit_weeks} weeks` : '—') },
    { key: 'by', label: 'By', cell: (visit) => visit.by ?? '—' },
  ];

  return (
    <>
      {endodontic && endodontic.length > 0 && (
        <SectionCard title="Root canal treatment" icon={Syringe} tone="blue" caption={caption} actions={record}>
          <ul className="grid gap-3 xl:grid-cols-2">
            {endodontic.map((row) => {
              const current = Math.max(0, ENDO_STAGES.indexOf(row.stage));

              return (
                <ToothCard key={row.id} tooth={row.tooth_number} title={row.diagnosis || 'Root canal'} status={row.status} meta={[`Started ${day(row.started_at) ?? '—'}`, row.by, row.review_on ? `review ${day(row.review_on)}` : null].filter(Boolean).join(' · ')}>
                  <ol className="grid grid-cols-6 gap-1" aria-label="Progress">
                    {ENDO_STAGES.map((stage, index) => (
                      <li key={stage} title={ENDO_LABEL[stage]} aria-current={index === current ? 'step' : undefined}>
                        <span className={cn('block h-2 rounded-full', index <= current ? 'bg-[#0F766E]' : 'bg-[#E6EFED]')} />
                        <span className="sr-only">{ENDO_LABEL[stage]}</span>
                      </li>
                    ))}
                  </ol>
                  <p className="-mt-1.5 text-[12.5px] font-bold">{ENDO_LABEL[ENDO_STAGES[current]]}</p>
                  <Facts
                    className="md:grid-cols-2"
                    items={[
                      ['Pulp', row.pulp_status ? humanize(row.pulp_status) : null],
                      ['Canals', row.canals.map((canal) => `${canal.name}${canal.working_length ? ` ${canal.working_length} mm` : ''}`).join(', ') || null],
                      ['Filled', [row.obturation_technique, row.obturation_material, day(row.obturated_on)].filter(Boolean).join(' · ') || null],
                      ['Restoration', [row.temporary_restoration && `temporary: ${row.temporary_restoration}`, row.permanent_restoration && `permanent: ${row.permanent_restoration}`].filter(Boolean).join(' · ') || null],
                      ['Notes', row.notes],
                    ]}
                  />
                </ToothCard>
              );
            })}
          </ul>
        </SectionCard>
      )}

      {implants && implants.length > 0 && (
        <SectionCard title="Dental implants" icon={Anchor} tone="teal" caption={caption} actions={record}>
          <ul className="grid gap-3 xl:grid-cols-2">
            {implants.map((row) => (
              <ToothCard key={row.id} tooth={row.tooth_number} title={`${row.system || 'Implant'}${row.diameter_mm && row.length_mm ? ` · ${row.diameter_mm} × ${row.length_mm} mm` : ''}`} status={row.status} meta={[row.placed_on ? `Placed ${day(row.placed_on)}` : 'Not placed yet', row.by, row.review_on ? `review ${day(row.review_on)}` : null].filter(Boolean).join(' · ')}>
                <Facts
                  className="md:grid-cols-2"
                  items={[
                    ['Healing', row.integration_status ? humanize(row.integration_status) : null],
                    ['Abutment', [row.abutment, day(row.abutment_on)].filter(Boolean).join(' · ') || null],
                    ['Crown', row.crown_status && row.crown_status !== 'none' ? [humanize(row.crown_status), day(row.crown_on)].filter(Boolean).join(' · ') : null],
                    ['Lot and torque', [row.lot_number, row.insertion_torque_ncm && `${row.insertion_torque_ncm} Ncm`].filter(Boolean).join(' · ') || null],
                    ['Complications', row.complications],
                    ['Notes', row.notes],
                  ]}
                />
              </ToothCard>
            ))}
          </ul>
        </SectionCard>
      )}

      {orthodontic && (
        <SectionCard
          title={`${orthodontic.appliance_label} · ${humanize(orthodontic.arches)} arch${orthodontic.arches === 'both' ? 'es' : ''}`}
          icon={Cable}
          tone="violet"
          caption={caption ?? 'Braces and aligners'}
          actions={
            <>
              <Status value={orthodontic.status} />
              {record}
            </>
          }
        >
          <Facts
            items={[
              ['Phase', humanize(orthodontic.phase)],
              ['Started', orthodontic.started_on ? `${day(orthodontic.started_on)}${orthodontic.months_in != null ? ` · ${orthodontic.months_in} months in` : ''}${orthodontic.estimated_months ? ` of about ${orthodontic.estimated_months}` : ''}` : null],
              ['Brackets', orthodontic.bracket_system],
              ['Teeth with brackets', orthodontic.bracketed_teeth.join(', ') || null],
              ['Diagnosis', orthodontic.diagnosis],
              ['Notes', orthodontic.notes],
            ]}
          />
          {orthodontic.visits.length > 0 && (
            <div className="mt-3">
              <Records label="Braces visits" rows={orthodontic.visits} columns={wires} rowKey={(visit) => visit.id} />
            </div>
          )}
        </SectionCard>
      )}
    </>
  );
}
