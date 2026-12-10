import React, { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import {
  CrmActionBar,
  CrmModal,
  CrmButton,
  CrmFormField,
  CrmInput,
  CrmSelect,
  CrmTextarea,
  inr,
} from '@/pages/Company/design';
import { DEFAULT_TERM, TERMS, periodMonths, termMonths, type PickableAddon, type PickableLead, type PickablePackage, type PlanSizing } from '../commercial';
import { DealPicker } from './DealPicker';

/**
 * Raise a quotation against a deal.
 *
 * A salesperson works from a package where one applies — pick it, choose
 * additional seats and add-ons, and the base pricing is there without
 * retyping a plan's own numbers every time. There are no freeform lines or
 * typed amounts: what is sold is the package, so its price is the price.
 * The package/add-on prices shown here are the catalogue's *current* ones;
 * once submitted, the server snapshots them onto the quotation's own line
 * items — a later catalogue price change never rewrites a quotation already
 * raised.
 *
 * The running total is shown as everything is chosen, because a total that
 * comes as a surprise should be visible before the thing is saved rather
 * than after it has been sent.
 */
export function QuotationCreateModal({
  isOpen,
  onClose,
  leads,
  packages = [],
  addons = [],
  initialLeadId,
}: {
  isOpen: boolean;
  onClose: () => void;
  leads: PickableLead[];
  packages?: PickablePackage[];
  addons?: PickableAddon[];
  /** The deal to start on, when the form is opened from that deal's own page. */
  initialLeadId?: number | null;
}) {
  const [deal, setDeal] = useState<PickableLead | null>(null);
  const leadId = deal ? String(deal.id) : '';

  useEffect(() => {
    if (isOpen && initialLeadId && !deal) {
      const requested = leads.find((lead) => lead.id === initialLeadId);
      if (requested) setDeal(requested);
    }
  }, [isOpen, initialLeadId]);

  /* A different deal is a different clinic: its size and package must not carry over. */
  const chooseDeal = (next: PickableLead | null) => {
    setDeal(next);
    setPackageId('');
    setDoctors('');
    setBranches('');
    setSizing(null);
    setAdditionalUsers(0);
    setErrors({});
  };

  const [packageId, setPackageId] = useState('');
  const [term, setTerm] = useState<string>(DEFAULT_TERM);
  /* How big this clinic is, which decides what each package costs for them. */
  const [doctors, setDoctors] = useState<number | ''>('');
  const [branches, setBranches] = useState<number | ''>('');
  const [sizing, setSizing] = useState<PlanSizing | null>(null);
  const [additionalUsers, setAdditionalUsers] = useState(0);
  const [addonIds, setAddonIds] = useState<number[]>([]);
  const [notes, setNotes] = useState('');
  const [terms, setTerms] = useState('');
  const [processing, setProcessing] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  /*
   * Once the deal is chosen the server says which packages it may be sold — its
   * own specialty's and the general ones — and only those are offered. A Dental
   * clinic is not shown the Physio package to pick; the server refuses it anyway.
   */
  const offeredPackages = useMemo(
    () => (sizing ? packages.filter((p) => sizing.options.some((option) => option.plan_id === p.id)) : packages),
    [packages, sizing],
  );

  const selectedPackage = useMemo(
    () => packages.find((p) => String(p.id) === packageId) ?? null,
    [packages, packageId],
  );

  /*
   * The package priced for this clinic. Each doctor or branch beyond what the
   * package includes is charged at that package's own rate, so the figure here
   * follows the clinic instead of being the catalogue price whatever its size.
   */
  const selectedOption = useMemo(
    () => sizing?.options.find((option) => String(option.plan_id) === packageId) ?? null,
    [sizing, packageId],
  );

  /* Fetch every package priced for the chosen deal, and again when the clinic's size is changed. */
  useEffect(() => {
    if (!leadId) {
      setSizing(null);
      return;
    }

    const params = new URLSearchParams();
    if (doctors !== '') params.set('doctors', String(doctors));
    if (branches !== '') params.set('branches', String(branches));

    const timer = window.setTimeout(async () => {
      try {
        const res = await fetch(`${route('company.crm.quotations.plan-options', leadId)}?${params.toString()}`, {
          headers: { Accept: 'application/json' },
        });
        if (!res.ok) return;
        const data: PlanSizing = await res.json();
        setSizing(data);
        /* First time through, show what is recorded on the deal rather than an empty box. */
        setDoctors((current) => (current === '' ? (data.recorded_doctors ?? '') : current));
        setBranches((current) => (current === '' ? data.branches : current));
        /* A rep who has not chosen yet starts on the package this clinic trialled, if it can be priced for them. */
        const trialled = data.options.find((option) => option.plan_id === data.trial_plan_id && option.can_price);
        if (trialled) setPackageId((current) => (current === '' ? String(trialled.plan_id) : current));
      } catch {
        setSizing(null);
      }
    }, 250);

    return () => window.clearTimeout(timer);
  }, [leadId, doctors, branches]);

  /* The same arithmetic the server prices with: catalogue prices are per month, billed for the whole term. */
  const months = termMonths(term);
  const periods = months / periodMonths(selectedPackage?.billingPeriod);
  const money = (value: number) => Math.round(value * 100) / 100;
  const packageBaseTotal = selectedOption
    ? money(selectedOption.base * periods) + money((selectedOption.total - selectedOption.base) * months)
    : money((selectedPackage?.price ?? 0) * periods);
  const additionalUsersTotal = selectedPackage?.additionalUserPrice
    ? additionalUsers * money(selectedPackage.additionalUserPrice * periods)
    : 0;
  const addonAmount = (addon: PickableAddon) => (addon.oneTime ? addon.price : money(addon.price * months));
  const addonsTotal = addons
    .filter((a) => addonIds.includes(a.id))
    .reduce((sum, a) => sum + addonAmount(a), 0);
  const subtotal = packageBaseTotal + additionalUsersTotal + addonsTotal;
  const gstIncluded = sizing?.prices_include_gst !== false;
  const termLabel = TERMS.find((item) => item.value === term)?.label ?? '';

  const close = () => {
    setDeal(null);
    setPackageId('');
    setTerm(DEFAULT_TERM);
    setDoctors('');
    setBranches('');
    setSizing(null);
    setAdditionalUsers(0);
    setAddonIds([]);
    setNotes('');
    setTerms('');
    setErrors({});
    onClose();
  };

  const toggleAddon = (id: number) =>
    setAddonIds((current) => (current.includes(id) ? current.filter((a) => a !== id) : [...current, id]));

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!leadId) return;

    if (!packageId) {
      setErrors({ company_plan_id: 'Choose the package being sold — the price comes from it.' });
      return;
    }

    /* A package is priced for the clinic's size, so quoting one without knowing the doctors would quote too little. */
    if (packageId && doctors === '') {
      setErrors({ doctors: 'Enter how many doctors this clinic has — the package is priced for it.' });
      return;
    }

    setProcessing(true);

    router.post(
      route('company.crm.quotations.store'),
      {
        lead_id: leadId,
        company_plan_id: packageId,
        billing_cycle: term,
        doctors: packageId && doctors !== '' ? doctors : undefined,
        branches: packageId && branches !== '' ? branches : undefined,
        additional_users: selectedPackage?.additionalUserPrice ? additionalUsers : undefined,
        addon_ids: addonIds.length > 0 ? addonIds : undefined,
        notes,
        terms,
      },
      {
        preserveScroll: true,
        onSuccess: close,
        onError: (e) => setErrors(e as Record<string, string>),
        onFinish: () => setProcessing(false),
      },
    );
  };

  return (
    <CrmModal
      open={isOpen}
      onClose={close}
      title="New quotation"
      description="Pick the package being sold. The price comes from it, so every quote for it matches."
      size="lg"
    >
      <form onSubmit={submit} className="space-y-5">
        <CrmFormField label="Deal" error={errors.lead_id} required>
          <DealPicker deals={leads} value={deal} onChange={chooseDeal} />
        </CrmFormField>

        {leadId && sizing && (
          <div className="rounded-2xl bg-ovs-crm-surface-inset p-3">
            <p className="mb-2 text-xs font-medium uppercase tracking-wide text-ovs-crm-text-secondary">This clinic</p>
            <div className="grid grid-cols-2 gap-3">
              <CrmFormField label="Doctors" error={errors.doctors} hint={sizing.recorded_doctors === null ? 'Not recorded on the deal — enter it.' : 'From the deal.'}>
                <CrmInput
                  type="number"
                  min={0}
                  value={doctors}
                  onChange={(e) => setDoctors(e.target.value === '' ? '' : Math.max(0, parseInt(e.target.value, 10) || 0))}
                />
              </CrmFormField>
              <CrmFormField label="Branches" hint="Sites the clinic runs.">
                <CrmInput
                  type="number"
                  min={1}
                  value={branches}
                  onChange={(e) => setBranches(e.target.value === '' ? '' : Math.max(1, parseInt(e.target.value, 10) || 1))}
                />
              </CrmFormField>
            </div>
            <p className="mt-2 text-xs text-ovs-crm-text-secondary">
              Each package is priced for this size below. A doctor or branch beyond what a package includes is added from the add-ons you have set up.
            </p>
          </div>
        )}

        {packages.length > 0 && (
          <div className="rounded-2xl bg-ovs-crm-surface-inset p-3">
            <CrmFormField label="Package" error={errors.company_plan_id ?? errors.items} hint="The price comes from the package. A discount is asked for on the quotation afterwards.">
              <CrmSelect value={packageId} onChange={(e) => { setPackageId(e.target.value); setAdditionalUsers(0); }}>
                <option value="">Choose a package</option>
                {offeredPackages.map((pkg) => {
                  const option = sizing?.options.find((o) => o.plan_id === pkg.id);

                  return (
                    <option key={pkg.id} value={pkg.id} disabled={option ? !option.can_price : false}>
                      {pkg.name} — {inr(option ? option.total : pkg.price)} ({pkg.billingPeriod})
                      {option?.recommended ? ' · Recommended' : ''}
                      {option && !option.can_price ? ' · too small for this clinic' : ''}
                    </option>
                  );
                })}
              </CrmSelect>
            </CrmFormField>

            <div className="mt-3">
              <CrmFormField label="For how long" error={errors.billing_cycle} hint="The whole term is paid up front, and access lasts as long.">
                <CrmSelect value={term} onChange={(e) => setTerm(e.target.value)}>
                  {TERMS.map((item) => (
                    <option key={item.value} value={item.value}>
                      {item.label}
                    </option>
                  ))}
                </CrmSelect>
              </CrmFormField>
            </div>

            {sizing && sizing.options.some((option) => !option.can_price) && (
              <p className="mt-2 text-xs text-ovs-semantic-warning">
                {[...new Set(sizing.options.filter((option) => !option.can_price).flatMap((option) => option.problems))].slice(0, 2).join(' ')}
                {' '}Add that add-on in Packages to sell it.
              </p>
            )}

            {selectedOption && (selectedOption.extra_doctors > 0 || selectedOption.extra_branches > 0) && (
              <p className="mt-2 rounded-xl bg-ovs-crm-surface px-3 py-2 text-xs text-ovs-crm-text-secondary">
                {inr(selectedOption.base)} for the package
                {selectedOption.extra_doctors > 0 ? ` + ${selectedOption.extra_doctors} extra ${selectedOption.extra_doctors === 1 ? 'doctor' : 'doctors'} (add-on)` : ''}
                {selectedOption.extra_branches > 0 ? ` + ${selectedOption.extra_branches} extra ${selectedOption.extra_branches === 1 ? 'branch' : 'branches'} (add-on)` : ''}
                {' '}= <span className="font-medium text-ovs-crm-text-primary">{inr(selectedOption.total)}</span> a month
              </p>
            )}

            {selectedPackage && (
              <div className="mt-3 space-y-3 border-t border-ovs-crm-border pt-3">
                {selectedPackage.description && (
                  <p className="text-xs text-ovs-crm-text-secondary">{selectedPackage.description}</p>
                )}
                <p className="text-xs text-ovs-crm-text-secondary">
                  Includes {selectedPackage.maxUsers} {selectedPackage.maxUsers === 1 ? 'user' : 'users'}.
                </p>

                {selectedPackage.additionalUserPrice !== null && (
                  <CrmFormField label="Additional users" hint={`${inr(selectedPackage.additionalUserPrice)} per extra user, beyond the ${selectedPackage.maxUsers} included.`}>
                    <CrmInput
                      type="number"
                      min={0}
                      step="1"
                      value={additionalUsers}
                      onChange={(e) => setAdditionalUsers(Math.max(0, parseInt(e.target.value, 10) || 0))}
                      className="w-32"
                    />
                  </CrmFormField>
                )}

                {addons.length > 0 && (
                  <div>
                    <p className="mb-1.5 text-xs font-medium uppercase tracking-wide text-ovs-crm-text-secondary">Add-ons</p>
                    <div className="space-y-1.5">
                      {addons.map((addon) => (
                        <label key={addon.id} className="flex items-center justify-between gap-2 rounded-xl bg-ovs-crm-surface px-3 py-2 text-sm">
                          <span className="flex items-center gap-2">
                            <input
                              type="checkbox"
                              checked={addonIds.includes(addon.id)}
                              onChange={() => toggleAddon(addon.id)}
                              className="h-4 w-4 rounded border-ovs-crm-border-strong"
                            />
                            {addon.name}
                          </span>
                          <span className="tabular-nums text-ovs-crm-text-secondary">
                            {inr(addon.price)}
                            {addon.oneTime ? ' once' : ' a month'}
                          </span>
                        </label>
                      ))}
                    </div>
                  </div>
                )}
              </div>
            )}
          </div>
        )}

        <div>
          <div className="mt-3 space-y-1 border-t border-ovs-crm-border pt-3 text-sm">
            {selectedPackage && (
              <SummaryRow label={`${selectedPackage.name} · ${termLabel}`} value={inr(packageBaseTotal)} />
            )}
            {selectedPackage && additionalUsersTotal > 0 && (
              <SummaryRow label={`Additional users (+${additionalUsers})`} value={inr(additionalUsersTotal)} />
            )}
            {addonsTotal > 0 && <SummaryRow label="Add-ons" value={inr(addonsTotal)} />}
            <div className="flex items-baseline justify-between pt-1.5">
              <span className="text-xs font-medium text-ovs-crm-text-secondary">
                Total for {termLabel} · {gstIncluded ? 'GST included' : 'before tax'}
              </span>
              <span className="text-base font-semibold tabular-nums text-ovs-crm-text-primary">{inr(subtotal)}</span>
            </div>
          </div>
        </div>

        <CrmFormField label="Notes" error={errors.notes} hint="Internal. Not shown to the customer.">
          <CrmTextarea rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
        </CrmFormField>

        <CrmFormField label="Terms" error={errors.terms} hint="Appears on the quotation the customer receives.">
          <CrmTextarea rows={2} value={terms} onChange={(e) => setTerms(e.target.value)} />
        </CrmFormField>

        <CrmActionBar inPopup>
          <CrmButton type="button" tone="ghost" onClick={close}>Cancel</CrmButton>
          <CrmButton type="submit" tone="primary" disabled={processing || !leadId}>
            {processing ? 'Saving…' : 'Create draft'}
          </CrmButton>
        </CrmActionBar>
      </form>
    </CrmModal>
  );
}

function SummaryRow({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-baseline justify-between text-xs text-ovs-crm-text-secondary">
      <span>{label}</span>
      <span className="tabular-nums">{value}</span>
    </div>
  );
}
