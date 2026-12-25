import { useState } from 'react';
import { Trash2 } from 'lucide-react';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { ErrorBlock, Notice, PatientDialog, PButton } from '@/clinic/patients/kit';
import { Checkbox, Field, Textarea } from '@/clinic/ui/controls';

/**
 * Delete a patient — the governed `patient.delete` (`DeletePatient`): the
 * owner deletes directly (in Owner Mode; the step-up dialog asks), anyone
 * else with the right asks the owner. A reason and an explicit confirmation
 * are required; the server checks everything again.
 */
export function DeletePatientDialog({
  onClose,
  mode,
  patient,
  endpoints,
}: {
  onClose: () => void;
  mode: 'direct' | 'request';
  patient: { id: number; name: string };
  endpoints: { request: string; direct: string };
}) {
  const stepUp = useOwnerModeStepUp();
  const [reason, setReason] = useState('');
  const [confirmed, setConfirmed] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const submit = () => {
    const problems: Record<string, string> = {};
    if (reason.trim().length < 10) {
      problems.reason = 'Give a reason of at least 10 characters.';
    }
    if (!confirmed) {
      problems.confirm = 'Confirm before continuing.';
    }
    setErrors(problems);
    if (Object.keys(problems).length > 0) {
      return;
    }

    stepUp.submit({
      method: 'post',
      url: mode === 'direct' ? endpoints.direct : endpoints.request,
      data: { action: 'patient.delete', target_id: patient.id, reason: reason.trim(), payload: {} },
      onSuccess: onClose,
      onError: (serverErrors) => setErrors(serverErrors as Record<string, string>),
    });
  };

  return (
    <>
      <PatientDialog
        title="Delete patient"
        description={mode === 'direct' ? `${patient.name}. Recorded with your name and the time.` : `${patient.name}. The clinic owner decides; nothing changes until then.`}
        icon={Trash2}
        tone="rose"
        busy={stepUp.busy}
        onClose={onClose}
        footer={
          <>
            <PButton variant="ghost" onClick={onClose} disabled={stepUp.busy}>
              Cancel
            </PButton>
            <PButton variant="danger" onClick={submit} loading={stepUp.busy}>
              {mode === 'direct' ? 'Delete patient' : 'Send to the owner'}
            </PButton>
          </>
        }
      >
        <div className="grid gap-3 sm:grid-cols-2">
          <div className="rounded-2xl bg-[#FFF1F2] p-3 text-[13px] leading-5 text-[#9F1239]">
            <p className="font-bold">Stops</p>
            Leaves the list and search. Coming bookings and follow-ups are cancelled. No messages are sent.
          </div>
          <div className="rounded-2xl bg-[#ECFDF5] p-3 text-[13px] leading-5 text-[#047857]">
            <p className="font-bold">Kept</p>
            Visits, consultations, bills and documents stay in the clinic’s records. The owner can restore the patient.
          </div>
        </div>
        <Notice tone="slate">If this is the same person registered twice, merge the records instead: their history stays together.</Notice>
        {(errors.governance || errors.action) && <ErrorBlock>{errors.governance || errors.action}</ErrorBlock>}
        <Field label="Reason" htmlFor="delete-reason" required hint="For example: registered by mistake." error={errors.reason || undefined}>
          <Textarea id="delete-reason" value={reason} maxLength={2000} onChange={(event) => setReason(event.target.value)} invalid={!!errors.reason} />
        </Field>
        <div>
          <Checkbox checked={confirmed} onCheckedChange={setConfirmed} label={`I confirm that ${patient.name} should be deleted.`} />
          {errors.confirm && (
            <p role="alert" className="mt-1.5 text-[12px] font-medium text-[#BE123C]">
              {errors.confirm}
            </p>
          )}
        </div>
      </PatientDialog>
      {stepUp.dialog}
    </>
  );
}
