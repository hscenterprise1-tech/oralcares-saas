import { useEffect, useId, useState, type CSSProperties, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import {
  AlertTriangle,
  BadgeCheck,
  Building2,
  CalendarCheck2,
  ChevronRight,
  Hourglass,
  KeyRound,
  Layers,
  PackageSearch,
  ReceiptText,
  RotateCcw,
  ShieldAlert,
  ShieldCheck,
  Stethoscope,
  Users,
  Wallet,
  type LucideIcon,
} from 'lucide-react';
import { firstNameOf, formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import type { BranchesSection, ClosuresSection, DoctorsSection, MoneyPeriod, MoneySection, PeopleSection, PracticeSection, StockSection, TrailSection, TrendDay } from './types';

/**
 * The Command Center's look: Apple's. A soft system canvas with blurred colour behind it, frosted widgets with
 * continuous corners, app-icon squircles, big tight numbers, inset grouped lists and a sliding segmented control,
 * in the system colours. Presentation only; every figure arrives ready from the server.
 */

export const COLOR = {
  // Each subject has its own bright colour, so a card is found by its colour before its title is read.
  blue: '#3B82F6',
  indigo: '#6366F1',
  purple: '#8B5CF6',
  pink: '#EC4899',
  red: '#F43F5E',
  orange: '#F59E0B',
  green: '#10B981',
  teal: '#0EA5A4',
  gray: '#64748B',
} as const;

/** A card washed in a subject's colour, fading to white, and that colour deepened for small text on it. */
const wash = (hue: Hue, strength = 13): CSSProperties => ({
  backgroundColor: '#FFFFFF',
  backgroundImage: `linear-gradient(100deg, color-mix(in srgb, ${COLOR[hue]} ${strength}%, #FFFFFF), color-mix(in srgb, ${COLOR[hue]} ${Math.round(strength / 5)}%, #FFFFFF) 90%)`,
});
const inkOf = (hue: Hue) => `color-mix(in srgb, ${COLOR[hue]} 55%, #10132B)`;

/** The deep gradients the large figures stand on. */
const POSTER = {
  red: ['#DC3A40', '#C02C78', '#842A98'],
  purple: ['#6750DC', '#4838C0', '#2A58C8'],
  orange: ['#C96A10', '#C84A28', '#A82E62'],
  teal: ['#0F7A76', '#1868A8', '#3C4EBC'],
  blue: ['#0B5C73', '#0B6B7A', '#0F8A83'],
  green: ['#157A4E', '#0F7A76', '#1868A8'],
} as const;
const posterStyle = (tone: keyof typeof POSTER): CSSProperties => ({
  background: `linear-gradient(150deg, ${POSTER[tone][0]}, ${POSTER[tone][1]} 62%, ${POSTER[tone][2]})`,
  boxShadow: `0 22px 38px -24px ${POSTER[tone][1]}`,
});

/** The ring and dot field a gradient card carries. */
function PosterArt() {
  return (
    <>
      <span aria-hidden="true" className="absolute -right-16 -top-16 -z-10 h-52 w-52 rounded-full border-[26px] border-white/[0.13]" />
      <span aria-hidden="true" className="absolute bottom-0 right-0 -z-10 h-3/4 w-3/4 opacity-50 [mask-image:linear-gradient(135deg,transparent_40%,#000)]" style={{ backgroundImage: 'radial-gradient(rgba(255,255,255,.55) 1.2px, transparent 1.5px)', backgroundSize: '13px 13px' }} />
    </>
  );
}

export type Hue = keyof typeof COLOR;

/** The page's older tone names, in the system colours. */
export const HUE_OF: Record<string, Hue> = { blue: 'blue', teal: 'teal', violet: 'purple', amber: 'orange', rose: 'red', mint: 'green', slate: 'gray' };

const WIDGET = 'rounded-[24px] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.04),0_10px_26px_-14px_rgba(16,24,40,0.16)]';
const PRESS = 'transition-[transform,background-color] duration-200 active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100';
const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0A84FF] focus-visible:ring-offset-2';
const INK = 'text-[#1C1C1E]';
const MUTED = 'text-[#6E6E73]';

function rise(order = 0): { className: string; style: CSSProperties } {
  return {
    className: 'animate-in fade-in-0 slide-in-from-bottom-3 fill-mode-both duration-700 motion-reduce:animate-none',
    style: { animationDelay: `${order * 70}ms` },
  };
}

/** A link, or a plain anchor for an on-page target. */
function Tap({ href, className, children, label }: { href: string; className?: string; children: ReactNode; label?: string }) {
  return href.startsWith('#') ? (
    <a href={href} aria-label={label} className={className}>
      {children}
    </a>
  ) : (
    <Link href={href} aria-label={label} className={className}>
      {children}
    </Link>
  );
}

/* ----------------------------------------------------------------- canvas */

/** The page ground: one soft, nearly white wash of blue, violet and teal. */
export function Canvas({ children }: { children: ReactNode }) {
  return <div className="relative min-w-0">{children}</div>;
}

/** The large title: date in small grey capitals, the greeting big and tight, and one line beneath. */
export function LargeTitle({ name, clinicName, waiting }: { name: string | null; clinicName: string | null; waiting: number | null }) {
  const [now, setNow] = useState(() => new Date());
  useEffect(() => {
    const timer = window.setInterval(() => setNow(new Date()), 60_000);

    return () => window.clearInterval(timer);
  }, []);
  const hour = now.getHours();
  const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
  const date = now.toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' });

  return (
    <header className={cn('crm-hero rounded-[22px] px-4 py-3.5 sm:px-6 sm:py-4', rise(0).className)}>
      <div className="[text-shadow:0_1px_10px_rgba(25,12,60,.3)]">
        <p className="inline-block rounded-full bg-black/20 px-3 py-1.5 text-[11.5px] font-semibold backdrop-blur [text-shadow:none]">{date}</p>
        <h1 className="mt-2 break-words text-[22px] font-light leading-[1.15] tracking-[-0.04em] sm:text-[28px] xl:text-[34px]">
          {greeting}, {firstNameOf(name) || 'there'}
        </h1>
        <p className="mt-1 text-[13.5px] leading-relaxed">
          {clinicName}
          {waiting !== null && (
            <>
              {' · '}
              {waiting > 0 ? (
                <a href="#attention-title" className="font-semibold underline underline-offset-4">
                  {waiting} {waiting === 1 ? 'thing needs' : 'things need'} your attention today
                </a>
              ) : (
                'Nothing is waiting on you right now.'
              )}
            </>
          )}
        </p>
      </div>
    </header>
  );
}

/* --------------------------------------------------------------- primitives */

/** An app icon: a squircle in a gradient of its colour with a white line glyph. */
export function AppIcon({ icon: Icon, hue, size = 32 }: { icon: LucideIcon; hue: Hue; size?: 28 | 32 | 40 }) {
  const base = COLOR[hue];

  return (
    <span
      aria-hidden="true"
      className="grid shrink-0 place-items-center text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.35),0_4px_10px_-4px_var(--c)]"
      style={{ width: size, height: size, borderRadius: size * 0.3, background: `linear-gradient(160deg, color-mix(in srgb, ${base} 72%, white), ${base})`, ['--c' as string]: base }}
    >
      <Icon strokeWidth={2} style={{ width: size * 0.55, height: size * 0.55 }} />
    </span>
  );
}

/** A widget: an icon and a small grey caption on top, the content below. */
export function Widget({
  id,
  title,
  icon,
  hue = 'blue',
  aside,
  order = 0,
  className,
  children,
}: {
  id?: string;
  title: string;
  icon?: LucideIcon;
  hue?: Hue;
  aside?: ReactNode;
  order?: number;
  className?: string;
  children: ReactNode;
}) {
  return (
    <section aria-labelledby={id ? `${id}-title` : undefined} className={cn('flex h-full min-w-0 flex-col p-5', WIDGET, rise(order).className, className)} style={rise(order).style}>
      <header className="mb-4 flex min-h-8 items-center justify-between gap-3">
        <div className="flex min-w-0 items-center gap-2.5">
          {icon && <AppIcon icon={icon} hue={hue} size={28} />}
          <h2 id={id ? `${id}-title` : undefined} className="truncate text-[17px] font-semibold tracking-[-0.02em] text-[#10132B]">
            {title}
          </h2>
        </div>
        {aside}
      </header>
      {/* Cards in a row share one height; the content gets all of it, so a shorter list spreads out instead of leaving a blank foot. */}
      <div className="flex flex-1 flex-col">{children}</div>
    </section>
  );
}

export function FailedWidget({ title, onRetry }: { title: string; onRetry: () => void }) {
  return (
    <Widget title={title} icon={AlertTriangle} hue="orange">
      <div className="flex items-center justify-between gap-3">
        <p className={cn('text-[14px]', MUTED)}>This part did not load.</p>
        <button type="button" onClick={onRetry} className={cn('rounded-full bg-[#0A84FF] px-4 py-1.5 text-[13px] font-semibold text-white', PRESS, FOCUS)}>
          Retry
        </button>
      </div>
    </Widget>
  );
}

/** A sliding segmented control, the system one. */
export function Segmented<T extends string>({ value, options, onChange, label }: { value: T; options: { value: T; label: string }[]; onChange: (value: T) => void; label: string }) {
  const index = Math.max(0, options.findIndex((option) => option.value === value));

  return (
    <div role="group" aria-label={label} className="relative inline-grid rounded-[11px] bg-black/[0.06] p-[3px]" style={{ gridTemplateColumns: `repeat(${options.length}, minmax(0, 1fr))` }}>
      <span
        aria-hidden="true"
        className="absolute inset-y-[3px] left-[3px] rounded-[8px] bg-white shadow-[0_1px_1px_rgba(0,0,0,0.06),0_3px_8px_rgba(0,0,0,0.12)] transition-transform duration-300 ease-out motion-reduce:transition-none"
        style={{ width: `calc((100% - 6px) / ${options.length})`, transform: `translateX(${index * 100}%)` }}
      />
      {options.map((option) => (
        <button key={option.value} type="button" aria-pressed={option.value === value} onClick={() => onChange(option.value)} className={cn('relative z-10 min-h-8 rounded-[8px] px-4 text-[13px] font-semibold', FOCUS, option.value === value ? INK : MUTED)}>
          {option.label}
        </button>
      ))}
    </div>
  );
}

/** A pill: the figure's movement against the period before. */
export function DeltaPill({ text, onDark = false }: { text: string | null; onDark?: boolean }) {
  if (!text) {
    return null;
  }
  const up = text.startsWith('▲');
  const down = text.startsWith('▼');

  return (
    <span
      className={cn(
        'inline-flex shrink-0 items-center whitespace-nowrap rounded-full px-2 py-1 text-[11px] font-semibold sm:px-2.5 sm:text-[12px]',
        onDark ? 'bg-white/20 text-white backdrop-blur' : up ? 'bg-[#30D158]/15 text-[#248A3D]' : down ? 'bg-[#FF453A]/12 text-[#D70015]' : 'bg-black/5 text-[#6E6E73]',
      )}
    >
      {text}
    </span>
  );
}

/* -------------------------------------------------------------------- money */

function smooth(points: [number, number][]): string {
  if (points.length < 2) {
    return '';
  }

  return points.reduce((d, [x, y], i) => {
    if (i === 0) {
      return `M${x},${y}`;
    }
    const [px, py] = points[i - 1];
    const mid = (px + x) / 2;

    return `${d} C${mid},${py} ${mid},${y} ${x},${y}`;
  }, '');
}

/** A soft line with a fade beneath it, for the hero. */
function Sparkline({ values }: { values: number[] }) {
  const id = useId().replace(/:/g, '');
  const w = 360;
  const h = 96;
  const max = Math.max(1, ...values);
  const points = values.map((v, i): [number, number] => [(i / Math.max(1, values.length - 1)) * w, h - 8 - (v / max) * (h - 22)]);
  const line = smooth(points);

  return (
    <svg viewBox={`0 0 ${w} ${h}`} preserveAspectRatio="none" className="h-24 w-full" aria-hidden="true">
      <defs>
        <linearGradient id={`${id}-f`} x1="0" x2="0" y1="0" y2="1">
          <stop offset="0" stopColor="#fff" stopOpacity="0.38" />
          <stop offset="1" stopColor="#fff" stopOpacity="0" />
        </linearGradient>
      </defs>
      {line && <path d={`${line} L${w},${h} L0,${h} Z`} fill={`url(#${id}-f)`} />}
      {line && <path d={line} fill="none" stroke="#fff" strokeWidth="3" strokeLinecap="round" vectorEffect="non-scaling-stroke" />}
    </svg>
  );
}

/** What came in: one big figure on a deep gradient, with its movement and the recent line. */
export function HeroCollected({ money, period, delta, label, href }: { money: MoneySection; period: 'today' | 'month'; delta: string | null; label: string; href: string | null | undefined }) {
  const p = money[period];
  const days = period === 'today' ? money.trend.slice(-14) : money.trend;
  const body = (
    <>
      <PosterArt />
      <span className="relative flex flex-wrap items-center justify-between gap-2">
        <span className="flex items-center gap-2.5">
          <span aria-hidden="true" className="grid h-8 w-8 place-items-center rounded-[10px] bg-white/20 backdrop-blur">
            <Wallet className="h-[17px] w-[17px]" strokeWidth={2} />
          </span>
          <span className="text-[13px] font-semibold uppercase tracking-[0.06em] text-white/85">Collected · {label}</span>
        </span>
        <DeltaPill text={delta} onDark />
      </span>
      <span className="relative mt-5 block text-[40px] font-light leading-none tracking-[-0.05em] tabular-nums [text-shadow:0_4px_18px_rgba(30,10,60,.28)] sm:text-[52px] xl:text-[64px]">{formatMoney(p.collected.value, money.currency)}</span>
      <span className="relative mt-2 block text-[14px] text-white/80">
        {formatMoney(p.billed.value, money.currency)} billed
        {p.net_collected.value !== p.collected.value ? ` · ${formatMoney(p.net_collected.value, money.currency)} after refunds` : ''}
      </span>
      <span className="relative -mx-4 mt-auto block pt-4 [&_svg]:h-20 sm:-mx-6 sm:pt-6 sm:[&_svg]:h-24">
        <Sparkline values={days.map((day) => day.collected)} />
      </span>
    </>
  );
  const cls = cn('relative isolate flex h-full min-h-[240px] min-w-0 flex-col overflow-hidden rounded-[26px] p-4 !pb-0 sm:min-h-[280px] sm:rounded-[32px] sm:p-6 xl:min-h-[300px] text-white shadow-[0_28px_50px_-24px_rgba(63,60,200,0.65)]', rise(1).className);
  const style: CSSProperties = { ...rise(1).style, ...posterStyle('blue') };

  return href ? (
    <Link href={href} aria-label={`Collected ${label.toLowerCase()}: ${formatMoney(p.collected.value, money.currency)}. Open the list`} className={cn(cls, PRESS, FOCUS)} style={style}>
      {body}
    </Link>
  ) : (
    <div className={cls} style={style}>
      {body}
    </div>
  );
}

/** A small money widget: icon, caption, the figure, one line under it. */
export function Figure({ icon, hue, label, value, note, delta, href, order, aside }: { icon: LucideIcon; hue: Hue; label: string; value: string; note?: ReactNode; delta?: string | null; href?: string | null; order: number; aside?: ReactNode }) {
  const body = (
    <>
      <span className="flex items-center justify-between gap-2">
        <span className="flex min-w-0 items-center gap-1.5 sm:gap-2">
          <AppIcon icon={icon} hue={hue} size={28} />
          <span className="truncate text-[12px] font-semibold sm:text-[13px]" style={{ color: inkOf(hue) }}>{label}</span>
        </span>
        {href && <ChevronRight className="h-4 w-4 shrink-0 text-[#C7C7CC]" aria-hidden="true" />}
      </span>
      <span className={cn('mt-4 block break-words text-[26px] font-light leading-none tracking-[-0.04em] tabular-nums sm:text-[32px] xl:text-[36px]', INK)}>{value}</span>
      <span className="mt-2 flex min-h-5 flex-wrap items-center gap-x-2 gap-y-1 text-[12.5px] text-[#6E6E73]">
        {delta && <DeltaPill text={delta} />}
        {note && <span>{note}</span>}
      </span>
      {aside}
    </>
  );
  const cls = cn('flex min-w-0 flex-col p-4 sm:p-5', WIDGET, rise(order).className);

  return href ? (
    <Link href={href} className={cn(cls, PRESS, FOCUS)} style={{ ...rise(order).style, ...wash(hue) }}>
      {body}
    </Link>
  ) : (
    <div className={cls} style={{ ...rise(order).style, ...wash(hue) }}>
      {body}
    </div>
  );
}

/** The share of what was billed that has come in, as one thick ring. */
export function ShareRing({ period, order }: { period: MoneyPeriod; order: number }) {
  const id = useId().replace(/:/g, '');
  const rate = period.billed.value > 0 ? Math.min(100, Math.round((period.collected.value / period.billed.value) * 100)) : null;
  const r = 38;
  const circumference = 2 * Math.PI * r;

  return (
    <div className={cn('flex min-w-0 flex-col p-4 sm:p-5', WIDGET, rise(order).className)} style={{ ...rise(order).style, ...wash('green') }}>
      <span className="flex items-center gap-2">
        <AppIcon icon={BadgeCheck} hue="green" size={28} />
        <span className="truncate text-[10.5px] font-semibold uppercase tracking-[0.02em] text-[#6E6E73] sm:text-[12.5px] sm:tracking-[0.05em]"><span className="sm:hidden">Share</span><span className="hidden sm:inline">Collected share</span></span>
      </span>
      <span className="relative mx-auto mt-3 grid h-[104px] w-[104px] place-items-center">
        <svg viewBox="0 0 100 100" className="absolute inset-0 -rotate-90" aria-hidden="true">
          <defs>
            <linearGradient id={id} x1="0" x2="1" y1="0" y2="1">
              <stop offset="0" stopColor="#30D158" />
              <stop offset="1" stopColor="#40C8E0" />
            </linearGradient>
          </defs>
          <circle cx="50" cy="50" r={r} fill="none" stroke="rgba(0,0,0,0.06)" strokeWidth="11" />
          {rate !== null && <circle cx="50" cy="50" r={r} fill="none" stroke={`url(#${id})`} strokeWidth="11" strokeLinecap="round" strokeDasharray={`${(rate / 100) * circumference} ${circumference}`} className="transition-[stroke-dasharray] duration-700" />}
        </svg>
        <span className={cn('text-[24px] font-bold tracking-[-0.03em] tabular-nums', INK)}>{rate === null ? '—' : `${rate}%`}</span>
      </span>
      <span className="mt-2 text-center text-[12.5px] text-[#6E6E73]">{rate === null ? 'Nothing billed yet' : 'of billed has come in'}</span>
    </div>
  );
}

export function RefundsWidget({ period, currency, label, order }: { period: MoneyPeriod; currency: string; label: string; order: number }) {
  return (
    <Figure
      icon={RotateCcw}
      hue="pink"
      label="Refunds"
      value={formatMoney(period.refunded.value + period.adjusted.value, currency)}
      note={`${formatMoney(period.refunded.value, currency)} refunded · ${formatMoney(period.adjusted.value, currency)} adjusted · ${label.toLowerCase()}`}
      href={period.refunded.href ?? null}
      order={order}
    />
  );
}

export function BilledWidget({ money, period, delta, bills, order }: { money: MoneySection; period: 'today' | 'month'; delta: string | null; bills: number | null; order: number }) {
  const p = money[period];

  return (
    <Figure
      icon={ReceiptText}
      hue="blue"
      label="Billed"
      value={formatMoney(p.billed.value, money.currency)}
      delta={delta}
      note={bills !== null ? `${formatNumber(bills)} ${bills === 1 ? 'bill' : 'bills'}` : 'Bills issued'}
      href={p.billed.href}
      order={order}
    />
  );
}

export function OutstandingWidget({ money, order }: { money: MoneySection; order: number }) {
  return <Figure icon={Hourglass} hue="orange" label="Outstanding" value={formatMoney(money.outstanding.value, money.currency)} note="Still due on open bills" href={money.outstanding.href} order={order} />;
}

/* -------------------------------------------------------------------- trend */

function compact(value: number, currency: string): string {
  if (value >= 10_000_000) {
    return `${(value / 10_000_000).toFixed(1)}Cr`;
  }
  if (value >= 100_000) {
    return `${(value / 100_000).toFixed(1)}L`;
  }
  if (value >= 1000) {
    return `${(value / 1000).toFixed(value >= 10_000 ? 0 : 1)}K`;
  }

  return formatMoney(value, currency);
}

/** Billed and collected, day by day, as rounded bars. */
export function TrendBars({ money }: { money: MoneySection }) {
  const [range, setRange] = useState<7 | 30>(7);
  const days: TrendDay[] = money.trend.slice(-range);
  const max = Math.max(1, ...days.flatMap((day) => [day.billed, day.collected]));
  const billed = days.reduce((sum, day) => sum + day.billed, 0);
  const collected = days.reduce((sum, day) => sum + day.collected, 0);
  const label = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
  // Over a week there is room to write each amount on its bar; over a month the bars show the shape and hovering tells.
  const bar = (value: number, from: string, to: string, ink: string) => (
    <span className="flex h-full flex-1 flex-col items-center justify-end gap-1" style={{ maxWidth: range === 7 ? 44 : 14 }}>
      {range === 7 && value > 0 && (
        <span className="hidden whitespace-nowrap text-[11.5px] font-bold tabular-nums sm:block" style={{ color: ink }}>
          {compact(value, money.currency)}
        </span>
      )}
      <span className="w-full max-w-[18px] rounded-full" style={{ height: value > 0 ? `${Math.max(3, (value / max) * 82)}%` : '4px', background: value > 0 ? `linear-gradient(to top, ${from}, ${to})` : 'rgba(0,0,0,0.08)' }} />
    </span>
  );

  return (
    <div>
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="flex gap-7">
          <div>
            <p className="flex items-center gap-1.5 text-[12.5px] font-medium text-[#6E6E73]">
              <span className="h-2.5 w-2.5 rounded-full bg-[#3B82F6]" /> Bills made
            </p>
            <p className={cn('text-[24px] font-bold tracking-[-0.03em] tabular-nums', INK)}>{formatMoney(billed, money.currency)}</p>
          </div>
          <div>
            <p className="flex items-center gap-1.5 text-[12.5px] font-medium text-[#6E6E73]">
              <span className="h-2.5 w-2.5 rounded-full bg-[#10B981]" /> Money received
            </p>
            <p className={cn('text-[24px] font-bold tracking-[-0.03em] tabular-nums', INK)}>{formatMoney(collected, money.currency)}</p>
          </div>
        </div>
        <Segmented
          label="Days shown"
          value={String(range) as '7' | '30'}
          onChange={(value) => setRange(Number(value) as 7 | 30)}
          options={[
            { value: '7', label: '7 days' },
            { value: '30', label: '30 days' },
          ]}
        />
      </div>
      <div className="relative mt-5">
        <div className="flex h-52 items-end gap-1 border-b border-black/[0.08] sm:gap-1.5" role="img" aria-label={`Billed ${formatMoney(billed, money.currency)} and collected ${formatMoney(collected, money.currency)} over ${range} days`}>
          {days.map((day) => (
            <div key={day.date} title={`${label(day.date)} · billed ${formatMoney(day.billed, money.currency)} · collected ${formatMoney(day.collected, money.currency)}`} className="flex h-full flex-1 items-end justify-center gap-[3px]">
              {bar(day.billed, '#3B82F6', '#93C5FD', '#1D4ED8')}
              {bar(day.collected, '#10B981', '#6EE7B7', '#047857')}
            </div>
          ))}
        </div>
        <div className="mt-2 flex gap-1 text-[11px] text-[#8E8E93] sm:gap-1.5" aria-hidden="true">
          {days.map((day, index) => (
            <span key={day.date} className="min-w-0 flex-1 text-center">
              {range === 7 || index % 5 === 0 ? label(day.date).replace(' ', ' ') : ''}
            </span>
          ))}
        </div>
      </div>
    </div>
  );
}

const DOT = [COLOR.blue, COLOR.green, COLOR.purple, COLOR.orange, COLOR.teal, COLOR.pink];

/** What was collected, by how it was paid. */
export function MethodsList({ period, currency }: { period: MoneyPeriod; currency: string }) {
  const total = Math.max(1, period.methods.reduce((sum, method) => sum + method.amount, 0));
  if (period.methods.length === 0) {
    return <p className={cn('text-[14px]', MUTED)}>No payments received in this period.</p>;
  }

  return (
    <ul className="space-y-3.5">
      {period.methods.map((method, index) => {
        const colour = DOT[index % DOT.length];
        const body = (
          <>
            <span className="flex items-baseline justify-between gap-3 text-[14px]">
              <span className={cn('flex min-w-0 items-center gap-2 font-medium', INK)}>
                <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: colour }} />
                <span className="truncate">{method.label}</span>
              </span>
              <span className={cn('shrink-0 font-semibold tabular-nums', INK)}>{formatMoney(method.amount, currency)}</span>
            </span>
            <span className="mt-1.5 block h-2 overflow-hidden rounded-full bg-black/[0.06]">
              <span className="block h-full rounded-full" style={{ width: `${Math.max(3, (method.amount / total) * 100)}%`, background: colour }} />
            </span>
          </>
        );

        return <li key={method.key}>{method.href ? <Tap href={method.href} className={cn('block', FOCUS)}>{body}</Tap> : body}</li>;
      })}
    </ul>
  );
}

