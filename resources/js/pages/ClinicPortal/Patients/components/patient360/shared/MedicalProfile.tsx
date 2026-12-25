import { useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { AlertTriangle, HeartPulse, Pencil, ShieldAlert, ShieldCheck } from 'lucide-react';
import { Chip, ErrorBlock, FOCUS, GroupLabel, PatientDialog, PButton, SectionCard } from '@/clinic/patients/kit';
import { day } from '@/clinic/patients/records';
import { cn } from '@/lib/utils';
import { MedicalHistorySection, SUPPORTED_CONDITIONS } from '@/pages/Clinic/Reception/intake/MedicalHistorySection';
import { NameList, QUICK_ALLERGIES } from '@/pages/Clinic/Reception/intake/NameList';

/*
 * The patient's medical history, the same wherever it is read or written:
 * conditions, safety alerts, medicines taken, allergies, blood group and
 * notes. One form saves all of it (`PatientSafetyController::updateHistory`).
 */

export type MedicalRecord = {
  conditions: { key: string | null; label: string; recorded_on?: string | null; recorded_by?: string | null }[];
  alerts: { id: number; text: string; recorded_on?: string | null; recorded_by?: string | null }[];
  medications: string[];
  /** Prescribed here in the last 30 days; the visit screen shows them. */
  recent_medicines?: string[];
  allergies: string[];
  no_known_allergy: boolean;
  blood_group: string | null;
  notes: string | null;
  notes_by: string | null;
  notes_on: string | null;
};

export type MedicalEditor = { url: string; custom_allowed: boolean } | null;

const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
const QUICK_ALERTS = ['On blood thinner', 'Pregnant', 'Pacemaker', 'Bleeding disorder', 'Needs antibiotic before treatment'];

export const hasMedicalHistory = (record: MedicalRecord): boolean =>
  record.conditions.length + record.alerts.length + record.medications.length + record.allergies.length > 0 || Boolean(record.notes) || record.no_known_allergy;

export function MedicalHistoryForm({ record, editor, onClose }: { record: MedicalRecord; editor: NonNullable<MedicalEditor>; onClose: () => void }) {
  const [history, setHistory] = useState<{ conditions: { key?: string; label: string }[]; notes?: string }>(() => ({
    conditions: record.conditions.map((condition) => ({ key: condition.key ?? undefined, label: condition.label })),
    notes: record.notes ?? '',
  }));
  const [medications, setMedications] = useState(record.medications);
  const [allergies, setAllergies] = useState(record.allergies);
  const [noKnown, setNoKnown] = useState(record.no_known_allergy);
  const [alerts, setAlerts] = useState(record.alerts.map((alert) => alert.text));
  const [bloodGroup, setBloodGroup] = useState(record.blood_group);
  const [typed, setTyped] = useState({ medicine: '', allergy: '', alert: '' });
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  // A name still sitting in its box when Save is pressed is meant to be saved.
  const withTyped = (values: string[], extra: string) => (extra.trim() && !values.some((value) => value.toLowerCase() === extra.trim().toLowerCase()) ? [...values, extra.trim()] : values);

  const save = () => {
    const allergyList = withTyped(allergies, typed.allergy);
    router.put(
      editor.url,
      {
        conditions: history.conditions
          .filter((condition) => condition.key !== 'other')
          .map((condition) => ({ key: condition.key ?? null, label: SUPPORTED_CONDITIONS.find((item) => item.key === condition.key)?.label ?? condition.label })),
        medications: withTyped(medications, typed.medicine).map((label) => ({ label })),
        allergies: allergyList.map((label) => ({ label })),
        no_known_allergy: allergyList.length === 0 && noKnown,
        alerts: withTyped(alerts, typed.alert).map((text) => ({ id: record.alerts.find((alert) => alert.text === text)?.id ?? null, text })),
        blood_group: bloodGroup,
        notes: history.notes ?? '',
      },
      {
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
          setBusy(true);
          setProblem(null);
        },
        onFinish: () => setBusy(false),
        onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not saved.'),
        onSuccess: onClose,
      },
    );
  };

  return (
    <PatientDialog
      title="Medical history"
      description="Everything about the patient’s health, saved together."
      icon={HeartPulse}
      tone="rose"
      size="lg"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} onClick={save}>
            Save medical history
          </PButton>
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}

      <section aria-label="Safety" className="space-y-3 rounded-[18px] border border-[#FECDD3] bg-[#FFF7F8] p-3.5">
        <GroupLabel>Safety first</GroupLabel>
        <div>
          <NameList label="Allergies" hint="e.g. Penicillin" values={allergies} onChange={setAllergies} typed={typed.allergy} onType={(allergy) => setTyped({ ...typed, allergy })} quick={QUICK_ALLERGIES} tone="bg-[#FFE7EB] text-[#AE1E3A]" disabled={busy} />
          {allergies.length === 0 && (
            <label className="mt-2 flex min-h-10 items-center gap-2 text-[13px] font-bold">
              <input type="checkbox" checked={noKnown} disabled={busy} onChange={(event) => setNoKnown(event.target.checked)} className="h-4 w-4 rounded border-[#B9C6D8] text-[#0F766E]" />
              Asked: the patient has no known allergy
            </label>
          )}
        </div>
        <NameList label="Safety alerts" hint="A precaution to see before treating" values={alerts} onChange={setAlerts} typed={typed.alert} onType={(alert) => setTyped({ ...typed, alert })} quick={QUICK_ALERTS} tone="bg-[#FFE7EB] text-[#AE1E3A]" disabled={busy} />
      </section>

      <section aria-label="Conditions and medicines" className="space-y-3 rounded-[18px] border border-[#E6EFED] p-3.5">
        <GroupLabel>Conditions and medicines</GroupLabel>
        <MedicalHistorySection data={history} onChange={(patch) => setHistory((current) => ({ ...current, ...patch }))} disabled={busy} />
        {!editor.custom_allowed && <p className="text-[12px] text-[#6E6E73]">This clinic records other conditions from its own list only.</p>}
        <NameList label="Medicines the patient takes" hint="e.g. Metformin 500" values={medications} onChange={setMedications} typed={typed.medicine} onType={(medicine) => setTyped({ ...typed, medicine })} tone="bg-[#FFEFD3] text-[#92500A]" disabled={busy} />
      </section>

      <fieldset>
        <legend className="text-[12px] font-bold uppercase tracking-[0.06em] text-[#475569]">Blood group</legend>
        <div className="mt-2 grid grid-cols-4 gap-1.5 sm:grid-cols-8">
          {BLOOD_GROUPS.map((group) => (
            <button
              key={group}
              type="button"
              disabled={busy}
              aria-pressed={bloodGroup === group}
              onClick={() => setBloodGroup(bloodGroup === group ? null : group)}
              className={cn('h-11 rounded-full border text-[13px] font-bold', FOCUS, bloodGroup === group ? 'border-transparent bg-[#BE123C] text-white' : 'border-[#D6E7E4] bg-white')}
            >
              {group}
            </button>
          ))}
        </div>
      </fieldset>
    </PatientDialog>
  );
}

