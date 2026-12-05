import React from 'react';
import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { cn } from '@/lib/utils';
import { CrmCard, CrmCardIcon, CrmOpenButton, CrmValue, tileStyle } from './CrmSurface';
import type { LucideIcon } from 'lucide-react';

/**
 * The standard CRM content container.
 *
 * One padding scale, one title treatment, one place for section actions — and
 * all of it on the reference language: a solid white card with no border, a
 * soft diffuse shadow, and a title that starts exactly on the card's content
 * edge so it lines up with whatever sits beneath it.
 *
 * The API is unchanged from the version this replaces, so every page already
 * composing with `CrmSection` picks up the new surface without an edit.
 */

export interface CrmSectionProps {
  title?: string;
  description?: string;
  /**
   * Leading mark. Rendered on the *right*, beside the section's controls —
   * putting it before the title pushed every heading clear of the content it
   * introduced, which is the one thing this container exists to prevent.
   */
  icon?: React.ElementType;
  /** Subject hue: tints the icon disc, and should match the data below. */
  hue?: string;
  /** Right-aligned controls in the section header. */
  actions?: React.ReactNode;
  /** Renders the black circular arrow at the far right. */
  href?: string;
  openLabel?: string;
  /** Remove inner padding — use when the body is a full-bleed table. */
  flush?: boolean;
  /** Position in the page's entrance sequence. */
  step?: number;
  children: React.ReactNode;
  className?: string;
  bodyClassName?: string;
}

export function CrmSection({
  title,
  description,
  icon,
  hue,
  actions,
  href,
  openLabel,
  flush = false,
  step = 0,
  children,
  className,
  bodyClassName,
}: CrmSectionProps) {
  const hasHeader = Boolean(title || actions || href);

  return (
    <CrmCard step={step} className={cn('overflow-hidden', flush && '!p-0', className)}>
      {hasHeader && (
        <div className={cn('flex flex-wrap items-start gap-3', flush ? 'px-5 pb-4 pt-5' : 'mb-5')}>
          {/* A floor, so on a phone the controls drop below the title instead of squeezing it. */}
          <div className="min-w-[min(100%,190px)] flex-1">
            {title && (
              <h2 className="text-[17px] font-semibold leading-[22px] tracking-[-0.02em] text-ovs-crm-text-primary">{title}</h2>
            )}
            {description && (
              <p className="mt-1 text-[12.5px] leading-relaxed text-ovs-crm-text-secondary">{description}</p>
            )}
          </div>

          {/*
            * Before the actions in the page, after them on a wide screen: on a
            * phone the controls take their own line, and an icon left after
            * them dropped below it on its own, reading as a stray button.
            */}
          {icon && hue && <CrmCardIcon icon={icon} hue={hue} className="sm:order-1" />}
          {href && <CrmOpenButton href={href} label={openLabel ?? `Open ${title ?? 'section'}`} className="sm:order-1" />}
          {/*
            * `shrink-0` here meant a section whose actions carry a search field
            * and two controls laid them out at their natural width and pushed
            * them past a 375px viewport, where they were clipped rather than
            * wrapped. Sections with one small button are unaffected — there is
            * nothing to shrink — while a busy action row now wraps instead of
            * overflowing.
            */}
          {actions && (
            <div className="crm-actions flex min-w-0 max-w-full flex-wrap items-center justify-end gap-2 max-sm:basis-full max-sm:justify-start">
              {actions}
            </div>
          )}
        </div>
      )}

      <div className={cn(flush ? 'px-5 pb-5' : '', bodyClassName)}>{children}</div>
    </CrmCard>
  );
}

/* ────────────────────────────────────────────────────────────── page head */

/**
 * The opening of every page: its name set large and light, its actions beside it,
 * and its headline figures as cards underneath — the first of them on the
 * module's gradient, the rest on white. This is the shape the Company calendar
 * set, so every screen opens the way that one does.
 *
 * `CrmShell` deliberately renders no title of its own. Pages that composed
 * their own heading each picked a different size and weight, which is what made
 * the product read as separately built screens; this exists so none of them has
 * to make that choice again.
 */
const STAT_HUES = ['#2F6BE4', '#2FA96B', '#7C6FE0', '#E0A02E', '#EF5B39', '#2AA79B'];

/**
 * The one "go back" control: a small pill naming where it goes, on its own line
 * above the title.
 *
 * It sits above rather than beside the title so a page's name starts on the same
 * left edge as the cards under it. `iconOnly` is for a toolbar, where the pill
 * shares one line with the heading and the buttons.
 *
 * `CrmPageHead` draws it from its `back` prop. Record pages that build their own
 * header card use it directly, so every drill-down page leaves the same way.
 */
