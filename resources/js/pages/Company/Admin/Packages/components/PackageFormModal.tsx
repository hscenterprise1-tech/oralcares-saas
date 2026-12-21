import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { CrmModal } from '@/pages/Company/design/CrmOverlay';
import { CrmButton } from '@/pages/Company/design/CrmControls';
import { Input, Switch } from '@/pages/Company/design/CrmFormPrimitives';
import { CompanyFeatureOption, Package, SpecialtyModuleOption } from '../types';

interface PackageFormModalProps {
  isOpen: boolean;
  onClose: () => void;
  pkg?: Package | null;
  features: CompanyFeatureOption[];
  specialtyModules: SpecialtyModuleOption[];
  /** Whether the price typed here already holds the GST, as billing treats it. */
  pricesIncludeGst?: boolean;
  gstRate?: number;
}

/** What every package gets when no module is ticked — the server's `EntitlementResolver::FALLBACK_MODULES`. */
const STARTER_MODULES = ['appointments', 'patients', 'billing'];

/** The modules, in the order and groups a person thinks of them, not alphabetically. */
const MODULE_GROUPS: { title: string; keys: string[] }[] = [
  { title: 'Everyday running', keys: ['appointments', 'patients', 'billing'] },
  { title: 'Clinical', keys: ['emr', 'lab', 'xray', 'inventory'] },
  { title: 'Reach and reports', keys: ['whatsapp', 'analytics'] },
];

const rupees = (value: number) => `₹${new Intl.NumberFormat('en-IN').format(value || 0)}`;

const Section: React.FC<{ title: string; note?: string; children: React.ReactNode }> = ({ title, note, children }) => (
  <section className="rounded-[20px] border border-ovs-crm-border bg-ovs-crm-surface-inset p-4 space-y-3">
    <div>
      <h3 className="text-[13px] font-semibold text-ovs-crm-text-primary">{title}</h3>
      {note && <p className="mt-0.5 text-2xs text-ovs-crm-text-muted">{note}</p>}
    </div>
    {children}
  </section>
);

const Field: React.FC<{ label: string; hint?: string; error?: string; required?: boolean; children: React.ReactNode }> = ({ label, hint, error, required, children }) => (
  <div className="space-y-1">
    <label className="block text-[12px] font-semibold text-ovs-crm-text-primary">
      {label} {required && <span className="text-ovs-crm-danger">*</span>}
    </label>
    {children}
    {hint && ! error && <p className="text-2xs text-ovs-crm-text-muted">{hint}</p>}
    {error && <p className="text-2xs text-ovs-crm-danger">{error}</p>}
  </div>
);

