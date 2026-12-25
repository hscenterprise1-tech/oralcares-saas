import type { KeyboardEvent, ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { FOCUS_RING as FOCUS } from '@/clinic/ds/tones';

/**
 * The tooth chart shared by the consultation and Patient 360: FDI numbers, each tooth drawn as the five surfaces a dentist
 * charts (mesial, distal, buccal, lingual and the biting surface in the middle), for adult and child teeth.
 *
 * It only draws. What a tooth looks like (`ToothLook`) is decided by the page from its own data, so the chart is the same
 * wherever it appears and nothing here knows about patients, visits or plans.
 */

export type Dentition = 'adult' | 'child';

export const ADULT_UPPER = [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28];
export const ADULT_LOWER = [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38];
export const CHILD_UPPER = [55, 54, 53, 52, 51, 61, 62, 63, 64, 65];
export const CHILD_LOWER = [85, 84, 83, 82, 81, 71, 72, 73, 74, 75];

export const isChildTooth = (tooth: number) => tooth >= 51 && tooth <= 85;

/** The dentition to open with: a child's teeth for a child, or for someone whose only charted teeth are a child's. */
export const dentitionFor = (age: number | null, charted: number[]): Dentition => {
  if (charted.length > 0 && charted.every(isChildTooth)) {
    return 'child';
  }
  if (charted.some((tooth) => !isChildTooth(tooth))) {
    return 'adult';
  }

  return age !== null && age < 12 ? 'child' : 'adult';
};

/** What is drawn over the tooth to show the kind of work on it, besides colour. */
export type ToothMark = 'cross' | 'line' | 'ring' | 'screw' | null;

/** The mark a condition carries: missing is crossed out, a root canal is a line through the root, a crown a ring, an implant a screw. */
export const markOf = (condition: string | null | undefined): ToothMark => {
  switch (condition) {
    case 'missing':
    case 'extracted':
      return 'cross';
    case 'root_canal':
      return 'line';
    case 'crown':
    case 'veneer':
    case 'bridge':
    case 'denture':
      return 'ring';
    case 'implant':
      return 'screw';
    default:
      return null;
  }
};

export type ToothLook = {
  /** The tooth's outline, and the colour of its marks. */
  stroke: string;
  /** The colour of the whole tooth when the finding is on all of it. */
  fill: string;
  /** The surfaces the finding sits on, and the colour they take. */
  surfaces?: string[];
  surfaceFill?: string;
  /** The finding is on the whole tooth, so every part takes `fill`. */
  whole?: boolean;
  mark?: ToothMark;
  /** Treatment is still to be done on this tooth. */
  required?: boolean;
  /** Treatment was done on this tooth. */
  done?: boolean;
  /** Charted in the consultation that is open now. */
  fresh?: boolean;
  /** Said to a screen reader after the number, e.g. "Caries on O". */
  label: string;
};

type Part = 'top' | 'bottom' | 'left' | 'right' | 'centre';

const POLYGON: Record<Exclude<Part, 'centre'>, string> = {
  top: '2,2 38,2 27,13 13,13',
  bottom: '2,38 38,38 27,27 13,27',
  left: '2,2 13,13 13,27 2,38',
  right: '38,2 27,13 27,27 38,38',
};
const LETTER_AT: Record<Part, [number, number]> = { top: [20, 8], bottom: [20, 33], left: [7.5, 20.5], right: [32.5, 20.5], centre: [20, 20.5] };

/**
 * Which part of the drawing each surface takes for this tooth. The biting surface is always the middle; buccal faces
 * outwards (the top of an upper tooth, the bottom of a lower one); mesial is the side towards the midline, which is on the
 * right of the drawing for the patient's right-hand quadrants.
 */
export function partsOf(tooth: number): Record<string, Part> {
  const quadrant = Math.floor(tooth / 10);
  const upper = [1, 2, 5, 6].includes(quadrant);
  const mesialRight = [1, 4, 5, 8].includes(quadrant);

  return {
    O: 'centre',
    B: upper ? 'top' : 'bottom',
    L: upper ? 'bottom' : 'top',
    M: mesialRight ? 'right' : 'left',
    D: mesialRight ? 'left' : 'right',
  };
}

const IDLE = '#FFFFFF';
const SEAM = '#CBD5E1';

function Marks({ mark, stroke }: { mark: ToothMark | undefined; stroke: string }) {
  switch (mark) {
    case 'cross':
      return <g stroke={stroke} strokeWidth="2.6" strokeLinecap="round"><line x1="5" y1="5" x2="35" y2="35" /><line x1="35" y1="5" x2="5" y2="35" /></g>;
    case 'line':
      return <line x1="20" y1="3" x2="20" y2="37" stroke={stroke} strokeWidth="3" strokeLinecap="round" />;
    case 'ring':
      return <circle cx="20" cy="20" r="18.5" fill="none" stroke={stroke} strokeWidth="2.4" />;
    case 'screw':
      return <g stroke={stroke} strokeWidth="2.4" strokeLinecap="round"><line x1="20" y1="4" x2="20" y2="36" /><line x1="11" y1="12" x2="29" y2="12" /><line x1="11" y1="20" x2="29" y2="20" /><line x1="11" y1="28" x2="29" y2="28" /></g>;
    default:
      return null;
  }
}

/** One tooth, drawn from its look. */
export function ToothFigure({ tooth, look, className }: { tooth: number; look: ToothLook; className?: string }) {
  const parts = partsOf(tooth);
  const filled = new Set((look.surfaces ?? []).map((surface) => parts[surface]).filter(Boolean));
  const paint = (part: Part) => (look.whole ? look.fill : filled.has(part) ? look.surfaceFill ?? look.stroke : IDLE);

  return (
    <svg viewBox="0 0 40 40" className={className} aria-hidden="true" focusable="false">
      {(Object.keys(POLYGON) as (keyof typeof POLYGON)[]).map((part) => <polygon key={part} points={POLYGON[part]} fill={paint(part)} stroke={SEAM} strokeWidth="1" strokeLinejoin="round" />)}
      <rect x="13" y="13" width="14" height="14" fill={paint('centre')} stroke={SEAM} strokeWidth="1" />
      <rect x="2" y="2" width="36" height="36" fill="none" stroke={look.stroke} strokeWidth={look.whole || (look.surfaces ?? []).length > 0 ? 2 : 1.2} rx="2" />
      <Marks mark={look.mark} stroke={look.stroke} />
    </svg>
  );
}

type OdontogramProps = {
  dentition: Dentition;
  /** Given, it offers the choice between adult and child teeth; `charted` counts what is charted in each, shown as a dot. */
  onDentition?: (dentition: Dentition) => void;
  charted?: Record<Dentition, number>;
  look: (tooth: number) => ToothLook;
  selected: number | null;
  onSelect: (tooth: number) => void;
};

const TOGGLE: { key: Dentition; label: string }[] = [{ key: 'adult', label: 'Adult teeth' }, { key: 'child', label: 'Child teeth' }];

export function Odontogram({ dentition, onDentition, charted, look, selected, onSelect }: OdontogramProps) {
  const upper = dentition === 'adult' ? ADULT_UPPER : CHILD_UPPER;
  const lower = dentition === 'adult' ? ADULT_LOWER : CHILD_LOWER;

  const cell = (tooth: number, below: boolean) => {
    const l = look(tooth);
    const on = selected === tooth;
    const needs = [l.required ? 'treatment needed' : null, l.done ? 'treatment done' : null, l.fresh ? 'charted in this visit' : null].filter(Boolean).join(', ');

    return (
      <button key={tooth} type="button" onClick={() => onSelect(tooth)} aria-pressed={on} aria-label={`Tooth ${tooth}, ${l.label}${needs ? `, ${needs}` : ''}`} title={`${tooth} · ${l.label}${needs ? ` · ${needs}` : ''}`}
        className={cn('relative flex min-w-0 flex-col items-center gap-0.5 rounded-xl px-0.5 py-1 transition-colors hover:bg-white', below && 'flex-col-reverse', FOCUS, on ? 'bg-white ring-2 ring-[#0B7A75]' : 'bg-transparent')}>
        <span className={cn('text-[11.5px] font-extrabold tabular-nums leading-none', on ? 'text-[#0B7A75]' : 'text-[#475569]')}>{tooth}</span>
        <ToothFigure tooth={tooth} look={l} className="h-9 w-9 max-w-full" />
        {(l.required || l.done || l.fresh) && (
          <span className="absolute right-0.5 top-0.5 flex flex-col gap-0.5" aria-hidden="true">
            {l.required && <span className="h-2.5 w-2.5 rounded-full border border-white bg-[#E9821A]" />}
            {l.done && <span className="h-2.5 w-2.5 rounded-full border border-white bg-[#15803D]" />}
            {l.fresh && <span className="h-2.5 w-2.5 rounded-full border border-white bg-[#BE185D]" />}
          </span>
        )}
      </button>
    );
  };

  const row = (teeth: number[], below: boolean) => {
    const half = teeth.length / 2;
    const side = (list: number[]) => <div className="grid flex-1 gap-0.5" style={{ gridTemplateColumns: `repeat(${list.length}, minmax(0, 1fr))` }}>{list.map((tooth) => cell(tooth, below))}</div>;

    return <div className="flex items-stretch gap-1.5">{side(teeth.slice(0, half))}<div className="w-px self-stretch bg-[#CBD5E1]" aria-hidden="true" />{side(teeth.slice(half))}</div>;
  };

  return (
    <div className="flex flex-col gap-2">
      {onDentition && (
        <div role="group" aria-label="Which teeth" className="inline-flex w-fit gap-1 rounded-full bg-white p-1 ring-1 ring-inset ring-[#E2E4F6]">
          {TOGGLE.map((option) => (
            <button key={option.key} type="button" aria-pressed={dentition === option.key} onClick={() => onDentition(option.key)} className={cn('inline-flex h-8 items-center gap-1.5 rounded-full px-3 text-[12.5px] font-bold', FOCUS, dentition === option.key ? 'bg-[#0B7A75] text-white' : 'text-[#475569] hover:bg-[#F1F5F9]')}>
              {option.label}
              {(charted?.[option.key] ?? 0) > 0 && <span className={cn('rounded-full px-1.5 text-[10.5px] font-extrabold', dentition === option.key ? 'bg-white/25 text-white' : 'bg-[#E3F6F4] text-[#0F6B64]')} aria-label={`${charted?.[option.key]} charted`}>{charted?.[option.key]}</span>}
            </button>
          ))}
        </div>
      )}
      <div className="scroll-x overflow-x-auto rounded-[18px] bg-[#F7FAFF] p-2.5 ring-1 ring-inset ring-[#E6EDF7]">
        <div className={cn('flex flex-col gap-1.5', dentition === 'adult' ? 'min-w-[620px]' : 'min-w-[380px]')}>
          <div className="flex justify-between px-1 text-[10.5px] font-semibold uppercase tracking-wide text-cx-text-3"><span>Patient’s right</span><span>Upper jaw</span><span>Patient’s left</span></div>
          {row(upper, false)}
          <div className="border-t border-dashed border-[#CBD5E1]" aria-hidden="true" />
          {row(lower, true)}
          <div className="flex justify-between px-1 text-[10.5px] font-semibold uppercase tracking-wide text-cx-text-3"><span>Patient’s right</span><span>Lower jaw</span><span>Patient’s left</span></div>
        </div>
      </div>
      {dentition === 'adult' && <p className="px-1 text-[12px] text-cx-text-3 md:hidden">Swipe the chart sideways to reach the patient’s left side.</p>}
    </div>
  );
}

/** What the dots on a tooth mean, for the chart's legend. */
export function MarkerLegend({ required = true, done = true, fresh = true, labels, children }: { required?: boolean; done?: boolean; fresh?: boolean; labels?: { required?: string; done?: string; fresh?: string }; children?: ReactNode }) {
  const dot = (colour: string, label: string) => <li className="inline-flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-full" style={{ background: colour }} aria-hidden="true" />{label}</li>;

  return (
    <ul className="flex flex-wrap gap-x-3.5 gap-y-1 text-[12px] text-cx-text-2" aria-label="What the dots on a tooth mean">
      {required && dot('#E9821A', labels?.required ?? 'Treatment needed')}
      {done && dot('#15803D', labels?.done ?? 'Treatment done')}
      {fresh && dot('#BE185D', labels?.fresh ?? 'Charted in this visit')}
      {children}
    </ul>
  );
}

type SurfaceMapProps = {
  tooth: number;
  surfaces: string[];
  /** The names of the surfaces, by letter (`config/clinic_dental.php`). */
  names: Record<string, string>;
  colour: string;
  /** Surfaces can be chosen only for a condition that sits on surfaces. */
  enabled: boolean;
  readOnly?: boolean;
  onToggle: (surface: string) => void;
};

/** The tooth drawn large, each surface a button: tap the surfaces a finding sits on. */
export function SurfaceMap({ tooth, surfaces, names, colour, enabled, readOnly, onToggle }: SurfaceMapProps) {
  const parts = partsOf(tooth);
  const active = enabled && !readOnly;
  const letters = Object.keys(parts);

  const segment = (part: Part) => {
    const letter = letters.find((key) => parts[key] === part) as string;
    const on = surfaces.includes(letter);
    const [x, y] = LETTER_AT[part];
    const props = {
      fill: on ? colour : IDLE, stroke: '#94A3B8', strokeWidth: 1, role: 'button', 'aria-label': `${names[letter] ?? letter} surface`, 'aria-pressed': on, 'aria-disabled': !active,
      tabIndex: active ? 0 : -1, className: cn(active ? 'cursor-pointer hover:opacity-80' : 'cursor-default', 'outline-none focus-visible:[stroke:#0B7A75] focus-visible:[stroke-width:2.5]'),
      onClick: () => active && onToggle(letter),
      onKeyDown: (event: KeyboardEvent) => {
        if (active && (event.key === 'Enter' || event.key === ' ')) {
          event.preventDefault();
          onToggle(letter);
        }
      },
    };

    return (
      <g key={part}>
        {part === 'centre' ? <rect x="13" y="13" width="14" height="14" {...props} /> : <polygon points={POLYGON[part]} {...props} />}
        <text x={x} y={y} textAnchor="middle" dominantBaseline="middle" fontSize="6.4" fontWeight="800" fill={on ? '#FFFFFF' : enabled ? '#475569' : '#94A3B8'} pointerEvents="none">{letter}</text>
      </g>
    );
  };

  return (
    <svg viewBox="0 0 40 40" className="h-28 w-28 shrink-0" role="group" aria-label={`Surfaces of tooth ${tooth}`}>
      {(['top', 'bottom', 'left', 'right', 'centre'] as Part[]).map(segment)}
    </svg>
  );
}
