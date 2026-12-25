import { AppleStat } from '@/clinic/ui/AppleStat';
import { useDentalLook } from '@/clinic/ui/dental';
import { useEffect, useState, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowDownRight, ArrowRight, ArrowUpRight, CalendarCheck2, CalendarClock, CheckCircle2, Clock3, HandCoins, PiggyBank, UserX, Wallet, type LucideIcon } from 'lucide-react';
import { SolidCard, StatusCard } from '@/clinic/ui/dashboard';
import { formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { Widget } from './ios';
import type { MoneySection, ScheduleSection, SpendingSection } from './types';

/**
 * The top of the owner's Home, dressed as a hospital: a welcome banner, the day's patients, then the money, each
 * figure in its own colour. Presentation only; every figure and link arrives from the server.
 */

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4] focus-visible:ring-offset-2';

/** The hospital in the banner: a building with its cross, two trees and a heart monitor's trace. */
export function HospitalArt({ className }: { className?: string }) {
  return (
    <svg aria-hidden="true" viewBox="0 0 320 200" className={cn('pointer-events-none absolute -bottom-1 right-6 -z-10 hidden h-[185px] w-[296px] lg:block', className)}>
      <circle cx="170" cy="105" r="95" fill="#FFFFFF" opacity="0.10" />
      <circle cx="268" cy="42" r="20" fill="#FDE68A" opacity="0.9" />
      <rect x="62" y="96" width="60" height="104" rx="6" fill="#CFF3F0" />
      <rect x="218" y="96" width="60" height="104" rx="6" fill="#CFF3F0" />
      <rect x="108" y="56" width="124" height="144" rx="8" fill="#FFFFFF" />
      <rect x="150" y="30" width="40" height="40" rx="10" fill="#FFFFFF" />
      <path d="M165 38h10v7h7v10h-7v7h-10v-7h-7V45h7z" fill="#F43F5E" />
      {[78, 100].map((y) => [124, 156, 192].map((x) => <rect key={`${x}-${y}`} x={x} y={y} width="18" height="14" rx="3" fill="#7DD3FC" />))}
      {[112, 134, 156].map((y) => [76, 98, 230, 252].map((x) => <rect key={`${x}-${y}`} x={x} y={y} width="13" height="12" rx="2.5" fill="#38BDF8" opacity="0.75" />))}
      <rect x="152" y="152" width="36" height="48" rx="5" fill="#0E7490" />
      <path d="M170 154v46" stroke="#A5F3FC" strokeWidth="2" />
      <circle cx="42" cy="170" r="19" fill="#34D399" />
      <rect x="40" y="182" width="4" height="18" rx="2" fill="#065F46" />
      <circle cx="298" cy="176" r="15" fill="#34D399" />
      <rect x="296" y="186" width="4" height="14" rx="2" fill="#065F46" />
      <path d="M0 199h320" stroke="#FFFFFF" strokeWidth="2" opacity="0.5" />
    </svg>
  );
}

const WAITING = ['arrived', 'checked_in'];
const TO_COME = ['scheduled', 'confirmed'];

/**
 * `note` replaces the "things need your attention" sentence when a role has its own line to say (the doctor's
 * waiting room); `children` is a row of actions under it.
 */
export function HospitalHero({ name, clinicName, waiting, note, children }: { name: string | null; clinicName: string | null; waiting: number | null; note?: ReactNode; children?: ReactNode }) {
  const [now, setNow] = useState(() => new Date());
  useEffect(() => {
    const timer = window.setInterval(() => setNow(new Date()), 60_000);

    return () => window.clearInterval(timer);
  }, []);
  const hour = now.getHours();
  const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
  const date = now.toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' });
  const dental = useDentalLook();
  return (
    <header className={cn('relative isolate flex flex-col justify-center overflow-hidden rounded-[28px] px-5 py-6 sm:px-8 sm:py-7 lg:min-h-[200px]', dental ? 'apple-hero apple-greeting' : 'bg-[linear-gradient(115deg,#0F766E_0%,#0891B2_52%,#3B82F6_100%)] text-white shadow-[0_22px_40px_-26px_#0891B2]')}>
      <span aria-hidden="true" className="absolute -left-20 -top-28 -z-10 h-64 w-64 rounded-full bg-white/10 blur-2xl" />
      <HospitalArt />
      <div className="min-w-0 lg:max-w-[calc(100%-310px)]">
        <p className="inline-block rounded-full bg-white/20 px-3 py-1 text-[12px] font-semibold backdrop-blur">{date}</p>
        <h1 className="mt-3 break-words text-[27px] font-bold leading-tight tracking-[-0.03em] sm:text-[34px]">
          {greeting}, {name?.trim() || 'there'}
        </h1>
        <p className="mt-1.5 text-[14.5px] text-white/90">
          {clinicName}
          {note ? (
            <>
              {' · '}
              {note}
            </>
          ) : (
            waiting !== null && (
              <>
                {' · '}
                {waiting > 0 ? (
                  <a href="#attention-title" className="font-semibold underline underline-offset-4">
                    {waiting} {waiting === 1 ? 'thing needs' : 'things need'} your attention today
                  </a>
                ) : (
                  'Nothing is waiting on you right now.'
                )}
              </>
            )
          )}
        </p>
        {children}
      </div>
    </header>
  );
}

