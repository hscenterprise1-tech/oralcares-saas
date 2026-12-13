import { useEffect, useState, type RefObject } from 'react';
import { CalendarCheck2, Check, CloudOff, Loader2, Pencil, Pill, Printer, ShieldAlert, Smile, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { FOCUS } from '../Patients/components/patient360/v2/ui';

/*
 * What stays in front of the doctor while they scroll a visit: the patient and
 * their warnings, whether what they typed is kept, and the usual jumps.
 */

/** Null until the doctor has entered something. `local` is kept in this browser but the server did not take it. */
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

export type Warning = { kind: string; label: string; severity?: string | null };

const chipOf = (warning: Warning) =>
  warning.kind === 'allergy'
    ? { text: `Allergy: ${warning.label}`, tone: 'bg-[#FDECEC] text-[#B42318]' }
    : warning.kind === 'alert'
      ? { text: warning.label, tone: warning.severity === 'critical' || warning.severity === 'high' ? 'bg-[#B42318] text-white' : 'bg-[#FDECEC] text-[#B42318]' }
      : { text: warning.label, tone: 'bg-[#FFF3DC] text-[#9A4A06]' };

const RANK: Record<string, number> = { allergy: 0, alert: 1, condition: 2 };

function Chips({ warnings }: { warnings: Warning[] }) {
  return (
    <>
      {warnings.map((warning) => {
        const chip = chipOf(warning);

        return <span key={`${warning.kind}-${warning.label}`} className={cn('rounded-full px-2.5 py-0.5 text-[12px] font-bold [overflow-wrap:anywhere]', chip.tone)}>{chip.text}</span>;
      })}
    </>
  );
}

/** A slim bar under the top bar, once the patient card has scrolled away. */
export function VisitBar({ headerRef, name, warnings, save }: { headerRef: RefObject<HTMLElement | null>; name: string; warnings: Warning[]; save: SaveState }) {
  const [show, setShow] = useState(false);
  useEffect(() => {
    const header = headerRef.current;
    if (!header || typeof IntersectionObserver === 'undefined') {
      return;
    }
    const observer = new IntersectionObserver(([entry]) => setShow(!entry.isIntersecting && entry.boundingClientRect.top < 0), { rootMargin: '-80px 0px 0px 0px' });
    observer.observe(header);

    return () => observer.disconnect();
  }, [headerRef]);
  const sorted = [...warnings].sort((a, b) => (RANK[a.kind] ?? 3) - (RANK[b.kind] ?? 3));

  return (
    <div className="sticky top-[76px] z-20 -mt-3 h-0 md:top-[80px]">
      {show && (
        <div className="absolute inset-x-0 flex items-center gap-2 rounded-[18px] border border-[#DDEAF3] bg-white/95 px-3 py-2 shadow-[0_18px_34px_-18px_rgba(11,37,69,0.5)] backdrop-blur-md">
          <p className="min-w-0 max-w-[40%] shrink-0 truncate text-[13px] font-extrabold text-[#0B2545]">{name}</p>
          <div className="flex min-w-0 flex-1 items-center gap-1.5 overflow-hidden whitespace-nowrap">
            <Chips warnings={sorted.slice(0, 3)} />
            {sorted.length > 3 && <span className="text-[12px] font-bold text-[#B42318]">+{sorted.length - 3} more</span>}
          </div>
          <SaveStatus state={save} />
        </div>
      )}
    </div>
  );
}

const CARD = 'rounded-[22px] border border-[#E3EBF2] bg-white p-3.5';

/** Beside the visit on wide screens: the patient's medical history and the usual jumps. */
export function VisitAside({ warnings, medicines, bloodGroup, recorded, onEditHistory, onTeeth, onPrescribe, onNextVisit, onShare }: {
  warnings: Warning[];
  medicines: string[];
  bloodGroup: string | null;
  /** Whether any medical history is on record at all. */
  recorded: boolean;
  onEditHistory: (() => void) | null;
  onTeeth: (() => void) | null;
  onPrescribe: (() => void) | null;
  onNextVisit: (() => void) | null;
  onShare: (() => void) | null;
}) {
  const jumps = [
    { label: 'Tooth chart', icon: Smile, run: onTeeth },
    { label: 'Write prescription', icon: Pill, run: onPrescribe },
    { label: 'Next visit', icon: CalendarCheck2, run: onNextVisit },
    { label: 'Print & Send', icon: Printer, run: onShare },
  ].filter((jump) => jump.run !== null);

  return (
    <aside className="hidden xl:block">
      <div className="sticky top-[140px] flex flex-col gap-3">
        <section aria-label="Medical history" className={cn(CARD, warnings.some((w) => w.kind !== 'condition') && 'border-[#F4C7C3] bg-[#FFF8F7]')}>
          <h2 className="flex items-center gap-2 text-[13.5px] font-extrabold text-cx-nav-ink">
            <ShieldAlert className={cn('h-4 w-4', warnings.length > 0 ? 'text-[#B42318]' : 'text-[#64748B]')} aria-hidden="true" /> Medical history
          </h2>
          {warnings.length > 0 && <div className="mt-2 flex flex-wrap gap-1.5"><Chips warnings={warnings} /></div>}
          {medicines.length > 0 && <p className="mt-2 text-[12.5px] text-cx-text-2 [overflow-wrap:anywhere]"><strong className="text-cx-nav-ink">Takes:</strong> {medicines.join(', ')}</p>}
          {bloodGroup && <p className="mt-1 text-[12.5px] text-cx-text-2"><strong className="text-cx-nav-ink">Blood group:</strong> {bloodGroup}</p>}
          {!recorded && warnings.length === 0 && <p className="mt-2 text-[12.5px] font-semibold text-[#5B6B82]">No medical history recorded. Ask before treating.</p>}
          {onEditHistory && (
            <button type="button" onClick={onEditHistory} className={cn('mt-2.5 inline-flex h-8 items-center gap-1.5 rounded-full border border-[#D5DEEC] bg-white px-3 text-[12px] font-bold text-[#475569] hover:border-[#B9C6D8]', FOCUS)}>
              <Pencil className="h-3.5 w-3.5" aria-hidden="true" /> {recorded ? 'Update history' : 'Add history'}
            </button>
          )}
        </section>
        {jumps.length > 0 && (
          <nav aria-label="Quick actions" className={cn(CARD, 'flex flex-col gap-1')}>
            {jumps.map(({ label, icon: Icon, run }) => (
              <button key={label} type="button" onClick={run!} className={cn('flex h-10 items-center gap-2.5 rounded-xl px-2.5 text-left text-[13px] font-bold text-[#475569] hover:bg-[#EEF7F8]', FOCUS)}>
                <Icon className="h-4 w-4 text-[#0E7490]" aria-hidden="true" /> {label}
              </button>
            ))}
          </nav>
        )}
      </div>
    </aside>
  );
}
