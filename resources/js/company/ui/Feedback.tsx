import React from 'react';
import { AlertCircle, AlertTriangle, CheckCircle2, Info, Loader2, X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { focusRing } from './styles';

export type Tone = 'neutral' | 'navy' | 'teal' | 'success' | 'warning' | 'danger';

const TONE: Record<Tone, string> = {
  neutral: 'bg-co-slate-100 text-co-slate-700 border-co-slate-200',
  navy: 'bg-co-navy-50 text-co-navy-700 border-co-navy-200',
  teal: 'bg-co-teal-50 text-co-teal-700 border-co-teal-200',
  success: 'bg-co-success-bg text-co-success-fg border-co-success-border',
  warning: 'bg-co-warning-bg text-co-warning-fg border-co-warning-border',
  danger: 'bg-co-danger-bg text-co-danger-fg border-co-danger-border',
};

const DOT: Record<Tone, string> = {
  neutral: 'bg-co-slate-500',
  navy: 'bg-co-navy-600',
  teal: 'bg-co-teal-600',
  success: 'bg-co-success-solid',
  warning: 'bg-co-warning-solid',
  danger: 'bg-co-danger-solid',
};

/** A small label. Colour is never the only signal: the text carries the meaning. */
export function Badge({ tone = 'neutral', className, children }: { tone?: Tone; className?: string; children: React.ReactNode }) {
  return (
    <span className={cn('inline-flex items-center rounded-co-full border px-2 py-0.5 text-co-xs font-semibold', TONE[tone], className)}>
      {children}
    </span>
  );
}

/** A dot plus a word: the status of a record. */
export function StatusIndicator({ tone = 'neutral', label, className }: { tone?: Tone; label: string; className?: string }) {
  return (
    <span className={cn('inline-flex items-center gap-2 text-co-sm font-medium text-co-text-secondary', className)}>
      <span className={cn('h-2 w-2 rounded-full', DOT[tone])} aria-hidden />
      {label}
    </span>
  );
}

const ALERT_ICON = { neutral: Info, navy: Info, teal: Info, success: CheckCircle2, warning: AlertTriangle, danger: AlertCircle } as const;

/** An inline message. `danger` and `warning` are announced at once; the rest politely. */
export function Alert({
  tone = 'navy',
  title,
  children,
  onDismiss,
  className,
}: {
  tone?: Tone;
  title?: string;
  children?: React.ReactNode;
  onDismiss?: () => void;
  className?: string;
}) {
  const Icon = ALERT_ICON[tone];
  const urgent = tone === 'danger' || tone === 'warning';

  return (
    <div role={urgent ? 'alert' : 'status'} className={cn('flex items-start gap-3 rounded-co-lg border p-4', TONE[tone], className)}>
      <Icon className="mt-0.5 h-5 w-5 shrink-0" aria-hidden />
      <div className="min-w-0 flex-1 text-co-sm">
        {title && <p className="font-semibold">{title}</p>}
        {children && <div className={cn(title && 'mt-1', 'text-co-ink/90')}>{children}</div>}
      </div>
      {onDismiss && (
        <button type="button" onClick={onDismiss} aria-label="Dismiss message" className={cn('rounded-co-sm p-1 hover:bg-black/5', focusRing)}>
          <X className="h-4 w-4" aria-hidden />
        </button>
      )}
    </div>
  );
}

/** An in-place spinner, for a region or a button that is working. */
export function Spinner({ label = 'Loading', className }: { label?: string; className?: string }) {
  return (
    <span role="status" className={cn('inline-flex items-center gap-2 text-co-sm text-co-text-muted', className)}>
      <Loader2 className="h-4 w-4 animate-spin" aria-hidden />
      <span>{label}</span>
    </span>
  );
}

/** A grey block that stands in for content while it loads. */
export function Skeleton({ className }: { className?: string }) {
  return <div aria-hidden className={cn('animate-pulse rounded-co-md bg-co-slate-200/70', className)} />;
}

/** A loading placeholder for a list or a table: announces itself once, draws rows. */
export function SkeletonRows({ rows = 5, className }: { rows?: number; className?: string }) {
  return (
    <div role="status" aria-label="Loading" className={cn('space-y-3', className)}>
      {Array.from({ length: rows }).map((_, index) => (
        <Skeleton key={index} className="h-10 w-full" />
      ))}
      <span className="sr-only">Loading</span>
    </div>
  );
}
