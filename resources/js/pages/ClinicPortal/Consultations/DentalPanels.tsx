import { useState, type ReactNode } from 'react';
import { CalendarCheck2, Check, History, Plus, UserRound, Wrench, X, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { FOCUS, IconTile, type Tone } from '../Patients/components/patient360/v2/ui';

/**
 * The parts of the dental consultation that are more than a field: the clinical examination (what is found, and where),
 * the diagnoses (several, each with its teeth, severity, priority and proposed procedure) and the strip that says who
 * the visit is for. `Dental.tsx` owns the state; these draw it and report changes.
 */

export const CARD = 'apple-card rounded-[22px]';
export const FIELD = 'w-full rounded-xl border border-[#E2E4F6] bg-white px-3 text-[13.5px] text-[#1D2E4A] placeholder:text-[#94A3B8] focus:border-[#0B7A75] focus:outline-none disabled:bg-[#F6F8FC]';

export function Panel({ icon, tone, title, detail, children }: { icon: LucideIcon; tone: Tone; title: string; detail?: string; children: ReactNode }) {
  return (
    <section className={cn(CARD, 'p-3.5 sm:p-4')}>
      <header className="mb-3 flex items-center gap-3"><IconTile icon={icon} tone={tone} /><div className="min-w-0"><h2 className="text-[15px] font-semibold leading-5 text-cx-nav-ink">{title}</h2>{detail && <p className="mt-0.5 text-[12px] leading-4 text-cx-text-3">{detail}</p>}</div></header>
      {children}
    </section>
  );
}

export function Labelled({ label, children }: { label: string; children: ReactNode }) {
  return <label className="block text-[12px] font-semibold uppercase tracking-wide text-cx-text-3">{label}<span className="mt-1 block normal-case tracking-normal">{children}</span></label>;
}

const NAMES: Record<number, string> = { 1: 'central incisor', 2: 'lateral incisor', 3: 'canine', 4: 'first premolar', 5: 'second premolar', 6: 'first molar', 7: 'second molar', 8: 'wisdom tooth' };
const CHILD_NAMES: Record<number, string> = { 1: 'central incisor', 2: 'lateral incisor', 3: 'canine', 4: 'first molar', 5: 'second molar' };
export const toothName = (n: number) => `${n < 30 || (n > 50 && n < 70) ? 'Upper' : 'Lower'} ${[1, 4, 5, 8].includes(Math.floor(n / 10)) ? 'right' : 'left'} ${n > 50 ? `primary ${CHILD_NAMES[n % 10] ?? 'tooth'}` : NAMES[n % 10] ?? 'tooth'}`;

/** FDI numbers by quadrant, as a dentist reads them. */
const QUADRANTS: [string, number[]][] = [
  ['Upper right', [11, 12, 13, 14, 15, 16, 17, 18]],
  ['Upper left', [21, 22, 23, 24, 25, 26, 27, 28]],
  ['Lower left', [31, 32, 33, 34, 35, 36, 37, 38]],
  ['Lower right', [41, 42, 43, 44, 45, 46, 47, 48]],
  ['Child upper right', [51, 52, 53, 54, 55]],
  ['Child upper left', [61, 62, 63, 64, 65]],
  ['Child lower left', [71, 72, 73, 74, 75]],
  ['Child lower right', [81, 82, 83, 84, 85]],
];

/** A tooth to pick, grouped by quadrant. Reports the number, or null for "none". */
function ToothSelect({ value, onChange, label, disabled, empty = 'Tooth…' }: { value: number | null; onChange: (tooth: number | null) => void; label: string; disabled?: boolean; empty?: string }) {
  return (
    <select aria-label={label} value={value ?? ''} disabled={disabled} onChange={(e) => onChange(e.target.value === '' ? null : Number(e.target.value))} className={cn(FIELD, 'h-10 rounded-full')}>
      <option value="">{empty}</option>
      {QUADRANTS.map(([group, teeth]) => (
        <optgroup key={group} label={group}>{teeth.map((t) => <option key={t} value={t}>{t} · {toothName(t).replace(/^(Upper|Lower) (right|left) /, '')}</option>)}</optgroup>
      ))}
    </select>
  );
}

const date = (iso: string) => new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
const time12 = (time: string) => {
  const [h, m] = time.split(':').map(Number);

  return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
};

/* ─── The visit at a glance ─────────────────────────────────────────────── */

export type VisitContext = {
  doctor: string | null;
  appointment: { at: string | null; type: string | null } | null;
  previous_visit: { date: string | null; complaint: string | null; doctor: string | null; work?: string[] } | null;
  open_plans: { title: string; status: string; open: number }[];
};

/** Who is seeing the patient, why they are here now, when they were last seen and what is still open: four facts, always in view. */
export function ContextStrip({ context, reason }: { context: VisitContext; reason: string | null }) {
  const booking = context.appointment;
  const last = context.previous_visit;
  const cells: { icon: LucideIcon; label: string; value: string; hint?: string | null }[] = [
    { icon: UserRound, label: 'Assigned doctor', value: context.doctor ?? 'Not set' },
    {
      icon: CalendarCheck2,
      label: 'This visit',
      value: booking?.at ? `${new Date(booking.at).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short' })}, ${time12(booking.at.slice(11, 16))}` : 'Walk-in, no booking',
      hint: [booking?.type, reason].filter(Boolean).join(' · ') || null,
    },
    { icon: History, label: 'Last visit', value: last?.date ? date(last.date) : 'First visit here', hint: [last?.work?.join(', '), last?.complaint].filter(Boolean).join(' · ') || null },
    {
      icon: Wrench,
      label: 'Open treatment plans',
      value: context.open_plans.length === 0 ? 'None open' : context.open_plans.map((p) => p.title).join(', '),
      hint: context.open_plans.length === 0 ? null : context.open_plans.map((p) => `${p.open} to do`).join(' · '),
    },
  ];

  return (
    <dl aria-label="This visit at a glance" className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
      {cells.map((cell) => {
        const Icon = cell.icon;

        return (
          <div key={cell.label} className={cn(CARD, 'flex min-w-0 items-start gap-2.5 px-3 py-2.5')}>
            <span className="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-xl bg-[#EAF6F5] text-[#0B7A75]"><Icon className="h-4 w-4" aria-hidden="true" /></span>
            <div className="min-w-0">
              <dt className="text-[12px] font-semibold uppercase tracking-wide text-cx-text-3">{cell.label}</dt>
              <dd className="line-clamp-2 break-words text-[13.5px] font-bold text-cx-nav-ink" title={cell.value}>{cell.value}</dd>
              {cell.hint && <dd className="line-clamp-2 break-words text-[12px] text-cx-text-2" title={cell.hint}>{cell.hint}</dd>}
            </div>
          </div>
        );
      })}
    </dl>
  );
}

/* ─── Clinical examination ──────────────────────────────────────────────── */

export type ExamPart = { key: string; label: string; link: 'tooth' | 'region' | 'either'; presets: string[]; grades: Record<string, string> | null };
export type ExamRow = { part: string; finding: string; tooth: number | null; region: string | null; grade: string | null };

/** Where a finding sits when the doctor has not said: the face for the outside, otherwise the whole mouth. */
const defaultRegion = (part: string) => (part === 'extraoral' ? 'Face' : 'Whole mouth');

/**
 * The examination one part at a time: choose the part, the tooth or region it is about, then tap a usual finding or type
 * one. Every finding is tied to a tooth or a region, and the list below shows what has been recorded.
 */
export function ExaminationPanel({ parts, regions, rows, onChange, readOnly, selectedTooth }: { parts: ExamPart[]; regions: string[]; rows: ExamRow[]; onChange: (rows: ExamRow[]) => void; readOnly: boolean; selectedTooth: number | null }) {
  const [partKey, setPartKey] = useState(parts[0]?.key ?? '');
  const part = parts.find((p) => p.key === partKey) ?? parts[0];
  const [tooth, setTooth] = useState<number | null>(null);
  const [region, setRegion] = useState<string | null>(null);
  const [grade, setGrade] = useState('1');
  const [typed, setTyped] = useState('');
  if (!part) {
    return null;
  }

  // A tooth part follows the tooth tapped on the chart until one is chosen here; a region part starts at its usual region.
  const toothNow = tooth ?? (part.link !== 'region' && region === null ? selectedTooth : null);
  const regionNow = region ?? (part.link === 'tooth' || toothNow !== null ? null : defaultRegion(part.key));
  const tied = part.link === 'tooth' ? toothNow !== null : toothNow !== null || regionNow !== null;
  const countOf = (key: string) => rows.filter((r) => r.part === key).length;

  const add = (finding: string) => {
    const text = finding.trim();
    if (readOnly || text === '' || !tied) {
      return;
    }
    const row: ExamRow = { part: part.key, finding: text.slice(0, 300), tooth: toothNow, region: toothNow !== null ? null : regionNow, grade: part.grades ? grade : null };
    if (rows.some((r) => r.part === row.part && r.finding === row.finding && r.tooth === row.tooth && r.region === row.region)) {
      return;
    }
    onChange([...rows, row]);
    setTyped('');
  };
  const grouped = parts.map((p) => ({ part: p, rows: rows.filter((r) => r.part === p.key) })).filter((g) => g.rows.length > 0);

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap gap-1.5" role="group" aria-label="Part of the examination">
        {parts.map((p) => {
          const on = p.key === part.key;
          const n = countOf(p.key);

          return (
            <button key={p.key} type="button" aria-pressed={on} onClick={() => { setPartKey(p.key); setTooth(null); setRegion(null); }} className={cn('inline-flex h-9 items-center gap-1.5 rounded-full border px-3 text-[12.5px] font-bold', FOCUS, on ? 'border-[#0B7A75] bg-[#E3F6F4] text-[#0F6B64]' : 'border-[#E2E4F6] bg-white text-[#475569] hover:border-[#B9C6D8]')}>
              {p.label}
              {n > 0 && <span className="grid h-5 min-w-5 place-items-center rounded-full bg-[#0E9F87] px-1 text-[12px] text-white">{n}</span>}
            </button>
          );
        })}
      </div>

      {!readOnly && (
        <div className="flex flex-col gap-2.5 rounded-2xl bg-[#F7FAFF] p-3 ring-1 ring-inset ring-[#E6EDF7]">
          <div className="grid gap-2 sm:grid-cols-3">
            {part.link !== 'region' && (
              <Labelled label={part.link === 'tooth' ? 'Tooth' : 'Tooth (optional)'}>
                <ToothSelect label={`Tooth for ${part.label}`} value={toothNow} onChange={(t) => { setTooth(t); setRegion(t === null && part.link === 'either' ? defaultRegion(part.key) : null); }} empty={part.link === 'tooth' ? 'Choose the tooth…' : 'No single tooth'} />
              </Labelled>
            )}
            {part.link !== 'tooth' && toothNow === null && (
              <Labelled label="Region">
                <select aria-label={`Region for ${part.label}`} value={regionNow ?? ''} onChange={(e) => setRegion(e.target.value)} className={cn(FIELD, 'h-10 rounded-full')}>
                  {regions.map((r) => <option key={r} value={r}>{r}</option>)}
                </select>
              </Labelled>
            )}
            {part.grades && (
              <Labelled label="Grade">
                <select aria-label="Mobility grade" value={grade} onChange={(e) => setGrade(e.target.value)} className={cn(FIELD, 'h-10 rounded-full')}>
                  {Object.entries(part.grades).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                </select>
              </Labelled>
            )}
          </div>
          {!tied && <p className="text-[12.5px] font-semibold text-[#9A4A06]">Choose the tooth this is about, or tap one on the chart above, then add the finding.</p>}
          {part.presets.length > 0 && (
            <div className="flex flex-wrap gap-1.5">
              {part.presets.map((preset) => (
                <button key={preset} type="button" disabled={!tied} onClick={() => add(preset)} className={cn('inline-flex h-9 items-center gap-1.5 rounded-full border border-[#E2E4F6] bg-white px-3 text-[12.5px] font-bold text-[#475569] hover:border-[#B9C6D8] disabled:opacity-50', FOCUS)}>
                  <Plus className="h-3.5 w-3.5" aria-hidden="true" /> {preset}
                </button>
              ))}
            </div>
          )}
          <div className="flex gap-2">
            <input value={typed} maxLength={300} onChange={(e) => setTyped(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); add(typed); } }} placeholder={`Your own ${part.label.toLowerCase()} finding`} aria-label={`Finding for ${part.label}`} className={cn(FIELD, 'h-10')} />
            <button type="button" disabled={!tied || typed.trim() === ''} onClick={() => add(typed)} className={cn('inline-flex h-10 shrink-0 items-center gap-1.5 rounded-full bg-[#0E9F87] px-4 text-[13px] font-bold text-white disabled:opacity-50', FOCUS)}><Plus className="h-4 w-4" aria-hidden="true" /> Add</button>
          </div>
        </div>
      )}

      {grouped.length === 0 ? (
        <p className="text-[13px] text-cx-text-2">{readOnly ? 'No structured examination was recorded for this visit.' : 'Nothing recorded yet. Choose a part, then tap a finding.'}</p>
      ) : (
        <ul className="flex flex-col gap-2" aria-label="Examination findings">
          {grouped.map(({ part: p, rows: group }) => (
            <li key={p.key} className="rounded-2xl border border-[#E6EDF7] px-3.5 py-2.5">
              <p className="text-[12px] font-semibold uppercase tracking-wide text-cx-text-3">{p.label}</p>
              <div className="mt-1.5 flex flex-wrap gap-1.5">
                {group.map((r) => {
                  const where = r.tooth !== null ? `Tooth ${r.tooth}` : r.region;
                  const gradeLabel = r.grade && p.grades ? p.grades[r.grade] : null;

                  return (
                    <span key={`${r.finding}${r.tooth}${r.region}`} className="inline-flex items-center gap-1.5 rounded-full bg-[#F1F5F9] py-1 pl-3 pr-1.5 text-[12.5px] font-semibold text-[#1D2E4A]">
                      <span>{r.finding}{gradeLabel && <span className="font-medium text-cx-text-2"> · {gradeLabel}</span>}{where && <span className="font-bold text-[#0F6B64]"> · {where}</span>}</span>
                      {!readOnly && <button type="button" aria-label={`Remove ${r.finding}${where ? `, ${where}` : ''}`} onClick={() => onChange(rows.filter((x) => x !== r))} className="grid h-6 w-6 place-items-center rounded-full text-[#94A3B8] hover:bg-cx-rose-bg hover:text-cx-rose-ink"><X className="h-3.5 w-3.5" aria-hidden="true" /></button>}
                    </span>
                  );
                })}
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

/* ─── Diagnosis and recommendation ──────────────────────────────────────── */

export type Dx = { description: string; status: 'confirmed' | 'provisional'; teeth: number[]; severity: string; priority: string; procedure_id: number | null; notes: string };
export const BLANK_DX: Dx = { description: '', status: 'confirmed', teeth: [], severity: '', priority: '', procedure_id: null, notes: '' };
type Option = { key: string; label: string };

const PRIORITY_LOOK: Record<string, string> = {
  urgent: 'border-[#F4C7C3] bg-[#FDECEC] text-[#B42318]',
  high: 'border-[#F2D9A8] bg-[#FFF3DC] text-[#9A4A06]',
  routine: 'border-[#BBD2F7] bg-[#EAF1FF] text-[#1D4ED8]',
  elective: 'border-[#D5DEEC] bg-[#EEF1F5] text-[#344054]',
};

/** What the doctor decided about one treatment (kept with the plan). */
export type ItemDetails = { priority: string; duration: string; remarks: string; diagnosis: string };

/**
 * One treatment's own details: how soon it is needed, how long it is expected to take, the diagnosis it answers and the
 * doctor's remarks. The diagnoses offered are the ones written in this visit.
 */
export function TreatmentDetails({ value, onChange, readOnly, priorities, diagnoses, label }: {
  value: ItemDetails; onChange: (patch: Partial<ItemDetails>) => void; readOnly: boolean; priorities: Option[]; diagnoses: string[]; label: string;
}) {
  const options = value.diagnosis !== '' && !diagnoses.includes(value.diagnosis) ? [value.diagnosis, ...diagnoses] : diagnoses;

  return (
    <div className="grid gap-3 sm:grid-cols-2">
      <div className="sm:col-span-2">
        <p className="mb-1 text-[12px] font-semibold uppercase tracking-wide text-cx-text-3">Priority</p>
        <Choice label={`Priority of ${label}`} options={priorities} value={value.priority} onChange={(v) => onChange({ priority: v })} disabled={readOnly} look={PRIORITY_LOOK} />
      </div>
      <Labelled label="Expected duration">
        <input value={value.duration} onChange={(e) => onChange({ duration: e.target.value })} disabled={readOnly} maxLength={60} placeholder="For example 2 weeks, or 3 visits" aria-label={`Expected duration of ${label}`} className={cn(FIELD, 'h-10')} />
      </Labelled>
      <Labelled label="Diagnosis it answers">
        <select value={value.diagnosis} onChange={(e) => onChange({ diagnosis: e.target.value })} disabled={readOnly} aria-label={`Diagnosis for ${label}`} className={cn(FIELD, 'h-10')}>
          <option value="">None linked</option>
          {options.map((name) => <option key={name} value={name}>{name}</option>)}
        </select>
      </Labelled>
      <div className="sm:col-span-2">
        <Labelled label="Remarks">
          <textarea value={value.remarks} onChange={(e) => onChange({ remarks: e.target.value })} disabled={readOnly} rows={2} maxLength={500} placeholder="Anything to remember for this treatment" aria-label={`Remarks on ${label}`} className={cn(FIELD, 'py-2.5')} />
        </Labelled>
      </div>
    </div>
  );
}

/** A row of one-of-many chips: tap the chosen one again to clear it. */
function Choice({ label, options, value, onChange, disabled, look }: { label: string; options: Option[]; value: string; onChange: (key: string) => void; disabled: boolean; look?: Record<string, string> }) {
  return (
    <div role="group" aria-label={label} className="flex flex-wrap items-center gap-1.5">
      {options.map((o) => {
        const on = value === o.key;

        return (
          <button key={o.key} type="button" disabled={disabled} aria-pressed={on} onClick={() => onChange(on ? '' : o.key)} className={cn('inline-flex h-8 items-center gap-1 rounded-full border px-3 text-[12.5px] font-bold', FOCUS, on ? (look?.[o.key] ?? 'border-[#0B7A75] bg-[#E3F6F4] text-[#0F6B64]') : 'border-[#E2E4F6] bg-white text-[#475569] hover:border-[#B9C6D8]')}>
            {on && <Check className="h-3.5 w-3.5" aria-hidden="true" />} {o.label}
          </button>
        );
      })}
    </div>
  );
}

/**
 * The diagnoses of the visit. Each has its name, the teeth it affects, how severe and how soon, the procedure proposed and a
 * note; the first is the primary one. What the chart findings usually mean is offered as one-tap additions.
 */
export function DiagnosisPanel({ rows, onChange, readOnly, severities, priorities, services, suggestions, advice, onAdvice }: {
  rows: Dx[];
  onChange: (rows: Dx[]) => void;
  readOnly: boolean;
  severities: Option[];
  priorities: Option[];
  services: { id: number; name: string }[];
  /** What the findings on this visit usually mean: a name and the teeth they were found on. */
  suggestions: { description: string; teeth: number[] }[];
  advice: string;
  onAdvice: (value: string) => void;
}) {
  const patch = (index: number, change: Partial<Dx>) => onChange(rows.map((row, i) => (i === index ? { ...row, ...change } : row)));
  const taken = new Set(rows.map((r) => r.description.trim().toLowerCase()));
  const open = suggestions.filter((s) => !taken.has(s.description.toLowerCase()));

  return (
    <div className="flex flex-col gap-3">
      {!readOnly && open.length > 0 && (
        <div className="flex flex-wrap items-center gap-1.5">
          <span className="text-[12px] font-semibold text-cx-text-2">From your findings</span>
          {open.map((s) => (
            <button key={s.description} type="button" onClick={() => onChange([...rows.filter((r) => r.description.trim() !== ''), { ...BLANK_DX, description: s.description, teeth: s.teeth }])} className={cn('inline-flex h-9 items-center gap-1.5 rounded-full border border-[#D9CFF7] bg-[#F0ECFE] px-3 text-[12.5px] font-bold text-[#5B2BC4]', FOCUS)}>
              <Plus className="h-3.5 w-3.5" aria-hidden="true" /> {s.description}{s.teeth.length > 0 && <span className="font-medium"> · {s.teeth.join(', ')}</span>}
            </button>
          ))}
        </div>
      )}

      {rows.length === 0 && <p className="text-[13px] text-cx-text-2">{readOnly ? 'No diagnosis was recorded for this visit.' : 'No diagnosis yet. Add one, or tap what your findings suggest.'}</p>}
      <ul className="flex flex-col gap-3">
        {rows.map((row, index) => (
          <li key={index} className="flex flex-col gap-3 rounded-2xl border border-[#E6EDF7] bg-[#FCFDFF] p-3.5">
            <div className="flex items-center gap-2">
              <span className={cn('rounded-full px-2.5 py-0.5 text-[12px] font-extrabold', index === 0 ? 'bg-[#E3F6F4] text-[#0F6B64]' : 'bg-[#EEF1F5] text-[#344054]')}>{index === 0 ? 'Primary diagnosis' : `Diagnosis ${index + 1}`}</span>
              {row.status === 'provisional' && <span className="rounded-full bg-[#FFF3DC] px-2.5 py-0.5 text-[12px] font-extrabold text-[#9A4A06]">Provisional</span>}
              <span className="flex-1" />
              {!readOnly && (
                <>
                  <button type="button" onClick={() => patch(index, { status: row.status === 'confirmed' ? 'provisional' : 'confirmed' })} className={cn('h-8 rounded-full px-3 text-[12px] font-bold text-[#0B7A75] hover:bg-[#F1F5F9]', FOCUS)}>{row.status === 'confirmed' ? 'Mark provisional' : 'Mark confirmed'}</button>
                  <button type="button" aria-label={`Remove diagnosis ${row.description || index + 1}`} onClick={() => onChange(rows.filter((_, i) => i !== index))} className="grid h-8 w-8 place-items-center rounded-full text-[#94A3B8] hover:bg-cx-rose-bg hover:text-cx-rose-ink"><X className="h-4 w-4" aria-hidden="true" /></button>
                </>
              )}
            </div>
            <Labelled label="Diagnosis"><input value={row.description} maxLength={255} onChange={(e) => patch(index, { description: e.target.value })} disabled={readOnly} placeholder="e.g. Irreversible pulpitis" aria-label={`Diagnosis ${index + 1}`} className={cn(FIELD, 'h-10')} /></Labelled>
            <div>
              <p className="text-[12px] font-semibold uppercase tracking-wide text-cx-text-3">Affected teeth</p>
              <div className="mt-1 flex flex-wrap items-center gap-1.5">
                {row.teeth.map((t) => (
                  <span key={t} className="inline-flex items-center gap-1 rounded-full bg-cx-blue-bg py-1 pl-3 pr-1.5 text-[12.5px] font-extrabold text-cx-blue-ink">{t}
                    {!readOnly && <button type="button" aria-label={`Remove tooth ${t}`} onClick={() => patch(index, { teeth: row.teeth.filter((x) => x !== t) })} className="grid h-5 w-5 place-items-center rounded-full hover:bg-white/70"><X className="h-3 w-3" aria-hidden="true" /></button>}
                  </span>
                ))}
                {!readOnly && <div className="w-44"><ToothSelect label={`Add a tooth to diagnosis ${index + 1}`} value={null} onChange={(t) => { if (t !== null && !row.teeth.includes(t)) { patch(index, { teeth: [...row.teeth, t].sort((a, b) => a - b) }); } }} empty="Add a tooth…" /></div>}
                {readOnly && row.teeth.length === 0 && <span className="text-[12.5px] text-cx-text-3">No tooth named</span>}
              </div>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <div><p className="mb-1 text-[12px] font-semibold uppercase tracking-wide text-cx-text-3">Severity</p><Choice label={`Severity of diagnosis ${index + 1}`} options={severities} value={row.severity} onChange={(v) => patch(index, { severity: v })} disabled={readOnly} /></div>
              <div><p className="mb-1 text-[12px] font-semibold uppercase tracking-wide text-cx-text-3">Treatment priority</p><Choice label={`Priority of diagnosis ${index + 1}`} options={priorities} value={row.priority} onChange={(v) => patch(index, { priority: v })} disabled={readOnly} look={PRIORITY_LOOK} /></div>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <Labelled label="Proposed procedure">
                <select aria-label={`Proposed procedure for diagnosis ${index + 1}`} value={row.procedure_id ?? ''} disabled={readOnly} onChange={(e) => patch(index, { procedure_id: e.target.value === '' ? null : Number(e.target.value) })} className={cn(FIELD, 'h-10 rounded-full')}>
                  <option value="">Not decided</option>
                  {services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                </select>
              </Labelled>
              <Labelled label="Clinical note"><input value={row.notes} maxLength={500} onChange={(e) => patch(index, { notes: e.target.value })} disabled={readOnly} placeholder="Anything to remember about this diagnosis" aria-label={`Note for diagnosis ${index + 1}`} className={cn(FIELD, 'h-10')} /></Labelled>
            </div>
          </li>
        ))}
      </ul>
      {!readOnly && rows.length < 20 && (
        <button type="button" onClick={() => onChange([...rows, { ...BLANK_DX }])} className={cn('inline-flex h-10 w-fit items-center gap-1.5 rounded-full border border-dashed border-[#B9C6D8] px-4 text-[13px] font-bold text-[#0B7A75] hover:bg-[#F1F5F9]', FOCUS)}><Plus className="h-4 w-4" aria-hidden="true" /> {rows.length === 0 ? 'Add a diagnosis' : 'Add another diagnosis'}</button>
      )}

      <Labelled label="Doctor’s recommendation">
        <textarea value={advice} onChange={(e) => onAdvice(e.target.value)} disabled={readOnly} rows={2} maxLength={2000} placeholder="What you advise: the treatment you recommend, what to avoid, when to come back" aria-label="Doctor’s recommendation" className={cn(FIELD, 'py-2.5')} />
      </Labelled>
    </div>
  );
}
