import { useRef, useState } from 'react';
import { cn } from '@/lib/utils';
import { medicalRecordOf } from '../doctor/record';
import { MedicalProfile } from '../shared/MedicalProfile';
import { PrintSendDialog, type PrintSendTab } from '../shared/PrintSend';
import type { Patient360Props, Patient360RoleTab } from '../types';
import { ActiveCases } from '../v2/ActiveCases';
import { AssignDoctorDialog } from '../v2/AssignDoctorDialog';
import { BTN, BTN_PRIMARY, FOCUS } from '../v2/ui';
import { AdvanceCard } from '../v2/AdvanceCard';
import { BillingZone } from '../v2/zones/BillingZone';
import { CasesZone } from '../v2/zones/CasesZone';
import { ClinicalZone } from '../v2/zones/ClinicalZone';
import { DocsZone } from '../v2/zones/DocsZone';
import { TimelineZone } from '../v2/zones/TimelineZone';
import { VisitsZone } from '../v2/zones/VisitsZone';
import { Act, RoleHeader, ROLE_ICON, useRoleButtons } from './RoleHeader';
import { CareCard, RoleOverview } from './RoleOverview';

/*
 * Patient 360 for reception, billing, the owner and every role but the
 * dentist. The server names the tabs and the sections each is drawn from
 * (`Patient360SectionPolicy::ROLE_TABS`), in the order that role reads them.
 * The tab and the chosen case live in the URL.
 */

type TabKey = Patient360RoleTab['key'];

/** Links made for the earlier zones still open where that content now is. */
const MOVED: Record<string, TabKey> = { cases: 'treatment', docs: 'papers', timeline: 'activity' };

function initialTab(tabs: Patient360RoleTab[]): { tab: TabKey; case: number | null } {
  const query = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);
  const asked = query.get('tab') ?? query.get('zone') ?? '';
  const section = query.get('section');
  const found = tabs.find((item) => item.key === (MOVED[asked] ?? asked)) ?? (section ? tabs.find((item) => item.sections.includes(section)) : undefined);

  return { tab: found?.key ?? tabs[0].key, case: Number(query.get('case')) || null };
}

