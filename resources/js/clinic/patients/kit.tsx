import { forwardRef, useEffect, useRef, type ButtonHTMLAttributes, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowLeft, Loader2, RotateCw, TriangleAlert, type LucideIcon } from 'lucide-react';
import { Modal } from '@/clinic/ui/Modal';
import { cn } from '@/lib/utils';

/*
 * The patient screens' design kit: the Dashboard's language (mint hero,
 * white `apple-card`s, gradient icon tiles, pill buttons, words on every
 * status) in one place, so the directory, registration, Patient 360 and
 * every dialog are drawn from the same parts. Nothing here loads data or
 * decides access.
 */

export type Tone = 'teal' | 'blue' | 'violet' | 'amber' | 'rose' | 'green' | 'slate';

export const TILE: Record<Tone, string> = {
  teal: 'from-[#0F766E] to-[#0891B2]',
  blue: 'from-[#2563EB] to-[#4F46E5]',
  violet: 'from-[#7C3AED] to-[#5B21B6]',
  amber: 'from-[#D97706] to-[#B45309]',
  rose: 'from-[#E11D48] to-[#BE185D]',
  green: 'from-[#059669] to-[#047857]',
  slate: 'from-[#475569] to-[#334155]',
};

export const SOFT: Record<Tone, string> = {
  teal: 'bg-[#F0FDFA] text-[#0F766E]',
  blue: 'bg-[#EFF6FF] text-[#1D4ED8]',
  violet: 'bg-[#F5F3FF] text-[#6D28D9]',
  amber: 'bg-[#FFFBEB] text-[#B45309]',
  rose: 'bg-[#FFF1F2] text-[#BE123C]',
  green: 'bg-[#ECFDF5] text-[#047857]',
  slate: 'bg-[#F1F5F9] text-[#334155]',
};

export const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4] focus-visible:ring-offset-2';

const BUTTON = cn(
  'inline-flex min-h-10 shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-full px-4 text-[13.5px] font-bold transition-colors disabled:pointer-events-none disabled:opacity-55 [@media(pointer:coarse)]:min-h-11',
  FOCUS,
);

export const BTN = cn(BUTTON, 'border border-[#D6E7E4] bg-white text-[#1D1D1F] shadow-[0_1px_2px_rgba(16,24,40,0.05)] hover:border-[#99E6DA] hover:bg-[#F6FDFB]');
export const BTN_PRIMARY = cn(BUTTON, 'bg-[#0F766E] text-white shadow-[0_10px_18px_-12px_#0F766E] hover:bg-[#0B5F59]');
export const BTN_DANGER = cn(BUTTON, 'bg-[#BE123C] text-white shadow-[0_10px_18px_-12px_#BE123C] hover:bg-[#9F1239]');
export const BTN_GHOST = cn(BUTTON, 'text-[#475569] hover:bg-[#F1F5F9] hover:text-[#1D1D1F]');
export const BTN_SM = cn(
  'inline-flex min-h-9 shrink-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-full border border-[#D6E7E4] bg-white px-3 text-[12.5px] font-bold text-[#1D1D1F] hover:border-[#99E6DA] hover:bg-[#F6FDFB] disabled:pointer-events-none disabled:opacity-55 [@media(pointer:coarse)]:min-h-11',
  FOCUS,
);

export const PButton = forwardRef<
  HTMLButtonElement,
  ButtonHTMLAttributes<HTMLButtonElement> & { variant?: 'primary' | 'secondary' | 'danger' | 'ghost' | 'small'; icon?: LucideIcon; loading?: boolean }
>(function PButton({ variant = 'secondary', icon: Icon, loading = false, className, children, disabled, type = 'button', ...rest }, ref) {
  const look = { primary: BTN_PRIMARY, secondary: BTN, danger: BTN_DANGER, ghost: BTN_GHOST, small: BTN_SM }[variant];

  return (
    <button ref={ref} type={type} disabled={disabled || loading} aria-busy={loading || undefined} className={cn(look, className)} {...rest}>
      {loading ? <Loader2 className="h-4 w-4 motion-safe:animate-spin" aria-hidden="true" /> : Icon && <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />}
      {children}
    </button>
  );
});

export function Tile({ icon: Icon, tone = 'teal', size = 'md', className }: { icon: LucideIcon; tone?: Tone; size?: 'sm' | 'md' | 'lg'; className?: string }) {
  return (
    <span
      aria-hidden="true"
      className={cn(
        'grid shrink-0 place-items-center bg-gradient-to-br text-white',
        TILE[tone],
        size === 'lg' ? 'h-12 w-12 rounded-[15px]' : size === 'md' ? 'h-10 w-10 rounded-[13px]' : 'h-8 w-8 rounded-[10px]',
        className,
      )}
    >
      <Icon className={size === 'sm' ? 'h-4 w-4' : 'h-[18px] w-[18px]'} strokeWidth={1.9} />
    </span>
  );
}