/**
 * Today's appointments, each counted once: the four boxes add up to the number in the heading (cancelled ones are not
 * appointments any more and the server leaves them out).
 */
export function TodayCounts({ schedule }: { schedule: ScheduleSection }) {
  const count = (statuses: string[]) => schedule.rows.filter((row) => statuses.includes(row.status)).length;
  const waiting = count(WAITING);
  const inside = count(['in_consultation']);

  const title = `${formatNumber(schedule.total)} ${schedule.total === 1 ? 'appointment' : 'appointments'} today`;

  return (
    <Widget id="today-appointments" title={title} icon={CalendarCheck2} hue="teal">
      <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
        <StatusCard tone="done" icon={CheckCircle2} label="Treatment done" value={formatNumber(count(['completed']))} note="Seen and gone" />
        <StatusCard tone="warning" icon={Clock3} label="In the clinic now" value={formatNumber(waiting + inside)} note={`${waiting} waiting, ${inside} with doctor`} />
        <StatusCard tone="info" icon={CalendarClock} label="Yet to come" value={formatNumber(count(TO_COME))} note="Coming later today" />
        <StatusCard tone="critical" icon={UserX} label="Did not come" value={formatNumber(count(['no_show']))} note="Missed their time" />
      </div>
    </Widget>
  );
}

type CountCell = { label: string; value: number; note: string; icon: LucideIcon; tint: string; onClick?: () => void; active?: boolean };

/**
 * A white card of four tinted count boxes: the owner's "today" card, and the doctor's "your day", where each box is
 * a button that filters the list below it (`onClick`, `active`).
 */
export function CountsCard({ title, cells, compact = false }: { title: string; cells: CountCell[]; compact?: boolean }) {
  const dental = useDentalLook();

  if (dental) {
    const tones = ['green', 'amber', 'blue', 'rose'] as const;

    return (
      <section aria-label={title}>
        <h2 className={cn('mb-2 px-1 text-[17px] font-bold tracking-[-0.02em] text-[#063f3b]', compact && 'sr-only')}>{title}</h2>
        <div role="group" aria-label={title} className="grid grid-cols-2 gap-3 xl:grid-cols-4">
          {cells.map((cell, index) => (
            <AppleStat key={cell.label} tone={tones[index % tones.length]} icon={cell.icon} label={cell.label} value={formatNumber(cell.value)} note={cell.note} onClick={cell.onClick} active={cell.active} />
          ))}
        </div>
      </section>
    );
  }

  return (
    <section aria-labelledby="today-count-title" className={cn('rounded-[24px] bg-white shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)]', compact ? 'p-3.5' : 'p-5')}>
      <h2 id="today-count-title" className={cn('flex items-center gap-2.5 text-[17px] font-semibold text-[#10132B]', compact && 'sr-only')}>
        <CalendarCheck2 className="h-5 w-5 text-[#0F766E]" aria-hidden="true" />
        {title}
      </h2>
      {cells.some((cell) => cell.onClick) ? (
        <div role="group" aria-label={title} className={cn('grid grid-cols-2 gap-3 xl:grid-cols-4', !compact && 'mt-4')}>
          {cells.map((cell) => (
            <button
              key={cell.label}
              type="button"
              onClick={cell.onClick}
              aria-pressed={cell.active}
              className={cn('block min-w-0 rounded-[18px] text-left transition-shadow hover:shadow-md', compact ? 'px-4 py-3' : 'p-4', cell.tint, FOCUS, cell.active && 'ring-2 ring-[#0F766E] ring-offset-2')}
            >
              <span className="flex items-center gap-2 text-[14px] font-semibold leading-5">
                <cell.icon className="h-[18px] w-[18px] shrink-0" aria-hidden="true" />
                {cell.label}
              </span>
              <span className={cn('block font-bold leading-none tabular-nums', compact ? 'mt-1.5 text-[30px]' : 'mt-2 text-[34px]')}>{formatNumber(cell.value)}</span>
              <span className={cn('block truncate text-[12.5px] leading-4 text-[#334155]', compact ? 'mt-1' : 'mt-1.5')}>{cell.note}</span>
            </button>
          ))}
        </div>
      ) : (
        <dl className="mt-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
          {cells.map((cell) => (
            <div key={cell.label} className={cn('min-w-0 rounded-[18px] p-4', cell.tint)}>
              <dt className="flex items-center gap-2 text-[14px] font-semibold leading-5">
                <cell.icon className="h-[18px] w-[18px] shrink-0" aria-hidden="true" />
                {cell.label}
              </dt>
              <dd className="mt-2 text-[34px] font-bold leading-none tabular-nums">{formatNumber(cell.value)}</dd>
              <dd className="mt-1.5 text-[12.5px] leading-4 text-[#334155]">{cell.note}</dd>
            </div>
          ))}
        </dl>
      )}
    </section>
  );
}