export function CrmBackButton({ href, label, iconOnly = false, className }: { href: string; label: string; iconOnly?: boolean; className?: string }) {
  return (
    <Link
      href={href}
      aria-label={`Back to ${label}`}
      title={`Back to ${label}`}
      className={cn(
        'group inline-flex max-w-full shrink-0 items-center justify-center rounded-full bg-white text-ovs-crm-text-primary shadow-ovs-crmCard',
        'transition-colors hover:bg-ovs-crm-ink hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30',
        iconOnly ? 'h-10 w-10' : 'h-9 gap-1.5 pl-3 pr-3.5 text-[12.5px] font-semibold',
        className
      )}
    >
      <ArrowLeft className={cn('shrink-0 transition-transform group-hover:-translate-x-0.5', iconOnly ? 'h-5 w-5' : 'h-4 w-4')} aria-hidden="true" />
      {! iconOnly && <span className="truncate first-letter:uppercase">{label}</span>}
    </Link>
  );
}

export function CrmPageHead({
  eyebrow,
  title,
  back,
  description,
  meta,
  stats,
  actions,
  className,
}: {
  eyebrow?: string;
  title: string;
  /**
   * Where "back" goes, for any page you arrive at by drilling into something
   * (a record, a builder, a settings screen). Drawn as an arrow beside the title.
   *
   * Those pages used to offer only a text button among the actions ("All
   * contacts") — easy to read as one more action rather than as the way out,
   * and nothing at all on a page that had no such button.
   */
  back?: { href: string; label: string };
  /**
   * One line under the title saying what the page is for.
   *
   * Added because three Customer Success pages were hand-rolling this whole
   * masthead purely to get a description line, and each hand-rolled copy picked
   * its own type size and set the heading `whitespace-nowrap` — which is how a
   * large title ends up pushing the page sideways on a tablet.
   */
  description?: string;
  /** Status pills and the like, under the title of a record page. */
  meta?: React.ReactNode;
  /** The page's headline figures, drawn as cards under the title. */
  stats?: React.ReactNode;
  /** Controls at the far right — usually the page's one primary action. */
  actions?: React.ReactNode;
  className?: string;
}) {
  /* A customer's name can be long; it is set smaller rather than over three lines. */
  const long = title.length > 24;

  return (
    <div className={cn('mb-3.5', className)}>
      <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-3.5">
        {/*
          * A floor and a basis, not a bare `flex-1`: `flex-1` alone let the title
          * collapse to its narrowest content the moment the actions wanted room,
          * which set a long account name one letter per line.
          */}
        <div className="min-w-[min(100%,240px)] flex-1 basis-[340px]">
          <div className="min-w-0">
            {(back || eyebrow) && (
              <div className={cn('flex flex-wrap items-center gap-x-3 gap-y-1.5', back ? 'mb-2.5' : 'mb-1')}>
                {back && <CrmBackButton href={back.href} label={back.label} />}
                {eyebrow && (
                  <p className="text-[11px] font-semibold uppercase tracking-[0.14em] text-ovs-crm-text-muted">{eyebrow}</p>
                )}
              </div>
            )}
            <h1
              className={cn(
                'break-words font-light tracking-[-0.045em] text-ovs-crm-text-primary',
                long ? 'text-[24px] leading-[1.2] sm:text-[28px]' : 'text-[28px] leading-[1.15] sm:text-[36px]'
              )}
            >
              {title}
            </h1>
            {description && (
              <p className="mt-1 max-w-[80ch] text-[13px] leading-[19px] text-ovs-crm-text-secondary sm:text-[13.5px]">{description}</p>
            )}
            {meta && <div className="mt-2 flex flex-wrap items-center gap-2">{meta}</div>}
          </div>
        </div>

        {/*
          * The actions wrap: a page passing three controls — a back link, a select
          * and a primary button — laid them out in a single 475px line inside a
          * 375px screen, and the primary action ended up past the right edge.
          */}
        {actions && <div className="flex flex-wrap items-center justify-start gap-2 sm:justify-end">{actions}</div>}
      </div>

      {stats && <CrmStatDeck>{stats}</CrmStatDeck>}
    </div>
  );
}

/** Fragments and conditions are flattened, so a page may write its figures any way it likes. */
function statChildren(node: React.ReactNode): React.ReactElement[] {
  return React.Children.toArray(node).flatMap((child) => {
    if (! React.isValidElement(child)) return [];

    return child.type === React.Fragment ? statChildren((child.props as { children?: React.ReactNode }).children) : [child];
  });
}

/**
 * Figures as equal cards, the first of them coloured: a slim line each on a
 * phone, a row of cards from tablet up.
 */
