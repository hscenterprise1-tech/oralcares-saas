import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Check, ClipboardList, Paperclip, Plus, Wrench } from 'lucide-react';
import { cn } from '@/lib/utils';
import { FOCUS } from '../Patients/components/patient360/v2/ui';
import { SurfaceMap, type ToothLook, markOf } from '@/clinic/ui/Odontogram';
import { FIELD, toothName } from './DentalPanels';

export type Condition = { label: string; tone: string; surface: boolean; category: string | null };
/** A tooth as saved on the chart (`DentalConsultation::payload`). */
export type SavedTooth = { tooth: number; status: string; surfaces: string[]; notes: string | null; at: string | null };
export type Suggestion = { id: number; name: string; price: number | null };
export type Attach = { url: string; types: { key: string; label: string }[]; kinds?: { key: string; label: string }[] };

/** A condition's tone (`config/clinic_dental.php`) as the portal's soft colours. */
export const TONES: Record<string, { bg: string; ink: string; solid: string }> = {
  neutral: { bg: '#FFFFFF', ink: '#475569', solid: '#94A3B8' },
  danger: { bg: '#FDECEC', ink: '#B42318', solid: '#E5484D' },
  warning: { bg: '#FFF3DC', ink: '#9A4A06', solid: '#E9821A' },
  brand: { bg: '#EAF1FF', ink: '#1D4ED8', solid: '#2B6FD8' },
  amber: { bg: '#FFF3DC', ink: '#9A4A06', solid: '#E9821A' },
  teal: { bg: '#E3F6F4', ink: '#0F6B64', solid: '#0E9F87' },
  violet: { bg: '#F0ECFE', ink: '#5B2BC4', solid: '#6B48DE' },
  muted: { bg: '#EEF1F5', ink: '#344054', solid: '#64748B' },
};
export const toneOf = (condition: Condition | undefined) => TONES[condition?.tone ?? 'neutral'] ?? TONES.neutral;

/** How a condition on a tooth is drawn: on its surfaces when it sits on surfaces, over the whole tooth otherwise. */
export function lookOfCondition(key: string, condition: Condition | undefined, surfaces: string[]): Pick<ToothLook, 'stroke' | 'fill' | 'surfaces' | 'surfaceFill' | 'whole' | 'mark' | 'label'> {
  const tone = toneOf(condition);
  const sound = key === 'sound';
  const onSurfaces = Boolean(condition?.surface) && surfaces.length > 0;

  return {
    stroke: sound ? '#94A3B8' : tone.solid,
    fill: tone.bg,
    surfaces: onSurfaces ? surfaces : [],
    surfaceFill: tone.solid,
    whole: !sound && !onSurfaces,
    mark: markOf(key),
    label: `${condition?.label ?? key}${onSurfaces ? ` on ${surfaces.join('')}` : ''}`,
  };
}

type Entry = { id: number; kind: 'finding' | 'treatment'; status: string; previous_status: string | null; surfaces: string[]; notes: string | null; doctor: string | null; at: string | null; voided: boolean };
type ToothRecord = {
  data: Entry[];
  planned: { id: number; description: string; surfaces: string[]; status: string | null; plan: string | null; plan_status: string | null }[];
  done: { name: string; surfaces: string[]; date: string | null }[];
  images: { id: number; name: string; type: string | null; date: string | null; url: string | null; kind_label?: string | null; remark?: string | null }[];
};

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
const humanise = (text: string) => text.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
const LABEL = 'mb-2 text-[11px] font-semibold uppercase tracking-wide text-cx-text-3';

/**
 * Everything about one tooth on one screen: what is charted now (and a way to change it, surface by surface), what is planned
 * and done on it, its diagnoses, the images filed for it, and every change made to it before. The doctor reads the tooth's
 * story and decides without leaving the visit.
 */
