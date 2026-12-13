import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { AlertCircle, ArrowRight, ChevronRight, Clock3, MapPin, MessageCircle, Package, ReceiptText, Tag, TrendingDown, Wallet, type LucideIcon } from 'lucide-react';
import { formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { ContactMobile } from '../Patients/components/patientVisuals';
import type { CallbacksSection, DoctorsSection, DuesSection, PeopleSection, ScheduleSection } from './types';

/** The owner's lists: today's patients, what waits on the owner, whom to ring and what each doctor did. Presentation only. */

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0A84FF]';
const SUB = 'block break-words text-[12.5px] leading-5 text-[#5B6478]';

/** Soft background and strong text, one pair per person, so a list of names can be scanned by colour. */
const FACES = ['bg-[#DBEAFE] text-[#1D4ED8]', 'bg-[#DCFCE7] text-[#15803D]', 'bg-[#FCE7F3] text-[#BE185D]', 'bg-[#EDE9FE] text-[#6D28D9]', 'bg-[#FFEDD5] text-[#C2410C]', 'bg-[#CCFBF1] text-[#0F766E]'];

export function Face({ name }: { name: string }) {
  const words = name.replace(/^Dr\.?\s+/i, '').trim().split(/\s+/);
  const initials = ((words[0]?.[0] ?? '') + (words.length > 1 ? words[words.length - 1][0] : '')).toUpperCase();
  const colour = [...name].reduce((sum, letter) => sum + letter.charCodeAt(0), 0) % FACES.length;

  return (
    <span aria-hidden="true" className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-full text-[13px] font-bold', FACES[colour])}>
      {initials}
    </span>
  );
}

function Name({ href, children }: { href: string | null; children: ReactNode }) {
  // A long name takes a second line rather than being cut: the owner has to know who it is.
  const cls = 'block break-words text-[14.5px] font-semibold leading-5 text-[#10132B]';

  return href ? (
    <Link href={href} className={cn(cls, 'hover:underline', FOCUS)}>
      {children}
    </Link>
  ) : (
    <span className={cls}>{children}</span>
  );
}

function Empty({ children }: { children: ReactNode }) {
  return <p className="grid flex-1 place-content-center rounded-2xl bg-[#F5F9FB] px-4 py-6 text-center text-[13.5px] text-[#5B6478]">{children}</p>;
}

/** The way to the full list, as a button across the foot of the card. */
function More({ href, children }: { href: string | null; children: ReactNode }) {
  return href ? (
    <Link href={href} className={cn('mt-3 flex min-h-11 items-center justify-center gap-1.5 rounded-2xl bg-[#F0F9FA] text-[13.5px] font-semibold text-[#0A6C75] hover:bg-[#E2F3F5]', FOCUS)}>
      {children}
      <ArrowRight className="h-4 w-4" aria-hidden="true" />
    </Link>
  ) : null;
}

/** An icon and colour for each kind of thing waiting, told apart by its words. */
const KINDS: { match: RegExp; icon: LucideIcon; tint: string }[] = [
  { match: /dropped/i, icon: TrendingDown, tint: 'bg-[#FFE4E6] text-[#BE123C]' },
  { match: /whatsapp|message/i, icon: MessageCircle, tint: 'bg-[#DCFCE7] text-[#15803D]' },
  { match: /expense.*pay|to pay/i, icon: Wallet, tint: 'bg-[#DBEAFE] text-[#1D4ED8]' },
  { match: /expense/i, icon: ReceiptText, tint: 'bg-[#FFEDD5] text-[#C2410C]' },
  { match: /price|service/i, icon: Tag, tint: 'bg-[#EDE9FE] text-[#6D28D9]' },
  { match: /address|phone/i, icon: MapPin, tint: 'bg-[#FCE7F3] text-[#BE185D]' },
  { match: /hour|time/i, icon: Clock3, tint: 'bg-[#CCFBF1] text-[#0F766E]' },
  { match: /stock/i, icon: Package, tint: 'bg-[#FFE4E6] text-[#BE123C]' },
];

