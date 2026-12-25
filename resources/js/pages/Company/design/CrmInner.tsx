import React from 'react';
import { Link } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Inbox, Info, OctagonAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { CrmOpenButton, tileStyle } from './CrmSurface';
import { brandHue } from './crmBrandHue';

/**
 * What goes inside a card.
 *
 * The Company calendar set the look: a line is a wash of its subject's colour
 * fading into white, led by a filled rounded square, with a small coloured
 * kicker over a firm title; figures are large and light; an empty space is
 * drawn, not apologised for. Pages compose their card contents from these so
 * the inside of every card matches the outside.
 */

/** The module's own first colour, for anything that does not name one. */
export const CRM_ACCENT = 'var(--crm-accent, #235496)';

export const washStyle = (hue: string = CRM_ACCENT, strength = 11): React.CSSProperties => {
  const tone = brandHue(hue);

  return {
    backgroundColor: '#FFFFFF',
    backgroundImage: `linear-gradient(100deg, color-mix(in srgb, ${tone} ${strength}%, #FFFFFF), color-mix(in srgb, ${tone} ${Math.round(strength / 5)}%, #FFFFFF) 90%)`,
  };
};

/** A subject's colour deepened until small text in it reads on its own wash. */
export const inkOf = (hue: string = CRM_ACCENT) => `color-mix(in srgb, ${brandHue(hue)} 46%, #08162B)`;

/* ───────────────────────────────────────────────────────────────────── tile */

const TILE = {
  xs: 'h-7 w-7 rounded-[9px] [&_svg]:h-3.5 [&_svg]:w-3.5',
  sm: 'h-8 w-8 rounded-[11px] [&_svg]:h-[15px] [&_svg]:w-[15px]',
  md: 'h-9 w-9 rounded-[12px] [&_svg]:h-4 [&_svg]:w-4',
  lg: 'h-11 w-11 rounded-[15px] [&_svg]:h-5 [&_svg]:w-5',
} as const;

/** The filled rounded square that says what a line is about. */
export function CrmTile({
  icon: Icon,
  hue = CRM_ACCENT,
  size = 'md',
  children,
  className,
}: {
  icon?: React.ElementType;
  hue?: string;
  size?: keyof typeof TILE;
  /** A date or a letter instead of an icon. */
  children?: React.ReactNode;
  className?: string;
}) {
  return (
    <span className={cn('grid shrink-0 place-items-center text-white', TILE[size], className)} style={tileStyle(hue)}>
      {Icon ? <Icon aria-hidden="true" /> : children}
    </span>
  );
}

/* ───────────────────────────────────────────────────────────────────── line */

export interface CrmItemProps {
  hue?: string;
  icon?: React.ElementType;
  /** Something other than an icon tile in front: a face, a picture, a date. */
  leading?: React.ReactNode;
  /** The small coloured line over the title: a kind, a time, a state. */
  kicker?: React.ReactNode;
  title: React.ReactNode;
  meta?: React.ReactNode;
  /** Pills under the text. */
  badges?: React.ReactNode;
  /** The figure this line is about, set large at its right. */
  value?: React.ReactNode;
  valueHint?: React.ReactNode;
  /** Buttons along the foot. */
  actions?: React.ReactNode;
  /** The page this line opens. */
  href?: string;
  /** Or something it opens where it stands. */
  onClick?: () => void;
  openLabel?: string;
  children?: React.ReactNode;
  as?: 'div' | 'li' | 'article';
  /** A tighter line, for a long list in a narrow card. */
  compact?: boolean;
  className?: string;
}