export const PackageFormModal: React.FC<PackageFormModalProps> = ({ isOpen, onClose, pkg, features, specialtyModules, pricesIncludeGst = true, gstRate = 18 }) => {
  const isEditing = !!pkg;

  const blank = {
    name: '',
    description: '',
    price: 0,
    billing_period: 'monthly' as 'monthly' | 'yearly',
    max_users: 5,
    additional_user_price: null as number | null,
    max_doctors: 2,
    max_staff: null as number | null,
    max_branches: 1,
    storage_limit_gb: 10,
    is_active: true,
    is_trial_available: true,
    trial_duration_days: 14,
    module_keys: [...STARTER_MODULES] as string[],
  };

  const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm(blank);

  useEffect(() => {
    if (!isOpen) return;
    clearErrors();
    if (pkg) {
      setData({
        name: pkg.name,
        description: pkg.description ?? '',
        price: pkg.price,
        billing_period: pkg.billing_period,
        max_users: pkg.max_users,
        additional_user_price: pkg.additional_user_price,
        max_doctors: pkg.max_doctors,
        max_staff: pkg.max_staff,
        max_branches: pkg.max_branches,
        storage_limit_gb: pkg.storage_limit_gb,
        is_active: pkg.is_active,
        is_trial_available: pkg.is_trial_available,
        trial_duration_days: pkg.trial_duration_days,
        module_keys: pkg.module_keys,
      });
    } else {
      setData(blank);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [isOpen, pkg]);

  /*
   * The specialty this package sells is its own choice, held in the same
   * `module_keys` the server reads but never mixed in with the ordinary modules.
   * Picking one replaces the other; General removes both.
   */
  const specialtyKeys = specialtyModules.map((option) => option.key);
  const sellsSpecialty = data.module_keys.find((key) => specialtyKeys.includes(key)) ?? '';
  const specialtyLabel = specialtyModules.find((option) => option.key === sellsSpecialty)?.label ?? null;

  const chooseSpecialty = (key: string) => {
    setData('module_keys', [...data.module_keys.filter((existing) => ! specialtyKeys.includes(existing)), ...(key ? [key] : [])]);
  };

  const toggleModule = (key: string) => {
    setData('module_keys', data.module_keys.includes(key)
      ? data.module_keys.filter((k) => k !== key)
      : [...data.module_keys, key]);
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    const options = { preserveScroll: true, onSuccess: () => { reset(); onClose(); } };
    if (isEditing && pkg) {
      put(route('company.admin.packages.update', pkg.id), options);
    } else {
      post(route('company.admin.packages.store'), options);
    }
  };

  const featureByKey = new Map(features.map((feature) => [feature.key, feature]));
  const grouped = MODULE_GROUPS.map((group) => ({ ...group, items: group.keys.map((key) => featureByKey.get(key)).filter(Boolean) as CompanyFeatureOption[] }));
  const known = new Set(MODULE_GROUPS.flatMap((group) => group.keys));
  const otherModules = features.filter((feature) => ! known.has(feature.key));
  const staffRoom = Math.max(0, data.max_users - data.max_doctors);
  const doctorsOverUsers = data.max_doctors > data.max_users;
  const per = data.billing_period === 'yearly' ? 'year' : 'month';
  const moduleCount = data.module_keys.filter((key) => ! specialtyKeys.includes(key)).length;

  const moduleRow = (feature: CompanyFeatureOption) => (
    <label key={feature.key} className="flex items-start gap-2.5 rounded-[12px] px-2 py-1.5 hover:bg-white cursor-pointer">
      <input
        type="checkbox"
        checked={data.module_keys.includes(feature.key)}
        onChange={() => toggleModule(feature.key)}
        className="mt-0.5 h-4 w-4 rounded border-ovs-crm-border text-ovs-crm-text-primary focus:ring-1 focus:ring-ovs-crm-text-primary"
      />
      <span>
        <span className="block text-[12.5px] font-medium text-ovs-crm-text-primary">{feature.name}</span>
        {feature.description && <span className="block text-2xs text-ovs-crm-text-muted">{feature.description}</span>}
      </span>
    </label>
  );

  return (
    <CrmModal
      open={isOpen}
      onClose={onClose}
      title={isEditing ? 'Edit package' : 'Create package'}
      description="Trials and quotations are built against this. Fill it top to bottom."
      footer={
        <>
          <CrmButton tone="ghost" onClick={onClose}>Cancel</CrmButton>
          <CrmButton
            tone="primary"
            type="submit"
            form="package-form"
            disabled={processing || !data.name.trim() || doctorsOverUsers}
          >
            {processing && <Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden="true" />}
            {isEditing ? 'Save changes' : 'Create package'}
          </CrmButton>
        </>
      }
    >
      <form id="package-form" onSubmit={handleSubmit} className="space-y-4">
        <Section title="1. Name and who it is for">
          <Field label="Package name" required error={errors.name}>
            <Input value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="e.g. Dental Starter" />
          </Field>
          <Field label="Short description" hint="Shown to your sales team when they pick a package." error={errors.description}>
            <Input value={data.description} onChange={(e) => setData('description', e.target.value)} placeholder="Optional" />
          </Field>
          <div role="radiogroup" aria-label="Who this package is for" className="space-y-1.5">
            <span className="block text-[12px] font-semibold text-ovs-crm-text-primary">Sold to</span>
            <div className="grid grid-cols-3 gap-2">
              {[{ key: '', label: 'Any clinic', note: 'General', hue: '#6B7488' },
                ...specialtyModules.map((option, index) => ({ key: option.key, label: option.label, note: 'Only these clinics', hue: ['#2AA79B', '#7C6FE0', '#2F6BE4'][index % 3] }))].map((choice) => {
                const selected = sellsSpecialty === choice.key;

                return (
                  <button
                    key={choice.key || 'general'}
                    type="button"
                    role="radio"
                    aria-checked={selected}
                    onClick={() => chooseSpecialty(choice.key)}
                    className={`rounded-[16px] border-2 px-3 py-2.5 text-left transition-colors ${selected ? '' : 'border-transparent bg-white hover:bg-white/70'}`}
                    style={selected ? { borderColor: choice.hue, backgroundColor: `${choice.hue}14` } : undefined}
                  >
                    <span className="flex items-center gap-1.5 text-[12.5px] font-semibold text-ovs-crm-text-primary">
                      <span className="h-2 w-2 rounded-full" style={{ backgroundColor: choice.hue }} aria-hidden="true" />
                      {choice.label}
                    </span>
                    <span className="mt-0.5 block text-2xs text-ovs-crm-text-muted">{choice.note}</span>
                  </button>
                );
              })}
            </div>
            {errors.module_keys && <p className="text-2xs text-ovs-crm-danger">{errors.module_keys}</p>}
          </div>
        </Section>

        <Section title="2. Price" note={pricesIncludeGst ? "Enter what the clinic pays, GST included. A quotation shows the GST inside it." : `Enter the price before GST. ${gstRate}% GST is added on top on a quotation and an invoice.`}>
          <div className="grid grid-cols-2 gap-3">
            <Field label={`Price per ${per} (₹)`} error={errors.price}>
              <Input type="number" min={0} value={data.price} onChange={(e) => setData('price', parseFloat(e.target.value) || 0)} />
            </Field>
            <Field label="Billed" error={errors.billing_period}>
              <div className="grid grid-cols-2 gap-2">
                {(['monthly', 'yearly'] as const).map((period) => (
                  <button
                    key={period}
                    type="button"
                    onClick={() => setData('billing_period', period)}
                    aria-pressed={data.billing_period === period}
                    className={`h-9 rounded-[16px] text-[12px] font-semibold ${data.billing_period === period ? 'bg-ovs-crm-text-primary text-white' : 'bg-white text-ovs-crm-text-primary'}`}
                  >
                    {period === 'monthly' ? 'Monthly' : 'Yearly'}
                  </button>
                ))}
              </div>
            </Field>
          </div>
        </Section>

        <Section title="3. Logins and limits" note="Doctors are counted inside Total logins. Customers cannot add more than this without buying an add-on.">
          <div className="grid grid-cols-2 gap-3">
            <Field label="Doctors" hint="Logins that treat patients." error={errors.max_doctors}>
              <Input type="number" min={1} value={data.max_doctors} onChange={(e) => setData('max_doctors', parseInt(e.target.value, 10) || 1)} />
            </Field>
            <Field label="Total logins" hint="Everyone who can sign in, doctors included." error={errors.max_users}>
              <Input type="number" min={1} value={data.max_users} onChange={(e) => setData('max_users', parseInt(e.target.value, 10) || 1)} />
            </Field>
            <Field label="Other staff limit (optional)" hint={`Blank means up to ${staffRoom} (total logins minus doctors).`} error={errors.max_staff}>
              <Input
                type="number"
                min={0}
                value={data.max_staff ?? ''}
                placeholder="Same as above"
                onChange={(e) => setData('max_staff', e.target.value === '' ? null : parseInt(e.target.value, 10) || 0)}
              />
            </Field>
            <Field label="Extra login price (₹ per month)" hint="Blank means extra logins are not sold." error={errors.additional_user_price}>
              <Input
                type="number"
                min={0}
                value={data.additional_user_price ?? ''}
                placeholder="Not sold"
                onChange={(e) => setData('additional_user_price', e.target.value === '' ? null : parseFloat(e.target.value) || 0)}
              />
            </Field>
            <Field label="Branches" error={errors.max_branches}>
              <Input type="number" min={1} value={data.max_branches} onChange={(e) => setData('max_branches', parseInt(e.target.value, 10) || 1)} />
            </Field>
            <Field label="Storage (GB)" error={errors.storage_limit_gb}>
              <Input type="number" min={1} value={data.storage_limit_gb} onChange={(e) => setData('storage_limit_gb', parseInt(e.target.value, 10) || 1)} />
            </Field>
          </div>
          {doctorsOverUsers && (
            <p className="rounded-[12px] bg-amber-50 px-3 py-2 text-[12px] font-medium text-amber-800" role="alert">
              Doctors ({data.max_doctors}) cannot be more than total logins ({data.max_users}).
            </p>
          )}
        </Section>

        <Section
          title="4. What is included"
          note={specialtyLabel ? `${specialtyLabel} tools come with this package automatically. Tick the rest.` : 'Tick what this package gives. Any clinic can use these.'}
        >
          <div className="space-y-3">
            {grouped.map((group) => (
              <div key={group.title}>
                <p className="mb-1 text-2xs font-bold uppercase tracking-wider text-ovs-crm-text-secondary">{group.title}</p>
                <div className="grid gap-0.5">{group.items.map(moduleRow)}</div>
              </div>
            ))}
            {otherModules.length > 0 && (
              <div>
                <p className="mb-1 text-2xs font-bold uppercase tracking-wider text-ovs-crm-text-secondary">More</p>
                <div className="grid gap-0.5">{otherModules.map(moduleRow)}</div>
              </div>
            )}
          </div>
        </Section>

        <Section title="5. Trial and availability">
          <div className="flex items-center justify-between gap-3">
            <div>
              <span className="block text-[12.5px] font-medium text-ovs-crm-text-primary">Offer a free trial</span>
              <span className="block text-2xs text-ovs-crm-text-muted">Your team can start a trial of this package for a lead.</span>
            </div>
            <Switch checked={data.is_trial_available} onCheckedChange={(v) => setData('is_trial_available', v)} />
          </div>
          {data.is_trial_available && (
            <Field label="Trial length (days)" hint="Default only. A trial can be set to a different length." error={errors.trial_duration_days}>
              <Input
                type="number"
                min={1}
                max={90}
                value={data.trial_duration_days}
                onChange={(e) => setData('trial_duration_days', parseInt(e.target.value, 10) || 14)}
              />
            </Field>
          )}
          <div className="flex items-center justify-between gap-3 border-t border-ovs-crm-border pt-3">
            <div>
              <span className="block text-[12.5px] font-medium text-ovs-crm-text-primary">On offer</span>
              <span className="block text-2xs text-ovs-crm-text-muted">Off hides it from new deals. Existing customers keep it.</span>
            </div>
            <Switch checked={data.is_active} onCheckedChange={(v) => setData('is_active', v)} />
          </div>
        </Section>

        <div className="rounded-[20px] bg-ovs-crm-text-primary px-4 py-3.5 text-white" aria-live="polite">
          <p className="text-2xs font-bold uppercase tracking-wider text-white/60">What the customer gets</p>
          <p className="mt-1 text-[15px] font-semibold">
            {data.name.trim() || 'Untitled package'} · {rupees(data.price)} / {per} <span className="font-normal text-white/70">{pricesIncludeGst ? "incl. GST" : "+ GST"}</span>
          </p>
          <p className="mt-0.5 text-[12px] text-white/75">
            {specialtyLabel ?? 'Any clinic'} · {data.max_doctors} doctor{data.max_doctors === 1 ? '' : 's'} · {data.max_users} logins · {data.max_branches} branch{data.max_branches === 1 ? '' : 'es'} · {data.storage_limit_gb} GB · {moduleCount} module{moduleCount === 1 ? '' : 's'}
            {data.is_trial_available ? ` · ${data.trial_duration_days}-day trial` : ''}
          </p>
        </div>
      </form>
    </CrmModal>
  );
};

export default PackageFormModal;
