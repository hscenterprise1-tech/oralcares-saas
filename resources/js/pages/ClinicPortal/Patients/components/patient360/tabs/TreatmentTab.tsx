import { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Activity, CalendarPlus, FolderHeart, Plus } from 'lucide-react';
import { BTN, BTN_PRIMARY, Chip, FOCUS, SectionCard, Tile } from '@/clinic/patients/kit';
import { day, Loading, Segments } from '@/clinic/patients/records';
import { cn } from '@/lib/utils';
import { sectionOpen } from '../doctor/record';
import { StartVisitDialog, type VisitActions } from '../doctor/visit';
import type { RecordButton } from '../record/actions';
import type { Patient360Props } from '../types';
import { useEndpoint } from '../v2/store';
import { CASE_STATUS, CasesPanel, MODULE_LOOK } from './CasesPanel';
import { normalize, type DentalPayload } from './dentalTypes';
import { LabCases } from './LabCases';
import { TreatmentPlans } from './TreatmentPlans';

type Part = 'plans' | 'lab' | 'cases';

/**
 * Treatment. A dentist works from plans and sittings, the laboratory work and the patient's cases; other members see
 * the cases (and the treatment record) the server opens to them.
 */
export function TreatmentTab({
  props,
  sections,
  dentist,
  part,
  setPart,
  selectedCase,
  onSelectCase,
  visit,
  book,
}: {
  props: Patient360Props;
  sections: string[];
  dentist: boolean;
  part: string | null;
  setPart: (part: string) => void;
  selectedCase: number | null;
  onSelectCase: (id: number | null) => void;
  visit: VisitActions;
  book: RecordButton | null;
}) {
  if (dentist) {
    return <DentistTreatment props={props} part={part} setPart={setPart} selectedCase={selectedCase} onSelectCase={onSelectCase} visit={visit} />;
  }
  const showCases = sections.includes('cases') && Boolean(props.endpoints.cases);

  return (
    <div className="space-y-4">
      {book && !props.context.clinical && (
        <button type="button" onClick={book.run} className={BTN_PRIMARY}>
          <CalendarPlus className="h-4 w-4" aria-hidden="true" /> {book.label}
        </button>
      )}
      {showCases ? (
        <CasesPanel endpoint={props.endpoints.cases as string} treatmentEndpoint={sections.includes('treatment') ? props.endpoints.treatment : null} selected={selectedCase} onSelect={onSelectCase} />
      ) : (
        <SectionCard title="Active cases" icon={FolderHeart} tone="violet" count={props.active_cases.length || null}>
          {props.active_cases.length === 0 ? (
            <p className="text-[13.5px] text-[#6E6E73]">No open case.</p>
          ) : (
            <ul className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
              {props.active_cases.map((item) => {
                const look = MODULE_LOOK[item.module] ?? MODULE_LOOK.general;
                const status = CASE_STATUS[item.status] ?? CASE_STATUS.active;
                const chosen = selectedCase === item.id;

                return (
                  <li key={item.id} className="min-w-0">
                    <button type="button" aria-pressed={chosen} onClick={() => onSelectCase(chosen ? null : item.id)} className={cn('flex h-full w-full items-start gap-3 rounded-[18px] border p-3 text-left', FOCUS, chosen ? 'border-[#0F766E] bg-[#F0FDFA]' : 'border-[#E6EFED] hover:bg-[#FAFDFC]')}>
                      <Tile icon={look.icon} tone={look.tone} size="sm" />
                      <span className="min-w-0 flex-1">
                        <span className="block break-words text-[14px] font-bold">{item.title}</span>
                        <span className="mt-1 flex flex-wrap gap-1">
                          <Chip tone={status.tone}>{status.label}</Chip>
                        </span>
                        <span className="mt-1 block text-[12.5px] text-[#6E6E73]">{[item.specialty, item.lead ? `Lead: ${item.lead}` : null, item.opened_at ? `since ${day(item.opened_at)}` : null].filter(Boolean).join(' · ')}</span>
                        {item.summary.map((line) => (
                          <span key={line} className="mt-0.5 block text-[12.5px] font-semibold">
                            {line}
                          </span>
                        ))}
                      </span>
                    </button>
                  </li>
                );
              })}
            </ul>
          )}
        </SectionCard>
      )}
    </div>
  );
}

