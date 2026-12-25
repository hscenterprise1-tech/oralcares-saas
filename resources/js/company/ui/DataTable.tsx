import React from 'react';
import { Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown, ChevronLeft, ChevronRight } from 'lucide-react';
import { cn } from '@/lib/utils';
import { SkeletonRows } from './Feedback';
import { ErrorState } from './States';
import { focusRing } from './styles';

export type SortDirection = 'asc' | 'desc';

export interface Column<T> {
  key: string;
  header: string;
  cell: (row: T) => React.ReactNode;
  sortable?: boolean;
  align?: 'left' | 'right';
  className?: string;
  /** The row's title on a phone. Exactly one column should be primary. */
  primary?: boolean;
  /** Left out of the phone card (secondary detail). */
  hideOnMobile?: boolean;
}

export interface DataTableProps<T> {
  columns: Column<T>[];
  rows: T[];
  rowKey: (row: T) => string | number;
  /** Names the table for a screen reader. */
  caption: string;
  sort?: { key: string; direction: SortDirection } | null;
  onSort?: (key: string) => void;
  loading?: boolean;
  error?: string | null;
  onRetry?: () => void;
  /** Shown when there are no rows and no filter is active. */
  empty?: React.ReactNode;
  /** Shown when there are no rows because a search or filter matched nothing. */
  noResults?: React.ReactNode;
  filtered?: boolean;
  onRowClick?: (row: T) => void;
  footer?: React.ReactNode;
  className?: string;
}

/**
 * The portal's table.
 *
 * A real `<table>` from the medium breakpoint up, with sortable headers
 * (`aria-sort`) and a caption. On a phone every row becomes a labelled card, so
 * nothing needs sideways scrolling and no value is cut off. Loading, error,
 * empty and no-results are drawn by the table itself.
 */
