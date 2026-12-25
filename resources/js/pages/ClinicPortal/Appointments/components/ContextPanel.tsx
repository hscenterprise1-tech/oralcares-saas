import { Search, Stethoscope } from 'lucide-react';
import { FOCUS, PButton, SectionCard, SkeletonRows, type Tone, Chip } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { shortDate, timeOf } from '../lib/dates';
import type { BookingDraft, CalendarContext, CalendarProps } from '../lib/types';
import { ProviderAvatar } from './parts';

const STATE_TONE: Record<string, Tone> = { available: 'green', busy: 'violet', off_shift: 'slate', on_leave: 'amber', closed: 'slate' };

const slotLabel = (start: string): string => `${shortDate(start.slice(0, 10))}, ${timeOf(start)}`;

/** Who can be booked and when: each doctor's state now, and their next free time. It loads after the calendar. */
export function ContextPanel({
  context,
  can,
  onBook,
  onFindNext,
}: {
  context: CalendarContext | undefined;
  can: CalendarProps['can'];
  onBook: (draft: BookingDraft) => void;
  onFindNext: () => void;
}) {
  return (
    <SectionCard
      title="Doctor availability"
      icon={Stethoscope}
      tone="green"
      count={context ? context.providers.length : null}
      actions={
        can.create ? (
          <PButton variant="small" icon={Search} onClick={onFindNext}>
            Find next free
          </PButton>
        ) : undefined
      }
    >
      {!context ? (
        <SkeletonRows rows={3} />
      ) : context.providers.length === 0 ? (
        <p className="rounded-2xl bg-[#F6F9F9] px-4 py-3 text-[13px] text-[#6E6E73]">No doctor or therapist works at this branch yet. Add one in Staff.</p>
      ) : (
        <ul className="grid gap-2 md:grid-cols-2 2xl:grid-cols-1">
          {context.providers.map((provider) => (
            <li key={provider.id} className="flex min-w-0 flex-col gap-2 rounded-[18px] border border-[#E6EFED] p-3">
              <div className="flex items-center gap-2.5">
                <ProviderAvatar id={provider.id} name={provider.name} />
                <div className="min-w-0 flex-1">
                  <p className="truncate text-[13.5px] font-bold">{provider.name}</p>
                  <p className="text-[12px] text-[#6E6E73]">{provider.booked_today} booked today</p>
                </div>
              </div>
              <div className="flex flex-wrap items-center justify-between gap-2">
                <Chip tone={STATE_TONE[provider.state] ?? 'slate'}>{provider.label}</Chip>
                {provider.next_slot ? (
                  can.create ? (
                    <button
                      type="button"
                      onClick={() => onBook({ start: provider.next_slot!, providerId: provider.id })}
                      aria-label={`Book ${provider.name} at their next free time, ${slotLabel(provider.next_slot)}`}
                      className={cn('min-h-9 rounded-full bg-[#ECFDF5] px-3 text-[12.5px] font-bold text-[#047857] hover:bg-[#D1FAE5] [@media(pointer:coarse)]:min-h-11', FOCUS)}
                    >
                      {slotLabel(provider.next_slot)}
                    </button>
                  ) : (
                    <span className="text-[12.5px] font-bold text-[#475569]">{slotLabel(provider.next_slot)}</span>
                  )
                ) : (
                  <span className="text-[12.5px] text-[#6E6E73]">Fully booked</span>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}
    </SectionCard>
  );
}