/* ------------------------------------------------------------- needs you */

export interface NeedItem {
  id: string;
  hue: Hue;
  icon: LucideIcon;
  primary: string;
  secondary: string | null;
  count?: number;
  href: string | null;
}

/** What waits on the owner, as notification rows with a red badge. */
export function NeedsYou({ items }: { items: NeedItem[] }) {
  if (items.length === 0) {
    return (
      <div className={cn('flex items-center gap-3 px-5 py-4', WIDGET, rise(1).className)}>
        <AppIcon icon={BadgeCheck} hue="green" size={32} />
        <p className={cn('text-[15px] font-semibold', INK)}>All clear</p>
        <p className={cn('text-[14px]', MUTED)}>Nothing is waiting on you today.</p>
      </div>
    );
  }

  return (
    <section aria-labelledby="attention-title" className={rise(1).className}>
      <h2 id="attention-title" className="mb-2.5 text-[20px] font-light tracking-[-0.03em] text-[#10132B]">
        <span className="font-semibold">Needs you</span> today
      </h2>
      <ul className="grid auto-rows-fr grid-cols-2 gap-2.5 md:grid-cols-3 md:gap-3 xl:grid-cols-[repeat(auto-fit,minmax(220px,1fr))] [&>li:last-child:nth-child(odd)]:col-span-2 md:[&>li:last-child:nth-child(odd)]:col-span-1">
        {items.map((item, index) => {
          const tones = ['red', 'purple', 'orange', 'teal', 'blue', 'green'] as const;
          const inner = (
            <>
              <PosterArt />
              <span className="flex items-start justify-between gap-2">
                <span className="min-w-0 rounded-[12px] bg-black/20 px-2 py-1 text-[11px] font-semibold leading-[14px] backdrop-blur sm:px-3 sm:py-1.5 sm:text-[11.5px]">{item.primary}</span>
                <span aria-hidden="true" className="hidden h-9 w-9 shrink-0 place-items-center rounded-full bg-white text-[#10132B] sm:grid">
                  <item.icon className="h-4 w-4" />
                </span>
              </span>
              <span className="block text-[30px] font-light leading-[0.95] sm:text-[38px] tracking-[-0.05em] tabular-nums [text-shadow:0_4px_18px_rgba(30,10,60,.28)]">{item.count !== undefined ? formatNumber(item.count) : '!'}</span>
              <span className="line-clamp-2 min-h-[32px] text-[11.5px] font-semibold leading-[16px] sm:min-h-[36px] sm:text-[13px] sm:leading-[18px] [text-shadow:0_1px_8px_rgba(30,10,60,.35)]">{item.secondary}</span>
            </>
          );
          const cls = 'relative isolate flex h-full min-h-[132px] min-w-0 flex-col justify-between gap-2 overflow-hidden rounded-[22px] p-3 text-white sm:min-h-[148px] sm:gap-3 sm:rounded-[28px] sm:p-[18px]';
          const style = posterStyle(tones[index % tones.length]);

          return (
            <li key={item.id} className="flex min-w-0 [&>*]:w-full">
              {item.href ? (
                <Tap href={item.href} className={cn(cls, PRESS, FOCUS)}>
                  <span className="absolute inset-0 -z-20" style={style} />
                  {inner}
                </Tap>
              ) : (
                <div className={cls} style={style}>
                  {inner}
                </div>
              )}
            </li>
          );
        })}
      </ul>
    </section>
  );
}

