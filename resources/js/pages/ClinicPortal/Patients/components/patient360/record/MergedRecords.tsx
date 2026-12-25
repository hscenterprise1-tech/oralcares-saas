import { useCallback, useEffect, useState } from 'react';
import { GitMerge, Undo2 } from 'lucide-react';
import { requestJson } from '@/clinic/http';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { Chip, ErrorBlock, PatientDialog, PButton, SectionCard } from '@/clinic/patients/kit';
import { Field, Textarea } from '@/clinic/ui/controls';
import { shortDate } from '../../format';

type Merge = { id: number; source_id: number; name: string | null; uhid: string | null; merged_on: string | null; blockers: string[] };

/**
 * The records merged into this one, each undoable (governed `patient.unmerge`)
 * while nothing new has been recorded here since. Drawn only when the server
 * offers it, and only when there is something merged.
 */
export function MergedRecords({ url, mode, endpoints }: { url: string; mode: 'direct' | 'request'; endpoints: { request: string; direct: string } }) {
  const stepUp = useOwnerModeStepUp();
  const [merges, setMerges] = useState<Merge[]>([]);
  const [undoing, setUndoing] = useState<Merge | null>(null);
  const [reason, setReason] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});

  const load = useCallback(() => {
    requestJson<{ merges: Merge[] }>('GET', url)
      .then((response) => setMerges(response.merges))
      // The list is an addition to the page: without it the record still works.
      .catch(() => setMerges([]));
  }, [url]);
  useEffect(load, [load]);

  if (merges.length === 0) {
    return null;
  }

  const submit = () => {
    if (!undoing) {
      return;
    }
    stepUp.submit({
      method: 'post',
      url: mode === 'direct' ? endpoints.direct : endpoints.request,
      data: { action: 'patient.unmerge', target_id: undoing.source_id, reason: reason.trim(), payload: {} },
      onSuccess: () => {
        setUndoing(null);
        load();
      },
      onError: (serverErrors) => setErrors(serverErrors as Record<string, string>),
    });
  };

  return (
    <SectionCard title="Merged records" icon={GitMerge} tone="violet" count={merges.length} caption="Other records of this person that were combined into this one.">
      <ul className="space-y-2">
        {merges.map((merge) => (
          <li key={merge.id} className="flex flex-wrap items-center gap-2 rounded-2xl border border-[#E6EFED] px-3.5 py-2.5">
            <div className="min-w-0 flex-1 basis-[200px]">
              <p className="text-[14px] font-bold">
                {merge.name} {merge.uhid && <span className="font-semibold text-[#6E6E73]">{merge.uhid}</span>}
              </p>
              <p className="text-[12.5px] text-[#6E6E73]">{merge.blockers.length > 0 ? merge.blockers.join(' ') : `Merged ${shortDate(merge.merged_on) ?? ''}`}</p>
            </div>
            {merge.blockers.length > 0 ? (
              <Chip tone="slate">Cannot be undone</Chip>
            ) : (
              <PButton
                variant="small"
                icon={Undo2}
                onClick={() => {
                  setReason('');
                  setErrors({});
                  setUndoing(merge);
                }}
              >
                Undo merge
              </PButton>
            )}
          </li>
        ))}
      </ul>

      {undoing && (
        <PatientDialog
          title="Undo this merge?"
          description={`${undoing.name ?? 'The record'} becomes a separate patient again, with the visits, bills and documents it had.`}
          icon={Undo2}
          tone="amber"
          busy={stepUp.busy}
          onClose={() => setUndoing(null)}
          footer={
            <>
              <PButton variant="ghost" onClick={() => setUndoing(null)} disabled={stepUp.busy}>
                Cancel
              </PButton>
              <PButton variant="primary" loading={stepUp.busy} disabled={reason.trim().length < 10} onClick={submit}>
                {mode === 'direct' ? 'Undo merge' : 'Send to the owner'}
              </PButton>
            </>
          }
        >
          <p className="rounded-2xl bg-[#FFFBEB] px-4 py-3 text-[13px] font-semibold text-[#B45309]">Medical history lists that were combined stay on this record; check both afterwards. Family links the merge removed are not rebuilt.</p>
          {(errors.governance || errors.action) && <ErrorBlock>{errors.governance || errors.action}</ErrorBlock>}
          <Field label="Reason" htmlFor="unmerge-reason" required hint="At least 10 characters." error={errors.reason}>
            <Textarea id="unmerge-reason" value={reason} maxLength={2000} onChange={(event) => setReason(event.target.value)} />
          </Field>
        </PatientDialog>
      )}
      {stepUp.dialog}
    </SectionCard>
  );
}
