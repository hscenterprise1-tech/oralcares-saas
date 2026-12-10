import React, { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { CrmActionBar, CrmModal, CrmButton, CrmFormField, CrmInput, CrmSelect, CrmTextarea, inr } from '@/pages/Company/design';
import { TERMS, periodMonths, termMonths, type PlanSizing } from '../../Commercial/commercial';

/*
 * Revise a quotation — see `QuotationController::revise()`.
 *
 * A revision is the package again: the same or a different one, for the
 * clinic's size. The price comes from the package, never from a figure typed
 * here, so two quotations for one package always agree. Add-ons and extra
 * seats already on the quotation carry over; a lower price is asked for as a
 * discount on the new version.
 */
export function QuotationReviseModal({
  isOpen,
  onClose,
  quotationId,
  quotationNumber,
  currentTerm,
  leadId,
}: {
  isOpen: boolean;
  onClose: () => void;
  quotationId: number;
  quotationNumber: string;
  /** How long the version being revised is sold for. */
  currentTerm: string;
  leadId: number;
}) {
  const [packageId, setPackageId] = useState('');
  /* Empty until picked, so the version being revised keeps its own term. */
  const [pickedTerm, setPickedTerm] = useState('');
  const term = pickedTerm || currentTerm;
  const [doctors, setDoctors] = useState<number | ''>('');
  const [branches, setBranches] = useState<number | ''>('');
  const [sizing, setSizing] = useState<PlanSizing | null>(null);
  const [notes, setNotes] = useState('');
  const [terms, setTerms] = useState('');
  const [processing, setProcessing] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const close = () => {
    setPackageId('');
    setPickedTerm('');
    setDoctors('');
    setBranches('');
    setSizing(null);
    setNotes('');
    setTerms('');
    setErrors({});
    onClose();
  };

  /* Every package the deal may be sold, priced for the clinic's size, and again when that is changed. */
  useEffect(() => {
    if (!isOpen) return;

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
        setDoctors((current) => (current === '' ? (data.recorded_doctors ?? '') : current));
        setBranches((current) => (current === '' ? data.branches : current));
      } catch {
        setSizing(null);
      }
    }, 250);

    return () => window.clearTimeout(timer);
  }, [isOpen, leadId, doctors, branches]);

  const selected = sizing?.options.find((option) => String(option.plan_id) === packageId) ?? null;
  const months = termMonths(term);
  const selectedTotal = selected
    ? Math.round((selected.base * (months / periodMonths(selected.billing_period)) + (selected.total - selected.base) * months) * 100) / 100
    : null;
  const termLabel = TERMS.find((item) => item.value === term)?.label ?? '';

  const submit = (e: React.FormEvent) => {
    e.preventDefault();

    if (!packageId) {
      setErrors({ company_plan_id: 'Choose the package being sold — the price comes from it.' });
      return;
    }

    setProcessing(true);

    router.post(
      route('company.crm.quotations.revise', quotationId),
      {
        company_plan_id: packageId,
        billing_cycle: term,
        doctors: doctors === '' ? undefined : doctors,
        branches: branches === '' ? undefined : branches,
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
      title={`Revise ${quotationNumber}`}
      description="Creates a new version from a package. The current version is kept in history, unchanged."
      size="lg"
    >
      <form onSubmit={submit} className="space-y-5">
        {errors.quotation && (
          <p className="rounded-xl bg-ovs-crm-accent-coral-soft px-3 py-2 text-xs text-ovs-crm-accent-coral-text">
            {errors.quotation}
          </p>
        )}

        <div className="grid grid-cols-2 gap-3">
          <CrmFormField label="Doctors" error={errors.doctors} hint="Decides what each package costs.">
            <CrmInput
              type="number"
              min={0}
              value={doctors}
              onChange={(e) => setDoctors(e.target.value === '' ? '' : Math.max(0, parseInt(e.target.value, 10) || 0))}
            />
          </CrmFormField>
          <CrmFormField label="Branches" error={errors.branches}>
            <CrmInput
              type="number"
              min={0}
              value={branches}
              onChange={(e) => setBranches(e.target.value === '' ? '' : Math.max(0, parseInt(e.target.value, 10) || 0))}
            />
          </CrmFormField>
        </div>

        <CrmFormField label="Package" error={errors.company_plan_id} hint="The price comes from the package. A discount is asked for on the new version.">
          <CrmSelect value={packageId} onChange={(e) => setPackageId(e.target.value)}>
            <option value="">Choose a package</option>
            {(sizing?.options ?? []).map((option) => (
              <option key={option.plan_id} value={option.plan_id} disabled={!option.can_price}>
                {option.name} — {inr(option.total)} ({option.billing_period}){option.recommended ? ' · Recommended' : ''}
                {!option.can_price ? ' · too small for this clinic' : ''}
              </option>
            ))}
          </CrmSelect>
        </CrmFormField>

        <CrmFormField label="For how long" error={errors.billing_cycle} hint="The whole term is paid up front, and access lasts as long.">
          <CrmSelect value={term} onChange={(e) => setPickedTerm(e.target.value)}>
            {TERMS.map((item) => (
              <option key={item.value} value={item.value}>
                {item.label}
              </option>
            ))}
          </CrmSelect>
        </CrmFormField>

        <div className="flex items-baseline justify-between border-t border-ovs-crm-border pt-3">
          <span className="text-xs font-medium text-ovs-crm-text-secondary">
            Package price for {termLabel} · {sizing?.prices_include_gst === false ? 'before tax' : 'GST included'}
          </span>
          <span className="text-base font-semibold tabular-nums text-ovs-crm-text-primary">{selectedTotal !== null ? inr(selectedTotal) : '—'}</span>
        </div>

        <CrmFormField label="Notes" error={errors.notes} hint="Internal. Not shown to the customer.">
          <CrmTextarea rows={2} value={notes} onChange={(e) => setNotes(e.target.value)} />
        </CrmFormField>

        <CrmFormField label="Terms" error={errors.terms} hint="Appears on the quotation the customer receives.">
          <CrmTextarea rows={2} value={terms} onChange={(e) => setTerms(e.target.value)} />
        </CrmFormField>

        <CrmActionBar inPopup>
          <CrmButton type="button" tone="ghost" onClick={close}>Cancel</CrmButton>
          <CrmButton type="submit" tone="primary" loading={processing} disabled={!packageId}>
            Save as new version
          </CrmButton>
        </CrmActionBar>
      </form>
    </CrmModal>
  );
}
