import React from 'react';
import { cn } from '@/lib/utils';

/** A white surface with a hairline border and the lightest shadow. */
export function Card({ className, children, as: Tag = 'section', ...rest }: React.HTMLAttributes<HTMLElement> & { as?: React.ElementType }) {
  return (
    <Tag className={cn('rounded-co-lg border border-co-line bg-co-surface shadow-co-xs', className)} {...rest}>
      {children}
    </Tag>
  );
}

/** Title, optional description and actions, with the padding the card body expects. */
export function CardHeader({ title, description, actions, className }: { title: React.ReactNode; description?: React.ReactNode; actions?: React.ReactNode; className?: string }) {
  return (
    <div className={cn('flex flex-wrap items-start justify-between gap-3 border-b border-co-line px-5 py-4', className)}>
      <div className="min-w-0">
        <h2 className="text-co-md font-semibold text-co-ink">{title}</h2>
        {description && <p className="mt-0.5 text-co-sm text-co-text-muted">{description}</p>}
      </div>
      {actions && <div className="flex shrink-0 items-center gap-2">{actions}</div>}
    </div>
  );
}

export function CardBody({ className, children }: { className?: string; children: React.ReactNode }) {
  return <div className={cn('p-5', className)}>{children}</div>;
}

/**
 * One headline figure: label, value, and an optional hint or trend line.
 * The value is whatever string the caller formats; the card never computes it.
 */
export function SummaryCard({
  label,
  value,
  hint,
  icon: Icon,
  href,
  className,
}: {
  label: string;
  value: React.ReactNode;
  hint?: React.ReactNode;
  icon?: React.ComponentType<{ className?: string; 'aria-hidden'?: boolean }>;
  href?: string;
  className?: string;
}) {
  const body = (
    <Card as="div" className={cn('flex h-full items-start gap-4 p-4', href && 'transition-shadow duration-co-base hover:shadow-co-md', className)}>
      {Icon && (
        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-co-md bg-co-primary-soft text-co-primary-soft-text">
          <Icon className="h-5 w-5" aria-hidden />
        </span>
      )}
      <div className="min-w-0">
        <p className="text-co-xs font-semibold uppercase tracking-co-label text-co-text-muted">{label}</p>
        <p className="mt-1 truncate text-co-2xl font-bold tabular-nums text-co-ink">{value}</p>
        {hint && <p className="mt-0.5 text-co-sm text-co-text-muted">{hint}</p>}
      </div>
    </Card>
  );

  return href ? (
    <a href={href} className="block rounded-co-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-co-focus focus-visible:ring-offset-2">
      {body}
    </a>
  ) : (
    body
  );
}
