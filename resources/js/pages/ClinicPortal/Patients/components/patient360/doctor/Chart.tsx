import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { History, ListChecks, Play, Smile } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Odontogram, ToothFigure, isChildTooth, type Dentition } from '@/clinic/ui/Odontogram';
import type { Patient360Props } from '../types';
import { useEndpoint } from '../v2/store';
import { BTN, FOCUS, day, humanize } from '../v2/ui';
import { ArchChart } from './ArchChart';
import { CARD, Empty, NAVY, Section, SubTabs, Waiting } from './kit';
import { lookOf, openItems, recordedTeeth, toothName, toothState, useDental } from './record';
import type { VisitActions } from './visit';

/* Dental Chart: the whole mouth, one tooth's history beside it, and the teeth that have a record. */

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

const GROUPS: { label: string; states: string[]; colour: string; from: string }[] = [
  { label: 'Needs attention', states: ['urgent', 'condition'], colour: '#B91C1C', from: 'from-[#FFEFF0]' },
  { label: 'In treatment', states: ['in_progress'], colour: '#1D4ED8', from: 'from-[#EAF1FF]' },
  { label: 'Planned', states: ['planned'], colour: '#A16207', from: 'from-[#FFF7DE]' },
  { label: 'Treated', states: ['completed', 'restored', 'implant'], colour: '#15803D', from: 'from-[#E9F9EF]' },
  { label: 'Missing', states: ['missing'], colour: '#475569', from: 'from-[#F0F3F8]' },
];

function ToothHistory({ url, tooth }: { url: string; tooth: number }) {
  const record = useEndpoint<ToothRecordPayload>(url);

  if (!record.data || record.data.tooth !== tooth) {
    return <div className="mt-3"><Waiting error={record.error} onRetry={record.reload} /></div>;
  }
  const { history, planned, completed, images, periodontal } = record.data;
  const events = [
    ...history.map((entry) => ({ key: `f-${entry.id}`, at: entry.at, title: humanize(entry.status), detail: [entry.surfaces.length ? `surfaces ${entry.surfaces.join('')}` : null, entry.notes, entry.doctor, entry.voided ? `Voided: ${entry.void_reason ?? 'no reason given'}` : null].filter(Boolean).join(' · '), dot: entry.voided ? 'bg-[#CBD5E1]' : 'bg-[#0891B2]', voided: entry.voided })),
    ...completed.map((row, index) => ({ key: `p-${index}`, at: row.date, title: row.name, detail: ['Procedure done', row.surfaces.length ? `surfaces ${row.surfaces.join('')}` : null].filter(Boolean).join(' · '), dot: 'bg-[#16A34A]', voided: false })),
  ].sort((a, b) => (b.at ?? '').localeCompare(a.at ?? ''));

  return (
    <div className="mt-3 space-y-3">
      {planned.length > 0 && (
        <ul className="space-y-1.5">
          {planned.map((item) => (
            <li key={item.id} className="rounded-2xl border-l-4 border-[#D97706] bg-[#FFF7E8] px-3 py-2 [overflow-wrap:anywhere]">
              <p className={cn('text-[13px] font-bold', NAVY)}>{item.description}</p>
              <p className="text-[12px] text-[#7A5B3A]">{['Still to do', item.surfaces.length ? `surfaces ${item.surfaces.join('')}` : null, item.plan].filter(Boolean).join(' · ')}</p>
            </li>
          ))}
        </ul>
      )}
      {events.length === 0 ? (
        <p className="rounded-2xl border border-dashed border-[#C9D9E4] px-3 py-4 text-center text-[12.5px] text-[#5B6B82]">Nothing recorded for this tooth.</p>
      ) : (
        <ol className="relative space-y-3 before:absolute before:bottom-2 before:left-[5px] before:top-2 before:w-0.5 before:bg-[#E2EAF3]">
          {events.map((event) => (
            <li key={event.key} className="relative flex gap-3">
              <span aria-hidden="true" className={cn('relative mt-1 h-3 w-3 shrink-0 rounded-full ring-4 ring-white', event.dot)} />
              <div className="min-w-0 [overflow-wrap:anywhere]">
                <p className="text-[11px] font-bold uppercase tracking-wide text-[#97A6BA]">{day(event.at) ?? 'Date not recorded'}</p>
                <p className={cn('text-[13px] font-bold', NAVY, event.voided && 'line-through opacity-60')}>{event.title}</p>
                {event.detail && <p className="text-[12px] text-[#5B6B82]">{event.detail}</p>}
              </div>
            </li>
          ))}
        </ol>
      )}
      {periodontal?.mobility !== null && periodontal?.mobility !== undefined && periodontal.mobility !== 0 && (
        <p className="text-[12px] text-[#5B6B82]">Gum chart {day(periodontal.date) ?? ''}: mobility {periodontal.mobility}</p>
      )}
      {images.some((image) => image.preview_url) && (
        <p className="flex flex-wrap gap-1.5">
          {images.filter((image) => image.preview_url).map((image) => (
            <a key={image.id} href={image.preview_url as string} target="_blank" rel="noopener" className={cn('inline-flex h-8 items-center rounded-full border border-[#D6E7EC] bg-white px-3 text-[12px] font-semibold text-[#0B2545] hover:bg-[#F2FAFB]', FOCUS)}>
              {[image.kind_label ?? image.type_label, day(image.taken_on)].filter(Boolean).join(' · ')}
            </a>
          ))}
        </p>
      )}
    </div>
  );
}