export function CrmItem({
  hue = CRM_ACCENT,
  icon,
  leading,
  kicker,
  title,
  meta,
  badges,
  value,
  valueHint,
  actions,
  href,
  onClick,
  openLabel,
  children,
  as: Element = 'div',
  compact = false,
  className,
}: CrmItemProps) {
  const label = openLabel ?? (typeof title === 'string' ? `Open ${title}` : 'Open');

  return (
    <Element className={cn('min-w-0', compact ? 'rounded-[14px] px-2.5 py-2' : 'rounded-[16px] p-3', (href || onClick) && 'crm-lift hover:shadow-ovs-crmCard', className)} style={washStyle(hue)}>
      <div className={cn('flex gap-2.5', compact ? 'items-center' : 'items-start')}>
        {leading ?? (icon && <CrmTile icon={icon} hue={hue} size={compact ? 'sm' : 'md'} />)}

        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-start justify-between gap-x-4 gap-y-1.5">
            <div className="min-w-0 flex-1 basis-[170px]">
              {kicker && (
                <p className="text-[10.5px] font-bold uppercase leading-[14px] tracking-[0.07em]" style={{ color: inkOf(hue) }}>
                  {kicker}
                </p>
              )}
              <div className="break-words text-[13px] font-semibold leading-[18px] text-ovs-crm-text-primary">
                {href ? <Link href={href} className="hover:underline">{title}</Link> : title}
              </div>
              {meta && <div className="break-words text-[12px] leading-[17px] text-ovs-crm-text-secondary">{meta}</div>}
            </div>

            {value !== undefined && value !== null && (
              /* Right-aligned beside the text, and still at the right edge when a narrow line drops it underneath. */
              <div className="ml-auto shrink-0 text-right">
                <p className="text-[19px] font-light leading-[22px] tracking-[-0.03em] tabular-nums text-ovs-crm-text-primary">{value}</p>
                {valueHint && <p className="text-[11px] leading-[14px] text-ovs-crm-text-secondary">{valueHint}</p>}
              </div>
            )}
          </div>

          {badges && <div className="mt-1.5 flex flex-wrap items-center gap-1.5">{badges}</div>}
          {children}
        </div>

        {href && <CrmOpenButton href={href} label={label} className="!h-7 !w-7" />}
        {! href && onClick && (
          <button
            type="button"
            onClick={onClick}
            aria-label={label}
            title={label}
            className="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-ovs-crm-ink text-white transition hover:scale-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30 focus-visible:ring-offset-2"
          >
            <ArrowGlyph />
          </button>
        )}
      </div>

      {actions && <div className="mt-2.5 flex flex-wrap items-center gap-1.5 sm:justify-end">{actions}</div>}
    </Element>
  );
}

function ArrowGlyph() {
  return (
    <svg viewBox="0 0 24 24" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M7 17 17 7M8 7h9v9" />
    </svg>
  );
}

/* ──────────────────────────────────────────────────────────────────── empty */

/** A place where nothing is yet: a stack of tiles on a dotted wash, and the way to fill it. */
export function CrmEmpty({
  icon = Inbox,
  title,
  description,
  action,
  hue = CRM_ACCENT,
  compact = false,
  className,
}: {
  icon?: React.ElementType;
  title: React.ReactNode;
  description?: React.ReactNode;
  action?: React.ReactNode;
  hue?: string;
  compact?: boolean;
  className?: string;
}) {
  return (
    <div
      className={cn('relative isolate flex flex-col items-center overflow-hidden rounded-[18px] text-center', compact ? 'px-4 py-4' : 'px-5 py-7', className)}
      style={{ backgroundImage: `linear-gradient(180deg, color-mix(in srgb, ${hue} 10%, #FFFFFF), color-mix(in srgb, ${hue} 2%, #FFFFFF))` }}
    >
      <span
        aria-hidden="true"
        className="pointer-events-none absolute inset-0 -z-10 [mask-image:radial-gradient(60%_70%_at_50%_30%,#000,transparent)]"
        style={{ backgroundImage: `radial-gradient(color-mix(in srgb, ${hue} 40%, transparent) 1.2px, transparent 1.4px)`, backgroundSize: '14px 14px' }}
      />

      <div className={cn('relative', compact ? 'mb-2 h-8 w-16' : 'mb-3 h-11 w-20')} aria-hidden="true">
        <span className={cn('absolute rotate-[-14deg] bg-white shadow-ovs-crmCard', compact ? 'left-1.5 top-1 h-6 w-6 rounded-[8px]' : 'left-1.5 top-1.5 h-8 w-8 rounded-[11px]')} />
        <span className={cn('absolute rotate-[14deg] bg-white shadow-ovs-crmCard', compact ? 'right-1.5 top-1 h-6 w-6 rounded-[8px]' : 'right-1.5 top-1.5 h-8 w-8 rounded-[11px]')} />
        <CrmTile icon={icon} hue={hue} size={compact ? 'sm' : 'lg'} className="absolute left-1/2 top-0 -translate-x-1/2" />
      </div>

      {/* An h2: an empty state follows the page's h1 or a section's h2, never skips a level to h3. */}
      <h2 className={cn('tracking-[-0.02em] text-ovs-crm-text-primary', compact ? 'text-[13.5px] font-semibold leading-[18px]' : 'text-[17px] font-medium leading-[22px]')}>
        {title}
      </h2>
      {description && <p className="mt-1 max-w-[52ch] text-[12.5px] leading-[17px] text-ovs-crm-text-secondary">{description}</p>}
      {action && <div className="mt-3 flex flex-wrap items-center justify-center gap-2">{action}</div>}
    </div>
  );
}