/* ------------------------------------------------------------------ the day */

const DAY_LOOK: Record<string, { hue: Hue; icon: LucideIcon }> = {
  patients_today: { hue: 'blue', icon: Users },
  appointments_today: { hue: 'indigo', icon: CalendarCheck2 },
  waiting_now: { hue: 'orange', icon: Hourglass },
  with_doctor_now: { hue: 'purple', icon: Stethoscope },
};

/** Today's counts at the clinic, as home-screen tiles. */
export function DayTiles({ figures }: { figures: { key: string; label: string; value: number; href: string | null }[] }) {
  return (
    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4">
      {figures.map((figure) => {
        const look = DAY_LOOK[figure.key] ?? { hue: 'gray' as Hue, icon: Users };
        const inner = (
          <>
            <AppIcon icon={look.icon} hue={look.hue} size={32} />
            <span className={cn('mt-3 block text-[32px] font-light leading-none tracking-[-0.035em] tabular-nums', INK)}>{formatNumber(figure.value)}</span>
            <span className="mt-1 block truncate text-[13px] font-medium text-[#6E6E73]">{figure.label}</span>
          </>
        );
        const cls = 'block h-full rounded-[18px] p-4';

        return (
          <li key={figure.key} className="rounded-[18px]" style={wash(look.hue)}>
            {figure.href ? <Tap href={figure.href} className={cn(cls, PRESS, FOCUS)}>{inner}</Tap> : <div className={cls}>{inner}</div>}
          </li>
        );
      })}
    </ul>
  );
}