export function ToothPanel(props: {
  tooth: number;
  state: string;
  surfaces: string[];
  note: string;
  saved: SavedTooth | undefined;
  conditions: Record<string, Condition>;
  surfaceNames: Record<string, string>;
  readOnly: boolean;
  suggestions: Suggestion[];
  alreadyAdded: (service: Suggestion) => boolean;
  /** What this visit already says about the tooth: its diagnoses, and the work listed for it. */
  mine: { diagnoses: string[]; work: { id: number | null; label: string; done: boolean }[] };
  historyUrl: string | null;
  attach: Attach | null;
  encounterId: number;
  onCondition: (condition: string) => void;
  onSurface: (surface: string) => void;
  onNote: (note: string) => void;
  onAdd: (service: Suggestion) => void;
  onDiagnose: () => void;
}) {
  const { tooth, state, surfaces, saved, conditions, surfaceNames, readOnly, mine } = props;
  const current = conditions[state];
  const t = toneOf(current);
  const [showAll, setShowAll] = useState(false);
  const common = ['sound', 'caries', 'filled', 'root_canal', 'crown', 'extracted', 'missing', 'implant', 'fractured', 'abscess', 'mobile'];
  const keys = showAll ? Object.keys(conditions) : common.filter((k) => conditions[k]);

  const [record, setRecord] = useState<ToothRecord | null>(null);
  const [failed, setFailed] = useState(false);
  const [reload, setReload] = useState(0);
  useEffect(() => {
    if (!props.historyUrl) {
      return;
    }
    let live = true;
    setRecord(null);
    setFailed(false);
    fetch(props.historyUrl.replace('__TOOTH__', String(tooth)), { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then((response) => (response.ok ? (response.json() as Promise<ToothRecord>) : Promise.reject(new Error('history'))))
      .then((body) => live && setRecord(body))
      .catch(() => live && setFailed(true));

    return () => {
      live = false;
    };
  }, [props.historyUrl, tooth, reload]);

  // A plan item already listed as this visit's work is not listed a second time.
  const inVisit = new Set(mine.work.map((w) => w.id).filter((id) => id !== null));
  const plannedHere = (record?.planned ?? []).filter((item) => !inVisit.has(item.id));

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center gap-3">
        <span className="grid h-11 w-11 shrink-0 place-items-center rounded-[14px] text-[17px] font-extrabold" style={{ background: t.bg, color: t.ink, boxShadow: `inset 0 0 0 1.5px ${t.solid}66` }}>{tooth}</span>
        <div className="min-w-0">
          <h3 className="text-[14.5px] font-semibold leading-5 text-cx-nav-ink">{toothName(tooth)}</h3>
          <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1">
            <span className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11.5px] font-bold" style={{ background: t.bg, color: t.ink }}><span className="h-2 w-2 rounded-full" style={{ background: t.solid }} />{current?.label ?? state}{current?.surface && surfaces.length > 0 ? ` · ${surfaces.join('')}` : ''}</span>
            <span className="text-[12px] text-cx-text-3">{saved ? `Last charted ${day(saved.at)}` : 'Not charted yet'}</span>
          </div>
        </div>
      </div>

      <div className="grid gap-4 sm:grid-cols-[auto_1fr]">
        <div className="flex flex-col items-center gap-1.5">
          <SurfaceMap tooth={tooth} surfaces={surfaces} names={surfaceNames} colour={t.solid} enabled={Boolean(current?.surface)} readOnly={readOnly} onToggle={props.onSurface} />
          <p className="max-w-[9.5rem] text-center text-[11.5px] leading-4 text-cx-text-3">{current?.surface ? 'Tap the surfaces it is on' : 'This is on the whole tooth'}</p>
        </div>
        <div>
          <p className={LABEL}>Finding</p>
          <div className="flex flex-wrap gap-1.5">
            {keys.map((key) => {
              const ct = toneOf(conditions[key]);
              const on = state === key;

              return (
                <button key={key} type="button" disabled={readOnly} aria-pressed={on} onClick={() => props.onCondition(key)} className={cn('inline-flex h-9 items-center gap-1.5 rounded-full border px-3 text-[12.5px] font-bold', FOCUS)} style={on ? { background: ct.bg, color: ct.ink, borderColor: ct.solid } : { background: '#fff', color: '#475569', borderColor: '#E2E4F6' }}>
                  <span className="h-2.5 w-2.5 rounded-full" style={{ background: ct.solid }} />{conditions[key].label}
                </button>
              );
            })}
            <button type="button" onClick={() => setShowAll((v) => !v)} className={cn('inline-flex h-9 items-center gap-1 rounded-full px-3 text-[12.5px] font-bold text-[#0B7A75]', FOCUS)}><Plus className="h-3.5 w-3.5" aria-hidden="true" />{showAll ? 'Fewer' : 'More'}</button>
          </div>
          <input value={props.note} onChange={(e) => props.onNote(e.target.value)} disabled={readOnly} maxLength={500} placeholder="Note for this tooth (optional), e.g. deep, near the pulp" aria-label={`Note for tooth ${tooth}`} className={cn(FIELD, 'mt-3 h-10')} />
        </div>
      </div>

      <div>
        <p className={LABEL}>Diagnosis</p>
        <div className="flex flex-wrap items-center gap-1.5">
          {mine.diagnoses.map((name) => <span key={name} className="inline-flex h-8 items-center rounded-full bg-[#F0ECFE] px-3 text-[12.5px] font-bold text-[#5B2BC4]">{name}</span>)}
          {!readOnly && (
            <button type="button" onClick={props.onDiagnose} className={cn('inline-flex h-8 items-center gap-1.5 rounded-full border border-[#6B48DE] bg-white px-3 text-[12.5px] font-bold text-[#5B2BC4] hover:bg-[#F0ECFE]', FOCUS)}>
              <ClipboardList className="h-3.5 w-3.5" aria-hidden="true" /> Add a diagnosis for tooth {tooth}
            </button>
          )}
          {readOnly && mine.diagnoses.length === 0 && <span className="text-[13px] text-cx-text-2">No diagnosis recorded for this tooth.</span>}
        </div>
      </div>

      {!readOnly && props.suggestions.length > 0 && (
        <div>
          <p className={LABEL}>Usually done for {current?.label?.toLowerCase() ?? 'this'} · tap to add</p>
          <div className="flex flex-wrap gap-1.5">
            {props.suggestions.map((service) => {
              const added = props.alreadyAdded(service);

              return (
                <button key={service.id} type="button" disabled={added} onClick={() => props.onAdd(service)} className={cn('inline-flex h-10 items-center gap-1.5 rounded-full border px-3.5 text-[13px] font-bold', FOCUS, added ? 'border-[#BDE7DF] bg-[#F4FBF9] text-[#0F6B64]' : 'border-[#0E9F87] bg-white text-[#0F6B64] hover:bg-[#F4FBF9]')}>
                  {added ? <Check className="h-4 w-4" aria-hidden="true" /> : <Plus className="h-4 w-4" aria-hidden="true" />}{service.name}{service.price ? <span className="font-medium text-[#475569]"> · ₹{Math.round(service.price).toLocaleString('en-IN')}</span> : null}
                </button>
              );
            })}
          </div>
        </div>
      )}

      {(mine.work.length > 0 || plannedHere.length > 0 || (record?.done.length ?? 0) > 0) && (
        <div>
          <p className={LABEL}>Treatment on this tooth</p>
          <ul className="flex flex-col gap-1.5 text-[13px]">
            {mine.work.map((w, index) => (
              <li key={`w${index}`} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[#F6F8FC] px-3 py-2"><span className="inline-flex items-center gap-2 font-semibold text-[#1D2E4A]"><Wrench className="h-3.5 w-3.5 text-[#64748B]" aria-hidden="true" />{w.label}</span><span className={cn('rounded-full px-2.5 py-0.5 text-[11.5px] font-bold', w.done ? 'bg-[#E3F6F4] text-[#0F6B64]' : 'bg-[#FFF3DC] text-[#9A4A06]')}>{w.done ? 'Done in this visit' : w.id ? 'On the plan · not done today' : 'Planned in this visit'}</span></li>
            ))}
            {plannedHere.map((item) => (
              <li key={`p${item.id}`} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[#FFFBF2] px-3 py-2"><span className="font-semibold text-[#1D2E4A]">{item.description}{item.surfaces.length > 0 && <span className="ml-1.5 text-[12px] font-medium text-cx-text-3">{item.surfaces.join('')}</span>}{item.plan && <span className="ml-1.5 text-[12px] font-medium text-cx-text-3">· {item.plan}</span>}</span><span className="rounded-full bg-[#FFF3DC] px-2.5 py-0.5 text-[11.5px] font-bold text-[#9A4A06]">{humanise(item.status ?? 'planned')}</span></li>
            ))}
            {(record?.done ?? []).map((item, index) => (
              <li key={`d${index}`} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-[#F4FBF9] px-3 py-2"><span className="font-semibold text-[#1D2E4A]">{item.name}{item.surfaces.length > 0 && <span className="ml-1.5 text-[12px] font-medium text-cx-text-3">{item.surfaces.join('')}</span>}</span><span className="text-[12px] font-semibold text-[#0F6B64]">Done {day(item.date)}</span></li>
            ))}
          </ul>
        </div>
      )}

      {props.historyUrl && (
        <div>
          <p className={LABEL}>Images and X-rays of this tooth</p>
          <div className="flex flex-wrap items-center gap-1.5">
            {(record?.images ?? []).map((image) => (image.url
              ? <a key={image.id} href={image.url} target="_blank" rel="noopener" className={cn('inline-flex h-9 items-center gap-1.5 rounded-full border border-[#E2E4F6] bg-white px-3 text-[12.5px] font-bold text-[#1D4ED8] hover:bg-[#F6F8FC]', FOCUS)}><Paperclip className="h-3.5 w-3.5" aria-hidden="true" />{image.kind_label ?? image.name} <span className="font-medium text-cx-text-3">· {day(image.date)}</span></a>
              : <span key={image.id} className="inline-flex h-9 items-center rounded-full bg-[#F6F8FC] px-3 text-[12.5px] text-cx-text-3">{image.name} · being checked</span>))}
            {record && record.images.length === 0 && <span className="text-[13px] text-cx-text-2">None filed yet.</span>}
            {props.attach && <AttachImage attach={props.attach} tooth={tooth} encounterId={props.encounterId} onDone={() => setReload((n) => n + 1)} />}
          </div>
        </div>
      )}

      {props.historyUrl && (
        <div>
          <p className={LABEL}>History of this tooth</p>
          {failed ? <p className="text-[13px] text-cx-text-2">The history could not be loaded.</p> : record === null ? (
            <div className="flex animate-pulse flex-col gap-2" aria-busy="true"><div className="h-9 rounded-xl bg-[#EEF2F7]" /><div className="h-9 w-2/3 rounded-xl bg-[#EEF2F7]" /></div>
          ) : record.data.length === 0 ? <p className="text-[13px] text-cx-text-2">Nothing charted on this tooth before.</p> : (
            <ol className="flex flex-col gap-1.5">
              {record.data.map((entry) => {
                const tone = toneOf(conditions[entry.status]);

                return (
                  <li key={entry.id} className={cn('flex gap-3 rounded-xl border border-[#EEF2F7] bg-white px-3 py-2', entry.voided && 'opacity-60')}>
                    <span className="mt-1 h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: tone.solid }} aria-hidden="true" />
                    <div className="min-w-0 flex-1">
                      <p className={cn('text-[13px] font-bold text-[#1D2E4A]', entry.voided && 'line-through')}>
                        {entry.kind === 'treatment' ? 'Treated: ' : ''}{conditions[entry.status]?.label ?? humanise(entry.status)}{entry.surfaces.length > 0 && <span className="ml-1.5 text-[12px] font-medium text-cx-text-3">{entry.surfaces.join('')}</span>}
                        {entry.previous_status && <span className="ml-1.5 text-[12px] font-medium text-cx-text-3">was {conditions[entry.previous_status]?.label ?? humanise(entry.previous_status)}</span>}
                      </p>
                      {entry.notes && <p className="text-[12.5px] text-cx-text-2">{entry.notes}</p>}
                      <p className="text-[11.5px] text-cx-text-3">{[day(entry.at), entry.doctor, entry.voided ? 'Removed from the record' : null].filter(Boolean).join(' · ')}</p>
                    </div>
                  </li>
                );
              })}
            </ol>
          )}
        </div>
      )}
    </div>
  );
}

/** Files an X-ray or a photo against this tooth and this visit, through the same upload as Patient 360 (scanned, private). */
function AttachImage({ attach, tooth, encounterId, onDone }: { attach: Attach; tooth: number; encounterId: number; onDone: () => void }) {
  const [type, setType] = useState(attach.types[0]?.key ?? 'intraoral_photo');
  const [kind, setKind] = useState('');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const input = useRef<HTMLInputElement>(null);

  const send = (file: File) => {
    router.post(attach.url, { document: file, document_type: type, image_kind: type === 'xray' && kind ? kind : undefined, tooth_numbers: [tooth], encounter_id: encounterId, title: file.name } as never, {
      forceFormData: true,
      preserveScroll: true,
      preserveState: true,
      onStart: () => setBusy(true),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'The file was not filed.'),
      onSuccess: () => {
        setProblem(null);
        onDone();
      },
      onFinish: () => {
        setBusy(false);
        if (input.current) {
          input.current.value = '';
        }
      },
    });
  };

  return (
    <div className="flex flex-wrap items-center gap-1.5">
      {attach.types.length > 1 && (
        <div role="group" aria-label="What kind of file" className="inline-flex gap-1 rounded-full bg-[#F1F5F9] p-0.5">
          {attach.types.map((option) => <button key={option.key} type="button" aria-pressed={type === option.key} onClick={() => setType(option.key)} className={cn('h-8 rounded-full px-3 text-[12px] font-bold', FOCUS, type === option.key ? 'bg-white text-[#0F6B64] shadow-sm' : 'text-[#475569]')}>{option.label}</button>)}
        </div>
      )}
      {type === 'xray' && (attach.kinds?.length ?? 0) > 0 && (
        <select aria-label="Kind of X-ray" value={kind} onChange={(e) => setKind(e.target.value)} className={cn(FIELD, 'h-9 w-auto min-w-[8.5rem] rounded-full py-0 text-[12px] font-bold')}>
          <option value="">Kind of X-ray</option>
          {attach.kinds!.map((option) => <option key={option.key} value={option.key}>{option.label}</option>)}
        </select>
      )}
      <button type="button" disabled={busy} onClick={() => input.current?.click()} className={cn('inline-flex h-9 items-center gap-1.5 rounded-full border border-[#0E9F87] bg-white px-3.5 text-[12.5px] font-bold text-[#0F6B64] hover:bg-[#F4FBF9] disabled:opacity-60', FOCUS)}>
        <Plus className="h-3.5 w-3.5" aria-hidden="true" /> {busy ? 'Filing…' : `Attach to tooth ${tooth}`}
      </button>
      <input ref={input} type="file" accept="image/jpeg,image/png,image/webp,application/pdf" className="sr-only" tabIndex={-1} aria-label={`File for tooth ${tooth}`} onChange={(e) => e.target.files?.[0] && send(e.target.files[0])} />
      {problem && <p role="alert" className="basis-full text-[12.5px] font-semibold text-cx-rose-ink">{problem}</p>}
    </div>
  );
}
