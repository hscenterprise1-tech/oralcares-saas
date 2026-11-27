import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { CrmButton, CrmFormField, CrmInput, CrmModal, CrmSelect, CrmTextarea, inr } from '@/pages/Company/design';

export interface ContractAddon {
  id: number;
  label: string;
  quantity: number;
  unit_price: number;
  since: string | null;
}

export interface AddonChoice {
  id: number;
  name: string;
  price: number;
  /** What it grants, in words; null for a plain service. */
  grants: string | null;
  /** A module or service is bought once; a limit takes a quantity. */
  single: boolean;
}

/**
 * What a customer bought on top of their plan: extra branches, logins,
 * storage, modules or a service.
 *
 * Each one is priced as it was sold, so a later catalogue change never touches
 * an existing contract. Taking one back is refused by the server when the
 * clinic already uses what it granted — the message comes back here as an error.
 *
 * Money is stated, not inferred: adding or removing only moves MRR when the box
 * is ticked.
 */
export function ContractAddons({
  subscriptionId,
  addons,
  catalogue,
  canManage,
}: {
  subscriptionId: number;
  addons: ContractAddon[];
  catalogue: AddonChoice[];
  canManage: boolean;
}) {
  const [adding, setAdding] = useState(false);
  const [removing, setRemoving] = useState<ContractAddon | null>(null);
  const [choiceId, setChoiceId] = useState('');
  const [quantity, setQuantity] = useState('1');
  const [moveMrr, setMoveMrr] = useState(true);
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const choice = catalogue.find((item) => String(item.id) === choiceId) ?? null;
  const qty = choice?.single ? 1 : Math.max(1, Number(quantity) || 1);

  const close = () => {
    setAdding(false);
    setRemoving(null);
    setChoiceId('');
    setQuantity('1');
    setMoveMrr(true);
    setReason('');
    setError(null);
  };

  const finish = {
    preserveScroll: true,
    onFinish: () => setBusy(false),
    onSuccess: close,
    onError: (errors: Record<string, string>) => setError(errors.subscription ?? Object.values(errors)[0] ?? 'That did not go through.'),
  };

  const add = () => {
    if (! choice) return;
    setBusy(true);
    router.post(
      route('company.customer-success.subscriptions.addons.store', subscriptionId),
      { company_package_addon_id: choice.id, quantity: qty, add_to_mrr: moveMrr, ...(reason ? { reason } : {}) },
      finish,
    );
  };

  const remove = () => {
    if (! removing) return;
    setBusy(true);
    router.delete(
      route('company.customer-success.subscriptions.addons.destroy', [subscriptionId, removing.id]),
      { ...finish, data: { subtract_from_mrr: moveMrr, ...(reason ? { reason } : {}) } },
    );
  };

  return (
    <div className="rounded-3xl border border-ovs-crm-border bg-white crm-surface p-6 shadow-2xs">
      <div className="mb-4 flex items-start gap-3">
        <div className="min-w-0 flex-1">
          <h3 className="text-base font-bold text-ovs-crm-text-primary">Add-ons</h3>
          <p className="mt-0.5 text-[12px] text-ovs-crm-text-muted">Bought on top of the plan, at the price they were sold for.</p>
        </div>
        {canManage && (
          <CrmButton size="sm" tone="secondary" icon={Plus} onClick={() => setAdding(true)} disabled={catalogue.length === 0}>
            Add add-on
          </CrmButton>
        )}
      </div>

      {addons.length === 0 ? (
        <p className="py-4 text-center text-[12.5px] text-ovs-crm-text-muted">
          {catalogue.length === 0 ? 'No add-ons are for sale yet. Create them under Plans & Packages.' : 'Nothing bought on top of the plan.'}
        </p>
      ) : (
        <ul className="divide-y divide-ovs-crm-border">
          {addons.map((addon) => (
            <li key={addon.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2.5">
              <span className="min-w-[160px] flex-1 text-[13px] font-medium text-ovs-crm-text-primary">
                {addon.label}
                {addon.quantity > 1 && <span className="text-ovs-crm-text-muted"> × {addon.quantity}</span>}
              </span>
              <span className="text-[12px] tabular-nums text-ovs-crm-text-secondary">{inr(addon.unit_price * addon.quantity)}</span>
              <span className="text-[11.5px] text-ovs-crm-text-muted">{addon.since ? `since ${addon.since}` : ''}</span>
              {canManage && (
                <button
                  type="button"
                  aria-label={`Remove ${addon.label}`}
                  onClick={() => setRemoving(addon)}
                  className="flex h-7 w-7 items-center justify-center rounded-full border border-ovs-crm-border text-ovs-crm-text-secondary hover:bg-ovs-crm-surface-inset"
                >
                  <X className="h-3.5 w-3.5" />
                </button>
              )}
            </li>
          ))}
        </ul>
      )}

      <CrmModal
        open={adding}
        onClose={close}
        title="Add an add-on"
        description="Priced as it is in the catalogue today and kept at that price on this contract."
        footer={
          <div className="flex justify-end gap-2">
            <CrmButton tone="secondary" size="sm" onClick={close}>Close</CrmButton>
            <CrmButton tone="primary" size="sm" onClick={add} disabled={busy || ! choice}>{busy ? 'Working…' : 'Add'}</CrmButton>
          </div>
        }
      >
        <div className="space-y-4">
          <CrmFormField label="Add-on">
            <CrmSelect value={choiceId} onChange={(event) => setChoiceId(event.target.value)}>
              <option value="">Choose one</option>
              {catalogue.map((item) => (
                <option key={item.id} value={String(item.id)}>
                  {item.name} — {inr(item.price)}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>

          {choice?.grants && <p className="text-[12px] text-ovs-crm-text-muted">Grants: {choice.grants}.</p>}

          {choice && ! choice.single && (
            <CrmFormField label="Quantity">
              <CrmInput type="number" min={1} max={1000} value={quantity} onChange={(event) => setQuantity(event.target.value)} />
            </CrmFormField>
          )}

          <label className="flex items-center gap-2 text-[12.5px] text-ovs-crm-text-primary">
            <input type="checkbox" checked={moveMrr} onChange={(event) => setMoveMrr(event.target.checked)} />
            {choice ? `Add ${inr(choice.price * qty)} to this contract's monthly revenue` : 'Add its price to monthly revenue'}
          </label>

          <CrmFormField label="Reason (optional)">
            <CrmTextarea value={reason} onChange={(event) => setReason(event.target.value)} rows={2} />
          </CrmFormField>

          {error && <p role="alert" className="text-[12.5px] text-ovs-crm-danger">{error}</p>}
        </div>
      </CrmModal>

      <CrmModal
        open={removing !== null}
        onClose={close}
        title={removing ? `Remove ${removing.label}?` : 'Remove add-on'}
        description="It stops counting toward the clinic's limits. The record stays on the contract history."
        footer={
          <div className="flex justify-end gap-2">
            <CrmButton tone="secondary" size="sm" onClick={close}>Keep it</CrmButton>
            <CrmButton tone="danger" size="sm" onClick={remove} disabled={busy}>{busy ? 'Working…' : 'Remove'}</CrmButton>
          </div>
        }
      >
        <div className="space-y-4">
          <label className="flex items-center gap-2 text-[12.5px] text-ovs-crm-text-primary">
            <input type="checkbox" checked={moveMrr} onChange={(event) => setMoveMrr(event.target.checked)} />
            {removing ? `Take ${inr(removing.unit_price * removing.quantity)} off this contract's monthly revenue` : 'Take its price off monthly revenue'}
          </label>

          <CrmFormField label="Reason (optional)">
            <CrmTextarea value={reason} onChange={(event) => setReason(event.target.value)} rows={2} />
          </CrmFormField>

          {error && <p role="alert" className="text-[12.5px] text-ovs-crm-danger">{error}</p>}
        </div>
      </CrmModal>
    </div>
  );
}
