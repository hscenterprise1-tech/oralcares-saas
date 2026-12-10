import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import type { MoneySection, PracticeSection, SpendingSection } from './types';

/** The owner's "how is the clinic doing" cards: how money came in, where it went, who came. */

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4]';
const MORE = cn('mt-3 flex min-h-11 items-center justify-center gap-1.5 rounded-2xl bg-[#F0F9FA] text-[13.5px] font-semibold text-[#0A6C75] hover:bg-[#E2F3F5]', FOCUS);
const EMPTY = 'rounded-2xl bg-[#F5F8FB] px-4 py-8 text-center text-[13.5px] text-[#5B6478]';

/** One colour per slice, in order. */
const SLICES = ['#10B981', '#3B82F6', '#8B5CF6', '#F59E0B', '#EC4899', '#06B6D4'];

/** This month's collections by how they were paid, as a ring with its legend. */
export function PaymentSplit({ money }: { money: MoneySection }) {
  const methods = money.month.methods;
  const total = methods.reduce((sum, method) => sum + method.amount, 0);

  if (total <= 0) {
    return <p className={EMPTY}>No payments received this month yet.</p>;
  }

  // The ring's circumference is 100, so each slice's length is its percentage.
  let drawn = 0;
  const slices = methods.map((method, index) => {
    const share = (method.amount / total) * 100;
    const slice = { ...method, share, offset: 25 - drawn, colour: SLICES[index % SLICES.length] };
    drawn += share;

    return slice;
  });

  return (
    <div className="flex flex-1 flex-col items-center justify-center gap-5 sm:flex-row sm:gap-8">
      <div className="relative h-40 w-40 shrink-0">
        <svg viewBox="0 0 42 42" className="h-full w-full" aria-hidden="true">
          {slices.map((slice) => (
            <circle key={slice.key} cx="21" cy="21" r="15.9155" fill="none" stroke={slice.colour} strokeWidth="6" strokeDasharray={`${slice.share} ${100 - slice.share}`} strokeDashoffset={slice.offset} />
          ))}
        </svg>
        <span className="absolute inset-0 grid place-content-center text-center">
          <span className="text-[16px] font-bold text-[#0F172A] tabular-nums">{formatMoney(total, money.currency)}</span>
          <span className="text-[11px] text-[#5B6478]">this month</span>
        </span>
      </div>
      <ul className="w-full min-w-0 space-y-3 sm:flex-1">
        {slices.map((slice) => (
          <li key={slice.key} className="flex items-center gap-2 text-[13.5px]">
            <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: slice.colour }} aria-hidden="true" />
            <span className="min-w-0 flex-1 truncate font-medium text-[#0F172A]">
              {slice.label}
              <span className="ml-1.5 text-[12px] font-normal text-[#5B6478]">{Math.round(slice.share)}%</span>
            </span>
            <span className="font-semibold tabular-nums text-[#0F172A]">{formatMoney(slice.amount, money.currency)}</span>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** Where this month's money went, and the bills approved but not yet paid. */
export function ExpenseSplit({ spending }: { spending: SpendingSection }) {
  const categories = spending.month?.categories ?? [];
  const spent = spending.month?.spent ?? 0;

  return (
    <div className="flex flex-1 flex-col">
      {categories.length === 0 || spent <= 0 ? (
        <p className={EMPTY}>No expenses approved or paid this month.</p>
      ) : (
        <ul className="flex flex-1 flex-col justify-evenly gap-3.5">
          {categories.map((category, index) => (
            <li key={category.name}>
              <span className="flex items-baseline justify-between gap-3 text-[13.5px]">
                <span className="min-w-0 truncate font-medium text-[#0F172A]">{category.name}</span>
                <span className="shrink-0 font-semibold tabular-nums text-[#0F172A]">{formatMoney(category.total, spending.currency)}</span>
              </span>
              <span className="mt-1.5 block h-2.5 overflow-hidden rounded-full bg-[#EEF2F7]" aria-hidden="true">
                <span className="block h-full rounded-full" style={{ width: `${Math.max(3, Math.round((category.total / spent) * 100))}%`, background: SLICES[(index + 1) % SLICES.length] }} />
              </span>
            </li>
          ))}
        </ul>
      )}
      {spending.to_pay.count > 0 && (
        <p className="mt-3.5 rounded-2xl bg-[#FEF3C7] px-3.5 py-2.5 text-[13px] font-medium text-[#92400E]">
          {formatMoney(spending.to_pay.amount, spending.currency)} still to be paid ({formatNumber(spending.to_pay.count)} {spending.to_pay.count === 1 ? 'expense' : 'expenses'})
        </p>
      )}
      {spending.month?.href && (
        <Link href={spending.month.href} className={MORE}>
          See all expenses
          <ArrowRight className="h-4 w-4" aria-hidden="true" />
        </Link>
      )}
    </div>
  );
}

/** Whether patients are coming: new ones, visits kept, bookings missed or cancelled, follow-ups overdue. */
export function PatientHealth({ practice }: { practice: PracticeSection }) {
  const { visits, new_patients: fresh, follow_ups_overdue: overdue } = practice;
  const cells = [
    { label: 'New patients', value: fresh.this_month, note: `${formatNumber(fresh.last_month)} by this date last month`, href: fresh.href, tint: 'bg-[#EFF6FF] text-[#1D4ED8]' },
    // The server counts everyone who turned up, those still waiting included.
    { label: 'Patients came', value: visits.kept, note: 'Visits this month', href: visits.href, tint: 'bg-[#ECFDF5] text-[#047857]' },
    { label: 'Did not come', value: visits.missed, note: [visits.missed_rate === null ? null : `${visits.missed_rate}% of bookings`, `${formatNumber(visits.cancelled)} cancelled`].filter(Boolean).join(' · '), href: visits.href, tint: 'bg-[#FFF1F2] text-[#BE123C]' },
    { label: 'Follow-ups overdue', value: overdue.value, note: 'Date has passed', href: overdue.href, tint: 'bg-[#F5F3FF] text-[#6D28D9]' },
  ];

  return (
    <dl className="grid grid-cols-2 gap-4 xl:grid-cols-4">
      {cells.map((cell) => {
        const body = (
          <>
            <dt className="text-[12.5px] font-semibold leading-4">{cell.label}</dt>
            <dd className="mt-1.5 text-[28px] font-bold leading-none tabular-nums">{formatNumber(cell.value)}</dd>
            <dd className="mt-1.5 text-[11.5px] leading-4 text-[#475569]">{cell.note}</dd>
          </>
        );
        const classes = cn('block min-w-0 rounded-[18px] p-4', cell.tint);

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
