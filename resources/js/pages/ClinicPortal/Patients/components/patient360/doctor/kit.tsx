import type { ReactNode } from 'react';
import { ChevronRight, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { ERROR_COPY, type ClinicHttpErrorKind } from '@/clinic/http';
import { BTN, FOCUS } from '../v2/ui';

/*
 * The dentist's Patient 360 pieces: navy type on white cards, one soft tint per
 * subject, and cards that are wholly clickable. Nothing here loads data.
 */

export const CARD = 'min-w-0 rounded-[22px] border border-[#E7EEF6] bg-white shadow-[0_1px_2px_rgba(11,37,69,0.04),0_20px_40px_-30px_rgba(11,37,69,0.4)]';
export const NAVY = 'text-[#0B2545]';
export const EYEBROW = 'text-[10.5px] font-bold uppercase tracking-[0.09em]';

export type Status = 'done' | 'now' | 'wait' | 'planned' | 'urgent' | 'plain';
const STATUS: Record<Status, string> = {
  done: 'bg-[#E3F7EA] text-[#166534]',
  now: 'bg-[#DDF5FA] text-[#0E6E8C]',
  wait: 'bg-[#FFF0D9] text-[#92500A]',
  planned: 'bg-[#EDF2F8] text-[#475569]',
  urgent: 'bg-[#FFE7EB] text-[#AE1E3A]',
  plain: 'bg-[#EDF2F8] text-[#475569]',
};

export const Chip = ({ status = 'plain', children, className }: { status?: Status; children: ReactNode; className?: string }) => (
  <span className={cn('inline-flex max-w-full items-center gap-1 rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold [overflow-wrap:anywhere]', STATUS[status], className)}>{children}</span>
);

export type Tint = 'teal' | 'cyan' | 'amber' | 'green' | 'violet' | 'blue' | 'slate' | 'rose';
export const TINT: Record<Tint, string> = {
  teal: 'bg-[#DCF4EF] text-[#0F766E]',
  cyan: 'bg-[#DAF4FA] text-[#0E7490]',
  amber: 'bg-[#FFEFD3] text-[#B45309]',
  green: 'bg-[#E0F6E8] text-[#15803D]',
  violet: 'bg-[#EEE8FE] text-[#6D28D9]',
  blue: 'bg-[#E3ECFE] text-[#1D4ED8]',
  slate: 'bg-[#EDF2F8] text-[#475569]',
  rose: 'bg-[#FFE6EA] text-[#BE123C]',
};

export const Icon = ({ icon: Glyph, tint, small }: { icon: LucideIcon; tint: Tint; small?: boolean }) => (
  <span aria-hidden="true" className={cn('grid shrink-0 place-items-center', small ? 'h-8 w-8 rounded-xl' : 'h-10 w-10 rounded-2xl', TINT[tint])}>
    <Glyph className={small ? 'h-4 w-4' : 'h-5 w-5'} strokeWidth={1.9} />
  </span>
);

const WASH: Partial<Record<Tint, string>> = {
  amber: 'bg-gradient-to-br from-[#FFF6E6] via-white to-white',
  rose: 'bg-gradient-to-br from-[#FFF0F2] via-white to-white',
  violet: 'bg-gradient-to-br from-[#F4F0FF] via-white to-white',
  green: 'bg-gradient-to-br from-[#ECFBF1] via-white to-white',
  blue: 'bg-gradient-to-br from-[#EEF4FF] via-white to-white',
};

/** A compact card that opens somewhere: the whole card is the button. Its content is phrasing only. */
export function Tap({ title, icon, tint, aside, onOpen, children, className }: { title: string; icon: LucideIcon; tint: Tint; aside?: ReactNode; onOpen: () => void; children: ReactNode; className?: string }) {
  return (
    <button type="button" onClick={onOpen} className={cn(CARD, WASH[tint], 'group flex h-full w-full flex-col p-4 text-left transition duration-200 hover:border-[#9FD3E0] motion-safe:hover:-translate-y-0.5', FOCUS, className)}>
      <span className="flex items-center gap-2.5">
        <Icon icon={icon} tint={tint} small />
        <span className={cn('min-w-0 flex-1 truncate text-[13.5px] font-bold', NAVY)}>{title}</span>
        {aside}
        <ChevronRight className="h-4 w-4 shrink-0 text-[#A8B7C9] transition group-hover:translate-x-0.5 group-hover:text-[#0891B2]" aria-hidden="true" />
      </span>
      <span className="mt-2.5 flex flex-col gap-1 text-[12.5px] leading-[18px] text-[#4A5B73] [overflow-wrap:anywhere]">{children}</span>
    </button>
  );
}

export const Main = ({ children }: { children: ReactNode }) => <span className={cn('text-[14px] font-bold leading-5', NAVY)}>{children}</span>;

export function Section({ title, icon, tint, aside, children, className, id }: { title: string; icon: LucideIcon; tint: Tint; aside?: ReactNode; children: ReactNode; className?: string; id?: string }) {
  return (
    <section id={id} aria-label={title} className={cn(CARD, 'scroll-mt-32 p-4 sm:p-5', className)}>
      <header className="mb-3.5 flex flex-wrap items-center gap-2.5">
        <Icon icon={icon} tint={tint} small />
        <h2 className={cn('min-w-[150px] flex-1 text-[15px] font-bold tracking-[-0.01em] [overflow-wrap:anywhere]', NAVY)}>{title}</h2>
        {aside}
      </header>
      {children}
    </section>
  );
}

export function SubTabs<T extends string>({ options, value, onChange, label = 'Part of this section' }: { options: [T, string][]; value: T; onChange: (value: T) => void; label?: string }) {
  return (
    <div role="group" aria-label={label} className="inline-flex max-w-full flex-wrap gap-1 rounded-2xl bg-[#E9F0F6] p-1">
      {options.map(([key, text]) => (
        <button key={key} type="button" aria-pressed={value === key} onClick={() => onChange(key)} className={cn('h-9 rounded-xl px-3.5 text-[12.5px] font-semibold transition', FOCUS, value === key ? 'bg-white text-[#0B2545] shadow-[0_2px_8px_-2px_rgba(11,37,69,0.25)]' : 'text-[#5B6B82] hover:text-[#0B2545]')}>
          {text}
        </button>
      ))}
    </div>
  );
}

export function Empty({ icon, title, note, children }: { icon: LucideIcon; title: string; note: string; children?: ReactNode }) {
  return (
    <div className="flex flex-col items-center gap-2 rounded-2xl border border-dashed border-[#C9D9E4] bg-gradient-to-b from-[#F7FBFD] to-white px-4 py-7 text-center">
      <Icon icon={icon} tint="cyan" />
      <p className={cn('text-[14px] font-bold', NAVY)}>{title}</p>
      <p className="max-w-[360px] text-[12.5px] text-[#5B6B82]">{note}</p>
      {children && <div className="mt-1 flex flex-wrap justify-center gap-2">{children}</div>}
    </div>
  );
}

/** A part still on its way (bones), or one that could not be loaded (why, and a way to try again). */
export function Waiting({ error, onRetry, lines = 3 }: { error: ClinicHttpErrorKind | null; onRetry?: () => void; lines?: number }) {
  if (error === 'forbidden') {
    return <p className="text-[13px] text-[#5B6B82]">You don’t have access to this.</p>;
  }
  if (error) {
    return (
      <div role="alert" className="flex flex-col items-center gap-2 rounded-2xl bg-[#FFF5F6] px-4 py-6 text-center">
        <p className="text-[13px] font-semibold text-[#AE1E3A]">{ERROR_COPY[error]}</p>
        {onRetry && <button type="button" onClick={onRetry} className={BTN}>Try again</button>}
      </div>
    );
  }

  return (
    <div role="status" aria-label="Loading" className="space-y-2.5">
      {Array.from({ length: lines }, (_, index) => <span key={index} className={cn('block h-10 rounded-xl bg-[#E6EDF4] motion-safe:animate-pulse', index === lines - 1 && 'w-2/3')} />)}
    </div>
  );
}

export function Row({ icon, tint, title, meta, aside, lead, children }: { icon?: LucideIcon; tint?: Tint; title: ReactNode; meta?: ReactNode; aside?: ReactNode; lead?: ReactNode; children?: ReactNode }) {
  return (
    <li className="rounded-2xl border border-[#EDF2F8] px-3 py-2.5 transition hover:border-[#CFE4EE] hover:bg-[#FAFDFE]">
      <div className="flex flex-wrap items-center gap-3">
        {lead ?? (icon && <Icon icon={icon} tint={tint ?? 'slate'} small />)}
        <div className="min-w-[160px] flex-1 [overflow-wrap:anywhere]">
          <p className={cn('text-[13.5px] font-semibold', NAVY)}>{title}</p>
          {meta && <p className="text-[12px] text-[#5B6B82]">{meta}</p>}
        </div>
        {aside && <div className="flex flex-wrap items-center gap-1.5">{aside}</div>}
      </div>
      {children}
    </li>
  );
}

export const DateTile = ({ date, tint }: { date: string; tint: Tint }) => {
  const at = new Date(date.length === 10 ? `${date}T00:00:00` : date);

  return (
    <span className={cn('grid h-12 w-12 shrink-0 place-content-center rounded-2xl text-center', TINT[tint])}>
      <span className="text-[18px] font-extrabold leading-5">{Number.isNaN(at.getTime()) ? '–' : at.getDate()}</span>
      <span className="text-[10px] font-bold uppercase tracking-wide">{Number.isNaN(at.getTime()) ? '' : at.toLocaleDateString('en-IN', { month: 'short' })}</span>
    </span>
  );
};