/** Each branch's day on one scale per measure, as capsules. */
export function BranchRows({ branches }: { branches: BranchesSection }) {
  const measures = branches.rows[0]?.values.map((value) => value.label) ?? [];
  const max = (label: string) => Math.max(1, ...branches.rows.map((row) => row.values.find((value) => value.label === label)?.value ?? 0));
  const hues = [COLOR.blue, COLOR.green, COLOR.purple];

  return (
    <ul className="space-y-5">
      {branches.rows.map((row) => (
        <li key={row.id}>
          <p className={cn('flex items-center gap-2 text-[15px] font-semibold', INK)}>
            <Building2 className="h-4 w-4 text-[#8E8E93]" aria-hidden="true" />
            {row.label}
          </p>
          <div className="mt-2.5 space-y-2">
            {measures.map((label, index) => {
              const cell = row.values.find((value) => value.label === label);
              const value = cell?.value ?? 0;

              return (
                <div key={label} className="flex items-center gap-3">
                  <span className="w-[84px] shrink-0 text-[12.5px] text-[#6E6E73]">{label}</span>
                  <span className="h-2.5 flex-1 overflow-hidden rounded-full bg-black/[0.06]">
                    <span className="block h-full rounded-full" style={{ width: `${value > 0 ? Math.max(3, (value / max(label)) * 100) : 0}%`, background: hues[index % hues.length] }} />
                  </span>
                  <span className={cn('w-[72px] shrink-0 text-right text-[13.5px] font-semibold tabular-nums', INK)}>{cell?.format === 'currency' ? formatMoney(value, branches.currency) : formatNumber(value)}</span>
                </div>
              );
            })}
          </div>
        </li>
      ))}
    </ul>
  );
}

