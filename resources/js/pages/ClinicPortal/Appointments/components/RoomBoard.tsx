import { Armchair } from 'lucide-react';
import { Chip, FOCUS, Tile } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { clock12, minutesOf } from '../lib/dates';
import { statusStyle } from '../lib/status';
import { personName, type AppointmentItem } from '../lib/types';
import { StatusChip } from './parts';

/** One day, chair by chair: who is in each chair or room, in time order. A chair with nothing booked shows as free. */
export function RoomBoard({ rooms, appointments, onSelect }: { rooms: string[]; appointments: AppointmentItem[]; onSelect: (appointment: AppointmentItem) => void }) {
  const live = appointments.filter((a) => a.status !== 'cancelled').sort((a, b) => a.start.localeCompare(b.start));
  const withoutRoom = live.filter((a) => !a.resource || !rooms.includes(a.resource.name));
  const columns = [...rooms.map((name) => ({ name, list: live.filter((a) => a.resource?.name === name) })), ...(withoutRoom.length > 0 ? [{ name: 'No chair yet', list: withoutRoom }] : [])];

  return (
    <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,250px),1fr))] items-start gap-3 p-3 sm:p-4">
      {columns.map((column) => (
        <li key={column.name} className="min-w-0 overflow-hidden rounded-[18px] border border-[#E6EFED]">
          <div className="flex items-center gap-3 border-b border-[#EEF4F3] bg-[#F6FDFB] p-3">
            <Tile icon={Armchair} tone={column.list.length === 0 ? 'green' : column.name === 'No chair yet' ? 'slate' : 'teal'} size="sm" />
            <h3 className="min-w-0 flex-1 truncate text-[14px] font-bold">{column.name}</h3>
            <Chip tone={column.list.length === 0 ? 'green' : 'slate'}>{column.list.length === 0 ? 'Free all day' : `${column.list.length} booked`}</Chip>
          </div>
          {column.list.length > 0 && (
            <ul className="divide-y divide-[#EEF4F3]">
              {column.list.map((appointment) => (
                <li key={appointment.id}>
                  <button type="button" onClick={() => onSelect(appointment)} className={cn('flex w-full gap-2.5 px-3 py-2.5 text-left hover:bg-[#FAFDFC]', FOCUS)}>
                    <span className={cn('w-1 shrink-0 rounded-full', statusStyle(appointment.display_status).bar)} aria-hidden="true" />
                    <span className="min-w-0 flex-1">
                      <span className="block text-[13px] font-bold tabular-nums">
                        {clock12(minutesOf(appointment.start))} – {clock12(minutesOf(appointment.end))}
                      </span>
                      <span className="block truncate text-[13.5px] font-bold">{personName(appointment)}</span>
                      <span className="block truncate text-[12px] text-[#6E6E73]">{[appointment.provider_name, appointment.service?.name].filter(Boolean).join(' · ')}</span>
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
      ))}
    </ul>
  );
}
