import type { KeyboardEvent } from 'react';
import { cn } from '@/lib/utils';
import type { ToothLook } from '@/clinic/ui/Odontogram';

/*
 * The mouth seen from above, FDI numbering: the patient's right is on the
 * left, as a dentist faces them. Each tooth is painted as the record has it.
 */

const UPPER = [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28];
const LOWER = [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38];
const MILK_UPPER = [55, 54, 53, 52, 51, 61, 62, 63, 64, 65];
const MILK_LOWER = [85, 84, 83, 82, 81, 71, 72, 73, 74, 75];
/** [length along the arch, depth across it] by position in the quarter. */
const SIZE: Record<number, [number, number]> = { 1: [28, 24], 2: [23, 24], 3: [25, 27], 4: [26, 29], 5: [26, 29], 6: [35, 34], 7: [33, 33], 8: [29, 30] };
const MILK_SIZE: Record<number, [number, number]> = { 1: [34, 30], 2: [30, 30], 3: [32, 34], 4: [42, 40], 5: [44, 42] };

type Spot = { n: number; x: number; y: number; w: number; h: number; angle: number; lx: number; ly: number };

/** Walks half an ellipse and drops each tooth at its share of the length. */
function place(teeth: number[], sizes: Record<number, [number, number]>, cy: number, from: number, to: number): Spot[] {
  const cx = 200;
  const rx = 150;
  const ry = 165;
  const steps = 500;
  const points = Array.from({ length: steps + 1 }, (_, i) => {
    const t = from + ((to - from) * i) / steps;

    return { t, x: cx + rx * Math.cos(t), y: cy + ry * Math.sin(t) };
  });
  const lengths = [0];
  for (let i = 1; i < points.length; i++) {
    lengths.push(lengths[i - 1] + Math.hypot(points[i].x - points[i - 1].x, points[i].y - points[i - 1].y));
  }
  const gap = (lengths[steps] - teeth.reduce((sum, n) => sum + sizes[n % 10][0], 0)) / teeth.length;
  let run = 0;

  return teeth.map((n) => {
    const [w, h] = sizes[n % 10];
    const middle = run + (gap + w) / 2;
    run += gap + w;
    const index = lengths.findIndex((length) => length >= middle);
    const p = points[index < 0 ? steps : index];
    const nx = ry * Math.cos(p.t);
    const ny = rx * Math.sin(p.t);
    const size = Math.hypot(nx, ny);

    return {
      n,
      x: p.x,
      y: p.y,
      w: w - 2 + Math.min(gap, 0),
      h,
      angle: (Math.atan2(ry * Math.cos(p.t), -rx * Math.sin(p.t)) * 180) / Math.PI,
      lx: p.x + (nx / size) * (h / 2 + 13),
      ly: p.y + (ny / size) * (h / 2 + 13),
    };
  });
}

const ADULT = [...place(UPPER, SIZE, 205, Math.PI, 2 * Math.PI), ...place(LOWER, SIZE, 235, Math.PI, 0)];
const CHILD = [...place(MILK_UPPER, MILK_SIZE, 205, Math.PI, 2 * Math.PI), ...place(MILK_LOWER, MILK_SIZE, 235, Math.PI, 0)];

export function ArchChart({
  look,
  state,
  selected,
  onSelect,
  dentition = 'adult',
  compact,
  className,
}: {
  look: (tooth: number) => ToothLook;
  /** The tooth's state key (`config/clinic_dental.php` states). */
  state: (tooth: number) => string;
  selected: number | null;
  onSelect: (tooth: number) => void;
  dentition?: 'adult' | 'child';
  /** A glance: only the teeth with something recorded are numbered. */
  compact?: boolean;
  className?: string;
}) {
  const press = (n: number) => (event: KeyboardEvent) => {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      onSelect(n);
    }
  };
  const chosen = selected !== null ? look(selected) : null;

  return (
    <svg viewBox="0 0 400 440" role="group" aria-label="Tooth map, FDI numbering. The patient’s right is on the left." className={cn('mx-auto block h-auto w-full', className)}>
      {(dentition === 'child' ? CHILD : ADULT).map(({ n, x, y, w, h, angle, lx, ly }) => {
        const paint = look(n);
        const key = state(n);
        const marked = key !== 'healthy' || paint.label !== 'Nothing recorded';
        const picked = !compact && selected === n;
        const missing = key === 'missing';

        return (
          <g
            key={n}
            role="button"
            tabIndex={compact && !marked ? -1 : 0}
            aria-label={`Tooth ${n}, ${paint.label}`}
            aria-pressed={compact ? undefined : picked}
            onClick={() => onSelect(n)}
            onKeyDown={press(n)}
            className="cursor-pointer outline-none [&:focus-visible_rect]:stroke-[#0B2545] [&:hover_rect]:brightness-95"
          >
            <g transform={`translate(${x} ${y}) rotate(${angle})`}>
              {picked && <rect x={-w / 2 - 4.5} y={-h / 2 - 4.5} width={w + 9} height={h + 9} rx={14} fill="none" stroke="#0B2545" strokeWidth={2.5} />}
              {key === 'in_progress' && <rect x={-w / 2 - 3} y={-h / 2 - 3} width={w + 6} height={h + 6} rx={13} fill="#22D3EE" opacity={0.28} className="motion-safe:animate-pulse" />}
              <rect x={-w / 2} y={-h / 2} width={w} height={h} rx={n % 10 <= 2 ? 8 : 11} fill={missing ? 'transparent' : paint.fill} stroke={paint.stroke} strokeWidth={marked ? 2.4 : 1.6} strokeDasharray={missing ? '4 3' : undefined} />
              {!missing && n % 10 >= 4 && <path d={`M ${-w / 4} 0 Q 0 ${h / 9} ${w / 4} 0 M 0 ${-h / 4} V ${h / 4}`} fill="none" stroke={marked ? paint.stroke : '#D5E1EC'} strokeWidth={1.4} strokeLinecap="round" />}
            </g>
            {(!compact || marked) && (
              <text x={lx} y={ly} textAnchor="middle" dominantBaseline="central" fontSize={compact ? 17 : 12.5} fontWeight={marked ? 800 : 600} fill={marked ? paint.stroke : '#8A9AB0'}>
                {n}
              </text>
            )}
          </g>
        );
      })}

      {!compact && selected !== null && chosen && (
        <g aria-hidden="true" textAnchor="middle">
          <text x={200} y={188} fontSize={11} fontWeight={700} fill="#8A9AB0" letterSpacing={1.2}>TOOTH</text>
          <text x={200} y={228} fontSize={42} fontWeight={800} fill="#0B2545">{selected}</text>
          <text x={200} y={252} fontSize={13} fontWeight={600} fill={state(selected) === 'healthy' ? '#64748B' : chosen.stroke}>{chosen.label.length > 26 ? `${chosen.label.slice(0, 25)}…` : chosen.label}</text>
        </g>
      )}
      <g aria-hidden="true" textAnchor="middle" fontSize={compact ? 17 : 11} fontWeight={700} fill="#A8B7C9">
        <text x={84} y={225}>R</text>
        <text x={316} y={225}>L</text>
        {compact && (
          <>
            <text x={200} y={165} letterSpacing={1}>UPPER</text>
            <text x={200} y={292} letterSpacing={1}>LOWER</text>
          </>
        )}
      </g>
    </svg>
  );
}
