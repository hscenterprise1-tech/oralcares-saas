import React from 'react';
import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { cn } from '@/lib/utils';
import { avatarHexForName } from './CrmAvatar';
import { brandHue } from './crmBrandHue';

/**
 * The pictures the CRM overview is drawn with.
 *
 * Each question on that page has its own shape — posters for what is wrong, a
 * skyline for the pipeline, a gauge for the forecast, blocks for who is buying,
 * a podium for the biggest deals and rings for the ones going quiet — so no two
 * parts of the page read as the same list.
 */

/** A section's opening line: the subject set large and light, with its note beside it. */
export function SectionTitle({
  lead,
  strong,
  trail,
  hint,
  action,
}: {
  lead?: string;
  strong: React.ReactNode;
  trail?: string;
  hint?: React.ReactNode;
  action?: React.ReactNode;
}) {
  return (
    <div className="flex flex-wrap items-end justify-between gap-x-4 gap-y-2 pt-2">
      <h2 className="text-[20px] font-light leading-[26px] tracking-[-0.03em] text-ovs-crm-text-primary">
        {lead && `${lead} `}
        <span className="font-semibold">{strong}</span>
        {trail && ` ${trail}`}
      </h2>
      {(hint || action) && (
        <div className="flex flex-wrap items-center gap-3">
          {hint && <p className="text-[12.5px] text-ovs-crm-text-secondary">{hint}</p>}
          {action}
        </div>
      )}
    </div>
  );
}

/* ─────────────────────────────────────────────────────────────────── poster */

/*
 * One family per meaning, all within the navy, teal and slate palette plus the three
 * status colours: red for wrong, amber for watch, green for good. Every stop holds
 * white text at 5:1 or better (the earlier rainbow ran to 2.5:1 at its warm end).
 */
const POSTER = {
  coral: { from: '#B0263A', via: '#9B2C2C', to: '#7A1F2E', glow: '#9B2C2C' },
  violet: { from: '#235496', via: '#1A437A', to: '#12335F', glow: '#1A437A' },
  amber: { from: '#A15C00', via: '#8A5300', to: '#6B4100', glow: '#8A5300' },
  teal: { from: '#0B6B76', via: '#0A5560', to: '#0B4D58', glow: '#0A5560' },
  blue: { from: '#235496', via: '#1A437A', to: '#0B2545', glow: '#1A437A' },
  green: { from: '#157A4E', via: '#126C46', to: '#0F5C3C', glow: '#126C46' },
} as const;

export type PosterTone = keyof typeof POSTER;

export const POSTER_TONES = Object.keys(POSTER) as PosterTone[];

/**
 * The grid a set of posters stands in. Every poster is the same size: one to a
 * row on a phone, then as many columns as the count divides into.
 */
export const posterColumns = (count: number): string =>
  cn(
    'grid auto-rows-fr grid-cols-1 gap-2.5 sm:gap-3',
    (
      {
        1: '',
        2: 'sm:grid-cols-2',
        3: 'sm:grid-cols-3',
        4: 'sm:grid-cols-2 lg:grid-cols-4',
        5: 'md:grid-cols-5',
        6: 'sm:grid-cols-3 xl:grid-cols-6',
      } as Record<number, string>
    )[count] ?? 'sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4'
  );

