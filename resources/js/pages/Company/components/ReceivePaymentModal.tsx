import React, { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { IndianRupee } from 'lucide-react';
import { CrmButton, CrmFormField, CrmInput, CrmModal, CrmSelect, inr } from '@/pages/Company/design';
import { idempotencyKey } from '@/lib/idempotencyKey';

/*
 * Money that has come in against one bill: how much, how, and its reference.
 * The one form for it, on the customer's page, on Renewals and in Finance.
 */

export interface PayTarget {
  /** Changes when a different bill is chosen, so the fields start afresh. */
  key: number;
  url: string;
  title: string;
  number: string | null;
  balance: number | null;
}

export const PAYMENT_WAYS = [
  { value: 'upi', label: 'UPI' },
  { value: 'bank_transfer', label: 'Bank transfer' },
  { value: 'card', label: 'Card' },
  { value: 'cheque', label: 'Cheque' },
  { value: 'cash', label: 'Cash' },
];

export function ReceivePaymentModal({ target, onClose }: { target: PayTarget | null; onClose: () => void }) {
  const [amount, setAmount] = useState('');
  const [way, setWay] = useState(PAYMENT_WAYS[0].value);
  const [reference, setReference] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [formKey, setFormKey] = useState(idempotencyKey);

  useEffect(() => {
    setFormKey(idempotencyKey());
    setAmount(target?.balance !== null && target !== null ? String(target.balance) : '');
    setWay(PAYMENT_WAYS[0].value);
    setReference('');
    setError(null);
  }, [target?.key]);

  if (! target) return null;

  const submit = () => {
    setBusy(true);
    setError(null);

    router.post(
      target.url,
      { amount: Number(amount), gateway: way, transaction_id: reference || null, idempotency_key: formKey },
      {
        preserveScroll: true,
        onSuccess: onClose,
        onError: (errors) => setError(errors.amount ?? errors.order ?? Object.values(errors)[0] ?? 'That did not go through.'),
        onFinish: () => setBusy(false),
      },
    );
  };

  return (
    <CrmModal
      open
      onClose={onClose}
      title="Record payment"
      description={[target.title, target.number].filter(Boolean).join(' · ')}
      footer={
        <>
          <CrmButton onClick={onClose}>Close</CrmButton>
          <CrmButton tone="primary" icon={IndianRupee} onClick={submit} loading={busy} disabled={! (Number(amount) > 0)}>
            Record
          </CrmButton>
        </>
      }
    >
      <div className="space-y-4">
        <CrmFormField label="Amount received" hint={target.balance !== null ? `${inr(target.balance)} is due, tax included` : undefined}>
          <CrmInput type="number" min={0.01} step="0.01" value={amount} onChange={(event) => setAmount(event.target.value)} />
        </CrmFormField>
        <CrmFormField label="How it came">
          <CrmSelect value={way} onValueChange={setWay}>
            {PAYMENT_WAYS.map((item) => (
              <option key={item.value} value={item.value}>
                {item.label}
              </option>
            ))}
          </CrmSelect>
        </CrmFormField>
        <CrmFormField label="Reference (optional)" hint="UTR, cheque number or receipt">
          <CrmInput value={reference} onChange={(event) => setReference(event.target.value)} />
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
