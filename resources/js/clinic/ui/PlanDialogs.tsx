import { useState } from 'react';
import { Button } from '@/clinic/ui/Button';
import { Checkbox, Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';

/** How the patient agreed, as the clinic records it. */
export const CONSENT_CHOICES: { value: string; label: string; hint: string }[] = [
  { value: 'verbal', label: 'Verbally', hint: 'The patient said yes after the plan was explained.' },
  { value: 'written', label: 'In writing', hint: 'A signed consent form.' },
  { value: 'digital', label: 'Digitally', hint: 'Agreed on a screen or a message.' },
];

/**
 * The patient accepts a plan. How they agreed is kept with the plan (and the clinic's consent record filed as evidence),
 * and who agreed when it was not the patient. Starting treatment is a separate step.
 */
export function AcceptPlanDialog({
  title,
  canRecordConsent,
  onClose,
  onConfirm,
}: {
  title: string;
  canRecordConsent: boolean;
  onClose: () => void;
  onConfirm: (data: { consent_method?: string; consented_by?: string }) => void;
}) {
  const [method, setMethod] = useState(canRecordConsent ? 'verbal' : '');
  const [by, setBy] = useState('');

  return (
    <Modal
      open
      onOpenChange={(next) => !next && onClose()}
      title={`Patient accepts: ${title}`}
      description="Accepting records the patient's approval. It does not start any treatment."
      size="sm"
      footer={
        <>
          <Button tone="ghost" onClick={onClose}>
            Back
          </Button>
          <Button tone="primary" onClick={() => onConfirm(method ? { consent_method: method, consented_by: by.trim() || undefined } : {})}>
            Record acceptance
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        {canRecordConsent ? (
          <Field label="How the patient agreed" htmlFor="plan-consent-method" hint={CONSENT_CHOICES.find((choice) => choice.value === method)?.hint ?? 'No consent record is filed.'}>
            <Select
              id="plan-consent-method"
              value={method}
              onChange={(event) => setMethod(event.target.value)}
              options={[...CONSENT_CHOICES.map((choice) => ({ value: choice.value, label: choice.label })), { value: '', label: 'Not recorded (accepted in the visit)' }]}
            />
          </Field>
        ) : (
          <p className="rounded-xl bg-[#F6F8FC] px-3 py-2.5 text-[12.5px] text-cx-text-2">You cannot file consent records. The acceptance is kept without one.</p>
        )}
        {method !== '' && (
          <Field label="Agreed by" htmlFor="plan-consent-by" hint="Leave empty when the patient agreed for themselves. Otherwise the guardian's name and relation.">
            <Input id="plan-consent-by" value={by} maxLength={120} onChange={(event) => setBy(event.target.value)} />
          </Field>
        )}
      </div>
    </Modal>
  );
}

/** The patient goes elsewhere for this work: to whom, and why. */
export function ReferPlanDialog({ onClose, onConfirm }: { onClose: () => void; onConfirm: (data: { referred_to: string; reason: string }) => void }) {
  const [to, setTo] = useState('');
  const [reason, setReason] = useState('');

  return (
    <Modal
      open
      onOpenChange={(next) => !next && onClose()}
      title="Refer this plan"
      description="What is still to do on the plan is closed here. What was done stays recorded."
      size="sm"
      footer={
        <>
          <Button tone="ghost" onClick={onClose}>
            Back
          </Button>
          <Button tone="primary" disabled={to.trim().length < 2 || reason.trim().length < 3} onClick={() => onConfirm({ referred_to: to.trim(), reason: reason.trim() })}>
            Refer
          </Button>
        </>
      }
    >
      <div className="flex flex-col gap-3">
        <Field label="Referred to" htmlFor="plan-refer-to" required hint="A specialist or another clinic.">
          <Input id="plan-refer-to" value={to} maxLength={150} onChange={(event) => setTo(event.target.value)} />
        </Field>
        <Field label="Reason" htmlFor="plan-refer-reason" required>
          <Input id="plan-refer-reason" value={reason} maxLength={500} onChange={(event) => setReason(event.target.value)} />
        </Field>
      </div>
    </Modal>
  );
}

/** The doctor's sign-off of a treatment that took several sittings: what it turned out as, what the patient is told for after, and when they are due back. */
export type SignOff = { final_notes: string; outcome: string; post_instructions: string; follow_up_on: string; resulting_condition: string; signed_off: boolean };
export const blankSignOff = (condition: string | null = null): SignOff => ({ final_notes: '', outcome: 'as_planned', post_instructions: '', follow_up_on: '', resulting_condition: condition ?? '', signed_off: false });
/** A sign-off read back from a saved draft: the server keeps an empty text as null, so every text comes back as text. */
export const cleanSignOff = (raw: Partial<Record<keyof SignOff, unknown>> | null | undefined): SignOff | null =>
  raw
    ? {
        final_notes: String(raw.final_notes ?? ''),
        outcome: String(raw.outcome ?? 'as_planned'),
        post_instructions: String(raw.post_instructions ?? ''),
        follow_up_on: String(raw.follow_up_on ?? ''),
        resulting_condition: String(raw.resulting_condition ?? ''),
        signed_off: raw.signed_off === true,
      }
    : null;
/** The final notes and the doctor's tick are what a sign-off cannot go without. */
export const signOffReady = (value: SignOff) => value.final_notes.trim().length >= 3 && value.signed_off;
/** What is sent to the server for a sign-off (an empty text is nothing). */
export const signOffBody = (value: SignOff) => ({
  final_notes: value.final_notes.trim(),
  outcome: value.outcome,
  post_instructions: value.post_instructions.trim() || undefined,
  follow_up_on: value.follow_up_on || undefined,
  resulting_condition: value.resulting_condition || undefined,
  signed_off: value.signed_off,
});

export function SignOffForm({
  value,
  onChange,
  outcomes,
  conditions,
  hasTooth,
  idPrefix,
}: {
  value: SignOff;
  onChange: (next: SignOff) => void;
  outcomes: { key: string; label: string }[];
  conditions: Record<string, { label: string }>;
  hasTooth: boolean;
  idPrefix: string;
}) {
  const set = (patch: Partial<SignOff>) => onChange({ ...value, ...patch });

  return (
    <div className="flex flex-col gap-3">
      <Field label="Final clinical notes" htmlFor={`${idPrefix}-notes`} required hint="What was finished, how the tooth and the patient are.">
        <Textarea id={`${idPrefix}-notes`} value={value.final_notes} maxLength={2000} rows={3} onChange={(event) => set({ final_notes: event.target.value })} />
      </Field>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="How it turned out" htmlFor={`${idPrefix}-outcome`} required>
          <Select id={`${idPrefix}-outcome`} value={value.outcome} onChange={(event) => set({ outcome: event.target.value })} options={outcomes.map((outcome) => ({ value: outcome.key, label: outcome.label }))} />
        </Field>
        {hasTooth && (
          <Field label="Tooth now" htmlFor={`${idPrefix}-condition`} hint="Charted with this treatment.">
            <Select
              id={`${idPrefix}-condition`}
              value={value.resulting_condition}
              onChange={(event) => set({ resulting_condition: event.target.value })}
              options={[{ value: '', label: 'As usual for this treatment' }, ...Object.entries(conditions).map(([key, condition]) => ({ value: key, label: condition.label }))]}
            />
          </Field>
        )}
      </div>
      <Field label="Instructions for after" htmlFor={`${idPrefix}-after`} hint="Told to the patient: care, diet, what to watch for.">
        <Textarea id={`${idPrefix}-after`} value={value.post_instructions} maxLength={2000} rows={2} onChange={(event) => set({ post_instructions: event.target.value })} />
      </Field>
      <Field label="Follow-up on" htmlFor={`${idPrefix}-follow`} hint="Optional. The review the patient is due for.">
        <Input id={`${idPrefix}-follow`} type="date" value={value.follow_up_on} onChange={(event) => set({ follow_up_on: event.target.value })} />
      </Field>
      <Checkbox checked={value.signed_off} onCheckedChange={(checked) => set({ signed_off: checked })} label="I have reviewed this treatment and sign it off as complete" description="The completion date, your name and these notes are kept on the record for good." />
    </div>
  );
}

/** Completing a treatment whose sittings are all done: its own act, apart from the last sitting. */
export function CompleteTreatmentDialog({
  label,
  tooth,
  sittings,
  outcomes,
  conditions,
  defaultCondition,
  onClose,
  onConfirm,
}: {
  label: string;
  tooth: number | null;
  sittings: number;
  outcomes: { key: string; label: string }[];
  conditions: Record<string, { label: string }>;
  defaultCondition: string | null;
  onClose: () => void;
  onConfirm: (body: ReturnType<typeof signOffBody>) => void;
}) {
  const [value, setValue] = useState<SignOff>(() => blankSignOff(defaultCondition));

  return (
    <Modal
      open
      onOpenChange={(next) => !next && onClose()}
      title={`Complete treatment: ${label}${tooth ? ` · tooth ${tooth}` : ''}`}
      description={`All ${sittings} sittings are done. Completing records the final notes and your sign-off. Payment does not matter here.`}
      size="md"
      footer={
        <>
          <Button tone="ghost" onClick={onClose}>
            Back
          </Button>
          <Button tone="primary" disabled={!signOffReady(value)} onClick={() => onConfirm(signOffBody(value))}>
            Complete treatment
          </Button>
        </>
      }
    >
      <SignOffForm value={value} onChange={setValue} outcomes={outcomes} conditions={conditions} hasTooth={tooth !== null} idPrefix="complete" />
    </Modal>
  );
}
