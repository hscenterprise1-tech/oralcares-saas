import type { ReactNode } from 'react';
import { router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { Branch } from '../BranchDialog';

/** `BranchController::show`: the server is the contract. */
export interface Person {
  id: number;
  name: string;
  role: string | null;
  is_doctor: boolean;
  is_primary: boolean;
  has_login: boolean;
}

export interface Room {
  id: number;
  name: string;
  key: string;
  type: string;
  floor: string | null;
  is_active: boolean;
  parent_id: number | null;
  doctors: string[];
}

export interface DoctorPlace {
  id: number;
  name: string;
  floor: string | null;
  room_id: number | null;
  url: string;
}

export interface Floor {
  name: string;
  active: boolean;
  rooms: number;
  doctors: number;
}

export interface SpecialDay {
  date: string;
  is_closed: boolean;
  open_time: string | null;
  close_time: string | null;
  note: string | null;
}

export interface HolidayRow {
  id: number;
  name: string;
  date: string;
  repeats_yearly: boolean;
  all_branches: boolean;
  editable: boolean;
}

export interface CheckIn {
  priority: boolean;
  priorities: string[];
  queue: boolean;
  show_fee: boolean;
}

export interface Workspace {
  links: {
    branches: string;
    rooms: string;
    self: string;
    floors: string;
    special_hours: string;
    hours: string;
    queue: string;
    layout: string;
    rooms_store: string;
    departments_store: string;
    departments: string;
    holiday_store: string;
    holiday_delete: string;
    holiday_calendar: string;
    staff: string | null;
  };
  branch: Branch;
  people: Person[];
  rooms: Room[];
  nesting: boolean;
  doctorPlaces: DoctorPlace[];
  floors: Floor[];
  floorsOffered: boolean;
  floorsEnabled: boolean;
  roomsEnabled: boolean;
  departments: { id: number; name: string; is_active: boolean; people: string[] }[];
  breaks: Record<string, [string, string] | null>;
  queueSettings: { own: boolean; clinic: CheckIn; effective: CheckIn; priorities: { value: string; label: string }[] };
  specialHours: SpecialDay[];
  holidays: { date: string; name: string }[];
  holidayRows: HolidayRow[];
  calendarDays: string[];
  branchOptions: { id: number; name: string; url: string }[];
  staffOptions: { id: number; name: string }[];
  canManageAll: boolean;
  today: string;
}

export const COLOURS = {
  teal: 'from-[#0F766E] to-[#0891B2]',
  rose: 'from-[#E11D48] to-[#F97316]',
  violet: 'from-[#7C3AED] to-[#4F46E5]',
  blue: 'from-[#2563EB] to-[#0EA5E9]',
  amber: 'from-[#B45309] to-[#EA580C]',
  green: 'from-[#047857] to-[#16A34A]',
  pink: 'from-[#BE185D] to-[#DB2777]',
  slate: 'from-[#334155] to-[#0F766E]',
} as const;

export const TINTS: Record<keyof typeof COLOURS, string> = {
  teal: 'bg-[#E6F7F4]',
  rose: 'bg-[#FFF0EE]',
  violet: 'bg-[#F1EEFF]',
  blue: 'bg-[#EAF3FF]',
  amber: 'bg-[#FFF3E6]',
  green: 'bg-[#E9F9EF]',
  pink: 'bg-[#FDEEF6]',
  slate: 'bg-[#EEF2F6]',
};

export type Colour = keyof typeof COLOURS;

export const SURFACE = 'rounded-[22px] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(6,63,59,0.45)]';

export function Tile({ icon: Icon, colour, size = 'md' }: { icon: LucideIcon; colour: Colour; size?: 'sm' | 'md' }) {
  return (
    <span aria-hidden="true" className={cn('grid shrink-0 place-items-center bg-gradient-to-br text-white', COLOURS[colour], size === 'sm' ? 'h-8 w-8 rounded-[10px]' : 'h-11 w-11 rounded-[14px]')}>
      <Icon className={size === 'sm' ? 'h-4 w-4' : 'h-5 w-5'} />
    </span>
  );
}

/** A card with an icon tile beside its heading. */
export function Panel({ icon, colour, title, note, action, actionClassName, children, className }: { icon: LucideIcon; colour: Colour; title: string; note?: string; action?: ReactNode; actionClassName?: string; children?: ReactNode; className?: string }) {
  return (
    <section aria-label={title} className={cn(SURFACE, 'min-w-0 p-4 sm:p-5', className)}>
      <header className={cn('flex flex-wrap items-center gap-3', children && 'mb-3.5')}>
        <Tile icon={icon} colour={colour} />
        <div className="min-w-0 flex-1 basis-32">
          <h2 className="text-[16px] font-bold leading-5 tracking-[-0.01em] text-[#1D1D1F]">{title}</h2>
          {note && <p className="mt-0.5 text-[13px] text-[#55555C]">{note}</p>}
        </div>
        {action && <div className={cn('flex flex-wrap gap-2', actionClassName)}>{action}</div>}
      </header>
      {children}
    </section>
  );
}

export function Figure({ icon, colour, label, value }: { icon: LucideIcon; colour: Colour; label: string; value: number | string }) {
  return (
    <div className={cn(SURFACE, 'flex min-w-0 items-center gap-3 p-4')}>
      <Tile icon={icon} colour={colour} />
      <div className="min-w-0">
        <p className="text-[13px] font-semibold text-[#55555C]">{label}</p>
        <p className="text-[26px] font-bold leading-8 tracking-[-0.03em] tabular-nums text-[#1D1D1F]">{value}</p>
      </div>
    </div>
  );
}

export function Pill({ tone = 'green', children }: { tone?: 'green' | 'amber' | 'slate' | 'rose' | 'violet'; children: ReactNode }) {
  const tones = { green: 'bg-[#D1FADF] text-[#05603A]', amber: 'bg-[#FEF0C7] text-[#93370D]', slate: 'bg-[#EEF2F6] text-[#475569]', rose: 'bg-[#FFE4E8] text-[#C01048]', violet: 'bg-[#EBE9FE] text-[#4A1FB8]' };

  return <span className={cn('inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-[12px] font-bold', tones[tone])}>{children}</span>;
}

/** Saves stay on this section and keep what is typed if the server refuses. */
export const stay = (setBusy?: (busy: boolean) => void) => ({
  preserveScroll: true,
  preserveState: true,
  onStart: () => setBusy?.(true),
  onFinish: () => setBusy?.(false),
});

export const send = (method: 'post' | 'put' | 'delete', url: string, data: object, options: Parameters<typeof router.visit>[1]) =>
  router.visit(url, { ...options, method, data: data as never });

export const longDate = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
