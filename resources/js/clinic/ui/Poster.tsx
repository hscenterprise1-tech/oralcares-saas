import type { CSSProperties, ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

export type PosterTone = 'blue' | 'teal' | 'violet' | 'amber' | 'rose' | 'green' | 'slate';

/** One gradient per kind of figure: blue = scheduling/money, teal = in progress, violet = clinical, amber = waiting/due, rose = urgent, green = done. */
export const POSTER_COLOURS: Record<PosterTone, { from: string; via: string; to: string; glow: string }> = {
  blue: { from: '#2E62D8', via: '#434FC8', to: '#6236B4', glow: '#434FC8' },
  teal: { from: '#0F7A76', via: '#1868A8', to: '#3C4EBC', glow: '#1868A8' },
  violet: { from: '#6750DC', via: '#4838C0', to: '#2A58C8', glow: '#4838C0' },
  amber: { from: '#C96A10', via: '#C84A28', to: '#A82E62', glow: '#C84A28' },
  rose: { from: '#DC3A40', via: '#C02C78', to: '#842A98', glow: '#C02C78' },
  green: { from: '#157A4E', via: '#0F7A76', to: '#1868A8', glow: '#0F7A76' },
  slate: { from: '#475569', via: '#3B4A63', to: '#2B3550', glow: '#3B4A63' },
};

/** The grid a set of posters stands in: two to a row on a phone, four across from a laptop. */
export const POSTER_GRID = 'grid auto-rows-fr grid-cols-2 gap-3 lg:grid-cols-4';

/**
 * One big figure on a gradient card: a light, large number, a small label chip,
 * one line of context. Becomes a button when it picks something (`onClick`).
 */
export function Poster({
  tone,
  label,
  value,
  note,
  icon: Icon,
  onClick,
  pressed,
  disabled,
  className,
}: {
  tone: PosterTone;
  label: string;
  value: ReactNode;
  note?: ReactNode;
  icon?: LucideIcon;
  onClick?: () => void;
  pressed?: boolean;
  disabled?: boolean;
  className?: string;
}) {
  const colour = POSTER_COLOURS[tone];
  const long = String(value).length > 7;
  const style: CSSProperties = { background: `linear-gradient(150deg, ${colour.from}, ${colour.via} 62%, ${colour.to})`, boxShadow: `0 22px 38px -24px ${colour.glow}` };
  const body = (
    <>
      <span aria-hidden="true" className="absolute -right-14 -top-14 -z-10 h-44 w-44 rounded-full border-[22px] border-white/[0.13]" />
      <span
        aria-hidden="true"
        className="absolute bottom-0 right-0 -z-10 h-3/4 w-3/4 opacity-50 [mask-image:linear-gradient(135deg,transparent_40%,#000)]"
        style={{ backgroundImage: 'radial-gradient(rgba(255,255,255,.55) 1.2px, transparent 1.5px)', backgroundSize: '13px 13px' }}
      />
      <span className="flex items-start justify-between gap-2">
        <span className="min-w-0 truncate rounded-[14px] bg-black/20 px-2.5 py-1.5 text-[11px] font-semibold leading-[14px] backdrop-blur">{label}</span>
        {Icon && (
          <span aria-hidden="true" className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-white/20">
            <Icon className="h-4 w-4" />
          </span>
        )}
      </span>
      <span className={cn('mt-4 block break-words font-light leading-[0.95] tracking-[-0.05em] tabular-nums [text-shadow:0_4px_18px_rgba(30,10,60,.28)]', long ? 'text-[26px] sm:text-[30px]' : 'text-[32px] sm:text-[38px]')}>{value}</span>
      {note && <span className="mt-2 block text-[12px] leading-4 text-white/90 [text-shadow:0_1px_8px_rgba(30,10,60,.35)]">{note}</span>}
    </>
  );
  const classes = cn('relative isolate flex min-w-0 flex-col overflow-hidden rounded-[24px] p-4 text-left text-white sm:rounded-[28px] sm:p-[18px]', className);

  return onClick ? (
    <button type="button" disabled={disabled} onClick={onClick} aria-pressed={pressed} style={style} className={cn(classes, 'transition-transform duration-200 hover:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#1E1B4B]/25 disabled:hover:translate-y-0', pressed && 'ring-4 ring-[#1E1B4B]/25')}>
      {body}
    </button>
  ) : (
    <div style={style} className={classes}>
      {body}
    </div>
  );
}
