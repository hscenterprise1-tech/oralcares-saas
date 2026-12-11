import { useState } from 'react';
import { PiggyBank } from 'lucide-react';
import { useOwnerModeStepUp } from '@/clinic/ownerModeStepUp';
import { Button } from '@/clinic/ui/Button';
import { Chips } from '@/clinic/ui/colourful';
import { Field, Input } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import type { Patient360Overview } from '../types';
import { BTN_SM, Card, Pill, day, money } from './ui';

type Advance = NonNullable<Patient360Overview['advance']>;
type Action = 'take' | 'use' | 'return';

const TITLES: Record<Action, string> = { take: 'Take advance', use: 'Pay a bill from the advance', return: 'Give money back' };

/** Money the patient has left with the clinic, and what can be done with it. */
export function AdvanceCard({ advance }: { advance: Advance }) {
  const [action, setAction] = useState<Action | null>(null);

  if (advance.balance <= 0 && advance.entries.length === 0 && !advance.take_url) {
    return null;
  }

  return (
    <Card title="Advance" caption="Money paid before the bill" icon={PiggyBank} tone="mint">
      <div className="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-2xl bg-gradient-to-r from-[#047857] to-[#0F766E] p-4 text-white">
        <div className="min-w-0 flex-1">
          <p className="text-[12.5px] font-medium text-emerald-50">Advance left</p>
          <p className="text-[28px] font-bold leading-9 tabular-nums">{money(advance.balance)}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          {advance.take_url && (
            <button type="button" className="h-10 rounded-full bg-white px-4 text-[13px] font-bold text-[#065F46] hover:bg-emerald-50" onClick={() => setAction('take')}>
              Take advance
            </button>
          )}
          {advance.use_url && advance.bills.length > 0 && (
            <button type="button" className="h-10 rounded-full bg-white/15 px-4 text-[13px] font-bold text-white ring-1 ring-white/40 hover:bg-white/25" onClick={() => setAction('use')}>
              Pay a bill from it
            </button>
          )}
          {advance.return_url && (
            <button type="button" className="h-10 rounded-full bg-white/15 px-4 text-[13px] font-bold text-white ring-1 ring-white/40 hover:bg-white/25" onClick={() => setAction('return')}>
              Give back
            </button>
          )}
        </div>
      </div>

      {advance.entries.length > 0 && (
        <ul className="mt-3 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
          {advance.entries.map((entry) => (
            <li key={entry.id} className="rounded-2xl p-3 ring-1 ring-[#D6E7EC]">
              <div className="flex items-center justify-between gap-2">
                <p className="text-[15px] font-bold tabular-nums text-cx-nav-ink">{money(entry.amount)}</p>
                <Pill tone={entry.returned ? 'amber' : 'mint'}>{entry.returned ? 'Given back' : 'Taken'}</Pill>
              </div>
              <p className="mt-1 text-[12.5px] text-cx-text-2">{[day(entry.date), entry.method, entry.receipt].filter(Boolean).join(' · ')}</p>
            </li>
          ))}
        </ul>
      )}

      {action && <AdvanceForm advance={advance} action={action} onClose={() => setAction(null)} />}
    </Card>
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
      <Modal open onOpenChange={(open) => !open && onClose()} title={TITLES[action]} description={action === 'take' ? undefined : `Advance left: ${money(advance.balance)}`}>
        <div className="space-y-4">
          {action === 'use' && (
            <div>
              <p className="mb-2 text-[13px] font-bold text-cx-nav-ink">Which bill?</p>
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
              <p className="mb-2 text-[13px] font-bold text-cx-nav-ink">{action === 'take' ? 'Paid by' : 'Given back by'}</p>
              <Chips label="Method" value={method} options={advance.methods} onChange={setMethod} />
            </div>
          )}
          {error && (
            <p role="alert" className="text-[13px] font-semibold text-rose-700">
              {error}
            </p>
          )}
          <div className="flex justify-end gap-2">
            <button type="button" className={BTN_SM} onClick={onClose}>
              Cancel
            </button>
            <Button tone="primary" onClick={save} disabled={busy || !(Number(amount) > 0) || (action === 'use' && !billId)}>
              {action === 'take' ? 'Save advance' : action === 'use' ? 'Pay from advance' : 'Give back'}
            </Button>
          </div>
        </div>
      </Modal>
      {dialog}
    </>
  );
}