export function DataTable<T>({ columns, rows, rowKey, caption, sort, onSort, loading, error, onRetry, empty, noResults, filtered, onRowClick, footer, className }: DataTableProps<T>) {
  if (error) {
    return <ErrorState title="The list could not be loaded" description={error} onRetry={onRetry} compact />;
  }

  if (loading) {
    return <SkeletonRows rows={6} className="p-4" />;
  }

  if (rows.length === 0) {
    return <>{filtered ? noResults : empty}</>;
  }

  const primary = columns.find((column) => column.primary) ?? columns[0];
  const secondary = columns.filter((column) => column !== primary && !column.hideOnMobile);

  return (
    <div className={className}>
      <div className="hidden overflow-x-auto md:block">
        <table className="w-full border-collapse text-left text-co-base">
          <caption className="sr-only">{caption}</caption>
          <thead>
            <tr className="border-b border-co-line bg-co-surface-subtle">
              {columns.map((column) => {
                const active = sort?.key === column.key;
                const ariaSort = active ? (sort?.direction === 'asc' ? 'ascending' : 'descending') : column.sortable ? 'none' : undefined;

                return (
                  <th key={column.key} scope="col" aria-sort={ariaSort} className={cn('px-4 py-3 text-co-xs font-semibold uppercase tracking-co-label text-co-text-muted', column.align === 'right' && 'text-right', column.className)}>
                    {column.sortable && onSort ? (
                      <button type="button" onClick={() => onSort(column.key)} className={cn('-mx-1 inline-flex items-center gap-1 rounded-co-sm px-1 uppercase hover:text-co-ink', focusRing)}>
                        {column.header}
                        {active ? sort?.direction === 'asc' ? <ArrowUp className="h-3.5 w-3.5" aria-hidden /> : <ArrowDown className="h-3.5 w-3.5" aria-hidden /> : <ArrowUpDown className="h-3.5 w-3.5 opacity-50" aria-hidden />}
                      </button>
                    ) : (
                      column.header
                    )}
                  </th>
                );
              })}
            </tr>
          </thead>
          <tbody className="divide-y divide-co-line">
            {rows.map((row) => (
              <tr
                key={rowKey(row)}
                onClick={onRowClick ? () => onRowClick(row) : undefined}
                className={cn('transition-colors duration-co-fast hover:bg-co-surface-subtle', onRowClick && 'cursor-pointer')}
              >
                {columns.map((column) => (
                  <td key={column.key} className={cn('px-4 py-3 align-middle text-co-ink', column.align === 'right' && 'text-right tabular-nums', column.className)}>
                    {column.cell(row)}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <ul className="divide-y divide-co-line md:hidden" aria-label={caption}>
        {rows.map((row) => (
          <li key={rowKey(row)} className="space-y-2 px-4 py-3" onClick={onRowClick ? () => onRowClick(row) : undefined}>
            <div className="text-co-base font-semibold text-co-ink">{primary.cell(row)}</div>
            <dl className="grid grid-cols-[minmax(0,7rem)_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-co-sm">
              {secondary.map((column) => (
                <React.Fragment key={column.key}>
                  <dt className="text-co-text-muted">{column.header}</dt>
                  <dd className="min-w-0 break-words text-co-ink">{column.cell(row)}</dd>
                </React.Fragment>
              ))}
            </dl>
          </li>
        ))}
      </ul>
      {footer}
    </div>
  );
}

/* ───────────── Toolbar ───────────── */

/** Search on the left, filters beside it, actions on the right; stacked on a phone. */
export function TableToolbar({ search, filters, actions, className }: { search?: React.ReactNode; filters?: React.ReactNode; actions?: React.ReactNode; className?: string }) {
  return (
    <div className={cn('flex flex-col gap-3 border-b border-co-line p-4 sm:flex-row sm:items-center', className)}>
      {search && <div className="sm:w-72">{search}</div>}
      {filters && <div className="flex flex-1 flex-wrap items-center gap-2">{filters}</div>}
      {actions && <div className="flex shrink-0 items-center gap-2 sm:ml-auto">{actions}</div>}
    </div>
  );
}

/* ───────────── Pagination ───────────── */

export interface PaginatorLink {
  url: string | null;
  label: string;
  active: boolean;
}

/** Reads a Laravel paginator (`links`, `from`, `to`, `total`) or plain page numbers. */
export function Pagination({
  page,
  lastPage,
  from,
  to,
  total,
  hrefFor,
  onPageChange,
  className,
}: {
  page: number;
  lastPage: number;
  from?: number | null;
  to?: number | null;
  total?: number;
  /** Returns the address of a page; used when the list is paginated by the server. */
  hrefFor?: (page: number) => string;
  onPageChange?: (page: number) => void;
  className?: string;
}) {
  if (lastPage <= 1 && !total) {
    return null;
  }

  const go = (target: number, label: string, icon: React.ReactNode, disabled: boolean) => {
    const classes = cn(
      'inline-flex h-9 min-w-9 items-center justify-center gap-1 rounded-co-md border border-co-line-strong bg-co-surface px-3 text-co-sm font-semibold text-co-ink hover:bg-co-slate-100',
      focusRing,
      disabled && 'pointer-events-none opacity-40'
    );

    return hrefFor && !disabled ? (
      <Link href={hrefFor(target)} preserveScroll aria-label={label} className={classes}>
        {icon}
      </Link>
    ) : (
      <button type="button" aria-label={label} disabled={disabled} onClick={() => onPageChange?.(target)} className={classes}>
        {icon}
      </button>
    );
  };

  return (
    <nav aria-label="Pagination" className={cn('flex flex-wrap items-center justify-between gap-3 border-t border-co-line px-4 py-3', className)}>
      <p className="text-co-sm text-co-text-muted" aria-live="polite">
        {total !== undefined && from && to ? `Showing ${from}–${to} of ${total}` : `Page ${page} of ${lastPage}`}
      </p>
      <div className="flex items-center gap-2">
        {go(page - 1, 'Previous page', <ChevronLeft className="h-4 w-4" aria-hidden />, page <= 1)}
        <span className="px-2 text-co-sm font-semibold text-co-ink" aria-current="page">
          {page} / {lastPage}
        </span>
        {go(page + 1, 'Next page', <ChevronRight className="h-4 w-4" aria-hidden />, page >= lastPage)}
      </div>
    </nav>
  );
}