export function RolePatient360({ props, tabs }: { props: Patient360Props; tabs: Patient360RoleTab[] }) {
  const [place, setPlace] = useState(() => initialTab(tabs));
  const [sharing, setSharing] = useState<PrintSendTab | null>(null);
  const [assigning, setAssigning] = useState(false);
  const bar = useRef<HTMLElement | null>(null);
  const tab = tabs.find((item) => item.key === place.tab) ?? tabs[0];
  const transfer = props.actions.find((action) => action.key === 'transfer' && action.url);
  const { endpoints, active_cases: activeCases } = props;

  const update = (next: { tab: TabKey; case: number | null }) => {
    setPlace(next);
    const url = new URL(window.location.href);
    ['zone', 'section', 'view', 'case'].forEach((name) => url.searchParams.delete(name));
    url.searchParams.set('tab', next.tab);
    if (next.case) {
      url.searchParams.set('case', String(next.case));
    }
    window.history.replaceState(window.history.state, '', url);
  };
  const go = (key: TabKey) => {
    if (!tabs.some((item) => item.key === key)) {
      return;
    }
    update({ ...place, tab: key });
    const top = (bar.current?.getBoundingClientRect().top ?? 0) + window.scrollY - 150;
    if (bar.current && window.scrollY > top) {
      window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' });
    }
  };
  const has = (section: string) => tab.sections.includes(section);
  const { button } = useRoleButtons(props, go, () => setAssigning(true));
  const book = button('book');
  const money = ['checkout', 'collect_payment'].flatMap((key) => button(key) ?? []);

  return (
    <div className="mx-auto w-full max-w-[1320px] space-y-4">
      <RoleHeader props={props} go={go} onPrintSend={() => setSharing('print')} />

      <nav ref={bar} aria-label="Patient record" className="rounded-[22px] border border-[#E7EEF6] bg-white p-1.5 shadow-[0_16px_30px_-26px_rgba(11,37,69,0.55)]">
        <ul className="flex flex-wrap gap-1">
          {tabs.map(({ key, label }) => {
            const Glyph = ROLE_ICON[key];

            return (
              <li key={key} className="min-w-[31%] flex-1 md:min-w-0">
                <button
                  type="button"
                  aria-current={key === tab.key ? 'page' : undefined}
                  onClick={() => go(key)}
                  className={cn(
                    'flex h-[52px] w-full flex-col items-center justify-center gap-0.5 rounded-2xl px-1 text-center text-[11.5px] font-bold leading-tight transition 2xl:h-11 2xl:flex-row 2xl:gap-2 2xl:text-[13px]',
                    FOCUS,
                    key === tab.key ? 'bg-gradient-to-r from-[#0F766E] to-[#0891B2] text-white' : 'text-[#4A5B73] hover:bg-[#EEF7FA]',
                  )}
                >
                  <Glyph className={cn('h-4 w-4 shrink-0', key === tab.key ? 'text-white' : 'text-[#0891B2]')} aria-hidden="true" />
                  <span className="max-w-full">{label}</span>
                </button>
              </li>
            );
          })}
        </ul>
      </nav>

      <div aria-live="polite" key={tab.key} className="space-y-4">
        {tab.key === 'overview' && <RoleOverview props={props} go={go} onShare={setSharing} onAssign={() => setAssigning(true)} />}
        {tab.key === 'clinical' && (
          <>
            {props.context.clinical && <MedicalProfile record={medicalRecordOf(props)} editor={props.patient.status === 'merged' ? null : props.medical_editor} />}
            <ClinicalZone props={props} sections={tab.sections} preferred={null} />
          </>
        )}
        {tab.key === 'treatment' && (
          <>
            {/* The case list below already names each case; the summary cards stand in only without it. */}
            {!(has('cases') && endpoints.cases) && <ActiveCases cases={activeCases} selected={place.case} onSelect={(id) => update({ ...place, case: id })} onOpen={(id) => update({ ...place, case: id })} />}
            {!props.context.clinical && (
              <>
                {/* The dental section below lists work under way with its teeth; the progress card stands in without it. */}
                {!has('dental') && <CareCard props={props} go={null} />}
                {book && <div className="flex flex-wrap gap-2"><Act button={{ ...book, label: 'Book next sitting' }} className={BTN_PRIMARY} /></div>}
              </>
            )}
            {has('dental') && <ClinicalZone props={props} sections={['dental']} preferred={null} />}
            {has('cases') && endpoints.cases && <CasesZone endpoint={endpoints.cases} treatmentEndpoint={has('treatment') ? endpoints.treatment : null} selected={place.case} onSelect={(id) => update({ ...place, case: id })} />}
          </>
        )}
        {tab.key === 'visits' && <VisitsZone props={props} sections={tab.sections} booking={book ? <Act button={book} className={BTN} /> : undefined} />}
        {tab.key === 'billing' && (
          <>
            {money.length > 0 && (
              <div className="flex flex-wrap gap-2">
                {money.map((item, index) => <Act key={item.key} button={item} className={index === 0 ? BTN_PRIMARY : BTN} />)}
              </div>
            )}
            <BillingZone props={props} />
            {props.overview?.advance && <AdvanceCard advance={props.overview.advance} />}
          </>
        )}
        {tab.key === 'papers' && <DocsZone props={props} sections={tab.sections} />}
        {tab.key === 'activity' && <TimelineZone props={props} sections={tab.sections} />}
      </div>

      {sharing && <PrintSendDialog url={props.print_send_url} patientName={props.patient.name} first={sharing} onClose={() => setSharing(null)} />}
      {assigning && transfer?.url && <AssignDoctorDialog url={transfer.url} practitioners={props.practitioners} current={props.patient.practitioner} onClose={() => setAssigning(false)} />}
    </div>
  );
}
