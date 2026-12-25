import { useState } from 'react';
import { PiggyBank } from 'lucide-react';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { Chip, ErrorBlock, PatientDialog, PButton, SectionCard } from '@/clinic/patients/kit';
import { day, money, useShowMore } from '@/clinic/patients/records';
import { Chips } from '@/clinic/ui/colourful';
import { Field, Input } from '@/clinic/ui/controls';
import type { Patient360Overview } from '../types';

type Advance = NonNullable<Patient360Overview['advance']>;
type Action = 'take' | 'use' | 'return';

const TITLES: Record<Action, string> = { take: 'Take advance', use: 'Pay a bill from the advance', return: 'Give money back' };

/** Money the patient has left with the clinic, and what can be done with it. */
export function AdvanceCard({ advance }: { advance: Advance }) {
  const [action, setAction] = useState<Action | null>(null);
  const entries = useShowMore(advance.entries, 6);

  if (advance.balance <= 0 && advance.entries.length === 0 && !advance.take_url) {
    return null;
  }

  return (
    <SectionCard
      title="Advance"
      caption="Money paid before the bill"
      icon={PiggyBank}
      tone="green"
      actions={
        <>
          {advance.take_url && (
            <PButton variant="primary" onClick={() => setAction('take')}>
              Take advance
            </PButton>
          )}
          {advance.use_url && advance.bills.length > 0 && <PButton onClick={() => setAction('use')}>Pay a bill from it</PButton>}
          {advance.return_url && <PButton onClick={() => setAction('return')}>Give back</PButton>}
        </>
      }
    >
      <p className="flex flex-wrap items-baseline gap-2 rounded-[18px] bg-[#ECFDF5] px-4 py-3">
        <span className="text-[26px] font-bold leading-8 tabular-nums text-[#047857]">{money(advance.balance)}</span>
        <span className="text-[13px] font-semibold text-[#475569]">advance left</span>
      </p>
      {advance.entries.length > 0 && (
        <ul className="mt-2 divide-y divide-[#EEF4F3]">
          {entries.shown.map((entry) => (
            <li key={entry.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
              <span className="min-w-0 break-words text-[12.5px] text-[#6E6E73]">{[day(entry.date), entry.method, entry.receipt].filter(Boolean).join(' · ')}</span>
              <span className="flex items-center gap-2">
                <Chip tone={entry.returned ? 'amber' : 'green'}>{entry.returned ? 'Given back' : 'Taken'}</Chip>
                <b className="text-[14px] tabular-nums">{money(entry.amount)}</b>
              </span>
            </li>
          ))}
        </ul>
      )}
      {entries.more}
      {action && <AdvanceForm advance={advance} action={action} onClose={() => setAction(null)} />}
    </SectionCard>
  );
}

function AdvanceForm({ advance, action, onClose }: { advance: Advance; action: Action; onClose: () => void }) {
  const { submit, busy, dialog } = useOwnerModeStepUp();
  const [billId, setBillId] = useState(String(advance.bills[0]?.id ?? ''));
  const bill = advance.bills.find((row) => String(row.id) === billId);
  const [amount, setAmount] = useState(action === 'use' && bill ? String(Math.min(bill.due, advance.balance)) : '');
  const [method, setMethod] = useState(advance.methods[0]?.value ?? '');
  const [error, setError] = useState<string | null>(null);
  // One key for this opening of the form, so a double click records once.
  const [key] = useState(() => `adv-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`);
  const url = action === 'take' ? advance.take_url : action === 'use' ? advance.use_url : advance.return_url;

  const save = () => {
    if (!url) {
      return;
    }
    setError(null);
    submit({
      method: 'post',
      url,
      data: action === 'use' ? { bill_id: Number(billId), amount } : { amount, method, idempotency_key: key },
      onSuccess: onClose,
      onError: (errors) => setError(Object.values(errors)[0] ?? 'Could not save.'),
    });
  };

  return (
    <>
      <PatientDialog
        title={TITLES[action]}
        description={action === 'take' ? undefined : `Advance left: ${money(advance.balance)}`}
        icon={PiggyBank}
        tone="green"
        busy={busy}
        onClose={onClose}
        footer={
          <>
            <PButton variant="ghost" onClick={onClose} disabled={busy}>
              Cancel
            </PButton>
            <PButton variant="primary" loading={busy} disabled={!(Number(amount) > 0) || (action === 'use' && !billId)} onClick={save}>
              {action === 'take' ? 'Save advance' : action === 'use' ? 'Pay from advance' : 'Give back'}
            </PButton>
          </>
        }
      >
        {error && <ErrorBlock>{error}</ErrorBlock>}
        {action === 'use' && (
          <div>
            <p className="mb-2 text-[13px] font-bold">Which bill?</p>
            <Chips
              label="Bill"
              value={billId}
              options={advance.bills.map((row) => ({ value: String(row.id), label: `${row.number ?? 'Bill'} · ${money(row.due)} due` }))}
              onChange={(value) => {
                setBillId(value);
                const next = advance.bills.find((row) => String(row.id) === value);
                setAmount(next ? String(Math.min(next.due, advance.balance)) : '');
              }}
            />
          </div>
        )}
        <Field label="Amount (₹)" htmlFor="advance-amount" required>
          <Input id="advance-amount" type="number" min="1" step="0.01" inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} />
        </Field>
        {action !== 'use' && (
          <div>
            <p className="mb-2 text-[13px] font-bold">{action === 'take' ? 'Paid by' : 'Given back by'}</p>
            <Chips label="Method" value={method} options={advance.methods} onChange={setMethod} />
          </div>
        )}
      </PatientDialog>
      {dialog}
    </>
  );
}