/* ----------------------------------------------------------- the practice */

function Stat({ label, value, note, hue, href }: { label: string; value: string; note: string; hue: Hue; href: string | null }) {
  const inner = (
    <>
      <span className="flex-1">
        <span className="block text-[13px] font-medium text-[#6E6E73]">{label}</span>
        <span className="block text-[13px] text-[#8E8E93]">{note}</span>
      </span>
      <span className="text-[28px] font-bold tracking-[-0.03em] tabular-nums" style={{ color: COLOR[hue] }}>
        {value}
      </span>
      {href && <ChevronRight className="h-4 w-4 text-[#C7C7CC]" aria-hidden="true" />}
    </>
  );
  const cls = 'flex items-center gap-3 py-3';

  return href ? (
    <Tap href={href} className={cn(cls, FOCUS)}>
      {inner}
    </Tap>
  ) : (
    <div className={cls}>{inner}</div>
  );
}

export function PracticeList({ practice }: { practice: PracticeSection }) {
  const { new_patients: fresh, visits, follow_ups_overdue: overdue } = practice;
  const change = fresh.last_month > 0 ? Math.round(((fresh.this_month - fresh.last_month) / fresh.last_month) * 100) : null;

  return (
    <div className="-my-1 divide-y divide-black/[0.06]">
      <Stat label="New patients" value={formatNumber(fresh.this_month)} note={change === null ? 'This month' : `${change >= 0 ? '+' : ''}${change}% vs same days last month`} hue="blue" href={fresh.href} />
      <Stat
        label="Visits kept"
        value={formatNumber(visits.kept)}
        note={visits.missed > 0 || visits.cancelled > 0 ? `${visits.missed} missed${visits.missed_rate !== null ? ` (${visits.missed_rate}%)` : ''} · ${visits.cancelled} cancelled` : 'None missed'}
        hue="green"
        href={visits.href}
      />
      <Stat label="Overdue follow-ups" value={formatNumber(overdue.value)} note={overdue.value > 0 ? 'Waiting to hear from you' : 'All caught up'} hue={overdue.value > 0 ? 'red' : 'green'} href={overdue.href} />
    </div>
  );
}

