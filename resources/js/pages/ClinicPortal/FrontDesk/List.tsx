import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Check, ChevronRight, Copy, Hourglass, Tv, X } from 'lucide-react';
import { useClinic } from '@/clinic/context';
import { useLiveProps } from '@/clinic/live';
import { BTN, BTN_SM, EmptyBlock, Hero, PButton, SectionCard } from '@/clinic/patients/kit';
import { Segments } from '@/clinic/patients/records';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Field, Select } from '@/clinic/ui/controls';
import { floorLabel } from '@/clinic/ui/visuals';
import { deskMode } from './components/desk';
import { QueueRows } from './components/QueueRow';
import { LIST_LABELS, type DoctorRow, type ListKey, type QueueRow } from './components/types';

interface Filters {
  doctor: string | null;
  floor: string | null;
  room: string | null;
}

interface Props {
  branch: { id: number; name: string };
  list: ListKey;
  page: { data: QueueRow[]; next_cursor: string | null };
  can: { queue: boolean };
  doctors: DoctorRow[];
  /** Only on the Queue page (`clinic.queue`): one tab per stage, and what it can be narrowed by. */
  tabs?: { key: ListKey; count: number; href: string }[];
  filters?: Filters;
  places?: { floors: string[]; rooms: string[] };
  links: { back: string; self: string; index?: string; screen?: string };
}

const EMPTY: Record<ListKey, string> = {
  waiting: 'Nobody is waiting.',
  with_doctor: 'Nobody is with a doctor right now.',
  done: 'No visits finished yet today.',
  not_present: 'Nobody has been marked not present today.',
};

/** Open the waiting-room screen here, or copy its link for the TV's own browser. */
function TvScreen({ url }: { url: string }) {
  const [copied, setCopied] = useState(false);
  const copy = () => {
    void navigator.clipboard.writeText(url).then(() => {
      setCopied(true);
      window.setTimeout(() => setCopied(false), 2500);
    });
  };

  return (
    <>
      <a href={url} target="_blank" rel="noopener noreferrer" className={BTN}>
        <Tv className="h-4 w-4" aria-hidden="true" /> TV screen
      </a>
      <PButton icon={copied ? Check : Copy} onClick={copy}>
        {copied ? 'Copied' : 'Copy TV link'}
      </PButton>
    </>
  );
}

export default function FrontDeskList(props: Props) {
  return (
    <ClinicPortalShell title={props.tabs ? 'Queue' : LIST_LABELS[props.list]}>
      <Queue {...props} />
    </ClinicPortalShell>
  );
}

/**
 * One of today's lists in full, a cursor page at a time. The same page serves the Queue (`clinic.queue`), which adds a
 * tab per stage and narrows by doctor, floor or room. The first page follows other people's changes.
 */
function Queue({ branch, list, page, can, doctors, tabs, filters, places, links }: Props) {
  const { url } = usePage();
  const onLaterPage = url.includes('cursor=');
  useLiveProps(['page', 'tabs', 'doctors'], { pollMs: onLaterPage ? 0 : 15_000 });
  const mode = deskMode(useClinic());
  const chosen = filters ? (Object.values(filters).some((value) => value !== null)) : false;
  const narrow = (next: Partial<Filters>) =>
    links.index &&
    router.get(links.index, Object.fromEntries(Object.entries({ list, ...filters, ...next }).filter(([, value]) => value !== null && value !== '')) as Record<string, string>, { preserveState: true, preserveScroll: true });

  return (
    <div className="space-y-4 pb-10">
      <Hero
        eyebrow={branch.name}
        title={tabs ? 'Queue' : LIST_LABELS[list]}
        description={tabs ? 'Today’s patients by stage, doctor, floor and room.' : `Today · ${LIST_LABELS[list].toLowerCase()}`}
        back={{ href: links.back, label: 'Reception' }}
        actions={links.screen ? <TvScreen url={links.screen} /> : undefined}
      />

      {tabs && (
        <Segments
          label="Queue stages"
          value={list}
          onChange={(key) => router.get(tabs.find((tab) => tab.key === key)?.href ?? links.self, {}, { preserveScroll: true })}
          options={tabs.map((tab) => ({ key: tab.key, label: LIST_LABELS[tab.key], count: tab.count }))}
        />
      )}

      {tabs && filters && (
        <div className="apple-card grid items-end gap-3 rounded-[22px] p-4 sm:grid-cols-2 lg:grid-cols-4">
          <Field label={mode.doctor} htmlFor="q-doctor">
            <Select id="q-doctor" value={filters.doctor ?? ''} onChange={(event) => narrow({ doctor: event.target.value || null })} options={[{ value: '', label: `All ${mode.doctor.toLowerCase()}s` }, ...doctors.map((doctor) => ({ value: String(doctor.id), label: doctor.name })), { value: 'none', label: 'Not assigned yet' }]} />
          </Field>
          {places && places.floors.length > 0 && (
            <Field label="Floor" htmlFor="q-floor">
              <Select id="q-floor" value={filters.floor ?? ''} onChange={(event) => narrow({ floor: event.target.value || null })} options={[{ value: '', label: 'All floors' }, ...places.floors.map((floor) => ({ value: floor, label: floorLabel(floor) ?? floor }))]} />
            </Field>
          )}
          {places && places.rooms.length > 0 && (
            <Field label="Room" htmlFor="q-room">
              <Select id="q-room" value={filters.room ?? ''} onChange={(event) => narrow({ room: event.target.value || null })} options={[{ value: '', label: 'All rooms' }, ...places.rooms.map((room) => ({ value: room, label: room }))]} />
            </Field>
          )}
          {chosen && (
            <PButton variant="small" icon={X} className="justify-self-start" onClick={() => narrow({ doctor: null, floor: null, room: null })}>
              Show everyone
            </PButton>
          )}
        </div>
      )}

      <SectionCard title={LIST_LABELS[list]} icon={Hourglass} tone="teal" count={tabs?.find((tab) => tab.key === list)?.count ?? null} flush>
        {page.data.length === 0 ? (
          <EmptyBlock icon={Hourglass} tone="slate" title={onLaterPage ? 'No more patients' : EMPTY[list]}>
            {chosen ? 'Try another doctor, floor or room.' : null}
          </EmptyBlock>
        ) : (
          <div className="border-t border-[#EEF4F3]">
            <QueueRows rows={page.data} mode={mode} canQueue={can.queue} longWaitMinutes={30} doctors={doctors} />
          </div>
        )}

        {(onLaterPage || page.next_cursor) && (
          <nav aria-label="Pagination" className="flex flex-wrap items-center justify-between gap-3 border-t border-[#EEF4F3] px-4 py-3 sm:px-5">
            {onLaterPage ? (
              <Link href={links.self} className={BTN_SM}>
                Back to the start
              </Link>
            ) : (
              <span />
            )}
            {page.next_cursor && (
              <Link href={links.self} data={{ cursor: page.next_cursor }} preserveScroll className={BTN_SM} rel="next">
                Next <ChevronRight className="h-4 w-4" aria-hidden="true" />
              </Link>
            )}
          </nav>
        )}
      </SectionCard>
    </div>
  );
}