/** Short rows that each open the page where the thing is done: approvals waiting, or setup still missing. */
export function ActionList({ rows, single = false }: { rows: { id: string; title: string; detail?: string; count?: number; href: string | null; icon?: LucideIcon; tint?: string }[]; single?: boolean }) {
  return (
    // Two across on a wide screen, so the whole list stays short enough to be seen without scrolling far (one across in a narrow card).
    <ul className={cn('grid flex-1 gap-x-8', !single && 'lg:grid-cols-2')}>
      {rows.map((row) => {
        const kind = row.icon && row.tint ? { icon: row.icon, tint: row.tint } : (KINDS.find((item) => item.match.test(row.title)) ?? { icon: AlertCircle, tint: 'bg-[#FEF3C7] text-[#92400E]' });
        const body = (
          <>
            <span aria-hidden="true" className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-2xl', kind.tint)}>
              <kind.icon className="h-[18px] w-[18px]" />
            </span>
            <span className="min-w-0 flex-1">
              <span className="block text-[14.5px] font-semibold leading-5 text-[#10132B]">{row.title}</span>
              {row.detail && <span className={SUB}>{row.detail}</span>}
            </span>
            {row.count !== undefined && <span className="grid h-6 min-w-6 shrink-0 place-items-center rounded-full bg-[#F43F5E] px-1.5 text-[12px] font-bold tabular-nums text-white">{formatNumber(row.count)}</span>}
            {row.href && <ChevronRight className="h-4 w-4 shrink-0 text-[#9AA0B8]" aria-hidden="true" />}
          </>
        );
        const line = 'flex min-h-[60px] flex-1 items-center gap-3 py-2.5';

        return (
          <li key={row.id} className="flex flex-col border-b border-black/[0.06]">
            {row.href ? (
              <Link href={row.href} className={cn(line, 'rounded-xl hover:bg-[#F8FAFC]', FOCUS)}>
                {body}
              </Link>
            ) : (
              <div className={line}>{body}</div>
            )}
          </li>
        );
      })}
    </ul>
  );
}

/** How many rows the two ring-them lists show, so the cards stand side by side at the same height. */
const CONTACT_ROWS = 5;

/** One person to ring: face, name, why, and their number. On a phone the number drops under the name. */
function ContactRow({ name, href, why, phone }: { name: string; href: string | null; why: ReactNode; phone: Parameters<typeof ContactMobile>[0]['phone'] | null }) {
  return (
    <li className="flex flex-1 flex-wrap items-center gap-x-3 gap-y-1 py-2.5">
      <Face name={name} />
      <span className="min-w-0 flex-1 basis-[150px]">
        <Name href={href}>{name}</Name>
        <span className={SUB}>{why}</span>
      </span>
      {phone && (
        <span className="ml-auto">
          <ContactMobile name={name} phone={phone} />
        </span>
      )}
    </li>
  );
}

export function DuesList({ dues }: { dues: DuesSection }) {
  if (dues.rows.length === 0) {
    return <Empty>No one owes the clinic money.</Empty>;
  }

  return (
    <div className="flex flex-1 flex-col">
      <p className="mb-1 rounded-2xl bg-[#FFF7ED] px-4 py-2.5 text-[13px] font-medium text-[#9A3412]">
        <b className="mr-1.5 text-[20px] font-bold tabular-nums">{formatMoney(dues.total, dues.currency)}</b>
        pending from {formatNumber(dues.patients)} {dues.patients === 1 ? 'patient' : 'patients'}
      </p>
      <ul className="flex flex-1 flex-col divide-y divide-black/[0.06]">
        {dues.rows.slice(0, CONTACT_ROWS).map((row) => (
          <ContactRow
            key={row.id}
            name={row.patient}
            href={row.href}
            phone={row.phone}
            why={
              <>
                <b className="font-semibold tabular-nums text-[#C2410C]">{formatMoney(row.due, dues.currency)}</b>
                {row.days === null || row.days === 0 ? ' · billed today' : ` · ${row.days} ${row.days === 1 ? 'day' : 'days'}`}
              </>
            }
          />
        ))}
      </ul>
      <More href={dues.href}>See all open bills</More>
    </div>
  );
}

export function CallList({ callbacks }: { callbacks: CallbacksSection }) {
  if (callbacks.rows.length === 0) {
    return <Empty>No one to call today.</Empty>;
  }
  const date = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });

  return (
    <div className="flex flex-1 flex-col">
      <p className="mb-1 rounded-2xl bg-[#EFF6FF] px-4 py-2.5 text-[13px] font-medium leading-[30px] text-[#1E40AF]">
        {formatNumber(callbacks.follow_ups)} {callbacks.follow_ups === 1 ? 'follow-up' : 'follow-ups'} due · {formatNumber(callbacks.missed)} did not come this week
      </p>
      <ul className="flex flex-1 flex-col divide-y divide-black/[0.06]">
        {callbacks.rows.slice(0, CONTACT_ROWS).map((row) => (
          <ContactRow
            key={row.key}
            name={row.patient}
            href={row.href}
            phone={row.phone}
            why={row.kind === 'missed' ? <span className="font-medium text-[#BE123C]">Did not come on {date(row.on)}</span> : `${row.reason || 'Follow-up'} · due ${date(row.on)}`}
          />
        ))}
      </ul>
      <More href={callbacks.href}>See all follow-ups</More>
    </div>
  );
}

const STATUS: Record<string, { label: string; pill: string }> = {
  scheduled: { label: 'To come', pill: 'bg-[#DBEAFE] text-[#1D4ED8]' },
  confirmed: { label: 'Confirmed', pill: 'bg-[#E0E7FF] text-[#4338CA]' },
  arrived: { label: 'Waiting', pill: 'bg-[#FEF3C7] text-[#92400E]' },
  checked_in: { label: 'Waiting', pill: 'bg-[#FEF3C7] text-[#92400E]' },
  in_consultation: { label: 'With doctor', pill: 'bg-[#7C3AED] text-white' },
  completed: { label: 'Done', pill: 'bg-[#DCFCE7] text-[#15803D]' },
  no_show: { label: 'Did not come', pill: 'bg-[#FFE4E6] text-[#BE123C]' },
};

