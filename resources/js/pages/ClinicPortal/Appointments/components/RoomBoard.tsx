import { cn } from '@/lib/utils';
import { clock12, minutesOf } from '../lib/dates';
import { statusStyle } from '../lib/status';
import { personName, type AppointmentItem } from '../lib/types';

const TONES = ['from-teal-600 to-emerald-700', 'from-sky-600 to-blue-700', 'from-violet-600 to-purple-700', 'from-rose-600 to-pink-700', 'from-amber-600 to-orange-700'];

/** One day, chair by chair: who is in each chair or room, in time order. A chair with nothing booked shows as free. */
export function RoomBoard({ rooms, appointments, onSelect }: { rooms: string[]; appointments: AppointmentItem[]; onSelect: (appointment: AppointmentItem) => void }) {
  const live = appointments.filter((a) => a.status !== 'cancelled').sort((a, b) => a.start.localeCompare(b.start));
  const withoutRoom = live.filter((a) => !a.resource || !rooms.includes(a.resource.name));
  const columns = [
    ...rooms.map((name) => ({ name, list: live.filter((a) => a.resource?.name === name) })),
    ...(withoutRoom.length > 0 ? [{ name: 'No chair yet', list: withoutRoom }] : []),
  ];

  return (
    <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,230px),1fr))] items-start gap-3 p-3">
      {columns.map((column, index) => (
        <li key={column.name} className="min-w-0 overflow-hidden rounded-2xl border border-cx-line/80 bg-white">
          <div className={cn('bg-gradient-to-br px-4 py-3 text-white', column.name === 'No chair yet' ? 'from-slate-500 to-slate-700' : TONES[index % TONES.length])}>
            <h3 className="truncate text-[14px] font-bold">{column.name}</h3>
            <p className="text-[12px]">{column.list.length === 0 ? 'Free all day' : `${column.list.length} booked`}</p>
          </div>
          {column.list.length > 0 && (
            <ul className="divide-y divide-cx-line/60">
              {column.list.map((appointment) => (
                <li key={appointment.id}>
                  <button
                    type="button"
                    onClick={() => onSelect(appointment)}
                    className="block w-full px-4 py-2.5 text-left hover:bg-clinic-inset focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-clinic-brand-strong"
                  >
                    <span className="flex items-center gap-2">
                      <span className={cn('h-2 w-2 shrink-0 rounded-full', statusStyle(appointment.display_status).dot)} aria-hidden="true" />
                      <span className="text-[12.5px] font-bold tabular-nums text-clinic-ink">
                        {clock12(minutesOf(appointment.start))} – {clock12(minutesOf(appointment.end))}
                      </span>
                      <span className="ml-auto text-[11.5px] font-semibold text-clinic-secondary">{statusStyle(appointment.display_status).label}</span>
                    </span>
                    <span className="mt-0.5 block truncate text-[13.5px] font-semibold text-clinic-ink">{personName(appointment)}</span>
                    <span className="block truncate text-[12px] text-clinic-secondary">{[appointment.provider_name, appointment.service?.name].filter(Boolean).join(' · ')}</span>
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