/** One large coloured figure that opens the rows behind it. */
export function Poster({
  tone,
  label,
  value,
  title,
  note,
  href,
  compact = false,
  className,
}: {
  tone: PosterTone;
  label: string;
  value: React.ReactNode;
  title: string;
  note?: string;
  href: string;
  compact?: boolean;
  className?: string;
}) {
  const colour = POSTER[tone];
  const long = String(value).length > 5;

  return (
    <Link
      href={href}
      aria-label={`${label}: ${value}. ${title}`}
      className={cn(
        /* A band on a phone, with the figure at the side; a poster from tablet up. */
        'crm-lift relative isolate grid min-w-0 grid-cols-[minmax(0,1fr)_auto] content-center items-center gap-x-3 gap-y-2 overflow-hidden rounded-[24px] p-4 text-white sm:flex sm:flex-col sm:items-stretch sm:justify-between sm:gap-3 sm:rounded-[28px] sm:p-[18px]',
        compact ? 'min-h-[96px] sm:min-h-[116px]' : 'min-h-[96px] sm:min-h-[140px]',
        'focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ovs-crm-ink/25',
        className
      )}
      style={{ background: `linear-gradient(150deg, ${colour.from}, ${colour.via} 62%, ${colour.to})`, boxShadow: `0 22px 38px -24px ${colour.glow}` }}
    >
      <span aria-hidden="true" className="absolute -right-16 -top-16 -z-10 h-52 w-52 rounded-full border-[26px] border-white/[0.13]" />
      <span
        aria-hidden="true"
        className="absolute bottom-0 right-0 -z-10 h-3/4 w-3/4 opacity-50 [mask-image:linear-gradient(135deg,transparent_40%,#000)]"
        style={{ backgroundImage: 'radial-gradient(rgba(255,255,255,.55) 1.2px, transparent 1.5px)', backgroundSize: '13px 13px' }}
      />

      <span className="col-start-1 row-start-1 flex items-start justify-between gap-2">
        <span className="flex min-w-0 items-center rounded-[14px] bg-black/20 px-2.5 py-1.5 text-[11px] font-semibold leading-[14px] backdrop-blur sm:px-3">{label}</span>
        <span aria-hidden="true" className="hidden h-9 w-9 shrink-0 place-items-center rounded-full bg-white text-ovs-crm-ink shadow-[0_10px_20px_-10px_rgba(0,0,0,.5)] sm:grid md:hidden lg:grid">
          <ArrowUpRight className="h-4 w-4" />
        </span>
      </span>

      <span
        className={cn(
          'col-start-2 row-span-2 row-start-1 block break-words text-right font-light leading-[0.95] tracking-[-0.05em] tabular-nums [text-shadow:0_4px_18px_rgba(30,10,60,.28)] sm:text-left',
          long ? 'text-[26px] sm:text-[28px]' : 'text-[34px] sm:text-[38px]'
        )}
      >
        {value}
      </span>

      {/* A fixed floor, so the figures of neighbouring posters stand on one line. */}
      <span className="col-start-1 row-start-2 block [text-shadow:0_1px_8px_rgba(30,10,60,.35)] sm:min-h-[38px]">
        <span className={cn('text-[13px] font-semibold leading-[17px] sm:text-[14.5px] sm:leading-[19px]', note ? 'line-clamp-2' : 'line-clamp-3')}>{title}</span>
        {note && <span className="mt-0.5 line-clamp-2 text-[11.5px] leading-[15px] sm:text-[12px]">{note}</span>}
      </span>
    </Link>
  );
}

/* ────────────────────────────────────────────────────────────────── skyline */

const SKY: Array<[string, string]> = [
  ['#8DB4FF', '#3B6FE8'],
  ['#97A6FF', '#4A58D8'],
  ['#B49BFF', '#5A3FC8'],
  ['#CE9BF5', '#8340C0'],
  ['#EE9AD8', '#B23A9C'],
  ['#FF9DB4', '#CC3A6C'],
  ['#FFB093', '#D95433'],
  ['#FFC67E', '#CC6F14'],
  ['#7FD9B0', '#168A5A'],
];

export interface SkylinePoint {
  key: string;
  label: string;
  count: number;
  value: number;
  display: string;
  href: string;
}

/**
 * Stages as rounded columns whose height is their value, each carrying its count.
 * Below tablet width the columns lie down, so nine stages never get squeezed.
 */
export function Skyline({ points, noun = 'deals' }: { points: SkylinePoint[]; noun?: string }) {
  const byValue = points.some((point) => point.value > 0);
  const measure = (point: SkylinePoint) => (byValue ? point.value : point.count);
  const top = Math.max(1, ...points.map(measure));

  return (
    <>
      <ul className="hidden items-end gap-2 md:grid lg:gap-3" style={{ gridTemplateColumns: `repeat(${points.length}, minmax(0, 1fr))` }}>
        {points.map((point, index) => {
          const [light, deep] = SKY[index % SKY.length];

          return (
            <li key={point.key} className="min-w-0">
              <Link href={point.href} aria-label={`${point.label}: ${point.count} ${noun}, ${point.display}`} className="crm-lift flex flex-col items-center gap-2">
                <span className="max-w-full truncate text-[12.5px] font-semibold tabular-nums text-ovs-crm-text-primary">{point.display}</span>
                <span
                  className="flex w-full max-w-[84px] items-start justify-center rounded-[20px] pt-1.5"
                  style={{ height: 52 + Math.round((measure(point) / top) * 176), background: `linear-gradient(180deg, ${light}, ${deep})`, boxShadow: `0 18px 26px -18px ${deep}` }}
                >
                  <span className="grid h-8 min-w-8 place-items-center rounded-full bg-white px-1.5 text-[12.5px] font-bold tabular-nums text-ovs-crm-text-primary">{point.count}</span>
                </span>
                <span className="line-clamp-2 h-[30px] text-center text-[11.5px] leading-[15px] text-ovs-crm-text-secondary">{point.label}</span>
              </Link>
            </li>
          );
        })}
      </ul>

      <ul className="space-y-2.5 md:hidden">
        {points.map((point, index) => {
          const [light, deep] = SKY[index % SKY.length];

          return (
            <li key={point.key}>
              <Link href={point.href} className="block">
                <span className="mb-1 flex items-baseline justify-between gap-3 text-[12.5px]">
                  <span className="min-w-0 truncate text-ovs-crm-text-secondary">{point.label}</span>
                  <span className="shrink-0 font-semibold tabular-nums text-ovs-crm-text-primary">{point.display}</span>
                </span>
                <span className="block h-7 overflow-hidden rounded-full bg-[#F0F1F8]">
                  <span
                    className="flex h-full min-w-[40px] items-center justify-end rounded-full pr-1"
                    style={{ width: `${(measure(point) / top) * 100}%`, background: `linear-gradient(90deg, ${light}, ${deep})` }}
                  >
                    <span className="grid h-5 min-w-5 place-items-center rounded-full bg-white px-1 text-[11px] font-bold tabular-nums text-ovs-crm-text-primary">{point.count}</span>
                  </span>
                </span>
              </Link>
            </li>
          );
        })}
      </ul>
    </>
  );
}

