import { CalendarDays, CalendarPlus, Repeat } from 'lucide-react';
import { Chip, EmptyBlock, FOCUS, PButton } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { longDate, minutesOf, timeOf } from '../lib/dates';
import { statusStyle } from '../lib/status';
import { personName, type AppointmentItem, type BranchDay } from '../lib/types';
import { ProviderAvatar, StatusChip } from './parts';

/**
 * One day as a time-ordered list: the phone's Day and Week views, where a
 * grid would be too narrow to read. The doctor is part of each appointment.
 */
export function DayList({
  date,
  today,
  day,
  appointments,
  onSelect,
  onCreate,
}: {
  date: string;
  today: string;
  day: BranchDay | undefined;
  appointments: AppointmentItem[];
  onSelect: (appointment: AppointmentItem) => void;
  onCreate?: () => void;
}) {
  const items = [...appointments].sort((a, b) => minutesOf(a.start) - minutesOf(b.start));
  const closed = day && !day.open && day.enforced ? day.reason : null;
  const bookable = !closed && onCreate && date >= today;

  return (
    <div className="p-3 sm:p-4">
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h3 className={cn('text-[14px] font-bold', date === today ? 'text-[#0F766E]' : 'text-[#1D1D1F]')}>
          {date === today ? 'Today · ' : ''}
          {longDate(date)}
          <span className="ml-2 text-[12.5px] font-semibold text-[#6E6E73]">
            {items.length} {items.length === 1 ? 'appointment' : 'appointments'}
          </span>
        </h3>
        {closed ? (
          <Chip tone="slate">{closed}</Chip>
        ) : (
          bookable && (
            <PButton variant="small" icon={CalendarPlus} onClick={onCreate} aria-label={`Book on ${longDate(date)}`}>
              Book
            </PButton>
          )
        )}
      </div>
      {items.length === 0 ? (
        <EmptyBlock icon={CalendarDays} tone="blue" title="Nothing booked" />
      ) : (
        <ul className="space-y-2">
          {items.map((item) => (
            <li key={item.id}>
              <button type="button" onClick={() => onSelect(item)} className={cn('flex w-full items-stretch gap-3 overflow-hidden rounded-[18px] border border-[#E6EFED] bg-white text-left hover:bg-[#FAFDFC]', FOCUS)}>
                <span className={cn('w-1.5 shrink-0', statusStyle(item.display_status).bar)} aria-hidden="true" />
                <span className="w-[72px] shrink-0 py-3 text-[14px] font-bold tabular-nums">
                  {timeOf(item.start)}
                  <span className="block text-[12px] font-semibold text-[#6E6E73]">{item.duration_minutes} min</span>
                </span>
                <span className="min-w-0 flex-1 space-y-1 py-3 pr-3">
                  <span className="flex flex-wrap items-center gap-1.5">
                    <span className="min-w-0 break-words text-[14.5px] font-bold">{personName(item)}</span>
                    {item.new_case && <Chip tone="blue">New</Chip>}
                    {item.series_id && <Repeat className="h-3.5 w-3.5 text-[#6E6E73]" aria-label="Recurring" />}
                  </span>
                  <span className="block text-[12.5px] text-[#6E6E73]">{item.service?.name ?? 'General appointment'}</span>
                  <span className="flex flex-wrap items-center justify-between gap-2">
                    <span className="flex min-w-0 items-center gap-1.5 text-[12.5px] font-semibold">
                      <ProviderAvatar id={item.provider_id} name={item.provider_name} size="sm" />
                      <span className="truncate">{item.provider_name ?? 'No doctor'}</span>
                    </span>
                    <StatusChip status={item.display_status} />
                  </span>
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
