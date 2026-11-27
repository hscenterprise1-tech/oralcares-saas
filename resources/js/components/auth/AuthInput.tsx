import React, { useState } from 'react';
import { ArrowRight, Eye, EyeOff, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

export interface AuthInputProps extends React.InputHTMLAttributes<HTMLInputElement> {
  id: string;
  label: string;
  error?: string;
  isPassword?: boolean;
}

export function AuthInput({
  id,
  label,
  error,
  isPassword = false,
  required,
  className = '',
  type = 'text',
  ...props
}: AuthInputProps) {
  const [showPassword, setShowPassword] = useState(false);
  const inputType = isPassword ? (showPassword ? 'text' : 'password') : type;

  return (
    <div className="text-left">
      <label htmlFor={id} className="mb-1.5 block text-[12.5px] font-medium text-ovs-crm-text-secondary">
        {label}
        {required && <span className="ml-0.5 text-ovs-crm-accent-coral-text">*</span>}
      </label>

      <div className="relative">
        <input
          id={id}
          type={inputType}
          required={required}
          aria-invalid={!!error}
          aria-describedby={error ? `${id}-error` : undefined}
          className={cn(
            'h-12 w-full rounded-[16px] border border-ovs-crm-border bg-white px-4 text-[14px] text-ovs-crm-text-primary',
            'placeholder:text-ovs-crm-text-muted transition-[box-shadow,border-color] hover:border-ovs-crm-border-strong',
            'focus:border-ovs-crm-ink/30 focus:outline-none focus:ring-2 focus:ring-ovs-crm-ink/15',
            'disabled:cursor-not-allowed disabled:bg-ovs-crm-surface-inset disabled:text-ovs-crm-text-muted',
            isPassword && 'pr-12',
            error && 'ring-2 ring-ovs-crm-accent-coral/40',
            className
          )}
          {...props}
        />

        {isPassword && (
          <button
            type="button"
            onClick={() => setShowPassword(!showPassword)}
            aria-label={showPassword ? 'Hide password' : 'Show password as plain text'}
            className="absolute right-1.5 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full text-ovs-crm-text-muted hover:bg-ovs-crm-surface-inset hover:text-ovs-crm-text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25"
            disabled={props.disabled}
          >
            {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
          </button>
        )}
      </div>

      {error && (
        <p id={`${id}-error`} role="alert" className="mt-1.5 text-[12px] font-medium text-ovs-crm-accent-coral-text">
          {error}
        </p>
      )}
    </div>
  );
}

type AuthButtonProps = React.ButtonHTMLAttributes<HTMLButtonElement> & {
  loading?: boolean;
  icon?: LucideIcon;
  tone?: 'primary' | 'secondary';
  /** Renders a plain link styled as the button — a full page load, which suits an error page. */
  href?: string;
  target?: string;
};

/** The black pill for the page's one action, the white pill for the other. */
export function AuthButton({
  children,
  loading = false,
  icon: Icon,
  tone = 'primary',
  href,
  target,
  className = '',
  disabled,
  ...props
}: AuthButtonProps) {
  const classes = cn(
    'crm-lift relative flex h-[52px] w-full items-center justify-center gap-2 rounded-full px-14 text-[14px] font-semibold',
    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25',
    'disabled:pointer-events-none disabled:opacity-45',
    tone === 'primary'
      ? 'bg-ovs-crm-ink text-white hover:bg-ovs-crm-ink-soft'
      : 'border border-ovs-crm-border bg-white text-ovs-crm-text-primary hover:border-ovs-crm-border-strong hover:bg-ovs-crm-surface-inset',
    className
  );

  const inner = (
    <>
      {Icon && <Icon className="h-4 w-4" aria-hidden="true" />}
      {children}
      {tone === 'primary' && (
        <span className="absolute right-1.5 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white text-ovs-crm-ink" aria-hidden="true">
          <ArrowRight className="h-4 w-4" />
        </span>
      )}
    </>
  );

  if (href) {
    return (
      <a href={href} target={target} rel={target === '_blank' ? 'noopener noreferrer' : undefined} className={classes}>
        {inner}
      </a>
    );
  }

  return (
    <button disabled={disabled || loading} className={classes} {...props}>
      {loading ? <span className="animate-pulse">Working…</span> : inner}
    </button>
  );
}

/** The quiet link under a form: back to sign-in, forgot password, sign out. */
export function AuthLink({
  icon: Icon,
  href,
  onClick,
  children,
}: {
  icon?: LucideIcon;
  href?: string;
  onClick?: () => void;
  children: React.ReactNode;
}) {
  const classes =
    'inline-flex min-h-9 items-center justify-center gap-1.5 rounded-full px-3 text-[13px] font-medium text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/25';

  const inner = (
    <>
      {Icon && <Icon className="h-3.5 w-3.5" aria-hidden="true" />}
      {children}
    </>
  );

  return (
    <div className="text-center">
      {href ? (
        <a href={href} className={classes}>
          {inner}
        </a>
      ) : (
        <button type="button" onClick={onClick} className={classes}>
          {inner}
        </button>
      )}
    </div>
  );
}

export function AuthAlert({ type = 'error', message }: { type?: 'error' | 'success'; message: string }) {
  if (!message) {
    return null;
  }

  return (
    <div
      role={type === 'error' ? 'alert' : 'status'}
      className={cn(
        'rounded-[16px] border px-4 py-3 text-left text-[12.5px] font-medium leading-relaxed',
        type === 'error' ? 'border-red-200 bg-red-50 text-red-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'
      )}
    >
      {message}
    </div>
  );
}

/** Back to where the visitor came from, or the dashboard when there is nowhere to go back to. */
export function goBack(): void {
  if (window.history.length > 1) {
    window.history.back();

    return;
  }

  window.location.assign('/company/dashboard');
}
