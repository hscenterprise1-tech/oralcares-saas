import { CalendarDays } from 'lucide-react';
import { BTN_SM, Chip, EmptyBlock } from '@/clinic/patients/kit';
import { Records, type Column } from '@/clinic/patients/records';
import { longDate, shortDate, timeOf } from '../lib/dates';
import { personName, type AppointmentItem } from '../lib/types';
import { ProviderAvatar, StatusChip } from './parts';

/** The appointments of the range shown, as a list: the same records the calendar draws, in date and time order. */
export function ListView({ appointments, onSelect }: { appointments: AppointmentItem[]; onSelect: (appointment: AppointmentItem) => void }) {
  const rows = [...appointments].sort((a, b) => a.start.localeCompare(b.start));

  if (rows.length === 0) {
    return (
      <EmptyBlock icon={CalendarDays} tone="blue" title="No appointments in this range">
        Change the dates, the doctor or the filters.
      </EmptyBlock>
    );
  }

  const columns: Column<AppointmentItem>[] = [
    {
      key: 'patient',
      label: 'Patient',
      head: true,
      className: 'lg:w-[22%]',
      cell: (row) => (
        <span className="flex flex-wrap items-center gap-1.5">
          {personName(row)}
          {row.new_case && <Chip tone="blue">New</Chip>}
        </span>
      ),
    },
    {
      key: 'when',
      label: 'When',
      cell: (row) => (
        <span title={longDate(row.start.slice(0, 10))}>
          <span className="block font-bold">{shortDate(row.start.slice(0, 10))}</span>
          <span className="block text-[12.5px] text-[#6E6E73]">
            {timeOf(row.start)} · {row.duration_minutes} min
          </span>
        </span>
      ),
    },
    {
      key: 'doctor',
      label: 'Doctor',
      cell: (row) => (
        <span className="flex items-center gap-2">
          <ProviderAvatar id={row.provider_id} name={row.provider_name} size="sm" />
          <span className="min-w-0 break-words">{row.provider_name ?? 'No doctor'}</span>
        </span>
      ),
    },
    { key: 'service', label: 'Service', cell: (row) => [row.service?.name ?? 'General', row.resource?.name].filter(Boolean).join(' · ') },
    { key: 'status', label: 'Status', cell: (row) => <StatusChip status={row.display_status} /> },
  ];

  return (
    <div className="p-3 sm:p-4">
      <Records
        label="Appointments"
        rows={rows}
        columns={columns}
        rowKey={(row) => row.id}
        actions={(row) => (
          <button type="button" className={BTN_SM} onClick={() => onSelect(row)}>
            Details
          </button>
        )}
      />
    </div>
  );
}
