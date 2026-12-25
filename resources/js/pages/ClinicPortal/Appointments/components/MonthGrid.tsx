import { useMemo } from 'react';
import { FOCUS } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { dayNumber, longDate, monthGrid, timeOf } from '../lib/dates';
import { statusStyle } from '../lib/status';
import { personName, type AppointmentItem, type BranchDay } from '../lib/types';

const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const VISIBLE = 3;

/**
 * The month: one cell per day with its first appointments and a count of the
 * rest. A day opens in Day view; an appointment opens its details.
 */
export function MonthGrid({
  date,
  today,
  days,
  appointments,
  onOpenDay,
  onSelect,
}: {
  date: string;
  today: string;
  days: Record<string, BranchDay>;
  appointments: AppointmentItem[];
  onOpenDay: (date: string) => void;
  onSelect: (appointment: AppointmentItem) => void;
}) {
  const grid = useMemo(() => monthGrid(date), [date]);
  const month = date.slice(0, 7);
  const byDay = useMemo(() => {
    const map = new Map<string, AppointmentItem[]>();
    appointments.forEach((appointment) => {
      const key = appointment.start.slice(0, 10);
      map.set(key, [...(map.get(key) ?? []), appointment]);
    });

    return map;
  }, [appointments]);

  return (
    <div className="p-2 sm:p-4">
      <div className="grid grid-cols-7 gap-1.5 pb-1.5">
        {WEEKDAYS.map((day) => (
          <p key={day} className="text-center text-[12px] font-bold uppercase tracking-wide text-[#475569]">
            {day}
          </p>
        ))}
      </div>
      <div className="grid grid-cols-7 gap-1 sm:gap-1.5">
        {grid.map((key) => {
          const items = (byDay.get(key) ?? []).filter((item) => item.display_status !== 'cancelled');
          const inMonth = key.slice(0, 7) === month;
          const closed = days[key] && !days[key].open;
          const isToday = key === today;

          return (
            <div
              key={key}
              className={cn(
                'flex min-h-[72px] min-w-0 flex-col rounded-2xl border p-1 sm:min-h-[124px] sm:p-2',
                isToday ? 'border-[#0F766E] bg-[#F0FDFA]' : 'border-[#E6EFED]',
                !inMonth && 'opacity-55',
                closed && 'bg-[#F6F9F9]',
              )}
            >
              <button
                type="button"
                onClick={() => onOpenDay(key)}
                aria-label={`Open ${longDate(key)}${items.length ? `, ${items.length} appointments` : ''}`}
                className={cn('grid h-8 w-8 place-items-center self-start rounded-full text-[13px] font-bold tabular-nums', FOCUS, isToday ? 'bg-[#0F766E] text-white' : 'hover:bg-[#EEF4F3]')}
              >
                {dayNumber(key)}
              </button>

              {/* Phones: a count; tapping opens the day. */}
              {items.length > 0 && (
                <button type="button" onClick={() => onOpenDay(key)} className={cn('mx-auto mt-auto min-h-7 rounded-full bg-[#EFF6FF] px-2 text-[12px] font-bold tabular-nums text-[#1D4ED8] sm:hidden', FOCUS)}>
                  {items.length}
                </button>
              )}

              <div className="hidden min-w-0 flex-1 flex-col gap-1 sm:flex">
                {items.slice(0, VISIBLE).map((item) => (
                  <button
                    key={item.id}
                    type="button"
                    onClick={() => onSelect(item)}
                    title={`${timeOf(item.start)} ${personName(item)}`}
                    className={cn('flex min-w-0 items-center gap-1 rounded-lg px-1.5 py-0.5 text-left text-[12px] font-semibold', FOCUS, statusStyle(item.display_status).card)}
                  >
                    <span className={cn('h-1.5 w-1.5 shrink-0 rounded-full', statusStyle(item.display_status).dot)} aria-hidden="true" />
                    <span className="truncate">
                      <span className="tabular-nums">{timeOf(item.start)}</span> {personName(item)}
                    </span>
                  </button>
                ))}
                {items.length > VISIBLE && (
                  <button type="button" onClick={() => onOpenDay(key)} className={cn('rounded-lg px-1.5 text-left text-[12px] font-bold text-[#0F766E] hover:underline', FOCUS)}>
                    +{items.length - VISIBLE} more
                  </button>
                )}
                {closed && items.length === 0 && <span className="px-1 text-[12px] font-semibold text-[#6E6E73]">{days[key].reason}</span>}
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}
