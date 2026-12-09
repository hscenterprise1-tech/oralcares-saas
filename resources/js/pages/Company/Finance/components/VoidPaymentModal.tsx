import React, { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { CrmButton, CrmFormField, CrmModal, CrmTextarea, inr } from '@/pages/Company/design';

/*
 * Taking back a payment recorded in error. The record stays on the books, marked
 * void, with the reason and who did it.
 */

export interface VoidTarget {
  paymentId: number;
  payer: string;
  amount: number;
}

export function VoidPaymentModal({ target, onClose }: { target: VoidTarget | null; onClose: () => void }) {
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    setReason('');
    setError(null);
  }, [target?.paymentId]);

  if (! target) return null;

  const submit = () => {
    setBusy(true);
    setError(null);

    router.post(
      `/company/finance/payments/${target.paymentId}/void`,
      { reason },
      {
        preserveScroll: true,
        onSuccess: onClose,
        onError: (errors) => setError(Object.values(errors)[0] ?? 'That did not go through.'),
        onFinish: () => setBusy(false),
      },
    );
  };

  return (
    <CrmModal
      open
      onClose={onClose}
      title="Void payment"
      description={`${target.payer} · ${inr(target.amount)}`}
      footer={
        <>
          <CrmButton onClick={onClose}>Close</CrmButton>
          <CrmButton tone="primary" onClick={submit} loading={busy} disabled={reason.trim().length < 5}>
            Void payment
          </CrmButton>
        </>
      }
    >
      <div className="space-y-4">
        <p className="text-[12.5px] text-ovs-crm-text-secondary">
          Only for a payment entered by mistake. The amount becomes owed again. If money was returned to the customer, record a refund instead.
        </p>
        <CrmFormField label="Reason" hint="Required. Kept on the record with your name.">
          <CrmTextarea value={reason} onChange={(event) => setReason(event.target.value)} rows={3} />
        </CrmFormField>
        {error && (
          <p role="alert" className="text-[12.5px] text-ovs-crm-danger">
            {error}
          </p>
        )}
      </div>
    </CrmModal>
  );
}
