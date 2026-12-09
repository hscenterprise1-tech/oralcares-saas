import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { ShieldCheck, Stethoscope } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { ClinicContextProps, PortalLinks } from '../types';
import { OwnerModeDialog } from './OwnerModeDialog';

/**
 * For an owner who also treats patients: which mode they are working in, always in view. Doctor Mode (their own
 * patients) offers Owner Mode with their password; Owner Mode (the whole clinic) shows the minutes left before it
 * ends and turns it off in one click. Nobody else sees it: another owner holds the owner's privileges from sign-in.
 */
export function ModeChip({ clinic, links }: { clinic: ClinicContextProps; links: PortalLinks }) {
  const mode = clinic.owner_mode;
  const [verifying, setVerifying] = useState(false);
  const [now, setNow] = useState(() => Date.now());

  useEffect(() => {
    if (!mode.active) {
      return;
    }
    const timer = window.setInterval(() => setNow(Date.now()), 30_000);

    return () => window.clearInterval(timer);
  }, [mode.active]);

  if (!mode.available) {
    return null;
  }

  const minutesLeft = mode.active && mode.expires_at ? Math.max(0, Math.ceil((new Date(mode.expires_at).getTime() - now) / 60_000)) : null;
  const cls = 'inline-flex h-10 shrink-0 items-center gap-1.5 rounded-full px-3 text-[12.5px] font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cx-nav-blue';

  return (
    <>
      {mode.active ? (
        <button type="button" onClick={() => router.delete(links.ownerMode, { preserveScroll: true })} title="Back to Doctor Mode" className={cn(cls, 'bg-[#10132B] text-white')}>
          <ShieldCheck className="h-4 w-4" aria-hidden="true" />
          <span>Owner Mode</span>
          {minutesLeft !== null && <span className="hidden tabular-nums text-white/70 sm:inline">· {minutesLeft} min</span>}
        </button>
      ) : (
        <button type="button" onClick={() => setVerifying(true)} title="Enter Owner Mode" className={cn(cls, 'bg-[#EAF1FD] text-[#1F52C4] hover:bg-[#DCE8FB]')}>
          <Stethoscope className="h-4 w-4" aria-hidden="true" />
          <span>Doctor Mode</span>
        </button>
      )}
      <OwnerModeDialog open={verifying} onOpenChange={setVerifying} action={links.ownerMode} idleMinutes={mode.idle_timeout_minutes} />
    </>
  );
}