/* ──────────────────────────────────────────────────────────────────── gauge */

/** A half circle filled to a share, with the figure standing inside it. */
export function Gauge({ share, value, caption }: { share: number; value: string; caption?: string }) {
  const length = Math.PI * 90;
  const filled = Math.max(0, Math.min(1, share / 100)) * length;
  const id = `gauge-${React.useId().replace(/[^a-zA-Z0-9_-]/g, '')}`;

  return (
    <div className="relative mx-auto w-full max-w-[300px]">
      <svg viewBox="0 0 220 128" className="block w-full" role="img" aria-label={`${value}${caption ? `, ${caption}` : ''}`}>
        <defs>
          <linearGradient id={id} x1="0" y1="0" x2="1" y2="0">
            <stop stopColor="#2FC4A8" />
            <stop offset="1" stopColor="#4D6CFE" />
          </linearGradient>
        </defs>
        <path d="M20 112 A90 90 0 0 1 200 112" fill="none" stroke="#EDEFF7" strokeWidth="20" strokeLinecap="round" />
        {filled > 0 && <path d="M20 112 A90 90 0 0 1 200 112" fill="none" stroke={`url(#${id})`} strokeWidth="20" strokeLinecap="round" strokeDasharray={`${filled} ${length}`} />}
      </svg>
      <div className="absolute inset-x-0 bottom-0 text-center">
        <p className="text-[40px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary sm:text-[46px]">{value}</p>
        {caption && <p className="mt-1.5 text-[12px] text-ovs-crm-text-secondary">{caption}</p>}
      </div>
    </div>
  );
}

/* ─────────────────────────────────────────────────────────────────── blocks */

/* Navy, teal and slate steps; white text holds 5:1 or better on every stop (the amber tile was 4.0:1). */
const BLOCK: Array<[string, string]> = [
  ['#235496', '#12335F'],
  ['#0B6B76', '#0A5560'],
  ['#3A6BB0', '#1A437A'],
  ['#0C7A85', '#0A5560'],
  ['#475569', '#334155'],
  ['#2F6F9E', '#1A437A'],
];

export interface BlockItem {
  key: string;
  label: string;
  value: number;
  display: string;
  hint: string;
}

/*
 * Where each block sits from tablet up: the largest is a double-height slab, two
 * stack beside it, the rest fill rows of three. On a phone every block is the
 * same band, one to a row.
 */
const blockSpan = (index: number, count: number) => {
  if (count === 1) return 'md:col-span-6 md:row-span-2';

  if (count === 2) return 'md:col-span-3 md:row-span-2';
  if (index === 0) return 'md:col-span-3 md:row-span-2';
  if (index < 3) return 'md:col-span-3';

  const rest = count - 3;
  const place = index - 3;
  const lastRow = rest % 3;

  if (lastRow === 1 && place === rest - 1) return 'md:col-span-6';
  if (lastRow === 2 && place >= rest - 2) return 'md:col-span-3';

  return 'md:col-span-2';
};

/** Values as coloured blocks: the bigger the block, the bigger the share. */
export function Blocks({ items }: { items: BlockItem[] }) {
  const ordered = [...items].sort((a, b) => b.value - a.value);

  return (
    <ul className="grid auto-rows-[88px] grid-cols-1 gap-2.5 md:grid-cols-6">
      {ordered.map((item, index) => {
        const [light, deep] = BLOCK[index % BLOCK.length];

        return (
          <li
            key={item.key}
            title={`${item.label}: ${item.display} · ${item.hint}`}
            className={cn('flex min-w-0 flex-col justify-between gap-1 rounded-[20px] p-3 text-white sm:p-3.5', blockSpan(index, ordered.length))}
            style={{ background: `linear-gradient(145deg, ${light}, ${deep})` }}
          >
            <span className="line-clamp-2 text-[12px] font-semibold leading-[15px]">{item.label}</span>
            <span>
              {index === 0 && ordered.length > 1 && <span className="mb-1 hidden text-[11.5px] md:block">{item.hint}</span>}
              <span className={cn('block truncate font-light leading-none tracking-[-0.04em] tabular-nums text-[27px]', index === 0 && 'md:text-[52px]')}>
                {item.display}
              </span>
            </span>
          </li>
        );
      })}
    </ul>
  );
}

