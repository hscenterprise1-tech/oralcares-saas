import { CalendarPlus, Stethoscope } from 'lucide-react';
import { EmptyBlock, FOCUS, PButton } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { clock12, minutesOf } from '../lib/dates';
import { statusStyle } from '../lib/status';
import { personName, type AppointmentItem, type Provider } from '../lib/types';
import { ProviderAvatar, StatusChip } from './parts';

/** One day, doctor by doctor: each one's bookings in time order. */
export function DoctorBoard({
  providers,
  appointments,
  onSelect,
  onBook,
}: {
  providers: Provider[];
  appointments: AppointmentItem[];
  onSelect: (appointment: AppointmentItem) => void;
  /** Absent when this member may not book, or the day has passed. */
  onBook?: (providerId: number) => void;
}) {
  const sorted = [...appointments].sort((a, b) => a.start.localeCompare(b.start));

  if (providers.length === 0) {
    return <EmptyBlock icon={Stethoscope} tone="blue" title="No doctor works at this branch yet" />;
  }

  return (
    <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,260px),1fr))] items-start gap-3 p-3 sm:p-4">
      {providers.map((provider) => {
        const list = sorted.filter((appointment) => appointment.provider_id === provider.id);
        const live = list.filter((appointment) => appointment.status !== 'cancelled' && appointment.status !== 'no_show').length;

        return (
          <li key={provider.id} className="min-w-0 overflow-hidden rounded-[18px] border border-[#E6EFED]">
            <div className="flex items-center gap-3 border-b border-[#EEF4F3] bg-[#F6FDFB] p-3">
              <ProviderAvatar id={provider.id} name={provider.name} />
              <div className="min-w-0 flex-1">
                <h3 className="truncate text-[14px] font-bold">{provider.name}</h3>
                <p className="text-[12.5px] text-[#6E6E73]">{live === 0 ? 'Nothing booked' : `${live} booked`}</p>
              </div>
              {onBook && (
                <PButton variant="small" icon={CalendarPlus} onClick={() => onBook(provider.id)} aria-label={`Book with ${provider.name}`}>
                  Book
                </PButton>
              )}
            </div>
            {list.length > 0 && (
              <ul className="divide-y divide-[#EEF4F3]">
                {list.map((appointment) => (
                  <li key={appointment.id}>
                    <button type="button" onClick={() => onSelect(appointment)} className={cn('flex w-full gap-2.5 px-3 py-2.5 text-left hover:bg-[#FAFDFC]', FOCUS)}>
                      <span className={cn('w-1 shrink-0 rounded-full', statusStyle(appointment.display_status).bar)} aria-hidden="true" />
                      <span className="w-[68px] shrink-0 text-[13px] font-bold tabular-nums">{clock12(minutesOf(appointment.start))}</span>
                      <span className="min-w-0 flex-1">
                        <span className="block break-words text-[13.5px] font-bold">{personName(appointment)}</span>
                        <span className="block truncate text-[12px] text-[#6E6E73]">{appointment.service?.name ?? 'General appointment'}</span>
                        <span className="mt-1 block">
                          <StatusChip status={appointment.display_status} />
                        </span>
                      </span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </li>
        );
      })}
    </ul>
  );
}