/** How many of today's patients the card lists. */
const DAY_ROWS = 6;

export function ScheduleList({ schedule }: { schedule: ScheduleSection }) {
  if (schedule.rows.length === 0) {
    return (
      <div className="flex flex-1 flex-col">
        <Empty>No appointments today.</Empty>
        <More href={schedule.href}>Open calendar</More>
      </div>
    );
  }

  // A full day does not fit the card: show a window of it that starts just before whoever is still to be seen.
  const next = schedule.rows.findIndex((row) => !['completed', 'no_show'].includes(row.status));
  const from = Math.max(0, Math.min(next === -1 ? schedule.rows.length : next - 1, schedule.rows.length - DAY_ROWS));
  const rows = schedule.rows.slice(from, from + DAY_ROWS);

  return (
    <div className="flex flex-1 flex-col">
      <ul className="flex flex-1 flex-col gap-1">
        {rows.map((row) => {
          const status = STATUS[row.status] ?? { label: row.status, pill: 'bg-[#F1F5F9] text-[#334155]' };

          return (
            <li key={row.id} className={cn('flex min-h-[56px] flex-1 items-center gap-3 rounded-2xl px-2.5 py-2', row.status === 'in_consultation' ? 'bg-[#F5F3FF]' : 'odd:bg-[#F8FAFC]')}>
              <Face name={row.patient} />
              <span className="min-w-0 flex-1">
                <Name href={row.href}>{row.patient}</Name>
                <span className={SUB}>
                  <b className="font-bold tabular-nums text-[#0F766E]">{row.time}</b>
                  {row.doctor && ` · ${row.doctor}`}
                </span>
              </span>
              <span className={cn('shrink-0 rounded-full px-2.5 py-1 text-[11.5px] font-semibold', status.pill)}>{status.label}</span>
            </li>
          );
        })}
      </ul>
      <More href={schedule.href}>{schedule.total > rows.length ? `See all ${formatNumber(schedule.total)} appointments` : 'Open calendar'}</More>
    </div>
  );
}

/** Who is at work, then what each doctor did today and this month. */
export function TeamWork({ doctors, people, href }: { doctors: DoctorsSection | null; people: PeopleSection | null; href: string | null | undefined }) {
  return (
    <div className="flex flex-1 flex-col gap-4">
      {people && (
        <p className="flex flex-wrap gap-2 text-[13px] font-semibold">
          <span className="rounded-full bg-[#EDE9FE] px-3 py-1.5 text-[#6D28D9]">
            {formatNumber(people.workforce.staff)} in your team
          </span>
          <span className="rounded-full bg-[#CCFBF1] px-3 py-1.5 text-[#0F766E]">
            {formatNumber(people.workforce.practitioners)} {people.workforce.practitioners === 1 ? 'doctor' : 'doctors'}
          </span>
          <span className="rounded-full bg-[#FFEDD5] px-3 py-1.5 text-[#C2410C]">{people.on_leave_today === 0 ? 'No one on leave today' : `${formatNumber(people.on_leave_today)} on leave today`}</span>
        </p>
      )}
      {doctors && doctors.rows.length > 0 && (
        <ul className="divide-y divide-black/[0.06]">
          {doctors.rows.map((row) => {
            const cells = [
              { label: 'Patients today', value: formatNumber(row.today_visits), tint: 'bg-[#EFF6FF] text-[#1D4ED8]' },
              ...(row.today_billed === null ? [] : [{ label: 'Billed today', value: formatMoney(row.today_billed, doctors.currency), tint: 'bg-[#ECFDF5] text-[#047857]' }]),
              { label: 'Patients this month', value: formatNumber(row.visits), tint: 'bg-[#F5F3FF] text-[#6D28D9]' },
              ...(row.billed === null ? [] : [{ label: 'Billed this month', value: formatMoney(row.billed, doctors.currency), tint: 'bg-[#FFF7ED] text-[#C2410C]' }]),
            ];

            return (
              <li key={row.id} className="grid items-center gap-3 py-3 first:pt-0 last:pb-0 lg:grid-cols-[220px_1fr]">
                <span className="flex min-w-0 items-center gap-3">
                  <Face name={row.name} />
                  <span className="truncate text-[15px] font-semibold text-[#10132B]">{row.name}</span>
                </span>
                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                  {cells.map((cell) => (
                    <div key={cell.label} className={cn('rounded-2xl px-3.5 py-2.5', cell.tint)}>
                      <dt className="text-[12px] font-medium leading-4">{cell.label}</dt>
                      <dd className="mt-1 text-[20px] font-bold leading-6 tabular-nums">{cell.value}</dd>
                    </div>
                  ))}
                </dl>
              </li>
            );
          })}
        </ul>
      )}
      <More href={href ?? null}>Open team</More>
    </div>
  );
}
