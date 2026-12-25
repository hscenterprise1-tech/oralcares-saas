import { useEffect, useState } from 'react';
import { useClinic } from '@/clinic/context';
import { Flag, Stethoscope } from 'lucide-react';
import { Avatar } from '@/clinic/ds';
import { ErrorBlock, FOCUS, Notice, PatientDialog, PButton, SkeletonRows } from '@/clinic/patients/kit';
import { floorLabel, formatNumber } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { useIntakeConfig } from '@/pages/Clinic/Reception/intake/useIntakeConfig';
import type { DoctorRow, QueueRow } from './types';
import type { useQueueAction } from './useQueueAction';

type Action = ReturnType<typeof useQueueAction>;

/** Priorities come from the clinic's own check-in settings (the intake configuration), never a list kept here. */
export function PriorityDialog({ row, action, onClose }: { row: QueueRow; action: Action; onClose: () => void }) {
  const clinic = useClinic();
  const { config, failed, retry } = useIntakeConfig(true, String(clinic?.active_branch?.id ?? ''));
  const [choice, setChoice] = useState(row.priority);
  const busy = action.busy === `${row.id}:priority`;
  const options = config && config.check_in.priority ? config.priorities : [];

  return (
    <PatientDialog
      title="Change priority"
      description={`For ${row.patient?.name ?? 'this patient'}. A higher priority moves them up today’s queue.`}
      icon={Flag}
      tone="amber"
      size="sm"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" disabled={busy} onClick={onClose}>
            Close
          </PButton>
          <PButton variant="primary" loading={busy} disabled={!config || options.length === 0 || choice === row.priority} onClick={() => action.run(row.id, 'priority', row.links.priority, { priority: choice }, (ok) => ok && onClose())}>
            Save priority
          </PButton>
        </>
      }
    >
      {failed ? (
        <ErrorBlock onRetry={retry}>The priority list did not load.</ErrorBlock>
      ) : !config ? (
        <SkeletonRows rows={2} />
      ) : options.length === 0 ? (
        <Notice tone="slate">This clinic does not use visit priorities. An administrator can switch them on in the check-in settings.</Notice>
      ) : (
        <div role="radiogroup" aria-label="Priority" className="grid gap-2 sm:grid-cols-2">
          {options.map((option) => (
            <button
              key={option.value}
              type="button"
              role="radio"
              aria-checked={choice === option.value}
              onClick={() => setChoice(option.value)}
              className={cn(
                'flex min-h-11 items-center justify-between rounded-2xl border px-3.5 text-left text-[14px] font-semibold',
                FOCUS,
                choice === option.value ? 'border-[#0F766E] bg-[#F0FDFA] text-[#1D1D1F]' : 'border-[#D6E7E4] text-[#6E6E73] hover:border-[#99E6DA]',
              )}
            >
              {option.label}
              {option.value === row.priority && <span className="text-[12px] font-medium text-[#6E6E73]">Current</span>}
            </button>
          ))}
        </div>
      )}
      {action.error?.rowId === row.id && <ErrorBlock>{action.error.message}</ErrorBlock>}
    </PatientDialog>
  );
}

/** Another doctor on shift at this branch today (`desk.doctors`); the server checks the move again. */
export function DoctorDialog({ row, doctors, action, onClose }: { row: QueueRow; doctors: DoctorRow[]; action: Action; onClose: () => void }) {
  const options = doctors.filter((doctor) => doctor.id !== row.doctor?.id);
  const [choice, setChoice] = useState<number | null>(null);
  const busy = action.busy === `${row.id}:doctor`;

  useEffect(() => setChoice(null), [row.id]);

  return (
    <PatientDialog
      title="Move to another queue"
      description={`${row.patient?.name ?? 'This patient'} is with ${row.doctor?.name ?? 'no doctor yet'}. Choose who will see them instead.`}
      icon={Stethoscope}
      tone="violet"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" disabled={busy} onClick={onClose}>
            Close
          </PButton>
          <PButton variant="primary" loading={busy} disabled={choice === null} onClick={() => choice !== null && action.run(row.id, 'doctor', row.links.doctor, { practitioner_id: choice }, (ok) => ok && onClose())}>
            Move patient
          </PButton>
        </>
      }
    >
      {options.length === 0 ? (
        <Notice tone="slate">No other doctor is on shift at this branch today.</Notice>
      ) : (
        <div role="radiogroup" aria-label="Doctor" className="space-y-2">
          {options.map((doctor) => (
            <button
              key={doctor.id}
              type="button"
              role="radio"
              aria-checked={choice === doctor.id}
              onClick={() => setChoice(doctor.id)}
              className={cn('flex w-full min-w-0 items-center gap-3 rounded-2xl border px-3.5 py-2.5 text-left', FOCUS, choice === doctor.id ? 'border-[#0F766E] bg-[#F0FDFA]' : 'border-[#D6E7E4] hover:border-[#99E6DA]')}
            >
              <Avatar name={doctor.name} size="sm" />
              <span className="min-w-0 flex-1">
                <span className="block truncate text-[14px] font-semibold text-[#1D1D1F]">{doctor.name}</span>
                <span className="block truncate text-[12px] text-[#6E6E73]">{[doctor.practice, doctor.room, floorLabel(doctor.floor)].filter(Boolean).join(' · ') || doctor.shift_label}</span>
              </span>
              <span className="shrink-0 text-[12px] tabular-nums text-[#6E6E73]">{formatNumber(doctor.waiting)} waiting</span>
            </button>
          ))}
        </div>
      )}
      {action.error?.rowId === row.id && <ErrorBlock>{action.error.message}</ErrorBlock>}
    </PatientDialog>
  );
}
