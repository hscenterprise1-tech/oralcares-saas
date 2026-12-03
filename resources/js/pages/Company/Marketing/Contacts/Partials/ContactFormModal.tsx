import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { CrmModal } from '@/pages/Company/design/CrmOverlay';
import { CrmButton } from '@/pages/Company/design/CrmControls';
import { Input } from '@/ovs/primitives/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/ovs/primitives/select';
import { INTEREST_STAGES } from '../ContactFilters';
import type { MarketingContact, MarketingTag } from '../types';

interface ContactFormModalProps {
  open: boolean;
  onClose: () => void;
  contact: MarketingContact | null;
  tags: MarketingTag[];
}

const EMPTY = {
  name: '',
  phone: '',
  organization: '',
  email: '',
  designation: '',
  contact_type: '',
  website: '',
  address: '',
  area: '',
  city: '',
  state: '',
  pincode: '',
  source: '',
  notes: '',
  interest_status: 'new',
  marketing_status: 'active',
  consent_confirmed: false,
  tags: [] as string[],
};

/** One labelled box; the error, when there is one, sits right under it. */
function Field({ label, error, children, className }: { label: string; error?: string; children: React.ReactNode; className?: string }) {
  return (
    <div className={`space-y-1 ${className ?? ''}`}>
      <label className="text-xs font-semibold text-ovs-primary">{label}</label>
      {children}
      {error && <p className="text-2xs text-ovs-semantic-danger">{error}</p>}
    </div>
  );
}

function Heading({ children }: { children: React.ReactNode }) {
  return <p className="border-t border-ovs-crm-border pt-4 text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">{children}</p>;
}