export function CrmStatDeck({ children, className }: { children: React.ReactNode; className?: string }) {
  const items = statChildren(children);
  const count = items.length;

  if (count === 0) return null;

  /* Three short figures share one line on a phone. A long one that cannot wrap keeps the wider layout. */
  const three = count === 3 && items.every((item) => {
    const value = (item.props as { value?: unknown }).value;

    if (item.type !== CrmPageStat || (typeof value !== 'string' && typeof value !== 'number')) return false;

    const text = String(value);

    return text.length <= 16 && text.split(' ').every((word) => word.length <= 11);
  });

  const grid =
    (
      {
        1: '',
        2: 'sm:grid-cols-2',
        3: 'sm:grid-cols-3',
        4: 'sm:grid-cols-2 lg:grid-cols-4',
        5: 'md:grid-cols-5',
        6: 'sm:grid-cols-3 xl:grid-cols-6',
      } as Record<number, string>
    )[count] ?? 'sm:grid-cols-2 md:grid-cols-4';

  return (
    <div className={cn('mt-3 grid auto-rows-fr gap-2 sm:gap-3', count === 1 ? 'grid-cols-1' : three ? 'grid-cols-3' : 'grid-cols-2', grid, className)}>
      {items.map((child, index) => {
        const hero = index === 0;
        const cell = cn('min-w-0', ! three && count % 2 === 1 && count > 1 && index === count - 1 && 'max-sm:col-span-2');

        if (child.type === CrmPageStat) {
          const props = child.props as { hue?: string };

          return React.cloneElement(child as React.ReactElement<CrmPageStatProps>, {
            variant: count === 1 ? 'banner' : hero ? 'hero' : 'card',
            hue: props.hue ?? STAT_HUES[index % STAT_HUES.length],
            className: cell,
            tight: three,
            /* Few figures make wide cards: name on the left, number on the right. */
            wide: count <= 3 || (count === 4 && items.every((item) => String((item.props as { value?: unknown }).value ?? '').length <= 9)),
          });
        }

        /* Anything else a page puts among its figures sits on a card of its own. */
        return (
          <div key={child.key ?? index} className={cn(cell, 'flex items-center rounded-[20px] bg-white p-3.5 shadow-ovs-crmPanel')}>
            {child}
          </div>
        );
      })}
    </div>
  );
}

export interface CrmPageStatProps {
  icon: LucideIcon;
  value: React.ReactNode;
  chip?: string;
  chipHue?: string;
  caption: string;
  /** Accent colour for the icon. Unset takes one from the palette, keyed by the caption so it is stable. */
  hue?: string;
  /** Set by the deck that holds it; a figure standing on its own stays inline. */
  variant?: 'inline' | 'card' | 'hero' | 'banner';
  className?: string;
  /** Set by the deck when the card has width to spare. */
  wide?: boolean;
  /** Set by the deck when three cards share a phone's width. */
  tight?: boolean;
}

/* A rupee total or a person's name needs a smaller cut than a count does, and smaller again three to a phone. */
const figureSize = (value: React.ReactNode, tight = false) => {
  const length = typeof value === 'string' || typeof value === 'number' ? String(value).length : 0;

  if (tight) {
    return length > 8 ? 'text-[15px] leading-[20px] sm:text-[24px] sm:leading-[30px]' : length > 5 ? 'text-[18px] leading-[24px] sm:text-[26px] sm:leading-[30px]' : 'text-[22px] leading-[28px] sm:text-[26px] sm:leading-[30px]';
  }

  return length > 14 ? 'text-[14px] leading-[20px] sm:text-[16px] sm:leading-[22px]' : length > 8 ? 'text-[19px] leading-[26px] sm:text-[26px] sm:leading-[30px]' : 'text-[24px] leading-[28px] sm:text-[26px] sm:leading-[30px]';
};