export function Chart({ props, part, setPart, visit }: { props: Patient360Props; part: string | null; setPart: (part: string) => void; visit: VisitActions }) {
  const dental = useDental(props);
  const [view, setView] = useState<'mouth' | 'surface'>('mouth');
  const [chosenDentition, setDentition] = useState<Dentition | null>(null);
  const [quadrant, setQuadrant] = useState<number | null>(null);
  const data = dental.data;

  if (!data) {
    return (
      <Section title="Dental chart" icon={Smile} tint="cyan">
        <Waiting error={dental.error} onRetry={dental.reload} lines={6} />
      </Section>
    );
  }

  const teeth = recordedTeeth(data);
  const asked = Number(part) || null;
  // The tooth asked for, else one under treatment, else the first with a record.
  const tooth = asked ?? openItems(data).map((item) => Number(item.tooth)).find(Boolean) ?? teeth[0] ?? 11;
  const dentition: Dentition = chosenDentition ?? (isChildTooth(tooth) ? 'child' : 'adult');
  const quadrants = QUADRANTS[dentition];
  const openQuadrant = quadrants.find((item) => item.key === (quadrant ?? Math.floor(tooth / 10))) ?? quadrants[0];
  const look = (n: number) => lookOf(data, n);
  const pick = (n: number) => {
    setPart(String(n));
    setQuadrant(Math.floor(n / 10));
  };
  const count = (states: string[]) => teeth.filter((n) => states.includes(toothState(data, n))).length;
  const historyUrl = data.links?.tooth.replace(/\/0$/, `/${tooth}`) ?? null;
  const used = Array.from(new Set(teeth.map((n) => toothState(data, n)).filter((key) => key !== 'healthy')));
  const hasMilk = teeth.some(isChildTooth) || (props.patient.age !== null && props.patient.age <= 12);

  return (
    <div className="space-y-4">
      <ul className="grid grid-cols-2 gap-3 md:grid-cols-5" aria-label="Chart summary">
        {GROUPS.map(({ label, states, colour, from }) => (
          <li key={label} className={cn(CARD, 'flex items-center gap-3 bg-gradient-to-br to-white px-4 py-2.5 last:col-span-2 md:last:col-span-1', from)}>
            <span className="text-[28px] font-extrabold leading-9 tabular-nums" style={{ color: colour }}>{count(states)}</span>
            <span className="min-w-0 text-[12.5px] font-bold leading-4 text-[#4A5B73]">{label}</span>
          </li>
        ))}
      </ul>

      <div className="grid gap-4 xl:grid-cols-12">
        <Section
          title="Tooth chart (FDI)"
          icon={Smile}
          tint="cyan"
          className="xl:col-span-7"
          aside={
            <>
              {hasMilk && <SubTabs label="Which teeth" options={[['adult', 'Adult'], ['child', 'Milk teeth']]} value={dentition} onChange={(value) => { setDentition(value); setQuadrant(null); }} />}
              <div className="hidden md:block"><SubTabs label="How the chart is drawn" options={[['mouth', 'Mouth view'], ['surface', 'Surface view']]} value={view} onChange={setView} /></div>
            </>
          }
        >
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
                <button key={item.key} type="button" aria-pressed={openQuadrant.key === item.key} onClick={() => setQuadrant(item.key)} className={cn('h-10 rounded-xl border text-[12.5px] font-bold', FOCUS, openQuadrant.key === item.key ? 'border-[#0B2545] bg-[#0B2545] text-white' : 'border-[#DCE7EE] bg-white text-[#4A5B73]')}>
                  {item.label}
                </button>
              ))}
            </div>
            <div className="grid grid-cols-4 gap-1.5 rounded-2xl bg-[#F4F9FC] p-2">
              {openQuadrant.teeth.map((n) => (
                <button key={n} type="button" aria-pressed={tooth === n} aria-label={`Tooth ${n}, ${look(n).label}`} onClick={() => setPart(String(n))} className={cn('flex min-w-0 flex-col items-center gap-1 rounded-xl py-2', FOCUS, tooth === n ? 'bg-white ring-2 ring-[#0B7A75]' : 'bg-white/60')}>
                  <span className={cn('text-[13px] font-extrabold', NAVY)}>{n}</span>
                  <ToothFigure tooth={n} look={look(n)} className="h-11 w-11" />
                </button>
              ))}
            </div>
          </div>
          {used.length > 0 && (
            <ul className="mt-3 flex flex-wrap justify-center gap-x-3 gap-y-1.5" aria-label="Legend">
              {used.map((key) => (
                <li key={key} className="flex items-center gap-1.5 text-[12px] font-semibold text-[#5B6B82]">
                  <span aria-hidden="true" className="h-3 w-3 rounded border-2" style={{ background: data.state_styles[key]?.fill, borderColor: data.state_styles[key]?.stroke }} />
                  {data.state_styles[key]?.label ?? humanize(key)}
                </li>
              ))}
            </ul>
          )}
          <p className="mt-2 text-center text-[12px] text-[#7B8CA3]">The patient’s right is on your left. Tap a tooth to see its history.</p>
        </Section>

        <div className="min-w-0 space-y-4 xl:col-span-5">
          <Section title={`Tooth ${tooth} history`} icon={History} tint="blue">
            <div className="flex items-center gap-3 rounded-2xl bg-[linear-gradient(110deg,#E6F8FB,#F6F5FF)] p-3">
              <span className="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-white"><ToothFigure tooth={tooth} look={look(tooth)} className="h-11 w-11" /></span>
              <div className="min-w-0 [overflow-wrap:anywhere]">
                <p className={cn('text-[14px] font-bold', NAVY)}>{toothName(tooth)}</p>
                <p className="text-[12px] font-semibold text-[#5B6B82]">{look(tooth).label}</p>
              </div>
            </div>
            {historyUrl && <ToothHistory key={tooth} url={historyUrl} tooth={tooth} />}
            {data.open_consultation ? (
              <Link href={`${data.open_consultation.url}#dental`} className={cn(BTN, 'mt-3 w-full')}>Chart in consultation {data.open_consultation.number}</Link>
            ) : (
              visit.canStart && (
                <button type="button" disabled={visit.busy} onClick={() => visit.start({}, 'dental')} className={cn(BTN, 'mt-3 w-full')}>
                  <Play className="h-4 w-4" aria-hidden="true" /> Start consultation to add a finding
                </button>
              )
            )}
          </Section>

          {teeth.length > 0 ? (
            <Section title="Teeth with records" icon={ListChecks} tint="teal">
              <ul className="grid gap-2 sm:grid-cols-2">
                {teeth.map((n) => (
                  <li key={n} className="min-w-0">
                    <button type="button" aria-pressed={tooth === n} onClick={() => pick(n)} className={cn('flex min-h-11 w-full items-center gap-2.5 rounded-2xl border px-2.5 py-1.5 text-left transition', FOCUS, tooth === n ? 'border-[#0891B2] bg-[#E6F7F8]' : 'border-[#EDF2F8] bg-white hover:border-[#9FD3E0]')}>
                      <span className="grid h-8 w-9 shrink-0 place-items-center rounded-xl font-mono text-[12.5px] font-bold text-[#0B2545]" style={{ background: data.state_styles[toothState(data, n)]?.fill }}>{n}</span>
                      <span className={cn('min-w-0 flex-1 text-[12px] font-bold leading-4 [overflow-wrap:anywhere]', NAVY)}>{look(n).label}</span>
                    </button>
                  </li>
                ))}
              </ul>
            </Section>
          ) : (
            <Empty icon={Smile} title="No tooth charted yet" note="Findings recorded in a consultation appear on this chart." />
          )}
        </div>
      </div>
    </div>
  );
}