export function ContactFormModal({ open, onClose, contact, tags }: ContactFormModalProps) {
  const isEditing = Boolean(contact);
  const form = useForm({ ...EMPTY });

  useEffect(() => {
    if (contact) {
      form.setData({
        ...EMPTY,
        name: contact.name || '',
        phone: contact.phone || '',
        organization: contact.organization || '',
        email: contact.email || '',
        designation: contact.designation || '',
        contact_type: contact.contact_type || '',
        website: contact.website || '',
        address: contact.address || '',
        area: contact.area || '',
        city: contact.city || '',
        state: contact.state || '',
        pincode: contact.pincode || '',
        source: contact.source || '',
        notes: contact.notes || '',
        interest_status: contact.interest_status || 'new',
        marketing_status: contact.marketing_status || 'active',
        tags: contact.tags ? contact.tags.map((t) => t.name) : [],
      });
    } else {
      form.reset();
    }
  }, [contact, open]);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (isEditing && contact) {
      form.put(`/company/marketing/contacts/${contact.id}`, { onSuccess: () => onClose() });
    } else {
      form.post('/company/marketing/contacts', {
        onSuccess: () => {
          form.reset();
          onClose();
        },
      });
    }
  };

  const toggleTag = (tagName: string) => {
    const current = form.data.tags;
    form.setData('tags', current.includes(tagName) ? current.filter((t) => t !== tagName) : [...current, tagName]);
  };

  const text = (key: keyof typeof EMPTY, placeholder?: string, extra?: React.ComponentProps<typeof Input>) => (
    <Input
      value={form.data[key] as string}
      onChange={(e) => form.setData(key, e.target.value as never)}
      placeholder={placeholder}
      {...extra}
    />
  );

  const errors = form.errors as Record<string, string | undefined>;

  return (
    <CrmModal
      open={open}
      onClose={onClose}
      size="lg"
      title={isEditing ? 'Edit contact' : 'New contact'}
      description={
        isEditing
          ? 'Update their details, how far they have come and their tags.'
          : 'A phone number is what makes them reachable. Everything else can be added later.'
      }
      footer={
        <>
          <CrmButton onClick={onClose}>Cancel</CrmButton>
          <CrmButton tone="primary" type="submit" form="contact-form" loading={form.processing}>
            {isEditing ? 'Save changes' : 'Create contact'}
          </CrmButton>
        </>
      }
    >
      <form id="contact-form" onSubmit={handleSubmit} className="space-y-4">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <Field label="Phone number *" error={errors.phone}>
            {text('phone', 'e.g. +91 98765 43210', { required: true })}
          </Field>
          <Field label="Organization / Clinic" error={errors.organization}>
            {text('organization', 'e.g. Smile Dental Care')}
          </Field>
          <Field label="Contact person" error={errors.name}>
            {text('name', 'e.g. Dr. Rajesh Sharma (optional)')}
          </Field>
          <Field label="Role" error={errors.designation}>
            {text('designation', 'Owner, Receptionist, Manager…')}
          </Field>
          <Field label="Practice type" error={errors.contact_type}>
            <Select value={form.data.contact_type || 'none'} onValueChange={(v) => form.setData('contact_type', v === 'none' ? '' : v)}>
              <SelectTrigger>
                <SelectValue placeholder="Not known" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="none">Not known</SelectItem>
                <SelectItem value="Dental">Dental</SelectItem>
                <SelectItem value="Physiotherapy">Physiotherapy</SelectItem>
                <SelectItem value="Multi-speciality">Multi-speciality</SelectItem>
                <SelectItem value="Other">Other</SelectItem>
              </SelectContent>
            </Select>
          </Field>
          <Field label="Email" error={errors.email}>
            {text('email', 'name@clinic.in', { type: 'email' })}
          </Field>
          <Field label="Website" error={errors.website} className="sm:col-span-2">
            {text('website', 'clinic.in')}
          </Field>
        </div>

        <Heading>Where they are</Heading>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <Field label="Address" error={errors.address} className="sm:col-span-2">
            {text('address', 'Building, street')}
          </Field>
          <Field label="Area" error={errors.area}>
            {text('area', 'e.g. Alkapuri')}
          </Field>
          <Field label="City" error={errors.city}>
            {text('city', 'e.g. Vadodara')}
          </Field>
          <Field label="State" error={errors.state}>
            {text('state', 'e.g. Gujarat')}
          </Field>
          <Field label="Pincode" error={errors.pincode}>
            {text('pincode', '390007', { inputMode: 'numeric', maxLength: 10 })}
          </Field>
        </div>

        <Heading>Marketing</Heading>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <Field label="Where we got them" error={errors.source}>
            {text('source', 'IDA directory, Justdial, referral…')}
          </Field>
          <Field label="How far they have come" error={errors.interest_status}>
            <Select value={form.data.interest_status} onValueChange={(v) => form.setData('interest_status', v)}>
              <SelectTrigger>
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                {INTEREST_STAGES.map((s) => (
                  <SelectItem key={s.key} value={s.key}>
                    {s.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </Field>
          <Field label="Marketing status" error={errors.marketing_status}>
            <Select value={form.data.marketing_status} onValueChange={(val) => form.setData('marketing_status', val)}>
              <SelectTrigger>
                <SelectValue placeholder="Select status" />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value="active">Active (Subscribed)</SelectItem>
                <SelectItem value="opted_out">Opted Out</SelectItem>
                <SelectItem value="suppressed">Suppressed</SelectItem>
              </SelectContent>
            </Select>
          </Field>
          <Field label="Notes" error={errors.notes} className="sm:col-span-2">
            <textarea
              value={form.data.notes}
              onChange={(e) => form.setData('notes', e.target.value)}
              rows={3}
              maxLength={2000}
              placeholder="Anything worth remembering — e.g. wants a demo after Diwali"
              className="w-full rounded-md border border-ovs-crm-border bg-white px-3 py-2 text-sm"
            />
          </Field>
        </div>

        {!isEditing && (
          <label className="flex items-start gap-2 text-xs text-ovs-secondary">
            <input
              type="checkbox"
              checked={form.data.consent_confirmed}
              onChange={(e) => form.setData('consent_confirmed', e.target.checked)}
              className="mt-0.5 h-4 w-4"
            />
            <span>This person agreed to receive our messages.</span>
          </label>
        )}

        <div className="space-y-2">
          <label className="text-xs font-semibold text-ovs-primary">Tags</label>
          <div className="flex max-h-28 flex-wrap gap-1.5 overflow-y-auto rounded-xl border border-ovs-border-subtle bg-ovs-background/50 p-2">
            {tags.length === 0 && <span className="text-2xs text-ovs-tertiary">No tags yet — they are created when you import a file with a tags column.</span>}
            {tags.map((tag) => {
              const isSelected = form.data.tags.includes(tag.name);
              return (
                <button
                  key={tag.id}
                  type="button"
                  onClick={() => toggleTag(tag.name)}
                  className={`rounded-lg border px-2.5 py-1 text-2xs font-semibold transition-all ${
                    isSelected
                      ? 'border-ovs-accent bg-ovs-accent text-white shadow-2xs'
                      : 'border-ovs-border-subtle bg-white text-ovs-secondary hover:border-ovs-accent/40'
                  }`}
                >
                  {tag.name}
                </button>
              );
            })}
          </div>
        </div>
      </form>
    </CrmModal>
  );
}
