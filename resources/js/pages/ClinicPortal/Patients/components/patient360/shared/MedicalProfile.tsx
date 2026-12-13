import { useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { AlertTriangle, Droplet, HeartPulse, NotebookPen, Pencil, Pill, ShieldAlert, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Button } from '@/clinic/ui/Button';
import { Modal } from '@/clinic/ui/Modal';
import { MedicalHistorySection, SUPPORTED_CONDITIONS } from '@/pages/Clinic/Reception/intake/MedicalHistorySection';
import { NameList, QUICK_ALLERGIES } from '@/pages/Clinic/Reception/intake/NameList';
import { day } from '../v2/ui';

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
    router.put(editor.url, {
      conditions: history.conditions
        .filter((condition) => condition.key !== 'other')
        .map((condition) => ({ key: condition.key ?? null, label: SUPPORTED_CONDITIONS.find((item) => item.key === condition.key)?.label ?? condition.label })),
      medications: withTyped(medications, typed.medicine).map((label) => ({ label })),
      allergies: allergyList.map((label) => ({ label })),
      no_known_allergy: allergyList.length === 0 && noKnown,
      alerts: withTyped(alerts, typed.alert).map((text) => ({ id: record.alerts.find((alert) => alert.text === text)?.id ?? null, text })),
      blood_group: bloodGroup,
      notes: history.notes ?? '',
    }, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => { setBusy(true); setProblem(null); },
      onFinish: () => setBusy(false),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not saved.'),
      onSuccess: onClose,
    });
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && !busy && onClose()}
      title="Medical history"
      description="Everything about the patient’s health, saved together."
      size="lg"
      footer={
        <>
          <Button tone="ghost" onClick={onClose} disabled={busy}>Cancel</Button>
          <Button tone="primary" loading={busy} onClick={save}>Save medical history</Button>
        </>
      }
    >
      <div className="space-y-5">
        <MedicalHistorySection data={history} onChange={(patch) => setHistory((current) => ({ ...current, ...patch }))} disabled={busy} />
        {!editor.custom_allowed && <p className="text-[12px] text-[#5B6B82]">This clinic records other conditions from its own list only.</p>}

        <NameList label="Medicines the patient takes" hint="e.g. Metformin 500" values={medications} onChange={setMedications} typed={typed.medicine} onType={(medicine) => setTyped({ ...typed, medicine })} tone="bg-[#FFEFD3] text-[#92500A]" disabled={busy} />
        <div>
          <NameList label="Allergies" hint="e.g. Penicillin" values={allergies} onChange={setAllergies} typed={typed.allergy} onType={(allergy) => setTyped({ ...typed, allergy })} quick={QUICK_ALLERGIES} tone="bg-[#FFE7EB] text-[#AE1E3A]" disabled={busy} />
          {allergies.length === 0 && (
            <label className="mt-2 flex min-h-9 items-center gap-2 text-[13px] font-semibold text-[#0B2545]">
              <input type="checkbox" checked={noKnown} disabled={busy} onChange={(event) => setNoKnown(event.target.checked)} className="h-4 w-4 rounded border-[#B9C6D8] text-[#0F766E]" />
              Asked: the patient has no known allergy
            </label>
          )}
        </div>
        <NameList label="Safety alerts" hint="A precaution to see before treating" values={alerts} onChange={setAlerts} typed={typed.alert} onType={(alert) => setTyped({ ...typed, alert })} quick={QUICK_ALERTS} tone="bg-[#FFE7EB] text-[#AE1E3A]" disabled={busy} />

        <fieldset>
          <legend className="text-[12.5px] font-bold text-[#0B2545]">Blood group</legend>
          <div className="mt-1.5 grid grid-cols-4 gap-1.5 sm:grid-cols-8">
            {BLOOD_GROUPS.map((group) => (
              <button key={group} type="button" disabled={busy} aria-pressed={bloodGroup === group} onClick={() => setBloodGroup(bloodGroup === group ? null : group)} className={cn('h-10 rounded-xl border text-[13px] font-bold', bloodGroup === group ? 'border-[#E5484D] bg-[#FFE7EB] text-[#AE1E3A]' : 'border-[#E2E4F6] bg-white text-[#4A5B73]')}>
                {group}
              </button>
            ))}
          </div>
        </fieldset>
      </div>
      {problem && <p role="alert" className="mt-3 rounded-2xl bg-[#FFE7EB] px-3.5 py-2.5 text-[13px] font-semibold text-[#AE1E3A]">{problem}</p>}
    </Modal>
  );
}

