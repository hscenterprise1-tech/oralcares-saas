import React from 'react';
import { Head, usePage } from '@inertiajs/react';
import { ChevronUp, X } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * The pre-auth shell shared by every clinic page reached before a session
 * exists: login, invitation accept, password setup and password reset.
 *
 * OralCares' own lock screen: its teal with wide smile curves, the name in two
 * tones, the live time, date and greeting, the clinic's name and the form on a
 * white card. On a laptop the card sits beside the clock. On a phone or a
 * tablet the card is a sheet over the clock: sign in starts `locked` and opens
 * it when asked, every page reached from a link starts with it open. A clinic
 * with no logo gets no placeholder.
 */

/** The viewer's own clock, moved on as each minute turns. */
function useNow(): Date {
  const [now, setNow] = React.useState(() => new Date());

  React.useEffect(() => {
    const timer = window.setInterval(() => setNow(new Date()), 5_000);

    return () => window.clearInterval(timer);
  }, []);

  return now;
}

/** OralCares' own wallpaper: pale mint and wide teal smile curves, with one warm one. Decoration only. */
function Wallpaper() {
  return (
    <svg className="absolute inset-0 -z-10 h-full w-full" viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
      <defs>
        <linearGradient id="lock-teal" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#F4FDFB" />
          <stop offset="1" stopColor="#D5F5EE" />
        </linearGradient>
      </defs>
      <rect width="1440" height="900" fill="url(#lock-teal)" />
      <g fill="none" strokeLinecap="round">
        <path d="M-200 250C200 760 1240 760 1640 250" stroke="#5EEAD4" strokeWidth="190" opacity="0.18" />
        <path d="M-200 480C200 990 1240 990 1640 480" stroke="#2DD4BF" strokeWidth="150" opacity="0.2" />
        <path d="M-200 690C200 1150 1240 1150 1640 690" stroke="#14B8A6" strokeWidth="120" opacity="0.22" />
        <path d="M-200 370C200 880 1240 880 1640 370" stroke="#FBBF24" strokeWidth="5" opacity="0.85" />
      </g>
    </svg>
  );
}

