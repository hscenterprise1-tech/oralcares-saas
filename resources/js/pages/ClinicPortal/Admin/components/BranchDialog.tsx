import { useEffect, useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Button } from '@/clinic/ui/Button';
import { Checkbox, Field, Input, Select } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { humanize } from '@/clinic/ui/visuals';
import { keyOf } from './InfraTabs';

export interface Hour {
  day_of_week: number;
  open_time: string;
  close_time: string;
  is_closed: boolean;
}

export interface Branch {
  id: number;
  name: string;
  slug: string;
  status: string;
  is_main: boolean;
  address_line1: string | null;
  address_line2: string | null;
  city: string | null;
  state: string | null;
  pincode: string | null;
  phone: string | null;
  whatsapp_number: string | null;
  email: string | null;
  gstin: string | null;
  clinical_establishment_registration_number: string | null;
  display_name: string | null;
  logo_url: string | null;
  operating_hours: Hour[];
  today_hours_label: string;
  today_state: 'open' | 'closed' | 'holiday' | 'unset';
  show_url: string;
  doctors_count: number;
  staff_count: number;
  floors_count: number;
  rooms_count: number;
  chairs_count: number;
  manager_employee_id: number | null;
  manager_name: string | null;
}

export const DAYS = [1, 2, 3, 4, 5, 6, 0];
export const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
export const STATUS_TONE: Record<string, string> = {
  active: 'bg-cx-green-bg text-cx-green-ink',
  inactive: 'bg-cx-slate-bg text-cx-slate-ink',
  suspended: 'bg-cx-rose-bg text-cx-rose-ink',
};