export function DoctorRows({ doctors }: { doctors: DoctorsSection }) {
  const max = Math.max(1, ...doctors.rows.map((row) => row.visits));
  const hues: Hue[] = ['blue', 'purple', 'green', 'orange', 'teal', 'pink'];

  return (
    <ul className="space-y-4">
      {doctors.rows.map((row, index) => (
        <li key={row.id} className="flex items-center gap-3">
          <span aria-hidden="true" className="grid h-10 w-10 shrink-0 place-items-center rounded-full text-[15px] font-semibold text-white" style={{ background: `linear-gradient(160deg, color-mix(in srgb, ${COLOR[hues[index % hues.length]]} 70%, white), ${COLOR[hues[index % hues.length]]})` }}>
            {row.name.replace(/^dr\.?\s*/i, '').charAt(0).toUpperCase()}
          </span>
          <span className="min-w-0 flex-1">
            <span className="flex items-baseline justify-between gap-2">
              <span className={cn('truncate text-[15px] font-semibold', INK)}>{row.name}</span>
              <span className="shrink-0 text-[13px] font-semibold tabular-nums text-[#6E6E73]">{formatNumber(row.visits)} visits</span>
            </span>
            <span className="mt-1.5 block h-2 overflow-hidden rounded-full bg-black/[0.06]">
              <span className="block h-full rounded-full" style={{ width: `${(row.visits / max) * 100}%`, background: COLOR[hues[index % hues.length]] }} />
            </span>
          </span>
        </li>
      ))}
    </ul>
  );
}

export function StockList({ stock }: { stock: StockSection }) {
  const pills: { label: string; value: number; hue: Hue }[] = [
    { label: 'Out', value: stock.out, hue: 'red' },
    { label: 'Low', value: stock.low, hue: 'orange' },
    { label: 'Expiring', value: stock.expiring_soon, hue: 'purple' },
    { label: 'Expired', value: stock.expired, hue: 'gray' },
  ];

  return (
    <div>
      <ul className="grid grid-cols-4 gap-2">
        {pills.map((pill) => (
          <li key={pill.label} className="rounded-[16px] px-2 py-2.5 text-center" style={{ background: `color-mix(in srgb, ${COLOR[pill.hue]} 12%, white)` }}>
            <span className="block text-[22px] font-bold leading-none tabular-nums" style={{ color: COLOR[pill.hue] }}>
              {formatNumber(pill.value)}
            </span>
            <span className="mt-1 block text-[11.5px] font-medium text-[#6E6E73]">{pill.label}</span>
          </li>
        ))}
      </ul>
      {stock.attention.length > 0 && (
        <ul className="mt-3 divide-y divide-black/[0.06]">
          {stock.attention.map((row, index) => (
            <li key={`${row.name}-${index}`} className="flex items-center justify-between gap-3 py-2.5 text-[14px]">
              <span className={cn('min-w-0 truncate font-medium', INK)}>
                {row.name}
                {row.branch && <span className="ml-1.5 font-normal text-[#8E8E93]">· {row.branch}</span>}
              </span>
              <span className="shrink-0 font-semibold tabular-nums" style={{ color: row.status === 'out' || row.expired ? COLOR.red : COLOR.orange }}>
                {row.expired ? 'Expired' : row.status === 'out' ? 'Out' : row.status === 'low' ? `${formatNumber(row.on_hand)} ${row.unit} left` : 'Expiring'}
              </span>
            </li>
          ))}
        </ul>
      )}
      {stock.href && (
        <Tap href={stock.href} className={cn('mt-3 inline-flex items-center gap-1 text-[14px] font-medium text-[#0A84FF]', FOCUS)}>
          Open Stock <ChevronRight className="h-4 w-4" aria-hidden="true" />
        </Tap>
      )}
    </div>
  );
}

