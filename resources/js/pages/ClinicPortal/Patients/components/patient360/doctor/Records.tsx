import { History, Stethoscope, Syringe } from 'lucide-react';
import type { Patient360Props } from '../types';
import { MedicalProfile } from '../shared/MedicalProfile';
import { Card, Split, day, humanize } from '../v2/ui';
import { Consultations, DentalView } from '../v2/zones/ClinicalZone';
import { Appointments, FollowUps, VisitsZone } from '../v2/zones/VisitsZone';
import { SubTabs } from './kit';
import { medicalRecordOf, sectionOpen } from './record';

/* Clinical Records: medical history, dental history, visits with their notes, and follow-ups. */

export type RecordsPart = 'medical' | 'dental' | 'visits' | 'follow-ups';


/**
 * Diseases, allergies and medicines: the shared medical history (with its one
 * form), then what clinicians diagnosed and prescribed here. Allergies are
 * shown here, in the doctor's own section, and on the visit screen.
 */
export function Medical({ props }: { props: Patient360Props }) {
  const { context } = props;
  const prescribed = context.medications.prescribed;
  const diagnosed = context.conditions.diagnosed;

  return (
    <div className="space-y-5">
      <MedicalProfile record={medicalRecordOf(props)} editor={props.patient.status === 'merged' ? null : props.medical_editor} />
      {(diagnosed.length > 0 || prescribed.length > 0) && (
        <Split
          mainSpan={6}
          main={
            diagnosed.length > 0 ? (
              <Card title="Diagnosed in consultations" caption="Conditions a clinician diagnosed" icon={Stethoscope} tone="blue">
                <ul className="divide-y divide-cx-line text-[13px]">
                  {diagnosed.map((row, index) => (
                    <li key={index} className="flex flex-wrap items-center justify-between gap-2 py-2">
                      <span className="min-w-0 font-semibold text-cx-nav-ink [overflow-wrap:anywhere]">
                        {row.description}
                        {row.code && <span className="font-normal text-cx-text-3"> · {row.code}</span>}
                      </span>
                      <span className="text-cx-text-2">{[humanize(row.status), day(row.noted_on)].filter(Boolean).join(' · ')}</span>
                    </li>
                  ))}
                </ul>
              </Card>
            ) : null
          }
          side={[
            prescribed.length > 0 && (
              <Card key="medicines" title="Prescribed here" caption="Medicines from the last 30 days" icon={Syringe} tone="amber">
                <ul className="space-y-2 text-[13px]">
                  {prescribed.map((row, index) => (
                    <li key={index} className="rounded-xl bg-cx-amber-bg/40 px-3 py-2">
                      <span className="font-semibold text-cx-nav-ink">{row.name}</span>
                      <span className="block text-cx-text-2">{[row.dosage, row.frequency, row.duration, row.prescribed_on ? `prescribed ${day(row.prescribed_on)}` : null].filter(Boolean).join(' · ')}</span>
                    </li>
                  ))}
                </ul>
              </Card>
            ),
          ]}
        />
      )}
    </div>
  );
}

/** What the patient reported about earlier dental care at registration (kept as lines of the medical notes). */
function reportedDentalLines(notes: string | null): { label: string; text: string }[] {
  return (notes ?? '')
    .split('\n')
    .map((line) => /^\[(Dental History|Dental Treatments)\]:\s*(.+)$/.exec(line.trim()))
    .filter((match): match is RegExpExecArray => match !== null)
    .map((match) => ({ label: match[1] === 'Dental Treatments' ? 'Earlier treatments' : 'Dental history', text: match[2] }));
}

function DentalHistory({ props, endpoint }: { props: Patient360Props; endpoint: string }) {
  const reported = reportedDentalLines(props.context.medical_notes);

  return (
    <div className="space-y-5">
      {reported.length > 0 && (
        <Card title="Reported at registration" caption="What the patient said about earlier dental care" icon={History} tone="teal">
          <ul className="space-y-2 text-[13px]">
            {reported.map((row) => (
              <li key={row.label} className="rounded-xl bg-cx-teal-bg/40 px-3 py-2">
                <span className="block text-[11px] font-semibold uppercase tracking-wide text-cx-teal-ink">{row.label}</span>
                <span className="text-cx-nav-ink [overflow-wrap:anywhere]">{row.text}</span>
              </li>
            ))}
          </ul>
        </Card>
      )}
      <DentalView endpoint={endpoint} parts={['procedures', 'specialty', 'gums']} emptyTitle="Dental procedures" empty="No dental procedure is recorded for this patient yet. Procedures appear here once they are done in a consultation." />
    </div>
  );
}

export function Records({ props, part, setPart }: { props: Patient360Props; part: string | null; setPart: (part: string) => void }) {
  const { endpoints } = props;
  const open = (key: string) => sectionOpen(props, key);
  const dental = open('dental') ? endpoints.dental : null;
  const appointmentsOpen = props.zones.some((zone) => zone.sections.includes('appointments'));
  const options = (
    [
      ['medical', 'Medical history', props.context.clinical],
      ['dental', 'Dental history', Boolean(dental)],
      ['visits', 'Visits & notes', open('clinical') || open('visits')],
      ['follow-ups', 'Follow-ups', open('follow-ups') || appointmentsOpen],
    ] as const
  ).flatMap(([key, label, shown]) => (shown ? [[key, label] as [RecordsPart, string]] : []));
  const current = options.find(([key]) => key === part)?.[0] ?? options[0]?.[0] ?? null;

  return (
    <div className="space-y-3">
      {current && <SubTabs options={options} value={current} onChange={setPart} />}
      {current === 'medical' && <Medical props={props} />}
      {current === 'dental' && dental && <DentalHistory props={props} endpoint={dental} />}
      {current === 'visits' && (
        <div className="space-y-5">
          {open('clinical') && endpoints.clinical && <Consultations endpoint={endpoints.clinical} />}
          {open('visits') && <VisitsZone props={props} sections={['visits']} />}
        </div>
      )}
      {current === 'follow-ups' && (
        <Split
          main={endpoints['follow-ups'] ? <FollowUps endpoint={endpoints['follow-ups'] as string} practitioners={props.practitioners} /> : null}
          side={[
            appointmentsOpen && endpoints.appointments && <Appointments key="appointments" endpoint={endpoints.appointments} />,
            dental && <DentalView key="recalls" endpoint={dental} parts={['recalls']} emptyTitle="Recalls" empty="No recall is due." />,
          ]}
        />
      )}
    </div>
  );
}
