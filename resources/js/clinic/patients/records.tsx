import { useEffect, useRef, useState, type ReactNode } from 'react';
import { ChevronLeft, ChevronRight, type LucideIcon } from 'lucide-react';
import { ERROR_COPY, type ClinicHttpErrorKind } from '@/clinic/http';
import { AppleStat, type AppleTone } from '@/clinic/ui/AppleStat';
import { cn } from '@/lib/utils';
import { BALANCED_GRID, balancedCells } from '@/clinic/ui/balanced';
import { Chip, ErrorBlock, FOCUS, PButton, SkeletonRows, scrollToCurrent, type Tone } from './kit';

/*
 * The layouts a patient record's tabs are built from: a row of figures, a
 * switch between parts, a table that becomes cards, a dated list and a rail.
 * Presentation only; nothing here loads data or decides access.
 */

export function money(value: number | null | undefined): string {
  return `₹${Number(value ?? 0).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;
}

export function day(iso: string | null | undefined): string | null {
  if (!iso) {
    return null;
  }
  const date = new Date(iso.length === 10 ? `${iso}T00:00:00` : iso);

  return Number.isNaN(date.getTime()) ? iso : date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
}

export function time(iso: string | null | undefined): string {
  if (!iso) {
    return '';
  }
  const date = new Date(iso);

  return Number.isNaN(date.getTime()) ? '' : date.toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' });
}

export function when(iso: string | null | undefined): string | null {
  return iso ? [day(iso), time(iso)].filter(Boolean).join(', ') : null;
}

const ACRONYMS: Record<string, string> = { sms: 'SMS', whatsapp: 'WhatsApp', upi: 'UPI' };

export function humanize(value: string | null | undefined): string {
  return ACRONYMS[value ?? ''] ?? (value ?? '').replace(/_/g, ' ').replace(/^\w/, (letter) => letter.toUpperCase());
}

export type Figure = { label: string; value: ReactNode; note?: string | null; icon: LucideIcon; tone: AppleTone; onClick?: () => void; active?: boolean };

/** The figures over a tab, as the Dashboard draws them: even rows, the last one sharing the width between its cards. */
export function Figures({ items, label }: { items: Figure[]; label: string }) {
  if (items.length === 0) {
    return null;
  }

  const cells = balancedCells(items.length);

  return (
    <ul aria-label={label} className={BALANCED_GRID}>
      {items.map((item, index) => (
        <li key={item.label} className={cn('min-w-0', cells[index])}>
          <AppleStat className="h-full w-full" tone={item.tone} icon={item.icon} label={item.label} value={item.value} note={item.note ?? undefined} onClick={item.onClick} active={item.active} description={item.label} />
        </li>
      ))}
    </ul>
  );
}

/** A switch between the parts of a tab. */
export function Segments<T extends string>({ value, options, onChange, label, stretch = false }: { value: T; options: { key: T; label: string; count?: number | null }[]; onChange: (key: T) => void; label: string; stretch?: boolean }) {
  const row = useRef<HTMLDivElement>(null);
  useEffect(() => scrollToCurrent(row.current, '[aria-pressed="true"]'), [value]);
  if (options.length < 2) {
    return null;
  }

  return (
    <div ref={row} role="group" aria-label={label} className={cn('flex min-w-0 max-w-full gap-0.5 overflow-x-auto rounded-[22px] bg-[#E6F0EE] p-1 [scrollbar-width:none]', stretch && 'w-full')}>
      {options.map((option) => {
        const on = option.key === value;

        return (
          <button
            key={option.key}
            type="button"
            aria-pressed={on}
            onClick={() => onChange(option.key)}
            className={cn('inline-flex min-h-10 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-[18px] px-3 text-[13px] font-bold transition-colors [@media(pointer:coarse)]:min-h-11', stretch && 'flex-1 justify-center', FOCUS, on ? 'bg-white text-[#063F3B] shadow-[0_2px_8px_-3px_rgba(6,63,59,0.35)]' : 'text-[#475569] hover:text-[#063F3B]')}
          >
            {option.label}
            {option.count !== undefined && option.count !== null && <span className={cn('tabular-nums', on ? 'text-[#0F766E]' : 'text-[#6E6E73]')}>{option.count}</span>}
          </button>
        );
      })}
    </div>
  );
}

/** What a part shows while its records are on the way, or why they are not. */
export function Loading({ error, onRetry, rows = 4 }: { error: ClinicHttpErrorKind | null; onRetry?: () => void; rows?: number }) {
  if (error === 'forbidden') {
    return <p className="rounded-2xl bg-[#F6F9F9] px-4 py-3 text-[13px] font-semibold text-[#6E6E73]">You don’t have access to this.</p>;
  }
  if (error) {
    return <ErrorBlock onRetry={onRetry}>{ERROR_COPY[error]}</ErrorBlock>;
  }

  return <SkeletonRows rows={rows} />;
}

export function Pages({ page, last, onPage, busy }: { page: number; last: number; onPage: (page: number) => void; busy?: boolean }) {
  if (last <= 1) {
    return null;
  }

  return (
    <nav aria-label="Pages" className="mt-4 flex items-center justify-between gap-3">
      <PButton variant="small" icon={ChevronLeft} disabled={page <= 1 || busy} onClick={() => onPage(page - 1)}>
        Newer
      </PButton>
      <span className="text-[13px] font-semibold text-[#6E6E73]">
        Page {page} of {last}
      </span>
      <PButton variant="small" disabled={page >= last || busy} onClick={() => onPage(page + 1)}>
        Older <ChevronRight className="h-4 w-4" aria-hidden="true" />
      </PButton>
    </nav>
  );
}

export type Column<Row> = {
  key: string;
  label: string;
  /** Width and alignment on the table. */
  className?: string;
  cell: (row: Row) => ReactNode;
  /** The card's heading; exactly one column should be. */
  head?: boolean;
  /** Left out of the card when it has nothing to say. */
  optional?: (row: Row) => boolean;
};

/** A table from a wide screen, one card per row below it. Never a sideways scroll. */
export function Records<Row>({ rows, columns, rowKey, actions, label, busy }: { rows: Row[]; columns: Column<Row>[]; rowKey: (row: Row) => string | number; actions?: (row: Row) => ReactNode; label: string; busy?: boolean }) {
  const head = columns.find((column) => column.head) ?? columns[0];
  const rest = columns.filter((column) => column !== head);

  return (
    <div className={cn(busy && 'opacity-60')}>
      <table aria-label={label} className="hidden w-full table-fixed text-left lg:table">
        <thead>
          <tr className="border-b border-[#E6EFED] text-[12px] font-bold uppercase tracking-wide text-[#475569]">
            {columns.map((column) => (
              <th key={column.key} scope="col" className={cn('px-3 py-2.5 first:pl-1', column.className)}>
                {column.label}
              </th>
            ))}
            {actions && (
              <th scope="col" className="w-[18%] px-1 py-2.5">
                <span className="sr-only">Actions</span>
              </th>
            )}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={rowKey(row)} className="border-b border-[#EEF4F3] align-middle last:border-0 hover:bg-[#FAFDFC]">
              {columns.map((column) => (
                <td key={column.key} className={cn('break-words px-3 py-3 text-[13.5px] first:pl-1', column === head && 'font-bold', column.className)}>
                  {column.cell(row)}
                </td>
              ))}
              {actions && (
                <td className="px-1 py-3">
                  <div className="flex flex-wrap justify-end gap-1.5">{actions(row)}</div>
                </td>
              )}
            </tr>
          ))}
        </tbody>
      </table>

      <ul aria-label={label} className="grid gap-3 md:grid-cols-2 lg:hidden">
        {rows.map((row) => (
          <li key={rowKey(row)} className="flex min-w-0 flex-col gap-2.5 rounded-[18px] border border-[#E6EFED] p-3.5">
            <div className="break-words text-[14.5px] font-bold">{head.cell(row)}</div>
            <dl className="grid grid-cols-2 gap-2">
              {rest
                .filter((column) => !column.optional?.(row))
                .map((column) => (
                  <div key={column.key} className="min-w-0">
                    <dt className="text-[12px] font-semibold text-[#6E6E73]">{column.label}</dt>
                    <dd className="break-words text-[13.5px] font-semibold">{column.cell(row)}</dd>
                  </div>
                ))}
            </dl>
            {actions && <div className="mt-auto flex flex-wrap gap-1.5">{actions(row)}</div>}
          </li>
        ))}
      </ul>
    </div>
  );
}

const DATE_TONE: Record<Tone, string> = {
  teal: 'bg-[#F0FDFA] text-[#0F766E]',
  blue: 'bg-[#EFF6FF] text-[#1D4ED8]',
  violet: 'bg-[#F5F3FF] text-[#6D28D9]',
  amber: 'bg-[#FFFBEB] text-[#B45309]',
  rose: 'bg-[#FFF1F2] text-[#BE123C]',
  green: 'bg-[#ECFDF5] text-[#047857]',
  slate: 'bg-[#F1F5F9] text-[#334155]',
};

/** A calendar leaf for a dated record. */
export function DateTile({ date, tone = 'teal' }: { date: string | null | undefined; tone?: Tone }) {
  const at = date ? new Date(date.length === 10 ? `${date}T00:00:00` : date) : null;
  const valid = at !== null && !Number.isNaN(at.getTime());

  return (
    <span aria-hidden="true" className={cn('grid h-14 w-14 shrink-0 place-content-center rounded-2xl text-center', DATE_TONE[tone])}>
      <span className="text-[20px] font-bold leading-6 tabular-nums">{valid ? at.getDate() : '–'}</span>
      <span className="text-[12px] font-bold uppercase leading-3">{valid ? at.toLocaleDateString('en-IN', { month: 'short' }) : ''}</span>
      <span className="text-[12px] font-semibold leading-3 opacity-80">{valid ? at.getFullYear() : ''}</span>
    </span>
  );
}

/** One dated record: its leaf, what it is, its state, and what can be done. */
export function DatedRow({ date, tone, title, meta, chips, actions, children }: { date: string | null | undefined; tone?: Tone; title: ReactNode; meta?: ReactNode; chips?: ReactNode; actions?: ReactNode; children?: ReactNode }) {
  return (
    <li className="flex min-w-0 gap-3 rounded-[18px] border border-[#E6EFED] p-3">
      <DateTile date={date} tone={tone} />
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-start justify-between gap-2">
          <div className="min-w-0">
            <p className="break-words text-[14.5px] font-bold leading-5">{title}</p>
            {meta && <p className="mt-0.5 break-words text-[12.5px] text-[#6E6E73]">{meta}</p>}
          </div>
          {chips && <div className="flex flex-wrap gap-1.5">{chips}</div>}
        </div>
        {children && <div className="mt-2 text-[13px] text-[#475569]">{children}</div>}
        {actions && <div className="mt-2.5 flex flex-wrap gap-1.5">{actions}</div>}
      </div>
    </li>
  );
}

/** A heading over a run of records. */
export function RunHeading({ children, count }: { children: ReactNode; count?: number }) {
  return (
    <h3 className="mb-2 mt-4 flex items-center gap-2 text-[12px] font-bold uppercase tracking-[0.06em] text-[#475569] first:mt-0">
      {children}
      {count !== undefined && <Chip tone="slate">{count}</Chip>}
    </h3>
  );
}

/** Long lists open a few at a time. */
export function useShowMore<Row>(rows: Row[], first = 6): { shown: Row[]; more: ReactNode } {
  const [all, setAll] = useState(false);

  return {
    shown: all ? rows : rows.slice(0, first),
    more:
      rows.length > first ? (
        <button type="button" aria-expanded={all} onClick={() => setAll(!all)} className={cn('mt-3 min-h-10 w-full rounded-full text-[13px] font-bold text-[#0F766E] hover:bg-[#F0FDFA]', FOCUS)}>
          {all ? 'Show fewer' : `Show all ${rows.length}`}
        </button>
      ) : null,
  };
}