export function Chip({ tone = 'slate', children, className }: { tone?: Tone; children: ReactNode; className?: string }) {
  return <span className={cn('inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-1 text-[12px] font-bold leading-4', SOFT[tone], className)}>{children}</span>;
}

/** The mint page header with the teal smile line, as the Dashboard's greeting. */
export function Hero({
  eyebrow,
  title,
  description,
  back,
  actions,
  children,
}: {
  eyebrow?: ReactNode;
  title: ReactNode;
  description?: ReactNode;
  back?: { href: string; label: string };
  actions?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <div>
      {back && (
        <Link href={back.href} className={cn('mb-2 inline-flex min-h-9 items-center gap-1.5 rounded-full px-2 text-[13px] font-bold text-[#475569] hover:bg-white hover:text-[#063F3B]', FOCUS)}>
          <ArrowLeft className="h-4 w-4" aria-hidden="true" />
          {back.label}
        </Link>
      )}
      <header className="apple-hero relative overflow-hidden rounded-[22px] px-4 py-3.5 sm:px-6 sm:py-4">
        <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
          <div className="min-w-0 flex-1 basis-[240px]">
            {eyebrow && <p className="text-[12px] font-bold uppercase tracking-[0.08em] text-[#0F766E]">{eyebrow}</p>}
            <h1 className="break-words text-[21px] font-bold leading-7 tracking-[-0.02em] text-[#063F3B] sm:text-[26px] sm:leading-8">{title}</h1>
            {description && <p className="mt-0.5 text-[13px] leading-5 text-[#3F5E5A] sm:text-[14px]">{description}</p>}
          </div>
          {actions && <div className="flex min-w-0 max-w-full flex-wrap items-center gap-2">{actions}</div>}
        </div>
        {children && <div className="mt-3">{children}</div>}
      </header>
    </div>
  );
}

/** A white card with its tile, title, optional count and actions. */
export function SectionCard({
  title,
  icon,
  tone = 'teal',
  count,
  caption,
  actions,
  children,
  flush = false,
  className,
  id,
}: {
  title: string;
  icon: LucideIcon;
  tone?: Tone;
  count?: number | string | null;
  caption?: ReactNode;
  actions?: ReactNode;
  children: ReactNode;
  flush?: boolean;
  className?: string;
  id?: string;
}) {
  return (
    <section id={id} aria-label={title} className={cn('apple-card flex min-w-0 flex-col rounded-[22px] text-[#1D1D1F]', className)}>
      <header className="flex flex-wrap items-center gap-3 px-4 pt-4 sm:px-5">
        <Tile icon={icon} tone={tone} />
        <div className="min-w-0 flex-1 basis-[160px]">
          <h2 className="flex flex-wrap items-center gap-2 text-[15px] font-bold leading-5 tracking-[-0.01em]">
            {title}
            {count !== undefined && count !== null && <Chip tone={tone}>{count}</Chip>}
          </h2>
          {caption && <p className="mt-0.5 text-[12.5px] leading-4 text-[#6E6E73]">{caption}</p>}
        </div>
        {actions && <div className="flex min-w-0 max-w-full flex-wrap items-center gap-2">{actions}</div>}
      </header>
      <div className={cn('min-w-0', flush ? 'pt-3' : 'p-4 pt-3.5 sm:px-5 sm:pb-5')}>{children}</div>
    </section>
  );
}

/** A small uppercase heading over a group of fields or facts. */
export function GroupLabel({ children }: { children: ReactNode }) {
  return <p className="text-[12px] font-bold uppercase tracking-[0.06em] text-[#475569]">{children}</p>;
}

/** Label and value pairs; an empty value is left out. */
export function Facts({ items, className }: { items: [string, ReactNode][]; className?: string }) {
  const shown = items.filter(([, value]) => value !== null && value !== undefined && value !== '');

  return (
    <dl className={cn('grid grid-cols-2 gap-2.5 md:grid-cols-3', className)}>
      {shown.map(([label, value]) => (
        <div key={label} className="min-w-0 rounded-2xl bg-[#F6F9F9] px-3 py-2.5">
          <dt className="text-[12px] font-semibold text-[#6E6E73]">{label}</dt>
          <dd className="mt-0.5 break-words text-[14px] font-bold leading-5">{value}</dd>
        </div>
      ))}
    </dl>
  );
}

export function EmptyBlock({ icon, tone = 'slate', title, children, action }: { icon: LucideIcon; tone?: Tone; title: string; children?: ReactNode; action?: ReactNode }) {
  return (
    <div className="flex flex-col items-center px-5 py-8 text-center">
      <Tile icon={icon} tone={tone} size="lg" />
      <p className="mt-3 text-[15px] font-bold text-[#1D1D1F]">{title}</p>
      {children && <p className="mt-1 max-w-[44ch] text-[13px] leading-5 text-[#6E6E73]">{children}</p>}
      {action && <div className="mt-4 flex flex-wrap justify-center gap-2">{action}</div>}
    </div>
  );
}