export function ClosureRows({ closures }: { closures: ClosuresSection }) {
  return (
    <div>
      <ul className="space-y-3">
        {closures.items.map((item) => {
          const date = new Date(`${item.date}T00:00:00`);

          return (
            <li key={item.date} className="flex items-center gap-3">
              <span aria-hidden="true" className="grid h-11 w-11 shrink-0 overflow-hidden rounded-[12px] bg-white text-center shadow-[0_1px_3px_rgba(0,0,0,0.14)]">
                <span className="block bg-[#FF453A] text-[9.5px] font-bold uppercase leading-[14px] tracking-wide text-white">{date.toLocaleDateString('en-IN', { month: 'short' })}</span>
                <span className={cn('block text-[18px] font-semibold leading-[24px]', INK)}>{date.getDate()}</span>
              </span>
              <span className="min-w-0 flex-1">
                <span className={cn('block truncate text-[15px] font-semibold', INK)}>{item.name}</span>
                <span className="block text-[13px] text-[#6E6E73]">{date.toLocaleDateString('en-IN', { weekday: 'long' })}</span>
              </span>
            </li>
          );
        })}
      </ul>
      {closures.href && (
        <Tap href={closures.href} className={cn('mt-3 inline-flex items-center gap-1 text-[14px] font-medium text-[#0A84FF]', FOCUS)}>
          Manage holidays <ChevronRight className="h-4 w-4" aria-hidden="true" />
        </Tap>
      )}
    </div>
  );
}

/** The sections with nothing to show, folded into one grouped list. */
export function QuietGroup({ lines }: { lines: { id: string; icon: LucideIcon; text: string; href?: string | null }[] }) {
  if (lines.length === 0) {
    return null;
  }

  return (
    <section aria-label="All quiet" className={cn('p-2', WIDGET, rise(2).className)}>
      <h2 className="px-3 pb-1 pt-3 text-[12.5px] font-semibold uppercase tracking-[0.06em] text-[#8E8E93]">All quiet</h2>
      <ul className="divide-y divide-black/[0.06]">
        {lines.map((line) => {
          const inner = (
            <>
              <AppIcon icon={line.icon} hue="gray" size={28} />
              <span className="min-w-0 flex-1 text-[14.5px] text-[#3A3A3C]">{line.text}</span>
              {line.href && <ChevronRight className="h-4 w-4 text-[#C7C7CC]" aria-hidden="true" />}
            </>
          );
          const cls = 'mx-1 flex min-h-12 items-center gap-3 px-2 py-2';

          return (
            <li key={line.id}>
              {line.href ? (
                <Tap href={line.href} className={cn(cls, FOCUS)}>
                  {inner}
                </Tap>
              ) : (
                <div className={cls}>{inner}</div>
              )}
            </li>
          );
        })}
      </ul>
    </section>
  );
}

/* ------------------------------------------------------ people, plan, trails */

function Meter({ label, used, allowed }: { label: string; used: number; allowed: number }) {
  const full = used >= allowed;
  const share = Math.min(100, (used / Math.max(1, allowed)) * 100);

  return (
    <li className="py-3">
      <span className="flex items-baseline justify-between text-[14px]">
        <span className={cn('font-medium', INK)}>{label}</span>
        <span className="font-semibold tabular-nums" style={{ color: full ? COLOR.red : '#6E6E73' }}>
          {formatNumber(used)} of {formatNumber(allowed)}
        </span>
      </span>
      <span className="mt-2 block h-2.5 overflow-hidden rounded-full bg-black/[0.06]">
        <span className="block h-full rounded-full" style={{ width: `${share}%`, background: full ? COLOR.red : used / allowed > 0.8 ? COLOR.orange : COLOR.blue }} />
      </span>
    </li>
  );
}

export function WorkforceBlock({ people }: { people: PeopleSection }) {
  const w = people.workforce;
  const stats: { label: string; value: number; hue: Hue; icon: LucideIcon }[] = [
    { label: 'Active staff', value: w.staff, hue: 'blue', icon: Users },
    { label: 'Practitioners', value: w.practitioners, hue: 'purple', icon: Stethoscope },
    { label: 'On leave today', value: people.on_leave_today, hue: 'orange', icon: CalendarCheck2 },
    { label: 'Without a login', value: people.without_login, hue: 'gray', icon: KeyRound },
  ];
  const limited = people.seats.filter((seat) => seat.allowed !== null);
  const unlimited = people.seats.filter((seat) => seat.allowed === null);

  return (
    <div>
      <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-2 xl:grid-cols-4">
        {stats.map((stat) => (
          <li key={stat.label} className="rounded-[18px] p-4" style={wash(stat.hue)}>
            <AppIcon icon={stat.icon} hue={stat.hue} size={28} />
            <span className={cn('mt-3 block text-[30px] font-light leading-none tracking-[-0.03em] tabular-nums', INK)}>{formatNumber(stat.value)}</span>
            <span className="mt-1 block text-[12.5px] font-medium text-[#6E6E73]">{stat.label}</span>
          </li>
        ))}
      </ul>
      {limited.length > 0 && <ul className="mt-3 divide-y divide-black/[0.06]">{limited.map((seat) => <Meter key={seat.key} label={seat.label} used={seat.used} allowed={seat.allowed as number} />)}</ul>}
      {unlimited.length > 0 && (
        <ul className="mt-3 flex flex-wrap gap-2">
          {unlimited.map((seat) => (
            <li key={seat.key} className="rounded-full bg-black/[0.05] px-3 py-1 text-[13px] text-[#3A3A3C]">
              {seat.label} <b className="font-semibold tabular-nums">{formatNumber(seat.used)}</b>
            </li>
          ))}
        </ul>
      )}
      <p className="mt-3 text-[12.5px] text-[#8E8E93]">
        Branch access: {formatNumber(w.all_branches)} with every branch, {formatNumber(w.some_branches)} with some
      </p>
    </div>
  );
}

const PLAN_STATE: Record<NonNullable<PeopleSection['subscription']>['state'], { label: string; hue: Hue }> = {
  active: { label: 'Active', hue: 'green' },
  trial: { label: 'Trial', hue: 'blue' },
  grace: { label: 'Grace period', hue: 'orange' },
  lapsed: { label: 'Lapsed', hue: 'red' },
  none: { label: 'Not recorded', hue: 'orange' },
};

