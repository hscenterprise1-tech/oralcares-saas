import { Check, CloudOff, Loader2, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/** Whether what was typed on the visit is safe. `local` is kept in this browser but the server did not take it. */
export type SaveState = 'saving' | 'saved' | 'local' | 'unsaved' | null;

const SAVE: Record<Exclude<SaveState, null>, { label: string; icon: LucideIcon; tone: string }> = {
  saving: { label: 'Saving…', icon: Loader2, tone: 'bg-[#EDF2F8] text-[#475569]' },
  saved: { label: 'Saved', icon: Check, tone: 'bg-[#E3F7EF] text-[#0B7A55]' },
  local: { label: 'Saved on this computer only', icon: CloudOff, tone: 'bg-[#FFF3DC] text-[#9A4A06]' },
  unsaved: { label: 'Not saved. Check the internet.', icon: CloudOff, tone: 'bg-[#FDECEC] text-[#B42318]' },
};

export function SaveStatus({ state, className }: { state: SaveState; className?: string }) {
  if (state === null) {
    return null;
  }
  const { label, icon: Icon, tone } = SAVE[state];

  return (
    <span role="status" className={cn('inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[12px] font-bold', tone, className)}>
      <Icon className={cn('h-3.5 w-3.5', state === 'saving' && 'motion-safe:animate-spin')} aria-hidden="true" /> {label}
    </span>
  );
}