export function ErrorBlock({ children, onRetry }: { children: ReactNode; onRetry?: () => void }) {
  return (
    <div role="alert" className="flex flex-wrap items-center gap-3 rounded-2xl bg-[#FFF1F2] px-4 py-3 text-[13.5px] font-semibold text-[#BE123C]">
      <TriangleAlert className="h-5 w-5 shrink-0" aria-hidden="true" />
      <span className="min-w-0 flex-1">{children}</span>
      {onRetry && (
        <button type="button" onClick={onRetry} className={BTN_SM}>
          <RotateCw className="h-3.5 w-3.5" aria-hidden="true" /> Try again
        </button>
      )}
    </div>
  );
}

export function Notice({ tone = 'amber', children }: { tone?: Tone; children: ReactNode }) {
  return <p className={cn('rounded-2xl px-4 py-3 text-[13px] font-semibold leading-5', SOFT[tone])}>{children}</p>;
}

export function SkeletonRows({ rows = 5, className }: { rows?: number; className?: string }) {
  return (
    <div aria-busy="true" aria-label="Loading" className={cn('space-y-2.5', className)}>
      {Array.from({ length: rows }, (_, index) => (
        <div key={index} className="h-14 animate-pulse rounded-2xl bg-[#F1F5F6] motion-reduce:animate-none" />
      ))}
    </div>
  );
}

/** One row of pill tabs that wraps, never scrolls sideways. */
/** Bring the open tab of a sideways-scrolling row into view, without moving the page. */
export function scrollToCurrent(row: HTMLElement | null, selector: string): void {
  const current = row?.querySelector(selector);
  if (row && current) {
    const [outer, inner] = [row.getBoundingClientRect(), current.getBoundingClientRect()];
    row.scrollLeft += inner.left - outer.left - (outer.width - inner.width) / 2;
  }
}

export function PillTabs<T extends string>({ value, options, onChange, label }: { value: T; options: { key: T; label: string; icon?: LucideIcon; count?: number | null }[]; onChange: (key: T) => void; label: string }) {
  const row = useRef<HTMLDivElement>(null);
  // On a phone the row scrolls sideways: keep the open tab in view, the same size as the others.
  useEffect(() => scrollToCurrent(row.current, '[aria-selected="true"]'), [value]);

  return (
    <div ref={row} role="tablist" aria-label={label} className="apple-card flex min-w-0 max-w-full gap-1 overflow-x-auto rounded-[24px] p-1.5 [scrollbar-width:none] sm:flex-wrap sm:overflow-visible">
      {options.map((option) => {
        const on = option.key === value;
        const Icon = option.icon;

        return (
          <button
            key={option.key}
            type="button"
            role="tab"
            aria-selected={on}
            onClick={() => onChange(option.key)}
            className={cn(
              'inline-flex min-h-11 shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-full px-3.5 text-[13px] font-bold transition-colors lg:min-h-10',
              FOCUS,
              on ? 'bg-[#0F766E] text-white' : 'text-[#475569] hover:bg-[#F0FDFA] hover:text-[#063F3B]',
            )}
          >
            {Icon && <Icon className={cn('h-4 w-4 shrink-0', on ? 'text-white' : 'text-[#0F766E]')} aria-hidden="true" />}
            {option.label}
            {option.count !== undefined && option.count !== null && <span className={cn('tabular-nums', on ? 'text-white/85' : 'text-[#6E6E73]')}>{option.count}</span>}
          </button>
        );
      })}
    </div>
  );
}

/** Every patient dialog: a tile beside the title, one body, the same footer order. */
export function PatientDialog({
  title,
  description,
  icon,
  tone = 'teal',
  size = 'md',
  onClose,
  busy = false,
  footer,
  children,
}: {
  title: string;
  description?: ReactNode;
  icon: LucideIcon;
  tone?: Tone;
  size?: 'sm' | 'md' | 'lg' | 'wide';
  onClose: () => void;
  /** A request is running: the dialog stays open. */
  busy?: boolean;
  footer?: ReactNode;
  children: ReactNode;
}) {
  return (
    <Modal
      open
      onOpenChange={(open) => !open && !busy && onClose()}
      size={size}
      className="!rounded-[26px]"
      title={
        <span className="flex items-center gap-3">
          <Tile icon={icon} tone={tone} size="sm" />
          <span className="min-w-0">{title}</span>
        </span>
      }
      description={description}
      footer={footer}
    >
      <div className="space-y-4">{children}</div>
    </Modal>
  );
}