const stamp = (row: { recorded_on?: string | null; recorded_by?: string | null } | undefined) =>
  row && (row.recorded_on || row.recorded_by) ? `Recorded ${[row.recorded_on ? day(row.recorded_on) : null, row.recorded_by].filter(Boolean).join(' · ')}` : null;

function Line({ label, values, empty, note }: { label: string; values: ReactNode[]; empty: string; note?: string | null }) {
  return (
    <div className="grid gap-1 border-b border-[#EEF4F3] py-3 last:border-0 sm:grid-cols-[150px_minmax(0,1fr)] sm:gap-3">
      <dt className="text-[13px] font-bold text-[#475569]">{label}</dt>
      <dd className="min-w-0">
        {values.length === 0 ? <span className="text-[13.5px] text-[#6E6E73]">{empty}</span> : <span className="flex flex-wrap gap-1.5">{values}</span>}
        {note && <span className="mt-1 block text-[12px] text-[#6E6E73]">{note}</span>}
      </dd>
    </div>
  );
}

const Value = ({ children }: { children: ReactNode }) => <span className="break-words rounded-full bg-[#F6F9F9] px-3 py-1.5 text-[13px] font-bold">{children}</span>;

/** The medical history: what to watch for first, then the rest, with one button that edits all of it. */
export function MedicalProfile({ record, editor, showAllergies = true }: { record: MedicalRecord; editor: MedicalEditor; showAllergies?: boolean }) {
  const [editing, setEditing] = useState(false);
  const risks = (showAllergies ? record.allergies.length : 0) + record.alerts.length;

  return (
    <SectionCard
      title="Medical history"
      icon={HeartPulse}
      tone="rose"
      actions={
        <>
          {record.blood_group && <Chip tone="rose">Blood {record.blood_group}</Chip>}
          {editor && (
            <PButton variant="primary" icon={Pencil} onClick={() => setEditing(true)}>
              {hasMedicalHistory(record) ? 'Edit' : 'Add medical history'}
            </PButton>
          )}
        </>
      }
    >
      {risks > 0 ? (
        <div className="grid gap-2.5 md:grid-cols-2">
          {showAllergies && record.allergies.length > 0 && (
            <div className="flex gap-3 rounded-[18px] bg-[#FFF1F2] p-3.5 text-[#9F1239]">
              <AlertTriangle className="h-5 w-5 shrink-0" aria-hidden="true" />
              <div className="min-w-0">
                <p className="text-[12px] font-bold uppercase tracking-[0.06em]">Allergies</p>
                <p className="break-words text-[14.5px] font-bold">{record.allergies.join(', ')}</p>
              </div>
            </div>
          )}
          {record.alerts.length > 0 && (
            <div className="flex gap-3 rounded-[18px] bg-[#FFFBEB] p-3.5 text-[#92500A]">
              <ShieldAlert className="h-5 w-5 shrink-0" aria-hidden="true" />
              <div className="min-w-0">
                <p className="text-[12px] font-bold uppercase tracking-[0.06em]">Safety alerts</p>
                <p className="break-words text-[14.5px] font-bold">{record.alerts.map((alert) => alert.text).join(', ')}</p>
                {stamp(record.alerts[0]) && <p className="text-[12px]">{stamp(record.alerts[0])}</p>}
              </div>
            </div>
          )}
        </div>
      ) : (
        <p className="flex items-center gap-2 rounded-[18px] bg-[#F6F9F9] px-3.5 py-3 text-[13px] font-semibold text-[#475569]">
          <ShieldCheck className="h-5 w-5 shrink-0 text-[#0F766E]" aria-hidden="true" />
          {showAllergies && !record.no_known_allergy ? 'No safety alert. Allergies have not been asked yet.' : 'No safety alert recorded.'}
        </p>
      )}

      <dl className="mt-1">
        {showAllergies && record.allergies.length === 0 && <Line label="Allergies" values={record.no_known_allergy ? [<Value key="none">No known allergy</Value>] : []} empty="Not asked yet" />}
        <Line label="Conditions" values={record.conditions.map((condition) => <Value key={condition.label}>{condition.label}</Value>)} empty="None recorded" note={stamp(record.conditions[0])} />
        <Line label="Medicines taken" values={record.medications.map((medicine) => <Value key={medicine}>{medicine}</Value>)} empty="None recorded" note={record.medications.length ? 'As told by the patient' : null} />
        <Line
          label="Notes"
          values={record.notes ? [<span key="notes" className="whitespace-pre-line break-words text-[13.5px]">{record.notes}</span>] : []}
          empty="No note"
          note={record.notes ? [record.notes_on ? day(record.notes_on) : null, record.notes_by].filter(Boolean).join(' · ') : null}
        />
      </dl>

      {editing && editor && <MedicalHistoryForm record={record} editor={editor} onClose={() => setEditing(false)} />}
    </SectionCard>
  );
}
