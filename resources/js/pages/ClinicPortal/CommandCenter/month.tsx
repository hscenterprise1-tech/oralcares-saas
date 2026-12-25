import { useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowDownRight, ArrowUpRight, CalendarPlus, Target } from 'lucide-react';
import { Button } from '@/clinic/ui/Button';
import { Field, Input } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { formatMoney, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { AppIcon } from './ios';
import type { ScheduleSection } from './types';

const CARD = 'rounded-[24px] bg-white p-5 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)]';
const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4] focus-visible:ring-offset-2';

/** This month against the owner's target and against last month by the same date. */
export function MonthTarget({ money }: { money: { currency: string; target: { collected: number; last_month: number; target: number | null; days_left: number; save_href: string | null } | null } }) {
  const month = money.target;
  const [editing, setEditing] = useState(false);
  const [amount, setAmount] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  if (!month) {
    return null;
  }

  const rupees = (value: number) => formatMoney(value, money.currency);
  const done = month.target ? Math.max(0, Math.floor((month.collected / month.target) * 100)) : 0;
  const left = month.target ? Math.max(0, month.target - month.collected) : 0;
  const change = month.collected - month.last_month;

  const open = () => {
    setAmount(month.target ? String(month.target) : '');
    setError(null);
    setEditing(true);
  };
  const save = (value: string | null) =>
    month.save_href &&
    router.put(
      month.save_href,
      { amount: value },
      {
        preserveScroll: true,
        onStart: () => setSaving(true),
        onFinish: () => setSaving(false),
        onSuccess: () => setEditing(false),
        onError: (errors) => setError(errors.amount ?? 'That did not save.'),
      },
    );
  const submit = (event: FormEvent) => {
    event.preventDefault();
    save(amount.trim() === '' ? null : amount.trim());
  };

  return (
    <section aria-labelledby="month-target-title" className={CARD}>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="month-target-title" className="flex items-center gap-2.5 text-[17px] font-semibold text-[#10132B]">
          <AppIcon icon={Target} hue="teal" size={28} />
          This month's money
        </h2>
        {/* Only the owner is sent where to save it. */}
        {month.save_href && (
          <button type="button" onClick={open} className={cn('min-h-10 rounded-full bg-[#F0F9FA] px-4 text-[13.5px] font-semibold text-[#0A6C75] hover:bg-[#E2F3F5]', FOCUS)}>
            {month.target ? 'Change target' : 'Set a target'}
          </button>
        )}
      </div>

      <div className="mt-3 flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <p className="text-[32px] font-bold leading-none tabular-nums text-[#10132B]">{rupees(month.collected)}</p>
        <p className="text-[14px] text-[#475569]">{month.target ? `received of ${rupees(month.target)} target` : 'received so far'}</p>
      </div>

      {month.target ? (
        <>
          <div role="progressbar" aria-label="Monthly target reached" aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.min(done, 100)} className="mt-4 h-4 overflow-hidden rounded-full bg-[#E6F1F3]">
            <div className="h-full rounded-full bg-gradient-to-r from-[#0F766E] to-[#22C55E]" style={{ width: `${Math.min(done, 100)}%` }} />
          </div>
          <p className="mt-2 text-[14px] font-medium text-[#10132B]">
            {left === 0
              ? `Target reached (${formatNumber(done)}%).`
              : `${formatNumber(done)}% done. ${rupees(left)} to go, about ${rupees(Math.ceil(left / month.days_left))} a day for ${formatNumber(month.days_left)} ${month.days_left === 1 ? 'day' : 'days'}.`}
          </p>
        </>
      ) : (
        // Only someone who can set a target is asked to.
        month.save_href && <p className="mt-2 text-[14px] text-[#475569]">Set how much you want to receive in a month, and see here how far you have come.</p>
      )}

      <p className={cn('mt-3 inline-flex flex-wrap items-center gap-1.5 rounded-full px-3 py-1.5 text-[13px] font-semibold', change >= 0 ? 'bg-[#DCFCE7] text-[#166534]' : 'bg-[#FFE4E6] text-[#9F1239]')}>
        {change >= 0 ? <ArrowUpRight className="h-4 w-4" aria-hidden="true" /> : <ArrowDownRight className="h-4 w-4" aria-hidden="true" />}
        {change === 0 ? 'Same as' : `${rupees(Math.abs(change))} ${change > 0 ? 'more than' : 'less than'}`} last month by this date
      </p>

      <Modal
        open={editing}
        onOpenChange={setEditing}
        size="sm"
        title="Monthly target"
        description="Money you want to receive in a month, from all branches together."
        footer={
          <>
            {month.target && (
              <Button tone="ghost" disabled={saving} onClick={() => save(null)}>
                Remove target
              </Button>
            )}
            <Button tone="primary" type="submit" form="month-target-form" loading={saving} disabled={amount.trim() === ''}>
              Save target
            </Button>
          </>
        }
      >
        <form id="month-target-form" onSubmit={submit}>
          <Field label="Amount in rupees" htmlFor="month-target-amount" error={error}>
            <Input id="month-target-amount" type="number" inputMode="numeric" min={1} step={1} value={amount} onChange={(e) => setAmount(e.target.value)} invalid={!!error} placeholder="300000" />
          </Field>
        </form>
      </Modal>
    </section>
  );
}

/** How much more could still be booked today, doctor by doctor. */
export function FreeToday({ schedule }: { schedule: ScheduleSection }) {
  const free = schedule.free;
  if (!free) {
    return null;
  }

  return (
    <section aria-labelledby="free-today-title" className={CARD}>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="free-today-title" className="flex items-center gap-2.5 text-[17px] font-semibold text-[#10132B]">
          <AppIcon icon={CalendarPlus} hue="teal" size={28} />
          {free.total === 0 ? 'No free time left today' : `${formatNumber(free.total)} more ${free.total === 1 ? 'patient' : 'patients'} can be booked today`}
        </h2>
        {schedule.href && free.total > 0 && (
          <Link href={schedule.href} className={cn('inline-flex min-h-10 items-center rounded-full bg-[#F0F9FA] px-4 text-[13.5px] font-semibold text-[#0A6C75] hover:bg-[#E2F3F5]', FOCUS)}>
            Open calendar
          </Link>
        )}
      </div>
      {/* As many across as fit, stretched to fill the row: one doctor gets the whole width, not a third of it. */}
      <ul className="mt-4 grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3">
        {free.doctors.map((doctor) => (
          <li key={doctor.id} className={cn('flex min-w-0 flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-[18px] px-4 py-3', doctor.free > 0 ? 'bg-[#E0F2FE] text-[#075985]' : 'bg-[#F1F5F9] text-[#475569]')}>
            <p className="break-words text-[14px] font-semibold leading-5">{doctor.name}</p>
            <p className="text-[13.5px]">{doctor.free > 0 ? `${formatNumber(doctor.free)} free ${doctor.free === 1 ? 'time' : 'times'} · next at ${doctor.next}` : 'Full or not working now'}</p>
          </li>
        ))}
      </ul>
    </section>
  );
}