/* ─────────────────────────────────────────────────────────────────── notice */

const NOTICE: Record<'info' | 'good' | 'warn' | 'bad', { hue: string; icon: LucideIcon }> = {
  info: { hue: CRM_ACCENT, icon: Info },
  good: { hue: '#1F9D66', icon: CheckCircle2 },
  warn: { hue: '#E8912D', icon: AlertTriangle },
  bad: { hue: '#E5484D', icon: OctagonAlert },
};

/** Something a reader has to know before the rest of the page. */
export function CrmNotice({
  tone = 'info',
  icon,
  hue,
  leading,
  title,
  children,
  badges,
  actions,
  className,
}: {
  tone?: keyof typeof NOTICE;
  icon?: React.ElementType;
  hue?: string;
  leading?: React.ReactNode;
  title: React.ReactNode;
  children?: React.ReactNode;
  badges?: React.ReactNode;
  actions?: React.ReactNode;
  className?: string;
}) {
  const colour = hue ?? NOTICE[tone].hue;

  return (
    <div className={cn('flex flex-wrap items-center gap-x-3 gap-y-2.5 rounded-[18px] p-3.5', className)} style={washStyle(colour, 16)} role={tone === 'bad' ? 'alert' : undefined}>
      {leading ?? <CrmTile icon={icon ?? NOTICE[tone].icon} hue={colour} size="lg" />}

      <div className="min-w-0 flex-1 basis-[220px]">
        <div className="flex flex-wrap items-center gap-x-2.5 gap-y-1">
          <h2 className="break-words text-[14px] font-semibold leading-[19px] tracking-[-0.01em] text-ovs-crm-text-primary">{title}</h2>
          {badges}
        </div>
        {children && <div className="mt-0.5 text-[12px] leading-[17px] text-ovs-crm-text-secondary">{children}</div>}
      </div>

      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  );
}

/* ──────────────────────────────────────────────────────────────────── facts */

export interface CrmFact {
  label: React.ReactNode;
  value: React.ReactNode;
  hint?: React.ReactNode;
  hue?: string;
  icon?: React.ElementType;
  /** Spans the whole row: a long note or an address. */
  wide?: boolean;
}

const FACT_HUES = ['#235496', '#235496', '#0E8793', '#2FA96B', '#E0932E', '#0B6B76'];

/** Labelled values as a set of small washed tiles. A number is set large. */
export function CrmFacts({ items, className }: { items: CrmFact[]; className?: string }) {
  return (
    <dl className={cn('grid grid-cols-2 gap-2.5 lg:grid-cols-3', className)}>
      {items.map((item, index) => {
        const hue = item.hue ?? FACT_HUES[index % FACT_HUES.length];
        const figure = typeof item.value === 'number';

        return (
          <div key={index} className={cn('flex min-w-0 flex-col rounded-[14px] px-3 py-2.5', item.wide && 'col-span-full')} style={washStyle(hue)}>
            <div className="flex items-start justify-between gap-2">
              <dt className="min-w-0 text-[10.5px] font-bold uppercase leading-[14px] tracking-[0.07em]" style={{ color: inkOf(hue) }}>
                {item.label}
              </dt>
              {item.icon && <CrmTile icon={item.icon} hue={hue} size="xs" className="-mr-0.5" />}
            </div>
            <dd
              className={cn(
                'mt-1 break-words text-ovs-crm-text-primary',
                figure ? 'text-[23px] font-light leading-[28px] tracking-[-0.035em] tabular-nums' : 'text-[13px] font-semibold leading-[18px]'
              )}
            >
              {item.value ?? <span className="font-normal text-ovs-crm-text-muted">Not recorded</span>}
            </dd>
            {item.hint && <dd className="mt-1 text-[11.5px] leading-[15px] text-ovs-crm-text-secondary">{item.hint}</dd>}
          </div>
        );
      })}
    </dl>
  );
}

/* ──────────────────────────────────────────────────────────────────── panel */

