import React from 'react';
import { useForm } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import { CrmButton, CrmCard, CrmFormField, CrmModal, CrmNotice, CrmTextarea } from '@/pages/Company/design';
import type { DealCommercial } from '../deal';

/**
 * Starts clinic setup again for a Won deal whose earlier setup was cancelled.
 *
 * Not a retry: the server creates a new run, keeps the cancelled one in the history, and refuses
 * unless the bill is paid in full and no clinic exists. This card only explains and asks; the
 * server decides.
 */
export function ReplaceProvisioningCard({
  dealId,
  replacement,
}: {
  dealId: number;
  replacement: NonNullable<DealCommercial['provisioning_replacement']>;
}) {
  const [open, setOpen] = React.useState(false);
  const form = useForm({ reason: '', confirm: false });
  const refusal = (form.errors as Record<string, string | undefined>).provisioning;

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    form.post(route('company.crm.leads.provisioning.replace', dealId), {
      preserveScroll: true,
      onSuccess: () => {
        setOpen(false);
        form.reset();
      },
    });
  };

  return (
    <CrmCard className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
      <div className="min-w-0">
        <p className="text-[13px] font-semibold text-ovs-crm-text-primary">Clinic setup was cancelled</p>
        <p className="mt-0.5 text-[12.5px] text-ovs-crm-text-secondary">
          {replacement.eligible
            ? 'The bill is paid in full again and no clinic exists, so setup can be started again as a new run.'
            : replacement.reason}
        </p>
      </div>

      <CrmButton icon={RefreshCw} disabled={!replacement.eligible} onClick={() => setOpen(true)}>
        Start clinic setup again
      </CrmButton>

      <CrmModal
        open={open}
        onClose={() => setOpen(false)}
        title="Start clinic setup again"
        description="This creates a new setup run. The cancelled run stays in the history."
        footer={
          <>
            <CrmButton onClick={() => setOpen(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="replace-provisioning-form" disabled={form.processing}>
              Start setup
            </CrmButton>
          </>
        }
      >
        <form id="replace-provisioning-form" onSubmit={submit} className="flex flex-col gap-3.5">
          {refusal && (
            <CrmNotice tone="bad" title="Setup was not started">
              {refusal}
            </CrmNotice>
          )}

          <CrmFormField label="Why is setup being started again?" error={form.errors.reason}>
            <CrmTextarea rows={3} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} />
          </CrmFormField>

          <label className="flex items-start gap-2 text-[12.5px] text-ovs-crm-text-secondary">
            <input
              type="checkbox"
              className="mt-0.5"
              checked={form.data.confirm}
              onChange={(e) => form.setData('confirm', e.target.checked)}
            />
            <span>I confirm the clinic should be set up for this customer.</span>
          </label>
          {form.errors.confirm && <p className="text-[12px] text-red-700">{form.errors.confirm}</p>}
        </form>
      </CrmModal>
    </CrmCard>
  );
}
