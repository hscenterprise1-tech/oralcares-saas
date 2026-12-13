import { useRef, useState } from 'react';
import { Chart } from '../doctor/Chart';
import { Files } from '../doctor/Files';
import { PatientHeader, StickyBar, TabBar, type SectionKey } from '../doctor/Header';
import { Overview } from '../doctor/Overview';
import { Plans } from '../doctor/Plans';
import { Prescriptions } from '../doctor/Prescriptions';
import { Records } from '../doctor/Records';
import { useCounts } from '../doctor/record';
import { FinishedTodayDialog, useVisitActions } from '../doctor/visit';
import type { Patient360DoctorTab, Patient360Props } from '../types';

/*
 * The dentist's Patient 360: the patient, then six sections in the order a
 * doctor reads them. The server names the sections and the parts each is drawn
 * from (`Patient360SectionPolicy::DOCTOR_TABS`); nothing is decided on this
 * side. The section, the part inside it and the chosen case live in the URL.
 */

type Place = { tab: SectionKey; part: string | null; case: number | null };

/** Links made for the earlier tabs and zones still open where that content now is. */
const MOVED: Record<string, [SectionKey, string | null]> = {
  medical: ['records', 'medical'],
  'dental-history': ['records', 'dental'],
  visits: ['records', 'visits'],
  'follow-ups': ['records', 'follow-ups'],
  xrays: ['files', 'images'],
  lab: ['plans', 'lab'],
  documents: ['files', 'documents'],
  docs: ['files', 'documents'],
  timeline: ['files', 'timeline'],
  clinical: ['chart', null],
  cases: ['plans', 'cases'],
};

function initialPlace(tabs: Patient360DoctorTab[]): Place {
  const query = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);
  const asked = query.get('tab') ?? query.get('zone') ?? '';
  const [key, part] = MOVED[asked] ?? [asked, query.get('view')];
  const tab = tabs.find((item) => item.key === key)?.key ?? tabs[0].key;

  return { tab, part: part ?? null, case: Number(query.get('case')) || null };
}

export function DoctorPatient360({ props, tabs }: { props: Patient360Props; tabs: Patient360DoctorTab[] }) {
  const [place, setPlace] = useState<Place>(() => initialPlace(tabs));
  const headerRef = useRef<HTMLDivElement | null>(null);
  const tabsRef = useRef<HTMLDivElement | null>(null);
  const visit = useVisitActions(props);
  const counts = useCounts(props);
  const current = tabs.find((item) => item.key === place.tab)?.key ?? tabs[0].key;

  const update = (next: Place) => {
    setPlace(next);
    const url = new URL(window.location.href);
    ['zone', 'section', 'view', 'case'].forEach((name) => url.searchParams.delete(name));
    url.searchParams.set('tab', next.tab);
    if (next.part) {
      url.searchParams.set('view', next.part);
    }
    if (next.case) {
      url.searchParams.set('case', String(next.case));
    }
    window.history.replaceState(window.history.state, '', url);
  };
  /** Open a section (and a part of it). From far down the page, come back to where the sections begin. */
  const go = (tab: SectionKey, part?: string) => {
    if (!tabs.some((item) => item.key === tab)) {
      return;
    }
    update({ tab, part: part ?? null, case: place.case });
    const bar = tabsRef.current;
    if (bar) {
      const top = bar.getBoundingClientRect().top + window.scrollY - 150;
      if (window.scrollY > top) {
        window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' });
      }
    }
  };
  const setPart = (part: string) => update({ ...place, tab: current, part });

  return (
    <div className="mx-auto w-full max-w-[1320px]">
      <StickyBar props={props} tabs={tabs} active={current} visit={visit} headerRef={headerRef} onSelect={go} />
      <div className="space-y-4">
        <PatientHeader props={props} visit={visit} headerRef={headerRef} />
        <div ref={tabsRef}>
          <TabBar tabs={tabs} active={current} counts={counts} onSelect={go} />
        </div>
        <div aria-live="polite" key={current}>
          {current === 'overview' && <Overview props={props} visit={visit} go={go} />}
          {current === 'records' && <Records props={props} part={place.part} setPart={setPart} />}
          {current === 'chart' && <Chart props={props} part={place.part} setPart={setPart} visit={visit} />}
          {current === 'plans' && <Plans props={props} part={place.part} setPart={setPart} selectedCase={place.case} onSelectCase={(id) => update({ ...place, tab: current, case: id })} visit={visit} />}
          {current === 'prescriptions' && <Prescriptions props={props} visit={visit} />}
          {current === 'files' && <Files props={props} part={place.part} setPart={setPart} />}
        </div>
      </div>
      <FinishedTodayDialog visit={visit} />
    </div>
  );
}