export function PlanBlock({ people }: { people: PeopleSection }) {
  const subscription = people.subscription;
  const state = PLAN_STATE[subscription?.state ?? 'none'];
  const ends = subscription?.ends_on ? new Date(`${subscription.ends_on}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'long', year: 'numeric' }) : null;
  const until = subscription?.state === 'trial' ? 'Trial ends' : subscription?.state === 'grace' ? 'Grace ends' : 'Current term ends';

  return (
    <div className="space-y-4">
      <div className="rounded-[22px] p-4" style={{ background: `color-mix(in srgb, ${COLOR[state.hue]} 11%, white)` }}>
        <div className="flex items-center justify-between gap-3">
          <p className={cn('text-[17px] font-semibold tracking-[-0.01em]', INK)}>{subscription?.plan ?? 'No plan on record'}</p>
          <span className="rounded-full bg-white px-2.5 py-0.5 text-[12px] font-semibold shadow-sm" style={{ color: COLOR[state.hue] }}>
            {state.label}
          </span>
        </div>
        <p className="mt-1 text-[13px] text-[#6E6E73]">
          {subscription && subscription.state !== 'none'
            ? ends
              ? `${until} ${ends}${subscription.days_remaining !== null ? ` · ${subscription.days_remaining} days left` : ''}`
              : 'Open-ended term'
            : 'Seat limits cannot be checked until OralCares records your plan.'}
        </p>
      </div>
      <div>
        <p className="text-[12.5px] font-semibold text-[#8E8E93]">Specialties</p>
        <ul className="mt-2 flex flex-wrap gap-1.5">
          {people.specialties.length === 0 ? <li className="text-[13px] text-[#8E8E93]">None recorded</li> : people.specialties.map((item) => <li key={item.key} className="rounded-full bg-[#BF5AF2]/12 px-3 py-1 text-[13px] font-medium text-[#8944AB]">{item.label}</li>)}
        </ul>
      </div>
      <div>
        <p className="text-[12.5px] font-semibold text-[#8E8E93]">Modules on</p>
        <ul className="mt-2 flex flex-wrap gap-1.5">
          {people.modules.length === 0 ? <li className="text-[13px] text-[#8E8E93]">None</li> : people.modules.map((item) => <li key={item.key} className="rounded-full bg-[#40C8E0]/15 px-3 py-1 text-[13px] font-medium text-[#0E7C90]">{item.label}</li>)}
        </ul>
      </div>
    </div>
  );
}

const TRAIL_LOOK: Record<string, { icon: LucideIcon; hue: Hue }> = {
  billing: { icon: ReceiptText, hue: 'blue' },
  expense: { icon: Wallet, hue: 'purple' },
  payroll: { icon: Wallet, hue: 'indigo' },
  access: { icon: KeyRound, hue: 'teal' },
  deletion: { icon: Layers, hue: 'gray' },
  owner_mode: { icon: ShieldCheck, hue: 'teal' },
  auth: { icon: KeyRound, hue: 'gray' },
};

export function TrailList({ trail, empty, status, totalCountsRows = true }: { trail: TrailSection; empty: string; status?: { ok: boolean; text: string }; totalCountsRows?: boolean }) {
  const shown = trail.items.length;

  return (
    <div className="space-y-3">
      {status && (
        <p className={cn('flex items-center gap-2 rounded-[14px] px-3.5 py-2.5 text-[13.5px] font-semibold', status.ok ? 'bg-[#30D158]/12 text-[#248A3D]' : 'bg-[#FF453A]/10 text-[#D70015]')}>
          {status.ok ? <BadgeCheck className="h-4 w-4" aria-hidden="true" /> : <ShieldAlert className="h-4 w-4" aria-hidden="true" />}
          {status.text}
        </p>
      )}
      {shown === 0 ? (
        <p className="text-[14px] text-[#6E6E73]">{empty}</p>
      ) : (
        <ol className="divide-y divide-black/[0.06]">
          {trail.items.map((item) => {
            const look = item.status === 'alert' ? { icon: ShieldAlert, hue: 'red' as Hue } : (TRAIL_LOOK[item.kind ?? ''] ?? { icon: ReceiptText, hue: 'gray' as Hue });

            return (
              <li key={item.id} className="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
                <AppIcon icon={look.icon} hue={look.hue} size={32} />
                <span className="min-w-0 flex-1">
                  <span className={cn('block text-[14.5px] font-medium leading-5', item.status === 'alert' ? 'text-[#D70015]' : INK)}>{item.primary}</span>
                  <span className="mt-0.5 block text-[12.5px] text-[#8E8E93]">
                    {item.secondary && <span>{item.secondary} · </span>}
                    <time className="tabular-nums">{item.time}</time>
                  </span>
                </span>
              </li>
            );
          })}
        </ol>
      )}
      {totalCountsRows && trail.total > shown && shown > 0 && (
        <p className="text-[12.5px] text-[#8E8E93]">
          Latest {formatNumber(shown)} of {formatNumber(trail.total)}
        </p>
      )}
    </div>
  );
}

/** The owner's own queue, when they treat patients too. */
export function MineRow({ figures, href }: { figures: { key: string; label: string; value: number }[]; href: string | null }) {
  return (
    <div className="flex flex-wrap items-center gap-x-8 gap-y-3">
      {figures.map((figure) => (
        <p key={figure.key} className="text-[14px] text-[#6E6E73]">
          <b className={cn('mr-1.5 text-[26px] font-bold tracking-[-0.03em] tabular-nums', INK)}>{formatNumber(figure.value)}</b>
          {figure.label.toLowerCase()}
        </p>
      ))}
      {href && (
        <Tap href={href} className={cn('ml-auto inline-flex items-center gap-1 text-[14px] font-medium text-[#0A84FF]', FOCUS)}>
          Open Today <ChevronRight className="h-4 w-4" aria-hidden="true" />
        </Tap>
      )}
    </div>
  );
}

export { PackageSearch };

/** What was spent this month and what still waits on someone. */
export function SpendingList({ spending }: { spending: import('./types').SpendingSection }) {
  const c = spending.currency;
  const month = spending.month;

  return (
    <div className="-my-1 divide-y divide-black/[0.06]">
      {month && (
        <Stat label="Spent this month" value={formatMoney(month.spent, c)} note={`${formatMoney(month.paid, c)} paid`} hue="purple" href={month.href} />
      )}
      <Stat label="To decide" value={formatNumber(spending.to_decide.count)} note={spending.to_decide.count > 0 ? formatMoney(spending.to_decide.amount, c) : 'Nothing waiting'} hue={spending.to_decide.count > 0 ? 'orange' : 'green'} href={spending.to_decide.href} />
      <Stat label="To pay" value={formatNumber(spending.to_pay.count)} note={spending.to_pay.count > 0 ? formatMoney(spending.to_pay.amount, c) : 'Nothing waiting'} hue={spending.to_pay.count > 0 ? 'blue' : 'green'} href={spending.to_pay.href} />
    </div>
  );
}