/** One headline figure: an icon, the value, an optional chip and what it counts. */
export function CrmPageStat({ icon: Icon, value, chip, chipHue, caption, hue, variant = 'inline', className, wide = false, tight = false }: CrmPageStatProps) {
  /*
   * A figure with no hue used to render as a grey circle, and most pages name
   * none. The caption picks the colour, so the same figure is the same colour
   * on every visit, and the row is never grey.
   */
  const tint =
    hue ?? STAT_HUES[[...caption].reduce((sum, char) => sum + char.charCodeAt(0), 0) % STAT_HUES.length];

  if (variant === 'banner') {
    return (
      <div className={cn('crm-hero crm-rise flex min-h-[72px] flex-wrap items-center gap-x-4 gap-y-1 rounded-[20px] px-3.5 py-3', className)}>
        <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-[13px] bg-white/20">
          <Icon className="h-5 w-5" aria-hidden="true" />
        </span>
        <span className={cn('min-w-0 break-words font-light tracking-[-0.045em] tabular-nums [text-shadow:0_1px_10px_rgba(25,12,60,.35)]', figureSize(value))}>{value}</span>
        <p className="min-w-0 flex-1 basis-[160px] text-[14px] font-semibold leading-[19px] [text-shadow:0_1px_8px_rgba(25,12,60,.35)]">{caption}</p>
        {chip && <span className="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-[#3B2A8C]">{chip}</span>}
      </div>
    );
  }

  if (variant === 'hero' || variant === 'card') {
    const hero = variant === 'hero';

    return (
      <div
        className={cn(
          'crm-rise flex min-h-[64px] items-center gap-2.5 rounded-[18px] px-3 py-2.5 sm:min-h-[72px] sm:gap-3 sm:rounded-[20px] sm:px-3.5 sm:py-3',
          tight && 'max-sm:px-2.5',
          hero ? 'crm-hero' : 'bg-white shadow-ovs-crmPanel',
          className
        )}
      >
        <span
          className={cn('hidden h-9 w-9 shrink-0 items-center justify-center rounded-[13px] sm:flex', hero ? 'bg-white/20' : 'text-white')}
          style={hero ? undefined : tileStyle(tint)}
        >
          <Icon className="h-4 w-4" aria-hidden="true" />
        </span>
        <div className={cn('min-w-0 flex-1', wide && 'lg:flex lg:flex-row-reverse lg:items-center lg:justify-between lg:gap-3 lg:pr-1.5', hero && '[text-shadow:0_1px_10px_rgba(25,12,60,.35)]')}>
          <div className={cn('flex flex-wrap items-center gap-x-2 gap-y-1', wide && 'lg:justify-end lg:text-right')}>
            <span className={cn('min-w-0 break-words font-light tracking-[-0.04em] tabular-nums', figureSize(value, tight), ! hero && 'text-ovs-crm-text-primary')}>{value}</span>
            {chip && (
              <span
                className={cn('rounded-full px-2 py-0.5 text-[11px] font-semibold [text-shadow:none]', hero ? 'bg-white text-[#3B2A8C]' : 'text-ovs-crm-text-primary')}
                style={hero ? undefined : { backgroundColor: `${chipHue ?? '#6B7488'}2E` }}
              >
                {chip}
              </span>
            )}
          </div>
          <p className={cn('text-[12px] leading-[16px]', tight && 'max-sm:text-[11px] max-sm:leading-[14px]', wide && 'lg:min-w-0 lg:text-[13.5px] lg:leading-[18px]', hero ? 'font-semibold' : 'font-medium text-ovs-crm-text-secondary')}>{caption}</p>
        </div>
      </div>
    );
  }

  return (
    <div className={cn('flex items-start gap-3', className)}>
      <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-[14px] text-white" style={tileStyle(tint)}>
        <Icon className="h-[18px] w-[18px]" aria-hidden="true" />
      </span>

      <div className="min-w-0">
        <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
          <CrmValue value={value} size="minor" />
          {chip && (
            <span
              className="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold text-ovs-crm-text-primary"
              style={{ backgroundColor: `${chipHue ?? '#6B7488'}2E` }}
            >
              {chip}
            </span>
          )}
        </div>
        <p className="mt-1 text-[11.5px] text-ovs-crm-text-secondary">{caption}</p>
      </div>
    </div>
  );
}

/**
 * A labelled figure for the compact metric rows inside a section — distinct
 * from the page-level stat card, which is heavier by design.
 *
 * Sits on the inset surface rather than a bordered box, and sets its number on
 * the shared light figure scale so a metric here reads the same as a metric
 * anywhere else in the product.
 */
export function CrmMetric({
  label,
  value,
  hint,
  tone = 'default',
  hue,
  className,
}: {
  label: string;
  value: React.ReactNode;
  hint?: React.ReactNode;
  tone?: 'default' | 'danger' | 'warning' | 'success';
  /** Overrides `tone` with an explicit subject hue. */
  hue?: string;
  className?: string;
}) {
  const toneHue = hue ?? {
    default: undefined,
    danger: '#EF5B39',
    warning: '#E0B21E',
    success: '#2FA96B',
  }[tone];

  return (
    <div className={cn('rounded-[18px] p-3.5', ! toneHue && 'crm-soft', className)} style={toneHue ? { backgroundColor: `${toneHue}17` } : undefined}>
      {toneHue && (
        <span className="mb-2 block h-[3px] w-7 rounded-full" style={{ backgroundColor: toneHue }} aria-hidden="true" />
      )}
      <p className="text-[11.5px] text-ovs-crm-text-muted">{label}</p>
      <CrmValue className="mt-1" value={value} size="minor" />
      {hint && <p className="mt-1.5 text-[11.5px] leading-tight text-ovs-crm-text-muted">{hint}</p>}
    </div>
  );
}
