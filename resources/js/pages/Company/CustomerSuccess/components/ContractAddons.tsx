import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Package, Plus, X } from 'lucide-react';
import { CrmButton, CrmEmpty, CrmFormField, CrmModal, CrmSection, CrmTextarea, csToneHex, inr, washStyle } from '@/pages/Company/design';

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
 * What a customer bought on top of their plan: extra users, doctors, branches,
 * storage, modules or a service.
 *
 * A new one is billed first and switches on when paid. Taking one back is
 * refused by the server when the clinic already uses what it granted — the
 * message comes back here as an error.
 */
export function ContractAddons({
  subscriptionId,
  addons,
  canManage,
  onAdd,
}: {
  subscriptionId: number;
  addons: ContractAddon[];
  canManage: boolean;
  onAdd: () => void;
}) {
  const [removing, setRemoving] = useState<ContractAddon | null>(null);
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const close = () => {
    setRemoving(null);
    setReason('');
    setError(null);
  };

  const remove = () => {
    if (! removing) return;
    setBusy(true);
    router.delete(route('company.customer-success.subscriptions.addons.destroy', [subscriptionId, removing.id]), {
      data: { subtract_from_mrr: true, ...(reason ? { reason } : {}) },
      preserveScroll: true,
      onFinish: () => setBusy(false),
      onSuccess: close,
      onError: (errors: Record<string, string>) => setError(errors.subscription ?? Object.values(errors)[0] ?? 'That did not go through.'),
    });
  };

  return (
    <CrmSection
      title="Add-ons"
      description="Bought on top of the plan, a month at a time"
      icon={Package}
      hue={csToneHex('info')}
      actions={
        canManage ? (
          <CrmButton size="sm" tone="primary" icon={Plus} onClick={onAdd}>
            Add
          </CrmButton>
        ) : undefined
      }
    >
      {addons.length === 0 ? (
        <CrmEmpty compact icon={Package} hue={csToneHex('neutral')} title="Nothing extra" description="Extra users, doctors, branches or storage appear here once paid." />
      ) : (
        <ul className="grid auto-rows-fr grid-cols-1 gap-2.5 sm:grid-cols-2">
          {addons.map((addon) => (
            <li key={addon.id} className="flex min-w-0 items-start gap-2 rounded-[18px] p-3" style={washStyle(csToneHex('info'), 10)}>
              <span className="min-w-0 flex-1">
                <span className="block truncate text-[13.5px] font-semibold text-ovs-crm-text-primary" title={addon.label}>
                  {addon.label}
                  {addon.quantity > 1 && ` × ${addon.quantity}`}
                </span>
                <span className="block truncate text-[12px] text-ovs-crm-text-secondary">
                  {inr(addon.unit_price * addon.quantity)} a month{addon.since ? ` · since ${addon.since}` : ''}
                </span>
              </span>
              {canManage && (
                <button
                  type="button"
                  aria-label={`Remove ${addon.label}`}
                  onClick={() => setRemoving(addon)}
                  className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-white text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary"
                >
                  <X className="h-3.5 w-3.5" aria-hidden="true" />
                </button>
              )}
            </li>
          ))}
        </ul>
      )}

      <CrmModal
        open={removing !== null}
        onClose={close}
        title={removing ? `Remove ${removing.label}?` : 'Remove add-on'}
        description="It stops counting toward the clinic's limits and comes off what they pay a month."
        footer={
          <>
            <CrmButton onClick={close}>Keep it</CrmButton>
            <CrmButton tone="danger" onClick={remove} loading={busy}>
              Remove
            </CrmButton>
          </>
        }
      >
        <div className="space-y-4">
          <CrmFormField label="Reason (optional)">
            <CrmTextarea value={reason} onChange={(event) => setReason(event.target.value)} rows={2} />
          </CrmFormField>
          {error && (
            <p role="alert" className="text-[12.5px] text-ovs-crm-danger">
              {error}
            </p>
          )}
        </div>
      </CrmModal>
    </CrmSection>
  );
}