/** One line inside a money card: what it is on the left, how much on the right. */
function Line({ label, value }: { label: string; value: string }) {
  return (
    <span className="flex items-baseline justify-between gap-3">
      <span>{label}</span>
      <span className="font-semibold tabular-nums">{value}</span>
    </span>
  );
}

/** Today's money in plain words: what came in, what went out, what is left, and what patients have not paid yet. */
export function MoneyCards({ money, spending, owing }: { money: MoneySection; spending: SpendingSection | null; owing: number | null }) {
  const dental = useDentalLook();
  const day = money.today;
  const spent = spending?.today?.spent ?? null;
  const amount = (value: number) => formatMoney(value, money.currency);

  return (
    <section aria-label="Today's money" className={cn('grid gap-3 xl:grid-cols-4', dental ? 'grid-cols-2' : 'grid-cols-1 min-[480px]:grid-cols-2')}>
      <SolidCard label="Money received today" value={amount(day.collected.value)} icon={Wallet} tone="money" href={day.collected.href}>
        {day.methods.length === 0 ? <span>Nothing received yet</span> : day.methods.map((method) => <Line key={method.key} label={`By ${method.label}`} value={amount(method.amount)} />)}
      </SolidCard>
      {spent !== null && (
        <>
          <SolidCard label="Money spent today" value={amount(spent)} icon={ArrowDownRight} tone="spent" href={spending?.month?.href}>
            <span>Clinic expenses for today, like supplies, rent or bills.</span>
          </SolidCard>
          <SolidCard label="Money left today" value={amount(day.net_collected.value - spent)} icon={PiggyBank} tone="left">
            <Line label="Received" value={amount(day.collected.value)} />
            {day.refunded.value > 0 && <Line label="Given back" value={`− ${amount(day.refunded.value)}`} />}
            <Line label="Spent" value={`− ${amount(spent)}`} />
          </SolidCard>
        </>
      )}
      <SolidCard label="Patients still have to pay" value={amount(money.outstanding.value)} icon={HandCoins} tone="owed" href={money.outstanding.href}>
        <span>{owing ? `Pending from ${formatNumber(owing)} ${owing === 1 ? 'patient' : 'patients'}, old bills included.` : 'All unpaid bills, old ones included.'}</span>
      </SolidCard>
    </section>
  );
}

/** The month so far in one row: collected, spent and what is left. */
export function MonthStrip({ money, spending }: { money: MoneySection; spending: SpendingSection | null }) {
  const month = money.month;
  const spent = spending?.month?.spent ?? null;
  const cells: { label: string; value: string; note: ReactNode; icon: LucideIcon; tint: string; href?: string | null }[] = [
    { label: 'Received this month', value: formatMoney(month.collected.value, money.currency), note: money.compare ? `${formatMoney(money.compare.month.collected, money.currency)} by this date last month` : 'Payments received', icon: Wallet, tint: 'bg-[#ECFDF5] text-[#047857]', href: month.collected.href },
    ...(spent !== null
      ? [
          { label: 'Spent this month', value: formatMoney(spent, money.currency), note: 'All expenses so far', icon: ArrowDownRight, tint: 'bg-[#FFF1F2] text-[#BE123C]', href: spending?.month?.href },
          { label: 'Left this month', value: formatMoney(month.net_collected.value - spent, money.currency), note: month.refunded.value > 0 ? `Received, minus spent and ${formatMoney(month.refunded.value, money.currency)} given back` : 'Received minus spent', icon: ArrowUpRight, tint: 'bg-[#EFF6FF] text-[#1D4ED8]', href: null },
        ]
      : []),
  ];

  return (
    <dl className={cn('grid gap-2.5', cells.length > 1 && 'min-[480px]:grid-cols-3')}>
      {cells.map((cell) => {
        const body = (
          <>
            <dt className="flex items-center gap-1.5 text-[12px] font-semibold">
              <cell.icon className="h-4 w-4" aria-hidden="true" />
              {cell.label}
            </dt>
            <dd className="mt-1 whitespace-nowrap text-[20px] font-bold tracking-[-0.02em] text-[#0F172A] tabular-nums">{cell.value}</dd>
            <dd className="text-[11.5px] leading-4 text-[#5B6478]">{cell.note}</dd>
          </>
        );
        const classes = cn('block min-w-0 rounded-2xl p-3.5', cell.tint);

        return cell.href ? (
          <Link key={cell.label} href={cell.href} className={cn(classes, 'hover:brightness-95', FOCUS)}>
            {body}
          </Link>
        ) : (
          <div key={cell.label} className={classes}>
            {body}
          </div>
        );
      })}
    </dl>
  );
}
