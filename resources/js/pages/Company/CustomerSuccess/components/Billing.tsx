import React, { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { IndianRupee } from 'lucide-react';
import { CrmButton, CrmFormField, CrmInput, CrmModal, CrmSelect, CrmStatusPill, csToneHex, inr, useCrmConfirm, washStyle } from '@/pages/Company/design';
import { ReceivePaymentModal } from '../../components/ReceivePaymentModal';
import type { AddonChoice } from './ContractAddons';

/*
 * Renewals, plan changes and add-ons: ask for it here, a bill is raised, and
 * the change starts by itself the moment the payment is recorded.
 */

export interface PlanChoice {
  id: number;
  name: string;
  monthly: number | null;
  for_sale: boolean;
  limits: string;
}

export interface OrderRow {
  id: number;
  subscription_id: number;
  type: 'renewal' | 'upgrade' | 'downgrade' | 'addon';
  status: 'awaiting_payment' | 'scheduled' | 'applied' | 'cancelled';
  title: string;
  total: number | null;
  balance: number | null;
  quotation_number: string | null;
  raised_on: string | null;
  can_pay: boolean;
}

export interface BillTarget {
  id: number;
  account: string;
  planId: number | null;
  mrr: number | null;
  daysLeft: number | null;
  endsAt: string | null;
}

export type BillKind = 'renewal' | 'plan' | 'addon';

const TERMS = [1, 3, 6, 12, 24];

const roundMoney = (value: number) => Math.round(value * 100) / 100;

/* The same arithmetic the server bills with: a monthly figure for the days left. */
const forDaysLeft = (monthly: number, days: number | null) => Math.round(((monthly * Math.max(0, days ?? 0) * 12) / 365) * 100) / 100;

const firstError = (errors: Record<string, string>) => errors.order ?? Object.values(errors)[0] ?? 'That did not go through.';

export function BillModal({
  kind,
  contract,
  plans = [],
  addons = [],
  gstFactor = 1,
  onClose,
}: {
  kind: BillKind | null;
  contract: BillTarget | null;
  plans?: PlanChoice[];
  addons?: AddonChoice[];
  /** What a customer pays for each rupee of monthly revenue: 1.18 when prices include 18% GST. */
  gstFactor?: number;
  onClose: () => void;
}) {
  const [months, setMonths] = useState('3');
  const [planId, setPlanId] = useState('');
  const [addonId, setAddonId] = useState('');
  const [quantity, setQuantity] = useState('1');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const open = kind !== null && contract !== null;

  useEffect(() => {
    setMonths('3');
    setPlanId('');
    setAddonId('');
    setQuantity('1');
    setError(null);
  }, [kind, contract?.id]);

  if (! open || ! contract) return null;

  const offered = plans.filter((plan) => plan.for_sale && plan.id !== contract.planId);
  const plan = offered.find((item) => String(item.id) === planId) ?? null;
  const addon = addons.find((item) => String(item.id) === addonId) ?? null;
  const count = addon?.single ? 1 : Math.max(1, Number(quantity) || 1);
  const cheaper = plan?.monthly !== null && plan !== null && plan.monthly <= (contract.mrr ?? 0);

  /* Revenue figures are held without GST; what the customer is billed has it. */
  const billed = (net: number) => roundMoney(net * gstFactor);
  const tax = gstFactor > 1 ? 'GST included' : 'plus tax';

  const summary = (() => {
    if (kind === 'renewal') {
      return contract.mrr === null
        ? 'This contract has no price yet. Record what they pay a month first.'
        : `${inr(billed(contract.mrr))} × ${months} = ${inr(billed(contract.mrr) * Number(months))}, ${tax}. The end date moves when it is paid.`;
    }

    if (kind === 'plan') {
      if (! plan || plan.monthly === null) return 'Choose the plan they are moving to.';
      if (cheaper) return 'This plan costs less, so it starts at the next renewal. Nothing is charged now.';

      return `About ${inr(forDaysLeft(billed(plan.monthly - (contract.mrr ?? 0)), contract.daysLeft))} (${tax}) for the ${contract.daysLeft ?? 0} days left, then ${inr(billed(plan.monthly))} a month. It starts when paid.`;
    }

    if (! addon) return 'Choose what they want to add.';

    return `About ${inr(forDaysLeft(addon.price * count, contract.daysLeft))} (${tax}) for the ${contract.daysLeft ?? 0} days left, then ${inr(addon.price * count)} a month. It starts when paid.`;
  })();

  const ready = kind === 'renewal' ? contract.mrr !== null : kind === 'plan' ? plan !== null : addon !== null;

  const submit = () => {
    setBusy(true);
    setError(null);

    router.post(
      route('company.customer-success.subscriptions.orders.store', contract.id),
      kind === 'renewal'
        ? { type: 'renewal', months: Number(months) }
        : kind === 'plan'
          ? { type: 'plan', company_plan_id: Number(planId) }
          : { type: 'addon', company_package_addon_id: Number(addonId), quantity: count },
      {
        preserveScroll: true,
        onSuccess: onClose,
        onError: (errors) => setError(firstError(errors as Record<string, string>)),
        onFinish: () => setBusy(false),
      },
    );
  };

  const title = kind === 'renewal' ? 'Renew' : kind === 'plan' ? 'Change plan' : 'Add to the plan';

  return (
    <CrmModal
      open
      onClose={onClose}
      title={`${title} — ${contract.account}`}
      description={contract.endsAt ? `The current contract runs until ${contract.endsAt}.` : undefined}
      footer={
        <>
          <CrmButton onClick={onClose}>Close</CrmButton>
          <CrmButton tone="primary" onClick={submit} loading={busy} disabled={! ready}>
            {kind === 'plan' && cheaper ? 'Book it' : 'Make the bill'}
          </CrmButton>
        </>
      }
    >
      <div className="space-y-4">
        {kind === 'renewal' && (
          <CrmFormField label="How long">
            <CrmSelect value={months} onValueChange={setMonths}>
              {TERMS.map((term) => (
                <option key={term} value={String(term)}>
                  {term} {term === 1 ? 'month' : 'months'}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
        )}

        {kind === 'plan' && (
          <CrmFormField label="New plan" hint={plan?.limits}>
            <CrmSelect value={planId} onValueChange={setPlanId} placeholder="Choose a plan">
              {offered.map((item) => (
                <option key={item.id} value={String(item.id)}>
                  {item.name}
                  {item.monthly !== null ? ` — ${inr(billed(item.monthly))} a month` : ''}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
        )}

        {kind === 'addon' && (
          <>
            <CrmFormField label="Add-on">
              <CrmSelect value={addonId} onValueChange={setAddonId} placeholder="Choose one">
                {addons.map((item) => (
                  <option key={item.id} value={String(item.id)}>
                    {item.name} — {inr(item.price)} a month
                  </option>
                ))}
              </CrmSelect>
            </CrmFormField>
            {addon && ! addon.single && (
              <CrmFormField label="How many">
                <CrmInput type="number" min={1} max={1000} value={quantity} onChange={(event) => setQuantity(event.target.value)} />
              </CrmFormField>
            )}
          </>
        )}

        <p className="rounded-[16px] px-3.5 py-3 text-[13px] leading-[19px] text-ovs-crm-text-primary" style={washStyle(csToneHex('info'), 12)}>
          {summary}
        </p>

        {error && (
          <p role="alert" className="text-[12.5px] text-ovs-crm-danger">
            {error}
          </p>
        )}
      </div>
    </CrmModal>
  );
}

export function PayModal({ order, onClose }: { order: OrderRow | null; onClose: () => void }) {
  return (
    <ReceivePaymentModal
      onClose={onClose}
      target={
        order
          ? {
              key: order.id,
              url: route('company.customer-success.orders.payments.store', order.id),
              title: order.title,
              number: order.quotation_number,
              balance: order.balance,
            }
          : null
      }
    />
  );
}

/** The changes waiting on a customer, as equal cards: pay them or drop them. */
export function OrderCards({ orders, canManage, onPay }: { orders: OrderRow[]; canManage: boolean; onPay: (order: OrderRow) => void }) {
  const { confirm, dialog } = useCrmConfirm();

  if (orders.length === 0) return null;

  const cancel = (order: OrderRow) =>
    confirm({
      title: `Cancel ${order.title.toLowerCase()}?`,
      description: order.quotation_number ? `Bill ${order.quotation_number} is withdrawn. Nothing changes on the contract.` : 'The contract stays as it is.',
      confirmLabel: 'Cancel it',
      onConfirm: () => router.delete(route('company.customer-success.orders.destroy', order.id), { preserveScroll: true }),
    });

  return (
    <>
    <ul className="grid auto-rows-fr grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
      {orders.map((order) => {
        const scheduled = order.status === 'scheduled';

        return (
          <li key={order.id} className="flex min-w-0 flex-col rounded-[24px] p-4 shadow-ovs-crmPanel" style={washStyle(csToneHex(scheduled ? 'info' : 'warn'), 13)}>
            <div className="flex items-start justify-between gap-2">
              <h4 className="min-w-0 truncate text-[14px] font-semibold text-ovs-crm-text-primary" title={order.title}>
                {order.title}
              </h4>
              <CrmStatusPill tone={scheduled ? 'info' : 'warn'} className="!bg-white">
                {scheduled ? 'At renewal' : 'To be paid'}
              </CrmStatusPill>
            </div>
            <p className="mt-3 text-[28px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">
              {order.balance === null ? '—' : inr(order.balance)}
            </p>
            <p className="mt-1.5 truncate text-[12px] text-ovs-crm-text-secondary">
              {scheduled ? 'Nothing to pay now' : `${order.quotation_number} · raised ${order.raised_on}`}
            </p>
            {canManage && (
              <div className="mt-auto flex gap-2 pt-3">
                {order.can_pay && (
                  <CrmButton size="sm" tone="primary" icon={IndianRupee} className="flex-1 justify-center" onClick={() => onPay(order)}>
                    Record payment
                  </CrmButton>
                )}
                <CrmButton size="sm" className={order.can_pay ? '' : 'flex-1 justify-center'} onClick={() => cancel(order)}>
                  Cancel
                </CrmButton>
              </div>
            )}
          </li>
        );
      })}
    </ul>
    {dialog}
    </>
  );
}
