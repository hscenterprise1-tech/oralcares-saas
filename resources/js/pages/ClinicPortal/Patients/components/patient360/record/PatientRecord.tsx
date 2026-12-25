import { useRef, useState } from 'react';
import { PillTabs } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { useCounts } from '../doctor/record';
import { FinishedTodayDialog, useVisitActions } from '../doctor/visit';
import { PrintSendDialog, type PrintSendTab } from '../shared/PrintSend';
import { ActivityTab } from '../tabs/ActivityTab';
import { AppointmentsTab } from '../tabs/AppointmentsTab';
import { BillingTab } from '../tabs/BillingTab';
import { ClinicalTab } from '../tabs/ClinicalTab';
import { DentalTab } from '../tabs/DentalTab';
import { DocumentsTab } from '../tabs/DocumentsTab';
import { FollowUpsTab } from '../tabs/FollowUpsTab';
import { PrescriptionsTab } from '../tabs/PrescriptionsTab';
import { TreatmentTab } from '../tabs/TreatmentTab';
import type { Patient360Props } from '../types';
import { useRecordButtons, type RecordButton } from './actions';
import { FamilyTab } from './FamilyTab';
import { RecordHeader } from './RecordHeader';
import { RecordOverview } from './RecordOverview';
import { initialPlace, tabsFor, writePlace, type Place, type TabKey } from './tabs';

/*
 * One patient record for every role: the header, the tabs this member has,
 * and the open tab. The server decides which sections exist and each endpoint
 * checks again; a dentist also gets their charting, plan and prescription
 * tools inside the same tabs. The tab and chosen case live in the URL.
 */
export function PatientRecord({ props }: { props: Patient360Props }) {
  const tabs = tabsFor(props);
  const [place, setPlace] = useState<Place>(() => initialPlace(tabs));
  const [printing, setPrinting] = useState<PrintSendTab | null>(null);
  const [assigning, setAssigning] = useState(false);
  const bar = useRef<HTMLDivElement | null>(null);
  const visit = useVisitActions(props);
  const counts = useCounts(props);
  const tab = tabs.find((item) => item.key === place.tab) ?? tabs[0];
  const dentist = props.doctor_tabs !== null;
  const { endpoints } = props;

  const update = (next: Place) => {
    setPlace(next);
    writePlace(next);
  };
  const has = (key: TabKey) => tabs.some((item) => item.key === key);
  /** Open a tab (and a part of it); from far down the page, come back to where the tabs begin. */
  const go = (key: TabKey, part: string | null = null) => {
    if (!has(key)) {
      return;
    }
    update({ ...place, tab: key, part });
    const top = (bar.current?.getBoundingClientRect().top ?? 0) + window.scrollY - 90;
    if (bar.current && window.scrollY > top) {
      window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' });
    }
  };
  const setPart = (part: string) => update({ ...place, tab: tab.key, part });
  const setCase = (id: number | null) => update({ ...place, case: id });
  const { button, buttons } = useRecordButtons(props, go, has, () => setAssigning(true));
  const imaging = dentist && props.sections.some((section) => section.key === 'dental' && section.built) ? endpoints.dental : null;
  const count: Partial<Record<TabKey, number>> = {
    prescriptions: counts.prescriptions,
    documents: counts.files,
    family: props.overview?.family.members.length || undefined,
  };

  return (
    <div className="mx-auto w-full max-w-[1320px] space-y-4 pb-8">
      <RecordHeader props={props} visit={visit} buttons={buttons} assigning={assigning} onAssign={setAssigning} onPrint={() => setPrinting('print')} />

      <div ref={bar}>
        <PillTabs label="Patient record" value={tab.key} onChange={(key) => go(key)} options={tabs.map((item) => ({ key: item.key, label: item.label, icon: item.icon, count: count[item.key] }))} />
      </div>

      <div role="tabpanel" aria-label={tab.label} aria-live="polite" key={tab.key} className="space-y-4">
        {tab.key === 'overview' && <RecordOverview props={props} go={(key) => go(key)} has={has} button={button} />}
        {tab.key === 'clinical' && <ClinicalTab props={props} sections={tab.sections} />}
        {tab.key === 'chart' && endpoints.dental && <DentalTab props={props} dentist={dentist} part={place.part} setPart={setPart} visit={visit} />}
        {tab.key === 'treatment' && (
          <TreatmentTab props={props} sections={tab.sections} dentist={dentist} part={place.part} setPart={setPart} selectedCase={place.case} onSelectCase={setCase} visit={visit} book={button('book')} />
        )}
        {tab.key === 'prescriptions' && <PrescriptionsTab props={props} dentist={dentist} visit={visit} />}
        {tab.key === 'appointments' && <AppointmentsTab props={props} sections={tab.sections} book={button('book')} />}
        {tab.key === 'billing' && <BillingTab props={props} actions={[button('collect_payment'), button('checkout')].filter((item): item is RecordButton => item !== null)} />}
        {tab.key === 'documents' && <DocumentsTab props={props} sections={tab.sections} imagingEndpoint={imaging} />}
        {tab.key === 'family' && <FamilyTab family={props.overview?.family} />}
        {tab.key === 'followups' && endpoints['follow-ups'] && <FollowUpsTab endpoint={endpoints['follow-ups']} practitioners={props.practitioners} />}
        {tab.key === 'activity' && <ActivityTab props={props} sections={tab.sections} />}
      </div>

      {printing && <PrintSendDialog url={props.print_send_url} patientName={props.patient.name} first={printing} onClose={() => setPrinting(null)} />}
      <FinishedTodayDialog visit={visit} />
    </div>
  );
}

/** The width the record's tabs and cards share, for callers that draw a placeholder. */
export const RECORD_WIDTH = cn('mx-auto w-full max-w-[1320px]');
