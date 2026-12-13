import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { LayoutDashboard, Users } from 'lucide-react';
import { cn } from '@/lib/utils';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { useLiveProps } from '@/clinic/live';
import { Canvas, Widget } from '@/pages/ClinicPortal/CommandCenter/ios';
import { fromRow, QueueLine, useStart, type Entry, type QueueRow } from './Index';

/*
 * My Queue: the signed-in doctor's patients for today at the branch being worked, from the one queue
 * Reception checks patients into. Waiting, in consultation, completed, and those who were cancelled or did
 * not come. Starting a consultation goes through the queue entry, so a patient never gets a second open visit.
 */

type Gone = {
  key: string;
  name: string;
  uhid: string | null;
  time: string | null;
  reason: string | null;
  what: 'Cancelled' | 'Did not come' | 'Skipped';
  url: string | null;
};
interface QueueProps {
  branch: { id: number; name: string };
  doctor: { name: string };
  today: { waiting: QueueRow[]; in_consultation: QueueRow[]; completed: QueueRow[] };
  gone: Gone[];
  links: { dashboard: string };
}

type Tab = 'waiting' | 'consulting' | 'completed' | 'gone';

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0B7A75]/35 focus-visible:ring-offset-1';
const EMPTY = 'rounded-2xl bg-[#F5F9FB] px-4 py-10 text-center text-[13.5px] text-[#5B6478]';

const NOTHING: Record<Tab, string> = {
  waiting: 'Nobody is waiting for you. Patients the desk checks in appear here on their own.',
  consulting: 'No consultation is open. Start one from the Waiting list.',
  completed: 'No visit is finished yet today.',
  gone: 'Nobody cancelled or missed their visit today.',
};

export default function MyQueue({ branch, doctor, today, gone, links }: QueueProps) {
  // New arrivals and the desk's changes come in without a reload.
  useLiveProps(['today', 'gone'], { pollMs: 30_000 });
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const { busy, start } = useStart();
  const [tab, setTab] = useState<Tab>(today.waiting.length === 0 && today.in_consultation.length > 0 ? 'consulting' : 'waiting');

  const lists: Record<Exclude<Tab, 'gone'>, Entry[]> = {
    waiting: today.waiting.map((row) => fromRow(row, 'waiting')),
    consulting: today.in_consultation.map((row) => fromRow(row, 'consulting')),
    completed: today.completed.map((row) => fromRow(row, 'completed')),
  };
  const tabs: { key: Tab; label: string; count: number }[] = [
    { key: 'waiting', label: 'Waiting', count: lists.waiting.length },
    { key: 'consulting', label: 'In consultation', count: lists.consulting.length },
    { key: 'completed', label: 'Completed', count: lists.completed.length },
    { key: 'gone', label: 'Cancelled / no-show', count: gone.length },
  ];

  return (
    <ClinicPortalShell title="My Queue">
      <Canvas>
        <div className="mx-auto w-full max-w-[1100px] space-y-4 pb-6">
          <header className="flex flex-wrap items-end justify-between gap-3">
            <div>
              <h1 className="text-[24px] font-bold text-cx-nav-ink">My Queue</h1>
              <p className="text-[13.5px] text-cx-text-2">
                {doctor.name} · {branch.name} · today
              </p>
            </div>
            <Link href={links.dashboard} className={cn('inline-flex h-10 items-center gap-2 rounded-full border border-[#D6E7EC] bg-white px-4 text-[13px] font-semibold text-cx-nav-ink hover:bg-[#F2FAFB]', FOCUS)}>
              <LayoutDashboard className="h-4 w-4" aria-hidden="true" />
              Dashboard
            </Link>
          </header>

          {errors?.consultation && (
            <p role="alert" className="rounded-xl bg-cx-rose-bg px-4 py-3 text-[13px] font-medium text-cx-rose-ink">
              {errors.consultation}
            </p>
          )}

          <Widget id="my-queue" title="Today's patients" icon={Users} hue="teal">
            <div role="group" aria-label="Show" className="mb-3 flex flex-wrap gap-2">
              {tabs.map((item) => (
                <button
                  key={item.key}
                  type="button"
                  aria-pressed={tab === item.key}
                  onClick={() => setTab(item.key)}
                  className={cn('inline-flex h-10 items-center gap-2 rounded-full px-3.5 text-[13px] font-semibold transition-colors', FOCUS, tab === item.key ? 'bg-gradient-to-r from-[#0F766E] to-[#0891B2] text-white' : 'bg-[#F0F9FA] text-[#0A6C75] hover:bg-[#E2F3F5]')}
                >
                  {item.label}
                  <span className={cn('rounded-full px-1.5 text-[12px] font-bold', tab === item.key ? 'bg-white/25' : 'bg-white')}>{item.count}</span>
                </button>
              ))}
            </div>

            {tab === 'gone' ? (
              gone.length === 0 ? (
                <p className={EMPTY}>{NOTHING.gone}</p>
              ) : (
                <ul className="space-y-2.5">
                  {gone.map((row) => (
                    <li key={row.key} className="flex flex-wrap items-center gap-3 rounded-2xl border border-black/[0.06] bg-white p-3.5">
                      <span className="min-w-0 flex-1 basis-[210px]">
                        <span className="block text-[15px] font-semibold text-cx-nav-ink [overflow-wrap:anywhere]">{row.name}</span>
                        <span className="block text-[12.5px] text-cx-text-2">{[row.uhid, row.time, row.reason].filter(Boolean).join(' · ')}</span>
                      </span>
                      <span className="rounded-full bg-cx-rose-bg px-2.5 py-1 text-[11.5px] font-semibold text-cx-rose-ink">{row.what}</span>
                      {row.url && (
                        <Link href={row.url} className={cn('inline-flex h-10 items-center rounded-full border border-[#D6E7EC] bg-white px-4 text-[13px] font-semibold text-cx-nav-ink hover:bg-[#F2FAFB]', FOCUS)}>
                          Open patient
                        </Link>
                      )}
                    </li>
                  ))}
                </ul>
              )
            ) : lists[tab].length === 0 ? (
              <p className={EMPTY}>{NOTHING[tab]}</p>
            ) : (
              <ol className="space-y-2.5">
                {lists[tab].map((entry, index) => (
                  <QueueLine key={entry.key} entry={entry} position={entry.kind === 'completed' ? null : index + 1} onStart={start} busy={busy === entry.row?.key} detailed />
                ))}
              </ol>
            )}
          </Widget>
        </div>
      </Canvas>
    </ClinicPortalShell>
  );
}