/** Add or edit one branch. `canManageAll` covers the choices that reach past this branch: status and which is main. */
export function BranchDialog({
  branch,
  statuses,
  staff,
  base,
  canManageAll,
  onClose,
}: {
  branch: Branch | null;
  statuses: string[];
  staff: { id: number; name: string }[];
  base: string;
  canManageAll: boolean;
  onClose: () => void;
}) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const text = (key: keyof Branch) => String((branch?.[key] as string | number | null | undefined) ?? '');
  const [f, setF] = useState({
    name: text('name'), slug: text('slug'), status: branch?.status ?? 'active', is_main: branch?.is_main ?? false,
    address_line1: text('address_line1'), address_line2: text('address_line2'), city: text('city'), state: text('state'), pincode: text('pincode'),
    phone: text('phone'), whatsapp_number: text('whatsapp_number'), email: text('email'), manager_employee_id: text('manager_employee_id'),
    gstin: text('gstin'), clinical_establishment_registration_number: text('clinical_establishment_registration_number'), display_name: text('display_name'),
  });
  const [hours, setHours] = useState<Hour[]>(() =>
    DAYS.map((d) => branch?.operating_hours.find((h) => h.day_of_week === d) ?? { day_of_week: d, open_time: '09:00', close_time: '18:00', is_closed: d === 0 }),
  );
  const [busy, setBusy] = useState(false);
  const [logo, setLogo] = useState<File | null>(null);
  const logoPreview = useMemo(() => (logo ? URL.createObjectURL(logo) : branch?.logo_url ?? null), [logo, branch?.logo_url]);
  useEffect(() => () => { if (logo && logoPreview) URL.revokeObjectURL(logoPreview); }, [logo, logoPreview]);
  const set = (key: keyof typeof f, value: string | boolean) => setF((c) => ({ ...c, [key]: value }));
  const setHour = (day: number, patch: Partial<Hour>) => setHours((c) => c.map((h) => (h.day_of_week === day ? { ...h, ...patch } : h)));
  const badDays = hours.filter((h) => !h.is_closed && h.close_time <= h.open_time).map((h) => h.day_of_week);

  const submit = () => {
    const blank = (value: string) => (value.trim() === '' ? null : value.trim());
    const data = {
      ...f,
      name: f.name.trim(),
      slug: f.slug.trim() || keyOf(f.name),
      address_line1: blank(f.address_line1), address_line2: blank(f.address_line2), city: blank(f.city), state: blank(f.state), pincode: blank(f.pincode),
      phone: blank(f.phone), whatsapp_number: blank(f.whatsapp_number), email: blank(f.email), gstin: blank(f.gstin),
      manager_employee_id: f.manager_employee_id ? Number(f.manager_employee_id) : null,
      clinical_establishment_registration_number: blank(f.clinical_establishment_registration_number), display_name: blank(f.display_name),
      ...(branch ? {} : { operating_hours: hours }),
    };
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose };
    // A file travels as a multipart form, and PHP only reads a PUT's body when it is sent as a POST that says so.
    if (branch) {
      router.post(`${base}/${branch.id}`, (logo ? { ...data, _method: 'put', logo } : { ...data, _method: 'put' }) as never, { ...options, forceFormData: logo !== null });
    } else {
      router.post(base, (logo ? { ...data, logo } : data) as never, { ...options, forceFormData: logo !== null });
    }
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      size="xl"
      title={branch ? `Edit ${branch.name}` : 'New branch'}
      footer={
        <>
          <Button onClick={onClose} disabled={busy}>Cancel</Button>
          <Button tone="primary" loading={busy} disabled={f.name.trim() === '' || badDays.length > 0} onClick={submit}>{branch ? 'Save changes' : 'Add branch'}</Button>
        </>
      }
    >
      <div className="space-y-6">
        {Object.keys(errors ?? {}).length > 0 && <Notice tone="danger">{Object.values(errors)[0]}</Notice>}
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Branch name" htmlFor="br-name" required error={errors.name}><Input id="br-name" value={f.name} maxLength={255} onChange={(e) => set('name', e.target.value)} /></Field>
          <Field label="Branch code" htmlFor="br-slug" error={errors.slug} hint="Unique. Leave empty to make one from the name."><Input id="br-slug" value={f.slug} maxLength={255} onChange={(e) => set('slug', e.target.value)} /></Field>
          <Field label="Branch manager" htmlFor="br-manager" hint="The person in charge. This does not change their access." error={errors.manager_employee_id}>
            <Select id="br-manager" value={f.manager_employee_id} onChange={(e) => set('manager_employee_id', e.target.value)} options={[{ value: '', label: 'Not assigned' }, ...staff.map((s) => ({ value: String(s.id), label: s.name }))]} />
          </Field>
          <Field label="Status" htmlFor="br-status" error={errors.status}><Select id="br-status" value={f.status} disabled={!canManageAll || branch?.is_main} onChange={(e) => set('status', e.target.value)} options={statuses.map((s) => ({ value: s, label: humanize(s) }))} /></Field>
          <Field label="Name shown to patients" htmlFor="br-display" hint="If different from the clinic name." error={errors.display_name}><Input id="br-display" value={f.display_name} maxLength={255} onChange={(e) => set('display_name', e.target.value)} /></Field>
        </div>
        {canManageAll && <Checkbox checked={f.is_main} disabled={branch?.is_main} onCheckedChange={(on) => set('is_main', on)} label="This is the main branch" description={branch?.is_main ? 'To change it, make another branch the main one.' : 'Only one branch is the main branch.'} />}
        {errors.is_main && <p role="alert" className="text-[12px] font-medium text-[#B42318]">{errors.is_main}</p>}

        <Field label="Branch logo" htmlFor="br-logo" hint="Shown instead of the clinic logo while this branch is open. PNG, JPG or WebP, up to 2 MB." error={errors.logo}>
          <div className="flex items-center gap-3">
            {logoPreview ? <img src={logoPreview} alt="" className="h-12 w-12 rounded-xl border border-cx-line object-contain" /> : <span className="grid h-12 w-12 place-items-center rounded-xl border border-dashed border-cx-line text-[11px] text-cx-text-3">None</span>}
            <input id="br-logo" type="file" accept="image/png,image/jpeg,image/webp" onChange={(e) => setLogo(e.target.files?.[0] ?? null)} className="block min-w-0 flex-1 text-[12.5px] text-cx-text-2 file:mr-3 file:rounded-full file:border-0 file:bg-cx-nav-bg file:px-3.5 file:py-2 file:text-[12.5px] file:font-semibold file:text-cx-nav-ink hover:file:bg-cx-nav-hover" />
          </div>
        </Field>

        <fieldset>
          <legend className="mb-3 text-[13px] font-semibold text-cx-nav-ink">Address and contact</legend>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Address line 1" htmlFor="br-a1" error={errors.address_line1}><Input id="br-a1" value={f.address_line1} onChange={(e) => set('address_line1', e.target.value)} /></Field>
            <Field label="Address line 2" htmlFor="br-a2"><Input id="br-a2" value={f.address_line2} onChange={(e) => set('address_line2', e.target.value)} /></Field>
            <Field label="City" htmlFor="br-city"><Input id="br-city" value={f.city} onChange={(e) => set('city', e.target.value)} /></Field>
            <Field label="State" htmlFor="br-state"><Input id="br-state" value={f.state} onChange={(e) => set('state', e.target.value)} /></Field>
            <Field label="PIN code" htmlFor="br-pin" error={errors.pincode}><Input id="br-pin" value={f.pincode} maxLength={6} inputMode="numeric" onChange={(e) => set('pincode', e.target.value)} /></Field>
            <Field label="Phone" htmlFor="br-phone" error={errors.phone}><Input id="br-phone" type="tel" value={f.phone} maxLength={20} onChange={(e) => set('phone', e.target.value)} /></Field>
            <Field label="WhatsApp number" htmlFor="br-wa" error={errors.whatsapp_number}><Input id="br-wa" type="tel" value={f.whatsapp_number} maxLength={20} onChange={(e) => set('whatsapp_number', e.target.value)} /></Field>
            <Field label="Email" htmlFor="br-email" error={errors.email}><Input id="br-email" type="email" value={f.email} maxLength={255} onChange={(e) => set('email', e.target.value)} /></Field>
          </div>
        </fieldset>

        <fieldset>
          <legend className="mb-3 text-[13px] font-semibold text-cx-nav-ink">Registration</legend>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="GSTIN" htmlFor="br-gst" error={errors.gstin}><Input id="br-gst" value={f.gstin} maxLength={15} onChange={(e) => set('gstin', e.target.value.toUpperCase())} /></Field>
            <Field label="Clinical establishment registration no." htmlFor="br-cer"><Input id="br-cer" value={f.clinical_establishment_registration_number} onChange={(e) => set('clinical_establishment_registration_number', e.target.value)} /></Field>
          </div>
        </fieldset>

        {!branch && <fieldset>
          <legend className="mb-3 text-[13px] font-semibold text-cx-nav-ink">Opening hours</legend>
          <ul className="divide-y divide-cx-line/60 rounded-xl border border-cx-line/80">
            {hours.map((h) => (
              <li key={h.day_of_week} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-2.5">
                <span className="w-24 text-[13.5px] font-semibold text-cx-nav-ink">{DAY_NAMES[h.day_of_week]}</span>
                <Checkbox checked={!h.is_closed} onCheckedChange={(open) => setHour(h.day_of_week, { is_closed: !open })} label="Open" />
                {!h.is_closed && (
                  <div className="ml-auto flex min-w-0 items-center gap-2">
                    <Input aria-label={`${DAY_NAMES[h.day_of_week]} opens`} type="time" value={h.open_time} onChange={(e) => setHour(h.day_of_week, { open_time: e.target.value })} className="w-28 sm:w-32" />
                    <span className="text-cx-text-3">to</span>
                    <Input aria-label={`${DAY_NAMES[h.day_of_week]} closes`} type="time" value={h.close_time} onChange={(e) => setHour(h.day_of_week, { close_time: e.target.value })} className="w-28 sm:w-32" />
                  </div>
                )}
                {badDays.includes(h.day_of_week) && <p role="alert" className="w-full text-[12px] font-medium text-[#B42318]">Closing time must be after opening time.</p>}
              </li>
            ))}
          </ul>
        </fieldset>}
      </div>
    </Modal>
  );
}
