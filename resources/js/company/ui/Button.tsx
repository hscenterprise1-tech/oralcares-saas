import React from 'react';
import { Link } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { cn } from '@/lib/utils';
import { disabledState, focusRing } from './styles';

export type ButtonVariant = 'primary' | 'secondary' | 'tertiary' | 'destructive';
export type ButtonSize = 'sm' | 'md' | 'lg';

const VARIANT: Record<ButtonVariant, string> = {
  /* Navy: the one main action of a screen. */
  primary: 'bg-co-primary text-co-on-primary shadow-co-xs hover:bg-co-primary-hover active:bg-co-primary-active',
  /* Teal outline: a secondary action that still matters. */
  secondary: 'border border-co-accent bg-co-surface text-co-accent hover:bg-co-accent-soft active:bg-co-teal-100',
  /* Quiet: cancel, back, view. */
  tertiary: 'bg-transparent text-co-text-secondary hover:bg-co-slate-100 hover:text-co-ink active:bg-co-slate-200',
  destructive: 'bg-co-danger-solid text-white shadow-co-xs hover:bg-co-danger-fg active:bg-co-danger-fg',
};

const SIZE: Record<ButtonSize, string> = {
  sm: 'h-8 gap-1.5 px-3 text-co-sm',
  md: 'h-10 gap-2 px-4 text-co-base',
  lg: 'h-11 gap-2 px-5 text-co-md',
};

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: ButtonVariant;
  size?: ButtonSize;
  /** Shows a spinner, disables the button and sets `aria-busy`. */
  loading?: boolean;
  icon?: React.ComponentType<{ className?: string; 'aria-hidden'?: boolean }>;
  /** Renders a link (Inertia visit) styled as a button. */
  href?: string;
}

/**
 * The portal's button.
 *
 * One primary action per screen. A loading button ignores clicks, so a second
 * press cannot repeat the action.
 */
export const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(function Button(
  { variant = 'primary', size = 'md', loading = false, icon: Icon, href, className, children, disabled, type = 'button', ...rest },
  ref
) {
  const classes = cn(
    'inline-flex shrink-0 select-none items-center justify-center whitespace-nowrap rounded-co-md font-semibold transition-colors duration-co-fast',
    focusRing,
    disabledState,
    VARIANT[variant],
    SIZE[size],
    size !== 'sm' && 'min-h-co-touch sm:min-h-0',
    className
  );

  const content = (
    <>
      {loading ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden /> : Icon ? <Icon className="h-4 w-4" aria-hidden /> : null}
      {children}
    </>
  );

  if (href && !disabled && !loading) {
    return (
      <Link href={href} className={classes}>
        {content}
      </Link>
    );
  }

  return (
    <button ref={ref} type={type} className={classes} disabled={disabled || loading} aria-busy={loading || undefined} {...rest}>
      {content}
    </button>
  );
});

export interface IconButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement> {
  icon: React.ComponentType<{ className?: string; 'aria-hidden'?: boolean }>;
  /** Required: an icon alone has no name for a screen reader. */
  label: string;
  badge?: boolean | number;
}

/** A square icon-only button with an accessible name. */
export const IconButton = React.forwardRef<HTMLButtonElement, IconButtonProps>(function IconButton(
  { icon: Icon, label, badge, className, type = 'button', ...rest },
  ref
) {
  return (
    <button
      ref={ref}
      type={type}
      aria-label={label}
      title={label}
      className={cn(
        'relative inline-flex h-10 w-10 min-h-co-touch min-w-co-touch shrink-0 items-center justify-center rounded-co-md transition-colors duration-co-fast sm:min-h-0 sm:min-w-0',
        focusRing,
        disabledState,
        'text-co-text-secondary hover:bg-co-slate-100 hover:text-co-ink',
        className
      )}
      {...rest}
    >
      <Icon className="h-5 w-5" aria-hidden />
      {badge ? (
        <span className="absolute right-1.5 top-1.5 flex min-h-[8px] min-w-[8px] items-center justify-center rounded-full bg-co-danger-solid px-1 text-[10px] font-bold leading-none text-white ring-2 ring-co-surface">
          {typeof badge === 'number' ? (badge > 99 ? '99+' : badge) : null}
        </span>
      ) : null}
    </button>
  );
});
