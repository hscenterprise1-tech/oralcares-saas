import React from 'react';
import { useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { CrmActionBar, CrmButton, CrmFormField, CrmInput, CrmSelect, CrmTextarea } from '@/pages/Company/design';

export interface CompanyProfile {
  name: string | null;
  legal_name: string | null;
  email: string | null;
  mobile: string | null;
  website: string | null;
  gst: string | null;
  address: string | null;
  city: string | null;
  state: string | null;
  country: string | null;
  timezone: string | null;
  upi_id: string | null;
  bank_account_name: string | null;
  bank_account_number: string | null;
  bank_ifsc: string | null;
  bank_name: string | null;
}

/**
 * The company profile: who OralCares is on paper.
 *
 * Every quotation, receipt, tax invoice and credit note carries these as its
 * seller block. They were blank — no legal name, GSTIN, address or bank — so the
 * documents went to customers without the company's own details. GSTIN, IFSC and
 * the account number are checked as they are typed, so a mistake shows here and
 * not on an invoice.
 */
export function CompanyProfileForm({ company, timezones }: { company: CompanyProfile; timezones: { value: string; label: string }[] }) {
  const { data, setData, setDefaults, put, processing, errors, isDirty, recentlySuccessful } = useForm<Record<keyof CompanyProfile, string>>({
    name: company.name ?? '',
    legal_name: company.legal_name ?? '',
    email: company.email ?? '',
    mobile: company.mobile ?? '',
    website: company.website ?? '',
    gst: company.gst ?? '',
    address: company.address ?? '',
    city: company.city ?? '',
    state: company.state ?? '',
    country: company.country ?? 'India',
    timezone: company.timezone ?? 'Asia/Kolkata',
    upi_id: company.upi_id ?? '',
    bank_account_name: company.bank_account_name ?? '',
    bank_account_number: company.bank_account_number ?? '',
    bank_ifsc: company.bank_ifsc ?? '',
    bank_name: company.bank_name ?? '',
  });

  const field = (key: keyof CompanyProfile, upper = false) => ({
    value: data[key],
    onChange: (event: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) =>
      setData(key, upper ? event.target.value.toUpperCase().replace(/\s/g, '') : event.target.value),
  });

  const missing = [
    ! data.legal_name && 'legal name',
    ! data.gst && 'GSTIN',
    ! data.address && 'address',
    ! data.bank_account_number && 'bank account',
  ].filter(Boolean) as string[];

  return (
    <form
      onSubmit={(event) => {
        event.preventDefault();
        put('/company/administration/settings/company', { preserveScroll: true, onSuccess: () => setDefaults() });
      }}
      className="space-y-8"
    >
      {missing.length > 0 && (
        <p className="rounded-2xl bg-amber-50 px-4 py-3 text-[13px] font-medium text-amber-800" role="status">
          Still missing: {missing.join(', ')}. Quotations and invoices go out without it until it is filled in.
        </p>
      )}

      <div>
        <h3 className="mb-3 text-[14px] font-semibold text-ovs-crm-text-primary">Business</h3>
        <div className="grid gap-4 sm:grid-cols-2">
          <CrmFormField label="Brand name" required error={errors.name}>
            <CrmInput {...field('name')} placeholder="OralCares" />
          </CrmFormField>
          <CrmFormField label="Legal name" hint="As registered, printed on invoices." error={errors.legal_name}>
            <CrmInput {...field('legal_name')} placeholder="OralCares Technologies Pvt Ltd" />
          </CrmFormField>
          <CrmFormField label="GSTIN" hint="15 characters." error={errors.gst}>
            <CrmInput {...field('gst', true)} maxLength={15} placeholder="24ABCDE1234F1Z5" />
          </CrmFormField>
          <CrmFormField label="Time zone" error={errors.timezone}>
            <CrmSelect value={data.timezone} onChange={(event) => setData('timezone', event.target.value)}>
              {timezones.map((zone) => (
                <option key={zone.value} value={zone.value}>{zone.label}</option>
              ))}
            </CrmSelect>
          </CrmFormField>
        </div>
      </div>

      <div>
        <h3 className="mb-3 text-[14px] font-semibold text-ovs-crm-text-primary">Contact and address</h3>
        <div className="grid gap-4 sm:grid-cols-2">
          <CrmFormField label="Billing e-mail" error={errors.email}>
            <CrmInput {...field('email')} type="email" placeholder="accounts@oralcares.in" />
          </CrmFormField>
          <CrmFormField label="Phone" error={errors.mobile}>
            <CrmInput {...field('mobile')} placeholder="+91 98765 43210" />
          </CrmFormField>
          <CrmFormField label="Website" error={errors.website} className="sm:col-span-2">
            <CrmInput {...field('website')} placeholder="https://oralcares.in" />
          </CrmFormField>
          <CrmFormField label="Registered address" error={errors.address} className="sm:col-span-2">
            <CrmTextarea rows={2} {...field('address')} placeholder="Street, area" />
          </CrmFormField>
          <CrmFormField label="City" error={errors.city}>
            <CrmInput {...field('city')} />
          </CrmFormField>
          <CrmFormField label="State" error={errors.state}>
            <CrmInput {...field('state')} />
          </CrmFormField>
          <CrmFormField label="Country" error={errors.country}>
            <CrmInput {...field('country')} />
          </CrmFormField>
        </div>
      </div>

      <div>
        <h3 className="mb-1 text-[14px] font-semibold text-ovs-crm-text-primary">Where customers pay</h3>
        <p className="mb-3 text-[12.5px] text-ovs-crm-text-secondary">Printed under the total on a quotation or invoice.</p>
        <div className="grid gap-4 sm:grid-cols-2">
          <CrmFormField label="Account holder" error={errors.bank_account_name}>
            <CrmInput {...field('bank_account_name')} />
          </CrmFormField>
          <CrmFormField label="Bank" error={errors.bank_name}>
            <CrmInput {...field('bank_name')} placeholder="HDFC Bank" />
          </CrmFormField>
          <CrmFormField label="Account number" error={errors.bank_account_number}>
            <CrmInput {...field('bank_account_number')} inputMode="numeric" />
          </CrmFormField>
          <CrmFormField label="IFSC" error={errors.bank_ifsc}>
            <CrmInput {...field('bank_ifsc', true)} maxLength={11} placeholder="HDFC0001234" />
          </CrmFormField>
          <CrmFormField label="UPI ID" error={errors.upi_id}>
            <CrmInput {...field('upi_id')} placeholder="oralcares@hdfcbank" />
          </CrmFormField>
        </div>
      </div>

      <CrmActionBar
        note={
          recentlySuccessful ? (
            <span className="text-[13px] font-medium text-emerald-700" role="status">Saved</span>
          ) : isDirty ? (
            'Unsaved changes'
          ) : undefined
        }
      >
        <CrmButton tone="primary" type="submit" icon={Check} loading={processing} disabled={! isDirty}>
          Save company profile
        </CrmButton>
      </CrmActionBar>
    </form>
  );
}
