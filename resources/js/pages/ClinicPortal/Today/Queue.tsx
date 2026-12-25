import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { LayoutDashboard, Users } from 'lucide-react';
import { useLiveProps } from '@/clinic/live';
import { BTN, BTN_SM, Chip, EmptyBlock, ErrorBlock, Hero, SectionCard } from '@/clinic/patients/kit';
import { Segments } from '@/clinic/patients/records';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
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

const NOTHING: Record<Tab, string> = {
  waiting: 'Nobody is waiting for you',
  consulting: 'No consultation is open',
  completed: 'No visit is finished yet today',
  gone: 'Nobody cancelled or missed their visit today',
};

export default function MyQueue(props: QueueProps) {
  return (
    <ClinicPortalShell title="My Queue">
      <Queue {...props} />
    </ClinicPortalShell>
  );
}

function Queue({ branch, doctor, today, gone, links }: QueueProps) {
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
    { key: 'gone', label: 'Cancelled or no-show', count: gone.length },
  ];
  const current = tabs.find((item) => item.key === tab) ?? tabs[0];

  return (
    <div className="space-y-4 pb-10">
      <Hero
        eyebrow={branch.name}
        title="My Queue"
        description={`${doctor.name} · today`}
        actions={
          <Link href={links.dashboard} className={BTN}>
            <LayoutDashboard className="h-4 w-4" aria-hidden="true" /> My Day
          </Link>
        }
      />

      {errors?.consultation && <ErrorBlock>{errors.consultation}</ErrorBlock>}

      <Segments label="Show" value={tab} onChange={setTab} options={tabs} />

      <SectionCard title={current.label} icon={Users} tone="teal" count={current.count || null} flush>
        <div className="border-t border-[#EEF4F3] p-4 sm:px-5">
          {current.count === 0 ? (
            <EmptyBlock icon={Users} title={NOTHING[tab]}>
              {tab === 'waiting' ? 'Patients the desk checks in appear here on their own.' : null}
            </EmptyBlock>
          ) : tab === 'gone' ? (
            <ul className="space-y-2.5">
              {gone.map((row) => (
                <li key={row.key} className="flex flex-wrap items-center gap-3 rounded-[18px] border border-[#E6EFED] p-3.5">
                  <span className="min-w-0 flex-1 basis-[210px]">
                    <span className="block text-[14.5px] font-bold [overflow-wrap:anywhere]">{row.name}</span>
                    <span className="block text-[12.5px] text-[#6E6E73]">{[row.uhid, row.time, row.reason].filter(Boolean).join(' · ')}</span>
                  </span>
                  <Chip tone="rose">{row.what}</Chip>
                  {row.url && (
                    <Link href={row.url} className={BTN_SM}>
                      Open patient
                    </Link>
                  )}
                </li>
              ))}
            </ul>
          ) : (
            <ol className="space-y-2.5">
              {lists[tab].map((entry, index) => (
                <QueueLine key={entry.key} entry={entry} position={entry.kind === 'completed' ? null : index + 1} onStart={start} busy={busy === entry.row?.key} detailed />
              ))}
            </ol>
          )}
        </div>
      </SectionCard>
    </div>
  );
}