function Block({ title, icon: Icon, tone, children, footer }: { title: string; icon: LucideIcon; tone: string; children: ReactNode; footer?: ReactNode }) {
  return (
    <div className={cn('flex min-w-0 flex-col gap-1.5 rounded-[20px] border p-4', tone)}>
      <p className="flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.09em]">
        <Icon className="h-4 w-4" aria-hidden="true" /> {title}
      </p>
      <div className="text-[13.5px] font-semibold leading-5 text-[#0B2545] [overflow-wrap:anywhere]">{children}</div>
      {footer && <p className="mt-auto text-[11.5px] text-[#7B8CA3]">{footer}</p>}
    </div>
  );
}

const stamp = (row: { recorded_on?: string | null; recorded_by?: string | null } | undefined) =>
  row && (row.recorded_on || row.recorded_by) ? `Recorded ${[row.recorded_on ? day(row.recorded_on) : null, row.recorded_by].filter(Boolean).join(' · ')}` : null;

const None = ({ children }: { children: ReactNode }) => <span className="font-medium text-[#7B8CA3]">{children}</span>;

/** The medical history as cards, with one button that edits all of it. */
export function MedicalProfile({ record, editor, showAllergies = true }: { record: MedicalRecord; editor: MedicalEditor; showAllergies?: boolean }) {
  const [editing, setEditing] = useState(false);

  return (
    <section aria-label="Medical history" className="rounded-[22px] border border-[#E7EEF6] bg-white p-4 sm:p-5">
      <header className="mb-3.5 flex flex-wrap items-center gap-2.5">
        <span aria-hidden="true" className="grid h-9 w-9 place-items-center rounded-xl bg-[#FFE6EA] text-[#BE123C]"><HeartPulse className="h-4 w-4" /></span>
        <h2 className="min-w-[150px] flex-1 text-[15px] font-bold text-[#0B2545]">Medical history</h2>
        {record.blood_group && <span className="rounded-full bg-[#FFE7EB] px-3 py-1 text-[12px] font-extrabold text-[#AE1E3A]">Blood {record.blood_group}</span>}
        {editor && (
          <button type="button" onClick={() => setEditing(true)} className="inline-flex h-10 items-center gap-2 rounded-full bg-[#0F766E] px-4 text-[13px] font-bold text-white">
            <Pencil className="h-3.5 w-3.5" aria-hidden="true" /> {hasMedicalHistory(record) ? 'Edit' : 'Add medical history'}
          </button>
        )}
      </header>

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <Block title="Conditions" icon={Droplet} tone="border-[#E4DBFB] bg-gradient-to-br from-[#F4F0FF] to-white text-[#6D28D9]" footer={stamp(record.conditions[0])}>
          {record.conditions.length ? record.conditions.map((condition) => condition.label).join(', ') : <None>None recorded</None>}
        </Block>
        <Block title="Safety alerts" icon={ShieldAlert} tone="border-[#FAD1D6] bg-gradient-to-br from-[#FFF0F2] to-white text-[#AE1E3A]" footer={stamp(record.alerts[0])}>
          {record.alerts.length ? record.alerts.map((alert) => alert.text).join(', ') : <None>None recorded</None>}
        </Block>
        <Block title="Medicines taken" icon={Pill} tone="border-[#FBE3B8] bg-gradient-to-br from-[#FFF6E6] to-white text-[#92500A]" footer={record.medications.length ? 'As told by the patient' : null}>
          {record.medications.length ? record.medications.join(', ') : <None>None recorded</None>}
        </Block>
        {showAllergies && (
          <Block title="Allergies" icon={AlertTriangle} tone="border-[#FAD1D6] bg-gradient-to-br from-[#FFF0F2] to-white text-[#AE1E3A]">
            {record.allergies.length ? record.allergies.join(', ') : record.no_known_allergy ? 'No known allergy' : <None>Not asked yet</None>}
          </Block>
        )}
        <div className={cn('min-w-0', showAllergies ? 'sm:col-span-1 xl:col-span-2' : 'sm:col-span-2 xl:col-span-3')}>
          <Block title="Notes" icon={NotebookPen} tone="h-full border-[#DCE7F2] bg-[#F7FAFD] text-[#1D4ED8]" footer={record.notes ? [record.notes_on ? day(record.notes_on) : null, record.notes_by].filter(Boolean).join(' · ') : null}>
            {record.notes ? <span className="whitespace-pre-line font-medium">{record.notes}</span> : <None>No note</None>}
          </Block>
        </div>
      </div>

      {editing && editor && <MedicalHistoryForm record={record} editor={editor} onClose={() => setEditing(false)} />}
    </section>
  );
}
