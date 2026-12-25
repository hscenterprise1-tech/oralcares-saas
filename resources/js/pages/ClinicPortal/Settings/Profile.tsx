import { useEffect, useMemo, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { Checkbox, Field, Input } from '@/clinic/ui/controls';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { humanize } from '@/clinic/ui/visuals';
import { SettingsTabs, type SettingsLinks } from './SettingsTabs';

const FIELDS = [
  'name', 'legal_name', 'display_name', 'contact_phone', 'contact_email', 'website',
  'address_line1', 'address_line2', 'city', 'state', 'pincode', 'country',
  'registration_number', 'gstin',
] as const;

type Key = (typeof FIELDS)[number];

/** `ClinicProfileController::show`: the server is the contract. */
interface Props {
  settings_links: SettingsLinks;
  profile: Record<Key, string | null> & { logo_url: string | null };
  invoice: { use_clinic_logo: boolean; logo_url: string | null; has_own_logo: boolean };
  facts: { status: string; types: string[]; owner: { name: string; email: string } | null; timezone: string };
  canEdit: boolean;
  links: { update: string };
}

const CARD = 'rounded-2xl border border-cx-line/80 bg-white p-5 shadow-cx-card';

export default function Profile(props: Props) {
  return (
    <ClinicPortalShell title="Clinic profile">
      <ProfilePage {...props} />
    </ClinicPortalShell>
  );
}

function ProfilePage({ settings_links, profile, invoice, facts, canEdit, links }: Props) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const initial = () => Object.fromEntries(FIELDS.map((key) => [key, profile[key] ?? ''])) as Record<Key, string>;
  const [f, setF] = useState(initial);
  const [logo, setLogo] = useState<File | null>(null);
  const [saving, setSaving] = useState(false);
  const file = useRef<HTMLInputElement>(null);
  const [useClinicLogo, setUseClinicLogo] = useState(invoice.use_clinic_logo);
  const [invoiceLogo, setInvoiceLogo] = useState<File | null>(null);
  const invoiceFile = useRef<HTMLInputElement>(null);
  const preview = useMemo(() => (logo ? URL.createObjectURL(logo) : profile.logo_url), [logo, profile.logo_url]);
  useEffect(() => () => { if (logo && preview) URL.revokeObjectURL(preview); }, [logo, preview]);
  const dirty = logo !== null || invoiceLogo !== null || useClinicLogo !== invoice.use_clinic_logo || FIELDS.some((key) => f[key] !== (profile[key] ?? ''));

  const save = () =>
    router.post(links.update, { _method: 'put', ...f, use_clinic_logo_for_invoice: useClinicLogo ? 1 : 0, ...(logo ? { logo } : {}), ...(invoiceLogo ? { invoice_logo: invoiceLogo } : {}) } as never, {
      forceFormData: true,
      preserveScroll: true,
      onStart: () => setSaving(true),
      onFinish: () => setSaving(false),
      onSuccess: () => { setLogo(null); setInvoiceLogo(null); },
    });

  const input = (key: Key, label: string, more: { type?: string; max?: number; required?: boolean; hint?: string; upper?: boolean } = {}) => (
    <Field label={label} htmlFor={`cp-${key}`} required={more.required} hint={more.hint} error={errors[key]}>
      <Input id={`cp-${key}`} type={more.type ?? 'text'} value={f[key]} maxLength={more.max ?? 255} disabled={!canEdit} onChange={(e) => setF({ ...f, [key]: more.upper ? e.target.value.toUpperCase() : e.target.value })} />
    </Field>
  );

  return (
    <div className="w-full pb-12">
      <SettingsTabs active="profile" links={settings_links} />
      <PageHeader
        icon={Building2}
        title="Clinic profile"
        description="Your clinic's name, logo, contact and registration. Only the name is required."
        actions={canEdit ? <Button tone="primary" onClick={save} loading={saving} disabled={!dirty || f.name.trim() === ''}>Save profile</Button> : undefined}
      />
      {!canEdit && <Notice tone="info" className="mb-4">Only someone with access to every branch can change the clinic profile.</Notice>}
      {Object.keys(errors).length > 0 && <Notice tone="danger" className="mb-4">{Object.values(errors)[0]}</Notice>}

      <div className="space-y-4">
        <section className={CARD} aria-label="Identity">
          <h2 className="mb-4 text-[15px] font-semibold text-cx-nav-ink">Identity</h2>
          <div className="mb-4 flex flex-wrap items-center gap-4">
            {preview ? <img src={preview} alt="Clinic logo" className="h-16 w-16 rounded-2xl border border-cx-line object-contain" /> : <span className="grid h-16 w-16 place-items-center rounded-2xl border border-dashed border-cx-line text-[11px] text-cx-text-3">No logo</span>}
            {canEdit && (
              <div>
                <input ref={file} type="file" hidden accept="image/png,image/jpeg,image/webp" onChange={(e) => setLogo(e.target.files?.[0] ?? null)} />
                <Button size="sm" onClick={() => file.current?.click()}>{preview ? 'Change logo' : 'Upload logo'}</Button>
                <p className="mt-1 text-[12px] text-cx-text-3">PNG, JPG or WebP, up to 2 MB.</p>
              </div>
            )}
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            {input('name', 'Clinic name', { required: true })}
            {input('legal_name', 'Legal name', { hint: 'Printed on bills.' })}
            {input('display_name', 'Name shown to patients', { hint: 'Leave empty to use the clinic name.' })}
            <div className="sm:pt-7">
              <Checkbox checked={useClinicLogo} disabled={!canEdit} onCheckedChange={setUseClinicLogo} label="Use the clinic logo on invoices" />
              {!useClinicLogo && (
                <div className="mt-3 flex flex-wrap items-center gap-3">
                  {invoice.logo_url && <img src={invoice.logo_url} alt="Invoice logo" className="h-12 w-12 rounded-lg border border-cx-line object-contain" />}
                  <input ref={invoiceFile} type="file" hidden accept="image/png,image/jpeg,image/webp" onChange={(e) => setInvoiceLogo(e.target.files?.[0] ?? null)} />
                  {canEdit && <Button size="sm" onClick={() => invoiceFile.current?.click()}>{invoiceLogo ? invoiceLogo.name : invoice.has_own_logo ? 'Change invoice logo' : 'Upload invoice logo'}</Button>}
                  {errors.invoice_logo && <p role="alert" className="text-[12px] font-medium text-[#B42318]">{errors.invoice_logo}</p>}
                </div>
              )}
            </div>
          </div>
        </section>

        <section className={CARD} aria-label="Contact and address">
          <h2 className="mb-4 text-[15px] font-semibold text-cx-nav-ink">Contact and address</h2>
          <div className="grid gap-4 sm:grid-cols-2">
            {input('contact_phone', 'Contact number', { type: 'tel', max: 20 })}
            {input('contact_email', 'Email', { type: 'email' })}
            {input('website', 'Website', { type: 'url', hint: 'Starting with https://' })}
            {input('address_line1', 'Address line 1')}
            {input('address_line2', 'Address line 2')}
            {input('city', 'City', { max: 100 })}
            {input('state', 'State', { max: 100 })}
            {input('pincode', 'PIN code', { max: 6 })}
            {input('country', 'Country', { max: 100 })}
          </div>
        </section>

        <section className={CARD} aria-label="Registration">
          <h2 className="mb-4 text-[15px] font-semibold text-cx-nav-ink">Registration</h2>
          <div className="grid gap-4 sm:grid-cols-2">
            {input('registration_number', 'Registration number', { max: 100 })}
            {input('gstin', 'GSTIN', { max: 15, upper: true })}
          </div>
        </section>

        <section className={CARD} aria-label="Account and region">
          <h2 className="mb-4 text-[15px] font-semibold text-cx-nav-ink">Account and region</h2>
          <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {[
              ['Clinic type', facts.types.join(', ') || '—'],
              ['Status', humanize(facts.status)],
              ['Primary owner', facts.owner ? `${facts.owner.name} · ${facts.owner.email}` : '—'],
              ['Timezone', facts.timezone],
              ['Currency', 'Indian Rupee (₹)'],
              ['Date and time', 'DD Mon YYYY, 12-hour clock'],
            ].map(([label, value]) => (
              <div key={label} className="min-w-0">
                <dt className="text-[12px] font-semibold text-cx-text-3">{label}</dt>
                <dd className="mt-0.5 break-words text-[14px] font-medium text-cx-nav-ink">{value}</dd>
              </div>
            ))}
          </dl>
          <p className="mt-3 text-[12px] text-cx-text-3">These are set by your account and cannot be changed here.</p>
        </section>
      </div>
    </div>
  );
}