export function ClinicPreAuthShell({
  title,
  clinicName,
  clinicLogo,
  /** The form's own heading — generic on purpose, e.g. "Welcome back".
   * The clinic's name is the page headline's job, not this one's. */
  heading,
  subheading,
  /** The page headline when no clinic could be resolved (an unknown login
   * slug, a dead invitation link). Never an invented clinic name. */
  headline = 'Sign in to your clinic',
  locked = false,
  children,
}: {
  title: string;
  /** Sign in only: a phone or a tablet starts on the clock alone. */
  locked?: boolean;
  headline?: string;
  clinicName?: string | null;
  clinicLogo?: string | null;
  heading?: string;
  subheading?: React.ReactNode;
  children: React.ReactNode;
}) {
  const now = useNow();
  const { flash, errors } = usePage<{ flash?: { error?: string | null; message?: string | null; success?: string | null } }>().props;
  // A notice or a refusal sent with the page must be seen, so the sheet is already up.
  const [opened, setOpened] = React.useState(() => !locked || Boolean(flash?.error || flash?.message || flash?.success || Object.keys(errors ?? {}).length));
  const sheet = React.useRef<HTMLElement>(null);

  const open = () => {
    setOpened(true);
    window.setTimeout(() => sheet.current?.querySelector<HTMLInputElement>('input')?.focus(), 320);
  };

  const hour = now.getHours();
  const greeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
  const time = now.toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit', hour12: true }).replace(/\s?[ap]\.?m\.?/i, '');
  const date = now.toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' });

  return (
    <div className="relative isolate flex min-h-[100dvh] w-full flex-col overflow-hidden text-[#063F3B]" onKeyDown={(event) => event.key === 'Escape' && setOpened(false)}>
      <Head title={title} />
      <Wallpaper />

      <div className="mx-auto flex w-full max-w-[1180px] flex-1 flex-col items-center justify-center gap-8 px-4 py-8 lg:flex-row lg:justify-between lg:gap-16 lg:px-12">
        <header className="flex w-full min-w-0 flex-col items-center text-center max-lg:flex-1 max-lg:justify-center lg:flex-1 lg:items-start lg:text-left">
          <p className="text-[34px] font-extrabold leading-none tracking-[-0.045em] lg:text-[44px]">
            Oral<span className="text-[#0D9488]">Cares</span>
          </p>
          <p className="mt-6 text-[16px] font-semibold text-[#3F6B67] lg:mt-12 lg:text-[24px]">{date}</p>
          <p className="text-[84px] font-semibold leading-[1.05] tracking-[-0.05em] tabular-nums sm:text-[120px] lg:text-[170px]">{time}</p>
          <p className="text-[19px] font-medium text-[#1F5C56] lg:mt-3 lg:text-[26px]">{greeting}</p>
          <div className="mt-4 flex max-w-full items-center gap-3 rounded-full border border-[#0F766E]/15 bg-white px-4 py-2 backdrop-blur-xl lg:mt-6">
            {clinicLogo && <img src={clinicLogo} alt="" className="h-7 w-auto max-w-[90px] rounded-[8px] bg-white object-contain p-0.5" />}
            <h1 className="min-w-0 truncate text-[15px] font-semibold">{clinicName || headline}</h1>
          </div>
        </header>

        <button
          type="button"
          onClick={open}
            className="flex h-[58px] w-full max-w-[420px] shrink-0 flex-col items-center justify-center rounded-[20px] bg-[#0F766E] text-[17px] font-bold text-white shadow-[0_24px_44px_-22px_rgba(15,118,110,0.8)] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4] active:scale-[0.98] motion-safe:transition lg:hidden"
          >
            <ChevronUp className="h-4 w-4 motion-safe:animate-bounce" aria-hidden="true" />
            {locked ? 'Sign in' : 'Continue'}
        </button>
        {opened && <div className="fixed inset-0 z-10 bg-[#063F3B]/30 lg:hidden" onClick={() => setOpened(false)} aria-hidden="true" />}

        <main
          ref={sheet}
          className={cn(
            'w-full max-w-[420px] shrink-0 lock-card rounded-[28px] bg-white p-6 text-[#1D1D1F] shadow-[0_34px_70px_-34px_rgba(6,63,59,0.45)] sm:p-9',
            'max-lg:fixed max-lg:pt-12 max-lg:inset-x-0 max-lg:bottom-0 max-lg:z-20 max-lg:mx-auto max-lg:max-h-[92dvh] max-lg:max-w-[560px] max-lg:overflow-y-auto max-lg:rounded-b-none max-lg:rounded-t-[32px] max-lg:pb-[calc(env(safe-area-inset-bottom)+24px)] max-lg:motion-safe:transition-[transform,visibility] max-lg:motion-safe:duration-300',
            opened ? 'max-lg:visible max-lg:translate-y-0' : 'max-lg:invisible max-lg:translate-y-full',
          )}
        >
          <button type="button" onClick={() => setOpened(false)} aria-label="Close" className="absolute right-3 top-3 grid h-10 w-10 place-items-center rounded-full bg-[#ECFDF9] text-[#0F766E] lg:hidden">
            <X className="h-4 w-4" aria-hidden="true" />
          </button>

          {(heading || subheading) && (
            <div className="mb-6 text-center max-lg:px-8">
              {heading && <h2 className="text-[26px] font-bold leading-tight tracking-[-0.035em] [text-wrap:balance]">{heading}</h2>}
              {subheading && <p className="mt-2 text-[14px] leading-relaxed text-[#515154] [text-wrap:balance]">{subheading}</p>}
            </div>
          )}

          {children}
        </main>
      </div>
    </div>
  );
}
