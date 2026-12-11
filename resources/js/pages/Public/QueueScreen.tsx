import { Head, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { cn } from '@/lib/utils';

type Token = { token: number; doctor: string | null };

/** `QueueScreen::today`: token numbers and doctors only. */
type Props = {
  clinic: string;
  branch: string;
  screen: { now: (Token & { called: boolean })[]; next: Token[]; waiting: number };
};

const clockNow = () => new Date().toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit', hour12: true });

/**
 * The waiting-room TV: who is going in, who is next. It refreshes itself every
 * ten seconds and is read from across a room, so everything is large.
 */
export default function QueueScreen({ clinic, branch, screen }: Props) {
  usePoll(10_000, { only: ['screen'] });
  const [time, setTime] = useState(clockNow);

  useEffect(() => {
    const timer = window.setInterval(() => setTime(clockNow()), 15_000);

    return () => window.clearInterval(timer);
  }, []);

  return (
    <>
      <Head title="Waiting room" />
      <main className="flex min-h-screen flex-col gap-5 bg-gradient-to-br from-[#062F36] via-[#0B5E63] to-[#0E7C93] p-4 text-white sm:p-8">
        <header className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-2xl font-bold leading-tight sm:text-4xl">{clinic}</h1>
            <p className="mt-1 text-sm text-white/75 sm:text-xl">{branch}</p>
          </div>
          <p className="text-2xl font-bold tabular-nums sm:text-4xl">{time}</p>
        </header>

        <div className="grid flex-1 gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
          <section aria-label="Going in now" aria-live="polite" className="flex flex-col rounded-[28px] bg-white p-5 text-[#07364F] shadow-2xl sm:p-8">
            <h2 className="text-lg font-bold uppercase tracking-[0.12em] text-[#0B7A75] sm:text-2xl">Now</h2>
            {screen.now.length === 0 ? (
              <p className="my-auto py-10 text-center text-2xl font-semibold text-[#5F6B7E] sm:text-3xl">Please wait. Your token number will show here.</p>
            ) : (
              <ul className={cn('mt-4 grid flex-1 auto-rows-fr gap-4', screen.now.length > 1 && 'sm:grid-cols-2')}>
                {screen.now.map((row) => (
                  <li
                    key={row.token}
                    className={cn(
                      'flex flex-col items-center justify-center rounded-3xl border-4 p-5 text-center',
                      row.called ? 'border-[#F59E0B] bg-[#FFF8E6]' : 'border-[#D6E7EC] bg-[#F4F8FB]',
                    )}
                  >
                    <p className="text-sm font-bold uppercase tracking-[0.18em] text-[#5F6B7E] sm:text-lg">Token</p>
                    <p className={cn('font-extrabold leading-none tabular-nums', screen.now.length > 2 ? 'text-7xl sm:text-8xl' : 'text-8xl sm:text-[10rem]')}>{row.token}</p>
                    {row.doctor && <p className="mt-2 text-xl font-semibold sm:text-2xl">{row.doctor}</p>}
                    <p className={cn('mt-3 rounded-full px-4 py-1.5 text-base font-bold sm:text-xl', row.called ? 'bg-[#B45309] text-white motion-safe:animate-pulse' : 'bg-[#E3F4F1] text-[#0B7A75]')}>
                      {row.called ? 'Please go in' : 'With the doctor'}
                    </p>
                  </li>
                ))}
              </ul>
            )}
          </section>

          <section aria-label="Next in line" className="flex flex-col rounded-[28px] bg-white/10 p-5 ring-1 ring-inset ring-white/20 sm:p-8">
            <h2 className="text-lg font-bold uppercase tracking-[0.12em] text-[#9EF0E4] sm:text-2xl">Next</h2>
            {screen.next.length === 0 ? (
              <p className="my-auto py-8 text-center text-xl text-white/75">Nobody else is waiting.</p>
            ) : (
              <ol className="mt-4 space-y-3">
                {screen.next.map((row) => (
                  <li key={row.token} className="flex items-center gap-4 rounded-2xl bg-white/10 px-4 py-3">
                    <span className="min-w-16 text-4xl font-extrabold tabular-nums sm:text-5xl">{row.token}</span>
                    <span className="min-w-0 text-base font-semibold text-white/85 sm:text-xl">{row.doctor ?? ''}</span>
                  </li>
                ))}
              </ol>
            )}
            <p className="mt-auto pt-5 text-lg font-semibold text-white/85 sm:text-2xl">
              {screen.waiting === 1 ? '1 person waiting' : `${screen.waiting} people waiting`}
            </p>
          </section>
        </div>
      </main>
    </>
  );
}