/* ─────────────────────────────────────────────────────────────────── podium */

export interface PodiumItem {
  key: React.Key;
  name: string;
  display: string;
  hint: string;
  href: string;
}

const initialsOf = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('');

const PLINTH = [
  /* White text on the top of each bar holds 5:1 or better (the pink and violet tops were 4.0 and 4.2). */
  { height: 'h-[176px] sm:h-[196px]', gradient: 'linear-gradient(180deg, #235496, #12335F)' },
  { height: 'h-[142px] sm:h-[156px]', gradient: 'linear-gradient(180deg, #0B6B76, #0A5560)' },
  { height: 'h-[122px] sm:h-[132px]', gradient: 'linear-gradient(180deg, #3A6BB0, #1A437A)' },
];

/** The three largest as a podium: second, first, third. */
export function Podium({ items }: { items: PodiumItem[] }) {
  const three = items.slice(0, 3);
  const order = three.length === 3 ? [1, 0, 2] : three.map((_, index) => index);

  return (
    <ol className="grid items-end gap-2 sm:gap-3" style={{ gridTemplateColumns: `repeat(${three.length}, minmax(0, 1fr))` }}>
      {order.map((rank) => {
        const item = three[rank];

        return (
          <li key={item.key} className="min-w-0 text-center">
            <Link href={item.href} className="crm-lift block" aria-label={`Number ${rank + 1}: ${item.name}, ${item.display}`}>
              <span
                aria-hidden="true"
                className="mx-auto grid h-12 w-12 place-items-center rounded-full border-4 border-white text-[14px] font-bold text-white shadow-[0_10px_20px_-10px_rgba(30,30,90,.6)] sm:h-14 sm:w-14"
                style={{ background: `linear-gradient(145deg, color-mix(in srgb, ${brandHue(avatarHexForName(item.name))} 56%, #08162B), color-mix(in srgb, ${brandHue(avatarHexForName(item.name))} 36%, #08162B))` }}
              >
                {initialsOf(item.name)}
              </span>
              <span className="my-2 line-clamp-2 block h-[32px] text-[12px] font-semibold leading-[16px] text-ovs-crm-text-primary">{item.name}</span>
              <span
                className={cn('flex flex-col items-center justify-between rounded-b-[14px] rounded-t-[22px] px-1 py-3 text-white', PLINTH[rank].height)}
                style={{ background: PLINTH[rank].gradient }}
              >
                <span className="block max-w-full">
                  <span className="block truncate text-[19px] font-light leading-none tracking-[-0.04em] tabular-nums sm:text-[28px]">{item.display}</span>
                  <span className="mt-1 block text-[11px] sm:text-[11.5px]">{item.hint}</span>
                </span>
                <span aria-hidden="true" className="text-[38px] font-light leading-none opacity-55">{rank + 1}</span>
              </span>
            </Link>
          </li>
        );
      })}
    </ol>
  );
}

/* ───────────────────────────────────────────────────────────────── day ring */

/** How long something has stood still, as a ring that fills with the days. */
export function DayRing({ days, longest, title, sub, href }: { days: number; longest: number; title: string; sub?: string; href: string }) {
  const share = Math.max(8, Math.min(100, (days / Math.max(longest, 1)) * 100));

  return (
    <Link
      href={href}
      aria-label={`${title}: ${days} days without movement`}
      className="crm-lift flex h-full min-w-0 flex-col items-center rounded-[20px] px-1.5 py-3 text-center"
      style={{ background: 'linear-gradient(180deg, #FFEFEB, #FFFBFA)' }}
    >
      <span className="grid h-[66px] w-[66px] place-items-center rounded-full sm:h-[74px] sm:w-[74px]" style={{ background: `conic-gradient(#E5484D ${share}%, #F6DCD6 0)` }}>
        <span className="grid h-[52px] w-[52px] place-items-center rounded-full bg-white text-[20px] font-light tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary sm:h-[60px] sm:w-[60px] sm:text-[23px]">
          {days}
        </span>
      </span>
      <span className="mt-2 line-clamp-2 h-[30px] text-[12px] font-semibold leading-[15px] text-ovs-crm-text-primary">{title}</span>
      {sub && <span className="mt-0.5 line-clamp-2 text-[11px] leading-[14px] text-ovs-crm-text-secondary">{sub}</span>}
    </Link>
  );
}
