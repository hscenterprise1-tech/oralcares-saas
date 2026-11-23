import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { CrmModal } from '@/pages/Company/design/CrmOverlay';
import { CrmButton } from '@/pages/Company/design/CrmControls';
import { Input } from '@/pages/Company/design/CrmFormPrimitives';
import { Addon, AddonOption } from '../types';

interface AddonFormModalProps {
  isOpen: boolean;
  onClose: () => void;
  addon?: Addon | null;
  entitlementOptions: AddonOption[];
}

const BASES: Array<{ value: Addon['pricing_basis']; label: string }> = [
  { value: 'per_month', label: 'Per month' },
  { value: 'per_user', label: 'Per user' },
  { value: 'flat', label: 'One-time / flat' },
];

export const AddonFormModal: React.FC<AddonFormModalProps> = ({ isOpen, onClose, addon, entitlementOptions }) => {
  const isEditing = !!addon;

  const { data, setData, post, put, transform, processing, errors, reset } = useForm({
    name: '',
    type: '',
    entitlement: '',
    price: 0,
    pricing_basis: 'per_month' as Addon['pricing_basis'],
    is_active: true,
  });

  /* An empty select means "grants nothing", which the server stores as null. */
  transform((form) => ({ ...form, entitlement: form.entitlement || null, type: form.type || null }));

  useEffect(() => {
    if (!isOpen) return;
    if (addon) {
      setData({
        name: addon.name,
        type: addon.type ?? '',
        entitlement: addon.entitlement ?? '',
        price: addon.price,
        pricing_basis: addon.pricing_basis,
        is_active: addon.is_active,
      });
    } else {
      reset();
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isOpen, addon]);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const options = { preserveScroll: true, onSuccess: () => { reset(); onClose(); } };

    if (isEditing && addon) {
      put(route('company.admin.addons.update', addon.id), options);
    } else {
      post(route('company.admin.addons.store'), options);
    }
  };

  return (
    <CrmModal
      open={isOpen}
      onClose={onClose}
      title={isEditing ? 'Edit add-on' : 'Create add-on'}
      description="Sold on top of a plan. The entitlement decides what buying it actually grants."
      footer={
        <>
          <CrmButton tone="ghost" onClick={onClose}>Cancel</CrmButton>
          <CrmButton tone="primary" type="submit" form="addon-form" disabled={processing || !data.name.trim()}>
            {processing && <Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden="true" />}
            {isEditing ? 'Save changes' : 'Create add-on'}
          </CrmButton>
        </>
      }
    >
      <form id="addon-form" onSubmit={handleSubmit} className="space-y-5">
        <div className="space-y-1.5">
          <label className="block text-2xs font-bold uppercase tracking-wider text-ovs-crm-text-secondary">
            Name <span className="text-ovs-crm-danger">*</span>
          </label>
          <Input value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="e.g. Extra branch" />
          {errors.name && <p className="text-2xs text-ovs-crm-danger mt-1">{errors.name}</p>}
        </div>

        <div className="space-y-1.5">
          <label className="block text-2xs font-bold uppercase tracking-wider text-ovs-crm-text-secondary">Grants</label>
          <select
            value={data.entitlement}
            onChange={(e) => setData('entitlement', e.target.value)}
            className="w-full h-9 px-2.5 text-[11.5px] rounded-[16px] bg-ovs-crm-surface-inset text-ovs-crm-text-primary focus:ring-1 focus:ring-ovs-crm-text-primary focus:outline-none cursor-pointer"
          >
            <option value="">Nothing — a service such as support or AMC</option>
            {entitlementOptions.map((option) => (
              <option key={option.value} value={option.value}>{option.label}</option>
            ))}
          </select>
          {errors.entitlement && <p className="text-2xs text-ovs-crm-danger mt-1">{errors.entitlement}</p>}
          <p className="text-2xs text-ovs-crm-text-muted">
            Logins, branches and storage raise that limit by the quantity bought. A module is switched on for the contract.
          </p>
        </div>

        <div className="grid grid-cols-2 gap-3">
          <div className="space-y-1.5">
            <label className="block text-2xs font-bold uppercase tracking-wider text-ovs-crm-text-secondary">Price (₹)</label>
            <Input type="number" min={0} value={data.price} onChange={(e) => setData('price', parseFloat(e.target.value) || 0)} />
            {errors.price && <p className="text-2xs text-ovs-crm-danger mt-1">{errors.price}</p>}
          </div>
          <div className="space-y-1.5">
            <label className="block text-2xs font-bold uppercase tracking-wider text-ovs-crm-text-secondary">Charged</label>
            <select
              value={data.pricing_basis}
              onChange={(e) => setData('pricing_basis', e.target.value as Addon['pricing_basis'])}
              className="w-full h-9 px-2.5 text-[11.5px] rounded-[16px] bg-ovs-crm-surface-inset text-ovs-crm-text-primary focus:ring-1 focus:ring-ovs-crm-text-primary focus:outline-none cursor-pointer"
            >
              {BASES.map((basis) => (
                <option key={basis.value} value={basis.value}>{basis.label}</option>
              ))}
            </select>
          </div>
        </div>

        <label className="flex items-center gap-2 text-2xs text-ovs-crm-text-primary cursor-pointer">
          <input
            type="checkbox"
            checked={data.is_active}
            onChange={(e) => setData('is_active', e.target.checked)}
            className="h-3.5 w-3.5 rounded border-ovs-crm-border"
          />
          For sale — can be quoted and attached to contracts
        </label>
      </form>
    </CrmModal>
  );
};