function DentistTreatment({ props, part, setPart, selectedCase, onSelectCase, visit }: { props: Patient360Props; part: string | null; setPart: (part: string) => void; selectedCase: number | null; onSelectCase: (id: number | null) => void; visit: VisitActions }) {
  const state = useEndpoint<DentalPayload>(sectionOpen(props, 'dental') ? props.endpoints.dental : null);
  const data = useMemo(() => (state.data ? normalize(state.data) : null), [state.data]);
  const [starting, setStarting] = useState(false);
  const { endpoints } = props;
  const casesOpen = (sectionOpen(props, 'cases') || sectionOpen(props, 'treatment')) && Boolean(endpoints.cases);
  const options: { key: Part; label: string; count?: number | null }[] = [
    { key: 'plans', label: 'Plans and sittings' },
    { key: 'lab', label: 'Lab cases', count: data?.lab?.length || null },
    ...(casesOpen ? [{ key: 'cases' as const, label: 'Cases' }] : []),
  ];
  const current: Part = options.find((option) => option.key === part)?.key ?? (selectedCase && casesOpen ? 'cases' : 'plans');
  const planUrl = props.actions.find((action) => action.key === 'treatment_plan' && action.available)?.url ?? null;
  const other = (data?.ongoing ?? []).filter((row) => ['endodontic', 'implant', 'orthodontic'].includes(row.source));
  const newPlan = planUrl ? (
    <Link href={planUrl} className={BTN}>
      <Plus className="h-4 w-4" aria-hidden="true" /> New treatment plan
    </Link>
  ) : visit.canStart ? (
    <button type="button" className={BTN} onClick={() => setStarting(true)}>
      <Plus className="h-4 w-4" aria-hidden="true" /> New treatment plan
    </button>
  ) : undefined;

  return (
    <div className="space-y-4">
      <Segments label="Show" options={options} value={current} onChange={setPart} />

      {current !== 'cases' && !data && (
        <SectionCard title={current === 'lab' ? 'Lab work' : 'Treatment plans'} icon={FolderHeart} tone="violet">
          <Loading error={state.error} onRetry={state.reload} />
        </SectionCard>
      )}
      {current === 'plans' && data && (
        <>
          <TreatmentPlans data={data} onChanged={() => void state.reload()} newPlan={newPlan} />
          {other.length > 0 && (
            <SectionCard title="Also under way" icon={Activity} tone="amber">
              <ul className="grid gap-2 md:grid-cols-2">
                {other.map((row) => (
                  <li key={row.key} className="rounded-2xl bg-[#FFFBEB] px-3 py-2 text-[13px]">
                    <p className="font-bold">
                      {row.procedure}
                      {row.tooth ? ` · tooth ${row.tooth}` : ''}
                    </p>
                    {row.next_step && <p className="text-[#92500A]">{row.next_step}</p>}
                  </li>
                ))}
              </ul>
            </SectionCard>
          )}
        </>
      )}
      {current === 'lab' && data && <LabCases orders={data.lab ?? []} onChanged={() => void state.reload()} />}
      {current === 'cases' && endpoints.cases && <CasesPanel endpoint={endpoints.cases} treatmentEndpoint={sectionOpen(props, 'treatment') ? endpoints.treatment : null} selected={selectedCase} onSelect={onSelectCase} />}

      {starting && (
        <StartVisitDialog
          title="Make a treatment plan"
          note="A treatment plan is made inside a consultation: you choose the teeth and add the procedures there. Today’s visit opens now."
          confirm="Start consultation"
          visit={visit}
          hash="dental"
          onClose={() => setStarting(false)}
        />
      )}
    </div>
  );
}
