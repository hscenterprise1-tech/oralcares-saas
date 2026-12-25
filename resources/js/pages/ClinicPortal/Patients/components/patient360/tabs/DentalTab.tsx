import { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import { CalendarRange, CheckCircle2, CircleSlash, ClipboardCheck, Clock3, HeartPulse, History, ImageIcon, ListChecks, Play, Smile, Stethoscope, TriangleAlert, Activity } from 'lucide-react';
import { BTN, BTN_SM, Chip, EmptyBlock, Facts, FOCUS, SectionCard } from '@/clinic/patients/kit';
import { day, Figures, humanize, Loading, money, Records, Segments, useShowMore, type Column, type Figure } from '@/clinic/patients/records';
import { Odontogram, ToothFigure, isChildTooth, type Dentition } from '@/clinic/ui/Odontogram';
import { cn } from '@/lib/utils';
import { ArchChart } from '../doctor/ArchChart';
import { lookOf, recordedTeeth, toothName, toothState } from '../doctor/record';
import type { VisitActions } from '../doctor/visit';
import type { Patient360Props } from '../types';
import { useEndpoint } from '../v2/store';
import { normalize, type DentalPayload } from './dentalTypes';
import { ImagingPanel } from './ImagingPanel';
import { LabCases } from './LabCases';
import { SpecialtyRecords } from './SpecialtyRecords';
import { TreatmentPlans } from './TreatmentPlans';

/** One tooth's record (`Patient360DentalWorkspace::tooth`). */
type ToothRecordPayload = {
  tooth: number;
  current: { status: string; surfaces: string[]; notes: string | null; updated_at: string | null } | null;
  history: { id: number; kind: string; status: string; surfaces: string[]; notes: string | null; doctor: string | null; at: string | null; voided: boolean; void_reason: string | null }[];
  planned: { id: number; description: string; surfaces: string[]; status: string; plan: string | null; plan_status: string | null }[];
  completed: { name: string; surfaces: string[]; date: string | null }[];
  images: { id: number; kind_label: string | null; type_label: string; taken_on: string | null; preview_url: string | null }[];
  periodontal: { date: string | null; mobility: number | string | null } | null;
};

const GROUPS: { label: string; states: string[]; icon: Figure['icon']; tone: Figure['tone'] }[] = [
  { label: 'Needs attention', states: ['urgent', 'condition'], icon: TriangleAlert, tone: 'rose' },
  { label: 'In treatment', states: ['in_progress'], icon: Activity, tone: 'blue' },
  { label: 'Planned', states: ['planned'], icon: Clock3, tone: 'amber' },
  { label: 'Treated', states: ['completed', 'restored', 'implant'], icon: CheckCircle2, tone: 'green' },
  { label: 'Missing', states: ['missing'], icon: CircleSlash, tone: 'slate' },
];

const QUADRANTS: Record<Dentition, { key: number; label: string; teeth: number[] }[]> = {
  adult: [
    { key: 1, label: 'Upper right', teeth: [18, 17, 16, 15, 14, 13, 12, 11] },
    { key: 2, label: 'Upper left', teeth: [21, 22, 23, 24, 25, 26, 27, 28] },
    { key: 4, label: 'Lower right', teeth: [48, 47, 46, 45, 44, 43, 42, 41] },
    { key: 3, label: 'Lower left', teeth: [31, 32, 33, 34, 35, 36, 37, 38] },
  ],
  child: [
    { key: 5, label: 'Upper right', teeth: [55, 54, 53, 52, 51] },
    { key: 6, label: 'Upper left', teeth: [61, 62, 63, 64, 65] },
    { key: 8, label: 'Lower right', teeth: [85, 84, 83, 82, 81] },
    { key: 7, label: 'Lower left', teeth: [71, 72, 73, 74, 75] },
  ],
};

type Part = 'chart' | 'plans' | 'work' | 'imaging';

/**
 * Dental history. A dentist reads the mouth and the work done here (plans and lab have their own tab); everyone else
 * the server opens it to reads their view of the same record, with the plans and lab work it includes.
 */
export function DentalTab({ props, dentist, part, setPart, visit }: { props: Patient360Props; dentist: boolean; part: string | null; setPart: (part: string) => void; visit: VisitActions }) {
  const state = useEndpoint<DentalPayload>(props.endpoints.dental);
  const data = useMemo(() => (state.data ? normalize(state.data) : null), [state.data]);
  const [chosen, setChosen] = useState<Part | null>(null);

  if (!data) {
    return (
      <SectionCard title="Dental history" icon={Smile} tone="blue">
        <Loading error={state.error} onRetry={state.reload} rows={6} />
      </SectionCard>
    );
  }

  const clinical = data.view === 'clinical';
  const teeth = recordedTeeth(data);
  const hasWork =
    (data.procedures ?? []).length > 0 ||
    (data.ongoing ?? []).length > 0 ||
    (data.imaging ?? []).length > 0 ||
    (data.endodontic ?? []).length > 0 ||
    (data.implants ?? []).length > 0 ||
    Boolean(data.orthodontic) ||
    Boolean(data.periodontal?.latest) ||
    (data.recall?.open ?? []).length > 0 ||
    (!dentist && (data.lab ?? []).length > 0);
  const parts: { key: Part; label: string }[] = [
    ...(clinical ? [{ key: 'chart' as const, label: 'Tooth chart' }] : []),
    ...(!dentist && (clinical || (data.plans ?? []).length > 0) ? [{ key: 'plans' as const, label: 'Treatment plans' }] : []),
    ...(clinical || hasWork ? [{ key: 'work' as const, label: 'Work done' }] : []),
    ...(!dentist && ((data.images ?? []).length > 0 || data.imaging_tools?.upload) ? [{ key: 'imaging' as const, label: 'X-rays' }] : []),
  ];
  const current = parts.find((item) => item.key === chosen)?.key ?? parts[0]?.key;

  const figures: Figure[] = clinical
    ? GROUPS.map((group) => ({ label: group.label, value: teeth.filter((n) => group.states.includes(toothState(data, n))).length, note: 'teeth', icon: group.icon, tone: group.tone }))
    : data.summary
      ? [
          { label: 'Open plans', value: data.summary.open_plans, note: `${data.summary.items_to_do} items to do`, icon: ListChecks, tone: 'violet' },
          { label: 'Teeth charted', value: data.summary.charted, note: `DMFT ${data.summary.dmft.total}`, icon: Smile, tone: 'blue' },
          ...(data.summary.estimate_to_do !== null ? ([{ label: 'Still to do', value: money(data.summary.estimate_to_do), note: 'Estimate of the remaining work', icon: ClipboardCheck, tone: 'green' }] as Figure[]) : []),
        ]
      : [];

  return (
    <div className="space-y-4">
      <Figures label="Dental summary" items={figures} />
      {parts.length === 0 ? (
        <SectionCard title="Dental history" icon={Smile} tone="blue">
          <EmptyBlock icon={Smile} tone="blue" title="Nothing recorded yet" />
        </SectionCard>
      ) : (
        <>
          <Segments label="Show" value={current as Part} onChange={setChosen} options={parts} />
          {current === 'chart' && <ToothChart data={data} props={props} dentist={dentist} part={part} setPart={setPart} visit={visit} />}
          {current === 'plans' && <TreatmentPlans data={data} onChanged={() => void state.reload()} />}
          {current === 'work' && <Work data={data} dentist={dentist} onChanged={() => void state.reload()} />}
          {current === 'imaging' && <ImagingPanel images={data.images ?? []} tools={data.imaging_tools ?? null} onChanged={() => void state.reload()} />}
        </>
      )}
    </div>
  );
}

function ToothChart({ data, props, dentist, part, setPart, visit }: { data: DentalPayload; props: Patient360Props; dentist: boolean; part: string | null; setPart: (part: string) => void; visit: VisitActions }) {
  const [view, setView] = useState<'mouth' | 'surface'>('mouth');
  const [chosenDentition, setDentition] = useState<Dentition | null>(null);
  const [quadrant, setQuadrant] = useState<number | null>(null);
  const teeth = recordedTeeth(data);
  const planned = (data.plans ?? []).flatMap((plan) => plan.items.filter((item) => !['completed', 'aborted'].includes(item.status)));
  const asked = Number(part) || null;
  // The tooth asked for, else one with work to do, else the first with a record.
  const tooth = asked ?? planned.map((item) => Number(item.tooth)).find(Boolean) ?? teeth[0] ?? 11;
  const dentition: Dentition = chosenDentition ?? (isChildTooth(tooth) ? 'child' : 'adult');
  const quadrants = QUADRANTS[dentition];
  const openQuadrant = quadrants.find((item) => item.key === (quadrant ?? Math.floor(tooth / 10))) ?? quadrants[0];
  const look = (n: number) => lookOf(data, n);
  const pick = (n: number) => {
    setPart(String(n));
    setQuadrant(Math.floor(n / 10));
  };
  const historyUrl = data.links?.tooth.replace(/\/0$/, `/${tooth}`) ?? null;
  const used = Array.from(new Set(teeth.map((n) => toothState(data, n)).filter((key) => key !== 'healthy')));
  const hasMilk = teeth.some(isChildTooth) || (props.patient.age !== null && props.patient.age <= 12);
  const listed = useShowMore(teeth, 12);

  return (
    <div className="grid items-start gap-4 xl:grid-cols-12">
      <SectionCard title="Tooth chart (FDI)" icon={Smile} tone="teal" caption="The patient’s right is on your left" className="xl:col-span-7">
        <div className="mb-3 flex flex-wrap justify-between gap-2">
          {hasMilk ? (
            <Segments
              label="Which teeth"
              value={dentition}
              onChange={(value) => {
                setDentition(value);
                setQuadrant(null);
              }}
              options={[
                { key: 'adult', label: 'Adult' },
                { key: 'child', label: 'Milk teeth' },
              ]}
            />
          ) : (
            <span />
          )}
          <div className="hidden md:block">
            <Segments
              label="How the chart is drawn"
              value={view}
              onChange={setView}
              options={[
                { key: 'mouth', label: 'Mouth view' },
                { key: 'surface', label: 'Surface view' },
              ]}
            />
          </div>
        </div>
        <div className={cn(view === 'surface' && 'md:hidden')}>
          <ArchChart dentition={dentition} look={look} state={(n) => toothState(data, n)} selected={tooth} onSelect={pick} className="max-w-[440px]" />
        </div>
        {view === 'surface' && (
          <div className="hidden md:block">
            <Odontogram dentition={dentition} look={look} selected={tooth} onSelect={pick} />
          </div>
        )}
        {/* A phone taps one quarter of the mouth at a time, teeth large enough to hit. */}
        <div className="mt-3 space-y-2 md:hidden">
          <div role="group" aria-label="Which part of the mouth" className="grid grid-cols-2 gap-1.5">
            {quadrants.map((item) => (
              <button key={item.key} type="button" aria-pressed={openQuadrant.key === item.key} onClick={() => setQuadrant(item.key)} className={cn('h-11 rounded-full border text-[13px] font-bold', FOCUS, openQuadrant.key === item.key ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7E4] bg-white')}>
                {item.label}
              </button>
            ))}
          </div>
          <div className="grid grid-cols-4 gap-1.5 rounded-[18px] bg-[#F6F9F9] p-2">
            {openQuadrant.teeth.map((n) => (
              <button key={n} type="button" aria-pressed={tooth === n} aria-label={`Tooth ${n}, ${look(n).label}`} onClick={() => setPart(String(n))} className={cn('flex min-w-0 flex-col items-center gap-1 rounded-2xl bg-white py-2', FOCUS, tooth === n && 'ring-2 ring-[#0F766E]')}>
                <span className="text-[13px] font-bold">{n}</span>
                <ToothFigure tooth={n} look={look(n)} className="h-11 w-11" />
              </button>
            ))}
          </div>
        </div>
        {used.length > 0 && (
          <ul className="mt-3 flex flex-wrap justify-center gap-x-3 gap-y-1.5" aria-label="Legend">
            {used.map((key) => (
              <li key={key} className="flex items-center gap-1.5 text-[12px] font-semibold text-[#6E6E73]">
                <span aria-hidden="true" className="h-3 w-3 rounded border-2" style={{ background: data.state_styles[key]?.fill, borderColor: data.state_styles[key]?.stroke }} />
                {data.state_styles[key]?.label ?? humanize(key)}
              </li>
            ))}
          </ul>
        )}
        {teeth.length > 0 && (
          <div className="mt-4 border-t border-[#EEF4F3] pt-3">
            <p className="mb-2 text-[12px] font-bold uppercase tracking-[0.06em] text-[#475569]">Teeth with records</p>
            <ul className="grid gap-1.5 sm:grid-cols-2">
              {listed.shown.map((n) => (
                <li key={n} className="min-w-0">
                  <button type="button" aria-pressed={tooth === n} onClick={() => pick(n)} className={cn('flex min-h-11 w-full items-center gap-2.5 rounded-2xl border px-2.5 py-1.5 text-left', FOCUS, tooth === n ? 'border-[#0F766E] bg-[#F0FDFA]' : 'border-[#E6EFED] hover:bg-[#FAFDFC]')}>
                    <span className="grid h-8 w-9 shrink-0 place-items-center rounded-xl text-[13px] font-bold tabular-nums" style={{ background: data.state_styles[toothState(data, n)]?.fill }}>
                      {n}
                    </span>
                    <span className="min-w-0 flex-1 break-words text-[12.5px] font-bold">{look(n).label}</span>
                  </button>
                </li>
              ))}
            </ul>
            {listed.more}
          </div>
        )}
      </SectionCard>

      <SectionCard title={`Tooth ${tooth}`} icon={History} tone="blue" caption={toothName(tooth)} className="xl:col-span-5">
        <div className="flex items-center gap-3 rounded-[18px] bg-gradient-to-br from-[#EFFCF9] to-[#EFF6FF] p-3">
          <span className="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-white">
            <ToothFigure tooth={tooth} look={look(tooth)} className="h-12 w-12" />
          </span>
          <p className="min-w-0 break-words text-[15px] font-bold">{look(tooth).label}</p>
        </div>
        {historyUrl ? <ToothHistory key={tooth} url={historyUrl} tooth={tooth} /> : <ToothNow data={data} tooth={tooth} />}
        {data.open_consultation ? (
          <Link href={`${data.open_consultation.url}#dental`} className={cn(BTN, 'mt-3 w-full justify-center')}>
            <Stethoscope className="h-4 w-4" aria-hidden="true" /> Chart in consultation {data.open_consultation.number}
          </Link>
        ) : (
          dentist &&
          visit.canStart && (
            <button type="button" disabled={visit.busy} onClick={() => visit.start({}, 'dental')} className={cn(BTN, 'mt-3 w-full justify-center')}>
              <Play className="h-4 w-4" aria-hidden="true" /> Start consultation to add a finding
            </button>
          )
        )}
      </SectionCard>
    </div>
  );
}

/** What the record says now, for a reader without the tooth's full history. */
function ToothNow({ data, tooth }: { data: DentalPayload; tooth: number }) {
  const record = data.teeth?.find((row) => row.tooth === tooth);
  const items = (data.plans ?? []).flatMap((plan) => plan.items.filter((item) => String(item.tooth) === String(tooth)).map((item) => ({ ...item, plan: plan.title })));
  const images = (data.images ?? []).filter((image) => image.teeth.includes(tooth) && image.preview_url);

  return (
    <div className="mt-3 space-y-3">
      {record ? (
        <Facts
          className="md:grid-cols-2"
          items={[
            ['Condition', humanize(record.status)],
            ['Surfaces', record.surfaces.join('') || null],
            ['Notes', record.notes],
            ['Updated', day(record.updated_at)],
          ]}
        />
      ) : (
        <p className="text-[13px] text-[#6E6E73]">Nothing recorded for this tooth.</p>
      )}
      {items.length > 0 && (
        <ul className="space-y-1.5">
          {items.map((item) => (
            <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-[#F6F9F9] px-3 py-2 text-[13px]">
              <span>
                <b>{item.description}</b> <span className="text-[#6E6E73]">· {item.plan}</span>
              </span>
              <Chip tone={item.status === 'completed' ? 'green' : 'slate'}>{humanize(item.status)}</Chip>
            </li>
          ))}
        </ul>
      )}
      {images.length > 0 && (
        <p className="flex flex-wrap gap-1.5">
          {images.map((image) => (
            <a key={image.id} href={image.preview_url as string} target="_blank" rel="noopener" className={BTN_SM}>
              <ImageIcon className="h-3.5 w-3.5" aria-hidden="true" /> {[image.kind_label ?? image.type_label, day(image.taken_on)].filter(Boolean).join(' · ')}
            </a>
          ))}
        </p>
      )}
    </div>
  );
}

function ToothHistory({ url, tooth }: { url: string; tooth: number }) {
  const record = useEndpoint<ToothRecordPayload>(url);

  if (!record.data || record.data.tooth !== tooth) {
    return (
      <div className="mt-3">
        <Loading error={record.error} onRetry={record.reload} rows={3} />
      </div>
    );
  }
  const { history, planned, completed, images, periodontal } = record.data;
  const events = [
    ...history.map((entry) => ({ key: `f-${entry.id}`, at: entry.at, title: humanize(entry.status), detail: [entry.surfaces.length ? `surfaces ${entry.surfaces.join('')}` : null, entry.notes, entry.doctor, entry.voided ? `Voided: ${entry.void_reason ?? 'no reason given'}` : null].filter(Boolean).join(' · '), dot: entry.voided ? 'bg-[#CBD5E1]' : 'bg-[#2563EB]', voided: entry.voided })),
    ...completed.map((row, index) => ({ key: `p-${index}`, at: row.date, title: row.name, detail: ['Procedure done', row.surfaces.length ? `surfaces ${row.surfaces.join('')}` : null].filter(Boolean).join(' · '), dot: 'bg-[#059669]', voided: false })),
  ].sort((a, b) => (b.at ?? '').localeCompare(a.at ?? ''));

  return (
    <div className="mt-3 space-y-3">
      {planned.length > 0 && (
        <ul className="space-y-1.5">
          {planned.map((item) => (
            <li key={item.id} className="rounded-2xl bg-[#FFFBEB] px-3 py-2">
              <p className="break-words text-[13.5px] font-bold">{item.description}</p>
              <p className="text-[12.5px] text-[#92500A]">{['Still to do', item.surfaces.length ? `surfaces ${item.surfaces.join('')}` : null, item.plan].filter(Boolean).join(' · ')}</p>
            </li>
          ))}
        </ul>
      )}
      {events.length === 0 ? (
        <p className="rounded-2xl bg-[#F6F9F9] px-3 py-4 text-center text-[13px] text-[#6E6E73]">Nothing recorded for this tooth.</p>
      ) : (
        <ol className="space-y-3 border-l-2 border-[#E6EFED] pl-4">
          {events.map((event) => (
            <li key={event.key} className="relative">
              <span aria-hidden="true" className={cn('absolute -left-[22px] top-1 h-2.5 w-2.5 rounded-full ring-4 ring-white', event.dot)} />
              <p className="text-[12px] font-semibold text-[#6E6E73]">{day(event.at) ?? 'Date not recorded'}</p>
              <p className={cn('text-[13.5px] font-bold', event.voided && 'line-through opacity-60')}>{event.title}</p>
              {event.detail && <p className="break-words text-[12.5px] text-[#6E6E73]">{event.detail}</p>}
            </li>
          ))}
        </ol>
      )}
      {periodontal?.mobility !== null && periodontal?.mobility !== undefined && periodontal.mobility !== 0 && (
        <p className="text-[12.5px] text-[#6E6E73]">
          Gum chart {day(periodontal.date) ?? ''}: mobility {periodontal.mobility}
        </p>
      )}
      {images.some((image) => image.preview_url) && (
        <p className="flex flex-wrap gap-1.5">
          {images
            .filter((image) => image.preview_url)
            .map((image) => (
              <a key={image.id} href={image.preview_url as string} target="_blank" rel="noopener" className={BTN_SM}>
                {[image.kind_label ?? image.type_label, day(image.taken_on)].filter(Boolean).join(' · ')}
              </a>
            ))}
        </p>
      )}
    </div>
  );
}

type Procedure = NonNullable<DentalPayload['procedures']>[number];
type Order = NonNullable<DentalPayload['imaging']>[number];

function Work({ data, dentist, onChanged }: { data: DentalPayload; dentist: boolean; onChanged: () => void }) {
  const procedures = data.procedures ?? [];
  const ongoing = (data.ongoing ?? []).filter((row) => !dentist || ['endodontic', 'implant', 'orthodontic'].includes(row.source));
  const orders = data.imaging ?? [];
  const recalls = data.recall?.open ?? [];
  const gums = data.periodontal?.latest;
  const done = useShowMore(procedures, 10);
  const nothing = procedures.length + ongoing.length + orders.length + recalls.length + (data.endodontic ?? []).length + (data.implants ?? []).length + (data.lab ?? []).length === 0 && !data.orthodontic && !gums;

  const procedureColumns: Column<Procedure>[] = [
    { key: 'name', label: 'Procedure', head: true, cell: (row) => row.name },
    { key: 'tooth', label: 'Tooth', cell: (row) => (row.tooth ? `${row.tooth}${row.surfaces.length ? ` (${row.surfaces.join('')})` : ''}` : '—') },
    { key: 'date', label: 'Date', cell: (row) => day(row.date) ?? '—' },
    { key: 'visit', label: 'Consultation', cell: (row) => row.consultation ?? '—' },
    { key: 'billed', label: 'Billing', cell: (row) => (row.billed ? <Chip tone="green">Billed</Chip> : '—') },
  ];
  const orderColumns: Column<Order>[] = [
    { key: 'name', label: 'Imaging', head: true, cell: (row) => row.name },
    { key: 'date', label: 'Ordered', cell: (row) => day(row.date) ?? '—' },
    { key: 'result', label: 'Result', cell: (row) => row.summary ?? '—' },
    {
      key: 'status',
      label: 'Status',
      cell: (row) => (
        <span className="flex flex-wrap gap-1">
          <Chip tone="slate">{humanize(row.status)}</Chip>
          {row.is_abnormal && <Chip tone="rose">Abnormal</Chip>}
        </span>
      ),
    },
  ];

  if (nothing) {
    return (
      <SectionCard title="Work done" icon={ClipboardCheck} tone="green">
        <EmptyBlock icon={ClipboardCheck} tone="green" title="No dental work recorded yet" />
      </SectionCard>
    );
  }

  return (
    <div className="space-y-4">
      {(ongoing.length > 0 || recalls.length > 0 || gums) && (
        <div className="grid items-start gap-4 lg:grid-cols-3">
          {ongoing.length > 0 && (
            <SectionCard title="Under way" icon={Activity} tone="amber">
              <ul className="space-y-2">
                {ongoing.map((row) => (
                  <li key={row.key} className="rounded-2xl bg-[#FFFBEB] px-3 py-2 text-[13px]">
                    <p className="font-bold">
                      {row.procedure}
                      {row.tooth ? ` · tooth ${row.tooth}` : ''}
                    </p>
                    {row.next_step && <p className="text-[#92500A]">Next: {row.next_step}</p>}
                  </li>
                ))}
              </ul>
            </SectionCard>
          )}
          {recalls.length > 0 && (
            <SectionCard title="Recalls" icon={CalendarRange} tone="teal">
              <ul className="space-y-2">
                {recalls.map((row) => (
                  <li key={row.id} className="flex justify-between gap-2 rounded-2xl bg-[#F0FDFA] px-3 py-2 text-[13px]">
                    <b>{row.reason ?? 'Recall'}</b>
                    <span className="text-[#475569]">{day(row.due_on)}</span>
                  </li>
                ))}
              </ul>
            </SectionCard>
          )}
          {gums && (
            <SectionCard title="Gum health" icon={HeartPulse} tone="rose">
              <p className="text-[15px] font-bold">{[gums.stage ? `Stage ${gums.stage}` : null, gums.grade ? `Grade ${gums.grade}` : null, gums.extent ? humanize(gums.extent) : null].filter(Boolean).join(' · ') || 'Charted'}</p>
              <p className="text-[12.5px] text-[#6E6E73]">Recorded {day(gums.recorded_on ?? null)}</p>
            </SectionCard>
          )}
        </div>
      )}
      {procedures.length > 0 && (
        <SectionCard title="Procedures done" icon={ClipboardCheck} tone="green" count={procedures.length}>
          <Records label="Procedures done" rows={done.shown} columns={procedureColumns} rowKey={(row) => `${row.name}-${row.tooth}-${row.date}-${row.consultation}`} />
          {done.more}
        </SectionCard>
      )}
      <SpecialtyRecords endodontic={data.endodontic} implants={data.implants} orthodontic={data.orthodontic ?? null} visitUrl={data.open_consultation?.url ?? null} />
      {!dentist && (data.lab ?? []).length > 0 && <LabCases orders={data.lab ?? []} onChanged={onChanged} />}
      {orders.length > 0 && (
        <SectionCard title="Imaging ordered" icon={ImageIcon} tone="blue">
          <Records label="Imaging ordered" rows={orders} columns={orderColumns} rowKey={(row) => `${row.name}-${row.date}-${row.status}`} />
        </SectionCard>
      )}
    </div>
  );
}
