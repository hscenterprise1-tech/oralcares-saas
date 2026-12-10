import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowDownRight, ArrowUpRight, ChevronRight, HandCoins, Wallet, type LucideIcon } from 'lucide-react';
import { formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { ContactMobile } from '../Patients/components/patientVisuals';
import { COLOR, Figure, type Hue } from './ios';
import { deltaNote } from './sections';
import type { CallbacksSection, DoctorsSection, DuesSection, MoneySection, PracticeSection, ScheduleSection, SpendingSection } from './types';

/** The owner's lists and money tiles: names, amounts and numbers to ring. Presentation only. */

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0A84FF]';

function Name({ href, children }: { href: string | null; children: ReactNode }) {
  const cls = 'block truncate text-[14.5px] font-semibold text-[#10132B]';

  return href ? (
    <Link href={href} className={cn(cls, 'hover:underline', FOCUS)}>
      {children}
    </Link>
  ) : (
    <span className={cls}>{children}</span>
  );
}

function Empty({ children }: { children: ReactNode }) {
  return <p className="text-[14px] text-[#6E6E73]">{children}</p>;
}

function More({ href, children }: { href: string | null; children: ReactNode }) {
  return href ? (
    <Link href={href} className={cn('mt-3 inline-block text-[13.5px] font-semibold text-[#1F52C4] hover:underline', FOCUS)}>
      {children}
    </Link>
  ) : null;
}

function Tile({ icon, hue, label, value, note, delta, href }: { icon: LucideIcon; hue: Hue; label: string; value: string; note?: ReactNode; delta?: string | null; href?: string | null }) {
  return <Figure icon={icon} hue={hue} label={label} value={value} note={note} delta={delta} href={href} order={1} />;
}

/** Today's money: what came in (by method), what was spent, and what is left of the two. */
export function TodayMoney({ money, spending }: { money: MoneySection; spending: SpendingSection | null }) {
  const day = money.today;
  const spent = spending?.today?.spent ?? null;
  const methods = day.methods.map((method) => `${method.label} ${formatMoney(method.amount, money.currency)}`).join(' · ');

  return (
    <div className="grid gap-3 sm:grid-cols-3">
      <Tile icon={Wallet} hue="green" label="Collected today" value={formatMoney(day.collected.value, money.currency)} delta={deltaNote(day.collected.value, money.compare?.today.collected, 'yesterday')} note={methods || 'Nothing received yet'} href={day.collected.href} />
      {spent !== null && (
        <>
          <Tile icon={ArrowDownRight} hue="orange" label="Spent today" value={formatMoney(spent, money.currency)} note="Approved and paid expenses" href={spending?.month?.href} />
          <Tile icon={HandCoins} hue="blue" label="Left today" value={formatMoney(day.net_collected.value - spent, money.currency)} note={day.refunded.value > 0 ? `After ${formatMoney(day.refunded.value, money.currency)} refunds and spending` : 'Collected less spent'} />
        </>
      )}
    </div>
  );
}

