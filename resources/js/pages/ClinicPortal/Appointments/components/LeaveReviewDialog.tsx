import { CalendarX2 } from 'lucide-react';
import { EmptyBlock, PatientDialog, PButton } from '@/clinic/patients/kit';
import { shortDate, timeOf } from '../lib/dates';
import { personName, type AppointmentItem } from '../lib/types';
import { ProviderAvatar } from './parts';

/** Upcoming appointments whose doctor has since gone on approved leave. They are never moved automatically. */
export function LeaveReviewDialog({
  open,
  onOpenChange,
  appointments,
  canManage,
  onOpen,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  appointments: AppointmentItem[];
  canManage: boolean;
  onOpen: (appointment: AppointmentItem) => void;
}) {
  if (!open) {
    return null;
  }

  return (
    <PatientDialog
      title="Appointments affected by leave"
      description="The doctor has approved leave on these days. Nothing was moved: reschedule or cancel each one."
      icon={CalendarX2}
      tone="amber"
      size="lg"
      onClose={() => onOpenChange(false)}
      footer={<PButton onClick={() => onOpenChange(false)}>Close</PButton>}
    >
      {appointments.length === 0 ? (
        <EmptyBlock icon={CalendarX2} tone="green" title="Nothing is affected now" />
      ) : (
        <ul className="space-y-2">
          {appointments.map((appointment) => (
            <li key={appointment.id} className="flex flex-wrap items-center gap-3 rounded-[18px] border border-[#E6EFED] p-3">
              <ProviderAvatar id={appointment.provider_id} name={appointment.provider_name} />
              <span className="min-w-0 flex-1 basis-[180px]">
                <span className="block text-[14px] font-bold">{personName(appointment)}</span>
                <span className="block text-[12.5px] text-[#6E6E73]">
                  {shortDate(appointment.start.slice(0, 10))}, {timeOf(appointment.start)} · {appointment.provider_name} · {appointment.service?.name ?? 'General appointment'}
                </span>
              </span>
              {canManage && (
                <PButton variant="small" onClick={() => onOpen(appointment)}>
                  Review
                </PButton>
              )}
            </li>
          ))}
        </ul>
      )}
    </PatientDialog>
  );
}
