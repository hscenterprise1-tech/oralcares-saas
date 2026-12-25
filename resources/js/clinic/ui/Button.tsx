import { forwardRef, type ButtonHTMLAttributes, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Spinner } from './Spinner';

type Tone = 'primary' | 'secondary' | 'ghost' | 'danger';
type Size = 'sm' | 'md' | 'lg';

const TONE: Record<Tone, string> = {
  // The portal's teal-to-cyan, as the sidebar's current page and the tabs: never black or navy.
  primary: 'bg-gradient-to-r from-[#0F766E] to-[#0E7C93] text-white shadow-[0_12px_20px_-12px_#0891B2] hover:from-[#0B5F59] hover:to-[#0B6578]',
  secondary:
    'border border-[#D6E7EC] bg-white text-[#0F4C5C] shadow-[0_1px_2px_rgba(16,24,40,0.05),0_10px_22px_-18px_rgba(15,60,90,0.45)] hover:border-[#0891B2]/50 hover:bg-[#F0F9FA]',
  ghost: 'text-[#475569] hover:bg-[#EAF4F6] hover:text-[#0F4C5C]',
  danger: 'bg-[#B42318] text-white hover:bg-[#9A1E14]',
};

/* Every size meets the 44px touch target on touch screens (see `touch`). */
const SIZE: Record<Size, string> = {
  sm: 'h-9 gap-1.5 px-3.5 text-[12.5px]',
  md: 'h-10 gap-2 px-4 text-[13px]',
  lg: 'h-11 gap-2 px-5 text-[13.5px]',
};

export function buttonClasses(tone: Tone = 'secondary', size: Size = 'md', className?: string): string {
  return cn(
    'inline-flex shrink-0 select-none items-center justify-center rounded-full font-semibold',
    'motion-safe:transition-[background-color,border-color,color,transform] motion-safe:duration-150 motion-safe:active:scale-[0.98]',
    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0B7A75] focus-visible:ring-offset-2 focus-visible:ring-offset-white',
    'disabled:pointer-events-none disabled:opacity-50',
    '[@media(pointer:coarse)]:min-h-11',
    TONE[tone],
    SIZE[size],
    className,
  );
}

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  tone?: Tone;
  size?: Size;
  icon?: LucideIcon;
  /** Disables the button and says it is working, for screen readers too. */
  loading?: boolean;
  loadingLabel?: string;
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
  {
    tone = 'secondary',
    size = 'md',
    icon: Icon,
    loading = false,
    loadingLabel = 'Working…',
    disabled,
    className,
    children,
    type = 'button',
    ...rest
  },
  ref,
) {
  return (
    <button
      ref={ref}
      type={type}
      data-tone={tone}
      disabled={disabled || loading}
      aria-busy={loading || undefined}
      className={buttonClasses(tone, size, className)}
      {...rest}
    >
      {loading ? <Spinner className="h-4 w-4" /> : Icon ? <Icon className="h-4 w-4" aria-hidden="true" /> : null}
      {/* A row of its own, so an icon passed with the words sits beside them rather than above. */}
      <span className="inline-flex items-center gap-1.5">{loading ? loadingLabel : children}</span>
    </button>
  );
});

export function ButtonLink({
  href,
  tone = 'secondary',
  size = 'md',
  icon: Icon,
  className,
  children,
}: {
  href: string;
  tone?: Tone;
  size?: Size;
  icon?: LucideIcon;
  className?: string;
  children: ReactNode;
}) {
  return (
    <Link href={href} data-tone={tone} className={buttonClasses(tone, size, className)}>
      {Icon && <Icon className="h-4 w-4" aria-hidden="true" />}
      <span className="inline-flex items-center gap-1.5">{children}</span>
    </Link>
  );
}

/**
 * A button that is only an icon. `label` is required: it is the button's
 * accessible name and its tooltip, so an icon-only control is never silent.
 */
export const IconButton = forwardRef<
  HTMLButtonElement,
  Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'children'> & {
    icon: LucideIcon;
    label: string;
    tone?: 'ghost' | 'secondary' | 'danger';
    size?: 'sm' | 'md';
  }
>(function IconButton({ icon: Icon, label, tone = 'ghost', size = 'md', className, type = 'button', ...rest }, ref) {
  return (
    <button
      ref={ref}
      type={type}
      aria-label={label}
      title={label}
      className={cn(
        'inline-flex shrink-0 items-center justify-center rounded-full motion-safe:transition-colors',
        'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-clinic-brand-strong',
        'disabled:pointer-events-none disabled:opacity-50 [@media(pointer:coarse)]:min-h-11 [@media(pointer:coarse)]:min-w-11',
        size === 'sm' ? 'h-8 w-8' : 'h-10 w-10',
        tone === 'ghost' && 'text-clinic-secondary hover:bg-clinic-inset hover:text-clinic-ink',
        tone === 'secondary' && 'border border-clinic-border bg-clinic-surface text-clinic-ink hover:bg-clinic-inset',
        tone === 'danger' && 'text-clinic-danger hover:bg-clinic-danger-soft',
        className,
      )}
      {...rest}
    >
      <Icon className="h-4 w-4" aria-hidden="true" />
    </button>
  );
});

/** The Company CRM's round header tool button (search, notifications, menu), in the clinic palette. */
export const toolButton = cn(
  'relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full',
  'border border-white/70 bg-white/[0.86] text-clinic-secondary backdrop-blur hover:bg-clinic-surface hover:text-clinic-ink',
  'motion-safe:transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-clinic-brand-strong',
  'data-[state=open]:bg-clinic-surface data-[state=open]:text-clinic-ink',
);
