import type { PractitionerOption } from '@/clinic/practitioners/types';

/**
 * A warning, not a block: the doctor picked for this dental visit is on
 * approved leave today (they may still have come in). Physiotherapy keeps
 * its own screen as it was.
 */
export function LeaveWarning({ doctor }: { doctor: PractitionerOption | null | undefined }) {
  if (doctor?.shift !== 'on_leave' || doctor.module?.key === 'physiotherapy') {
    return null;
  }

  return (
    <p role="alert" className="mt-2 rounded-xl bg-[#FEF3C7] px-3 py-2 text-[12.5px] font-semibold leading-5 text-[#92400E]">
      {doctor.name} is on leave today. Choose another doctor, or continue only if they have come in.
    </p>
  );
}