/** Short rows that each open the page where the thing is done: approvals waiting, or setup still missing. */
export function ActionList({ rows }: { rows: { id: string; title: string; detail?: string; count?: number; href: string | null }[] }) {
  return (
    <ul className="divide-y divide-black/[0.06]">
      {rows.map((row) => {
        const body = (
          <>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-[14.5px] font-semibold text-[#10132B]">{row.title}</span>
              {row.detail && <span className="block truncate text-[12.5px] text-[#6E6E73]">{row.detail}</span>}
            </span>
            {row.count !== undefined && <span className="shrink-0 rounded-full bg-[#FFF1E2] px-2.5 py-1 text-[12.5px] font-semibold tabular-nums text-[#9A4708]">{formatNumber(row.count)}</span>}
            {row.href && <ChevronRight className="h-4 w-4 shrink-0 text-[#9AA0B8]" aria-hidden="true" />}
          </>
        );

        return (
          <li key={row.id}>
            {row.href ? (
              <Link href={row.href} className={cn('flex min-h-12 items-center gap-3 py-2.5', FOCUS)}>
                {body}
              </Link>
            ) : (
              <div className="flex min-h-12 items-center gap-3 py-2.5">{body}</div>
            )}
          </li>
        );
      })}
    </ul>
  );
}

export function DuesList({ dues }: { dues: DuesSection }) {
  if (dues.rows.length === 0) {
    return <Empty>No one owes the clinic money.</Empty>;
  }

  return (
    <div>
      <p className="mb-2 text-[13px] text-[#6E6E73]">
        <b className="mr-1 text-[22px] font-semibold tabular-nums text-[#B4540A]">{formatMoney(dues.total, dues.currency)}</b>
        from {formatNumber(dues.patients)} {dues.patients === 1 ? 'patient' : 'patients'}
      </p>
      <ul className="divide-y divide-black/[0.06]">
        {dues.rows.map((row) => (
          // On a phone the number takes its own line, so the name is never cut.
          <li key={row.id} className="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5 sm:flex-nowrap">
            <span className="min-w-0 flex-1">
              <Name href={row.href}>{row.patient}</Name>
              <span className="block truncate text-[12.5px] text-[#6E6E73]">{row.days === null || row.days === 0 ? 'Since today' : `${row.days} ${row.days === 1 ? 'day' : 'days'} old`}</span>
            </span>
            <span className="shrink-0 text-[14.5px] font-semibold tabular-nums text-[#10132B]">{formatMoney(row.due, dues.currency)}</span>
            {row.phone && (
              <span className="flex w-full justify-end sm:w-auto">
                <ContactMobile name={row.patient} phone={row.phone} />
              </span>
            )}
          </li>
        ))}
      </ul>
      <More href={dues.href}>All open bills</More>
    </div>
  );
}

const STATUS: Record<string, { label: string; hue: Hue }> = {
  scheduled: { label: 'To come', hue: 'blue' },
  confirmed: { label: 'Confirmed', hue: 'blue' },
  arrived: { label: 'Waiting', hue: 'orange' },
  checked_in: { label: 'Waiting', hue: 'orange' },
  in_consultation: { label: 'With doctor', hue: 'purple' },
  completed: { label: 'Done', hue: 'green' },
  no_show: { label: 'Did not come', hue: 'red' },
};

export function ScheduleList({ schedule }: { schedule: ScheduleSection }) {
  if (schedule.rows.length === 0) {
    return <Empty>No appointments today.</Empty>;
  }

  return (
    <div>
      <ul className="max-h-[420px] divide-y divide-black/[0.06] overflow-y-auto">
        {schedule.rows.map((row) => {
          const status = STATUS[row.status] ?? { label: row.status, hue: 'gray' as Hue };

          return (
            <li key={row.id} className="flex items-center gap-3 py-2.5">
              <span className="w-[62px] shrink-0 text-[12.5px] font-semibold tabular-nums text-[#6E6E73]">{row.time}</span>
              <span className="min-w-0 flex-1">
                <Name href={row.href}>{row.patient}</Name>
                {row.doctor && <span className="block truncate text-[12.5px] text-[#6E6E73]">{row.doctor}</span>}
              </span>
              <span className="shrink-0 rounded-full px-2.5 py-1 text-[11.5px] font-semibold" style={{ background: `color-mix(in srgb, ${COLOR[status.hue]} 14%, white)`, color: `color-mix(in srgb, ${COLOR[status.hue]} 60%, #10132B)` }}>
                {status.label}
              </span>
            </li>
          );
        })}
      </ul>
      <More href={schedule.href}>{schedule.total > schedule.rows.length ? `All ${formatNumber(schedule.total)} in the calendar` : 'Open calendar'}</More>
    </div>
  );
}

export function DoctorWork({ doctors }: { doctors: DoctorsSection }) {
  if (doctors.rows.length === 0) {
    return <Empty>No completed visits or bills this month yet.</Empty>;
  }
  const line = (visits: number, billed: number | null) => `${formatNumber(visits)} ${visits === 1 ? 'patient' : 'patients'}${billed === null ? '' : ` · ${formatMoney(billed, doctors.currency)}`}`;

  return (
    <ul className="divide-y divide-black/[0.06]">
      {doctors.rows.map((row) => (
        <li key={row.id} className="py-2.5">
          <span className="block truncate text-[14.5px] font-semibold text-[#10132B]">{row.name}</span>
          <span className="mt-1 grid grid-cols-2 gap-3 text-[12.5px] text-[#6E6E73]">
            <span>
              <span className="block text-[11px] uppercase tracking-wide">Today</span>
              <span className="font-semibold tabular-nums text-[#10132B]">{line(row.today_visits, row.today_billed)}</span>
            </span>
            <span>
              <span className="block text-[11px] uppercase tracking-wide">This month</span>
              <span className="font-semibold tabular-nums text-[#10132B]">{line(row.visits, row.billed)}</span>
            </span>
          </span>
        </li>
      ))}
    </ul>
  );
}

/** The month so far: collected, spent, what is left, and new patients. */
export function MonthFigures({ money, spending, practice }: { money: MoneySection; spending: SpendingSection | null; practice: PracticeSection | null }) {
  const month = money.month;
  const spent = spending?.month?.spent ?? null;
  const fresh = practice?.new_patients;

  return (
    <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
      <Tile icon={Wallet} hue="green" label="Collected" value={formatMoney(month.collected.value, money.currency)} delta={deltaNote(month.collected.value, money.compare?.month.collected, 'last month')} href={month.collected.href} />
      {spent !== null && (
        <>
          <Tile icon={ArrowDownRight} hue="orange" label="Spent" value={formatMoney(spent, money.currency)} note="Expenses" href={spending?.month?.href} />
          <Tile icon={ArrowUpRight} hue="blue" label="Left" value={formatMoney(month.net_collected.value - spent, money.currency)} note={month.refunded.value > 0 ? `After ${formatMoney(month.refunded.value, money.currency)} refunds and spending` : 'Collected less spent'} />
        </>
      )}
      {fresh && <Tile icon={ArrowUpRight} hue="purple" label="New patients" value={formatNumber(fresh.this_month)} note={`${formatNumber(fresh.last_month)} by this day last month`} href={fresh.href} />}
    </div>
  );
}

export function CallList({ callbacks }: { callbacks: CallbacksSection }) {
  if (callbacks.rows.length === 0) {
    return <Empty>No one to call today.</Empty>;
  }
  const date = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });

  return (
    <div>
      <p className="mb-2 text-[13px] text-[#6E6E73]">
        {formatNumber(callbacks.follow_ups)} follow-ups due · {formatNumber(callbacks.missed)} missed in 7 days
      </p>
      <ul className="divide-y divide-black/[0.06]">
        {callbacks.rows.map((row) => (
          <li key={row.key} className="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5 sm:flex-nowrap">
            <span className="min-w-0 flex-1">
              <Name href={row.href}>{row.patient}</Name>
              <span className={cn('block truncate text-[12.5px]', row.kind === 'missed' ? 'text-[#C0262D]' : 'text-[#6E6E73]')}>
                {row.kind === 'missed' ? `Did not come on ${date(row.on)}` : `Follow-up due ${date(row.on)}${row.reason ? ` · ${row.reason}` : ''}`}
              </span>
            </span>
            {row.phone && (
              <span className="flex w-full justify-end sm:w-auto">
                <ContactMobile name={row.patient} phone={row.phone} />
              </span>
            )}
          </li>
        ))}
      </ul>
      <More href={callbacks.href}>All follow-ups</More>
    </div>
  );
}