/** A group inside a card: a form, a set of switches, a block of settings. */
export function CrmPanel({
  title,
  description,
  icon,
  hue = CRM_ACCENT,
  actions,
  children,
  className,
}: {
  title?: React.ReactNode;
  description?: React.ReactNode;
  icon?: React.ElementType;
  hue?: string;
  actions?: React.ReactNode;
  children: React.ReactNode;
  className?: string;
}) {
  return (
    <div className={cn('min-w-0 rounded-[18px] p-3.5', className)} style={washStyle(hue, 8)}>
      {(title || actions) && (
        <div className="mb-3 flex flex-wrap items-start gap-3">
          {icon && <CrmTile icon={icon} hue={hue} size="sm" />}
          <div className="min-w-0 flex-1 basis-[160px]">
            {title && <h3 className="text-[14px] font-semibold leading-[19px] text-ovs-crm-text-primary">{title}</h3>}
            {description && <p className="mt-0.5 text-[12px] leading-[17px] text-ovs-crm-text-secondary">{description}</p>}
          </div>
          {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
      )}
      {children}
    </div>
  );
}

/* ───────────────────────────────────────────────────────────────── progress */

/** One share of a whole: what it is, how much, and a thick rounded bar. */
export function CrmProgress({
  label,
  value,
  max,
  display,
  hint,
  hue = CRM_ACCENT,
  icon,
  className,
}: {
  label: React.ReactNode;
  value: number;
  max: number;
  /** What is written instead of the bare number. */
  display?: React.ReactNode;
  hint?: React.ReactNode;
  hue?: string;
  icon?: React.ElementType;
  className?: string;
}) {
  const share = max > 0 ? Math.min(100, Math.max(value > 0 ? 4 : 0, (value / max) * 100)) : 0;

  return (
    <div className={cn('flex min-w-0 items-center gap-2.5 rounded-[14px] px-3 py-2', className)} style={washStyle(hue)}>
      {icon && <CrmTile icon={icon} hue={hue} size="xs" />}
      <div className="min-w-0 flex-1">
        <div className="flex items-baseline justify-between gap-3">
          <p className="min-w-0 break-words text-[12.5px] font-semibold leading-[17px] text-ovs-crm-text-primary">
            {label}
            {hint && <span className="ml-1.5 text-[11.5px] font-normal text-ovs-crm-text-secondary">{hint}</span>}
          </p>
          <p className="shrink-0 text-[13.5px] font-semibold leading-[17px] tabular-nums text-ovs-crm-text-primary">{display ?? value}</p>
        </div>
        <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-white shadow-[inset_0_0_0_1px_rgba(16,24,40,0.05)]">
          <div className="h-full rounded-full transition-[width] duration-700" style={{ width: `${share}%`, background: `linear-gradient(90deg, color-mix(in srgb, ${hue} 55%, #FFFFFF), ${hue})` }} />
        </div>
      </div>
    </div>
  );
}

/* ───────────────────────────────────────────────────────────────────── bars */

export function CrmBars({
  data,
  hue = CRM_ACCENT,
  height = 130,
  format = (value: number) => String(value),
  className,
}: {
  data: Array<{ key?: string; label: string; value: number }>;
  hue?: string;
  height?: number;
  format?: (value: number) => string;
  className?: string;
}) {
  const top = Math.max(1, ...data.map((point) => point.value));

  return (
    <ul className={cn('flex items-end justify-between gap-1.5 sm:gap-2.5', className)}>
      {data.map((point) => (
        <li key={point.key ?? point.label} className="flex min-w-0 flex-1 flex-col items-center gap-1.5" title={`${point.label}: ${format(point.value)}`}>
          <span className="max-w-full truncate text-[11.5px] font-semibold tabular-nums text-ovs-crm-text-primary">{point.value === 0 ? '' : format(point.value)}</span>
          <span className="flex w-full items-end justify-center" style={{ height }}>
            <span
              className="w-full max-w-[38px] rounded-[12px] transition-[height] duration-700"
              style={{
                height: point.value === 0 ? 8 : `${Math.max(12, (point.value / top) * 100)}%`,
                background:
                  point.value === 0
                    ? '#ECEEF4'
                    : point.value === top
                      ? `linear-gradient(180deg, ${hue}, color-mix(in srgb, ${hue} 68%, #08162B))`
                      : `linear-gradient(180deg, color-mix(in srgb, ${hue} 32%, #FFFFFF), color-mix(in srgb, ${hue} 60%, #FFFFFF))`,
              }}
            />
          </span>
          <span className="max-w-full truncate text-[11px] text-ovs-crm-text-secondary">{point.label}</span>
        </li>
      ))}
    </ul>
  );
}

/* ───────────────────────────────────────────────────────────── one-line row */

/**
 * A single tight line for a long list: a small tile or face, a name with a few
 * words beside it, and one figure or pill at the end. The whole line is the link.
 */
export function CrmLine({
  hue = CRM_ACCENT,
  icon,
  leading,
  title,
  sub,
  end,
  endSub,
  href,
  onClick,
  className,
}: {
  hue?: string;
  icon?: React.ElementType;
  leading?: React.ReactNode;
  title: React.ReactNode;
  sub?: React.ReactNode;
  /** The figure or pill at the right. */
  end?: React.ReactNode;
  endSub?: React.ReactNode;
  href?: string;
  onClick?: () => void;
  className?: string;
}) {
  const body = (
    <>
      {leading ?? (icon && <CrmTile icon={icon} hue={hue} size="xs" />)}
      <span className="min-w-0 flex-1">
        <span className="block truncate text-[12.5px] font-semibold leading-[16px] text-ovs-crm-text-primary">{title}</span>
        {sub && <span className="block truncate text-[11.5px] leading-[15px] text-ovs-crm-text-secondary">{sub}</span>}
      </span>
      {(end !== undefined || endSub) && (
        <span className="shrink-0 text-right">
          {end !== undefined && <span className="block text-[12.5px] font-semibold leading-[16px] tabular-nums text-ovs-crm-text-primary">{end}</span>}
          {endSub && <span className="block text-[11px] leading-[14px] tabular-nums text-ovs-crm-text-secondary">{endSub}</span>}
        </span>
      )}
    </>
  );

  const classes = cn('flex w-full min-w-0 items-center gap-2.5 rounded-[12px] px-2.5 py-1.5 text-left', (href || onClick) && 'transition-shadow hover:shadow-ovs-crmCard', className);

  if (href) {
    return <Link href={href} className={classes} style={washStyle(hue, 10)}>{body}</Link>;
  }

  if (onClick) {
    return <button type="button" onClick={onClick} className={classes} style={washStyle(hue, 10)}>{body}</button>;
  }

  return <div className={classes} style={washStyle(hue, 10)}>{body}</div>;
}

/** A share on one line: name, bar, count, and an optional second figure. */
export function CrmMeter({
  label,
  value,
  max,
  display,
  extra,
  hue = CRM_ACCENT,
  href,
}: {
  label: React.ReactNode;
  value: number;
  max: number;
  display?: React.ReactNode;
  extra?: React.ReactNode;
  hue?: string;
  href?: string;
}) {
  const share = max > 0 ? Math.min(100, Math.max(value > 0 ? 4 : 0, (value / max) * 100)) : 0;
  const body = (
    <>
      <span className="h-2 w-2 shrink-0 rounded-full" style={{ backgroundColor: hue }} aria-hidden="true" />
      <span className="w-[104px] shrink-0 truncate text-[12.5px] text-ovs-crm-text-primary sm:w-[140px]">{label}</span>
      <span className="h-1.5 min-w-[40px] flex-1 overflow-hidden rounded-full bg-[#EEF0F6]">
        <span className="block h-full rounded-full" style={{ width: `${share}%`, background: `linear-gradient(90deg, color-mix(in srgb, ${hue} 55%, #FFFFFF), ${hue})` }} />
      </span>
      <span className="min-w-[24px] shrink-0 text-right text-[12.5px] font-semibold tabular-nums text-ovs-crm-text-primary">{display ?? value}</span>
      {extra !== undefined && <span className="w-[62px] shrink-0 text-right text-[12px] tabular-nums text-ovs-crm-text-secondary">{extra}</span>}
    </>
  );

  const classes = 'flex min-w-0 items-center gap-2.5 rounded-[10px] px-2 py-1.5';

  return href ? (
    <Link href={href} className={cn(classes, 'crm-row-hover')}>{body}</Link>
  ) : (
    <div className={classes}>{body}</div>
  );
}

/* ─────────────────────────────────────────────────────────────── suggestion */

/** A ready-made choice to tap: its own little coloured tile and a name. */
export function CrmSuggestion({
  icon,
  label,
  hint,
  hue = CRM_ACCENT,
  selected = false,
  onClick,
  className,
}: {
  icon: React.ElementType;
  label: React.ReactNode;
  hint?: React.ReactNode;
  hue?: string;
  selected?: boolean;
  onClick: () => void;
  className?: string;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={selected}
      className={cn(
        'crm-lift flex min-w-0 items-center gap-2 rounded-[14px] p-2 text-left hover:shadow-ovs-crmCard',
        'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30',
        selected && 'ring-2 ring-ovs-crm-ink',
        className
      )}
      style={washStyle(hue, selected ? 20 : 11)}
    >
      <CrmTile icon={icon} hue={hue} size="sm" />
      <span className="min-w-0">
        <span className="block break-words text-[12.5px] font-semibold leading-[16px] text-ovs-crm-text-primary">{label}</span>
        {hint && <span className="mt-0.5 block text-[11px] leading-[14px] text-ovs-crm-text-secondary">{hint}</span>}
      </span>
    </button>
  );
}
