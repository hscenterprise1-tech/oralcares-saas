import React from 'react';
import { Link, useForm } from '@inertiajs/react';
import { AlertTriangle, ChevronDown } from 'lucide-react';
import { CrmFormField, CrmInput, CrmSelect, CrmTextarea } from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { DealAssignment } from './DealAssignment';

/*
 * The one New deal form: the popup on the Deals page and the full page both draw
 * this, so a rep is asked the same things in the same order from either.
 *
 * Five answers are required (who, number, practice, city, what they practise).
 * Priority and owner stay folded away because the server already defaults both.
 */

interface DuplicateMatch {
  company_name: string;
  contact_name: string | null;
  stage_label: string;
  owner: string | null;
  url: string;
}

export interface NewDealOptions {
  specialties: { value: string; label: string }[];
  sources: Record<string, string>;
  /** Left out where the reader cannot choose an owner; routing then picks one. */
  users?: { id: number; name: string }[];
  teams?: { id: number; name: string }[];
}

const emptyDeal = {
  contact_name: '',
  phone: '',
  company_name: '',
  city: '',
  healthcare_specialties: [] as string[],
  source: 'manual_entry',
  priority: 'medium',
  assigned_user_id: '',
  assigned_team_id: '',
  notes: '',
};

const chip = (on: boolean) =>
  cn(
    'rounded-full px-3 py-1.5 text-[12.5px] font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30',
    on ? 'bg-ovs-crm-ink text-white' : 'crm-soft text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary'
  );

export function useNewDealForm() {
  const form = useForm(emptyDeal);
  const { data } = form;

  const missing = [
    data.contact_name.trim() === '' && "doctor's name",
    data.phone.trim() === '' && 'mobile',
    data.company_name.trim() === '' && 'clinic name',
    data.city.trim() === '' && 'city',
    data.healthcare_specialties.length === 0 && 'specialty',
  ].filter(Boolean) as string[];

  return { form, missing, complete: missing.length === 0 };
}

export function NewDealFields({
  form,
  specialties,
  sources,
  users,
  teams,
}: NewDealOptions & { form: ReturnType<typeof useNewDealForm>['form'] }) {
  const { data, setData, errors } = form;
  const [duplicate, setDuplicate] = React.useState<DuplicateMatch | null>(null);

  /* Advisory only, and on a pause rather than a keystroke: a second branch is a real deal. */
  React.useEffect(() => {
    const phone = data.phone.trim();
    const company = data.company_name.trim();

    if (phone.length < 6 && company.length < 4) {
      setDuplicate(null);

      return;
    }

    const id = setTimeout(() => {
      const params = new URLSearchParams();
      if (phone) params.set('phone', phone);
      if (company) params.set('company_name', company);

      fetch(`${route('company.crm.deals.check-duplicate')}?${params}`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      })
        .then((r) => (r.ok ? r.json() : { duplicate: null }))
        .then((body) => setDuplicate(body.duplicate ?? null))
        .catch(() => setDuplicate(null));
    }, 500);

    return () => clearTimeout(id);
  }, [data.phone, data.company_name]);

  const toggleSpecialty = (value: string) =>
    setData(
      'healthcare_specialties',
      data.healthcare_specialties.includes(value)
        ? data.healthcare_specialties.filter((s) => s !== value)
        : [...data.healthcare_specialties, value]
    );

  /* A refusal about a field this form does not draw would otherwise be silent. */
  const otherErrors = Object.entries(errors)
    .filter(([key]) => !(key in emptyDeal))
    .map(([, message]) => message);

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <CrmFormField label="Doctor's name" required error={errors.contact_name}>
          <CrmInput value={data.contact_name} onChange={(e) => setData('contact_name', e.target.value)} placeholder="Dr Harshil Mehta" autoFocus />
        </CrmFormField>
        <CrmFormField label="Mobile" required error={errors.phone}>
          <CrmInput value={data.phone} onChange={(e) => setData('phone', e.target.value)} placeholder="98765 43210" inputMode="tel" />
        </CrmFormField>
        <CrmFormField label="Clinic or hospital" required error={errors.company_name}>
          <CrmInput value={data.company_name} onChange={(e) => setData('company_name', e.target.value)} placeholder="Mehta Dental Care" />
        </CrmFormField>
        <CrmFormField label="City" required error={errors.city}>
          <CrmInput value={data.city} onChange={(e) => setData('city', e.target.value)} placeholder="Vadodara" />
        </CrmFormField>
      </div>

      {duplicate && (
        <p className="flex flex-wrap items-center gap-x-1.5 gap-y-1 rounded-[14px] crm-soft px-3 py-2 text-[12.5px] text-ovs-crm-text-secondary" role="status">
          <AlertTriangle className="h-4 w-4 shrink-0 text-ovs-crm-accent-yellow-text" aria-hidden="true" />
          <span>May already exist:</span>
          <Link href={duplicate.url} className="font-semibold text-ovs-crm-text-primary underline underline-offset-2">
            {duplicate.company_name}
          </Link>
          <span>· {[duplicate.contact_name, duplicate.stage_label, duplicate.owner].filter(Boolean).join(' · ')}</span>
        </p>
      )}

      <CrmFormField label="What they practise" required error={errors.healthcare_specialties}>
        <div className="flex flex-wrap gap-1.5">
          {specialties.map((specialty) => {
            const on = data.healthcare_specialties.includes(specialty.value);

            return (
              <button key={specialty.value} type="button" aria-pressed={on} onClick={() => toggleSpecialty(specialty.value)} className={chip(on)}>
                {specialty.label}
              </button>
            );
          })}
        </div>
      </CrmFormField>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <CrmFormField label="Where it came from" error={errors.source}>
          <CrmSelect value={data.source} onChange={(e) => setData('source', e.target.value)}>
            {Object.entries(sources).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </CrmSelect>
        </CrmFormField>
        <CrmFormField label="Note" error={errors.notes}>
          <CrmTextarea rows={1} value={data.notes} onChange={(e) => setData('notes', e.target.value)} placeholder="What they said" />
        </CrmFormField>
      </div>

      <details className="group border-t border-ovs-crm-line pt-3">
        <summary className="flex cursor-pointer list-none items-center gap-1.5 text-[13px] font-semibold text-ovs-crm-text-secondary">
          <ChevronDown className="h-4 w-4 transition-transform group-open:rotate-180" aria-hidden="true" />
          {users ? 'Priority and owner' : 'Priority'}
          <span className="font-normal text-ovs-crm-text-muted">optional</span>
        </summary>
        <div className="mt-3 space-y-3">
          <div className="flex flex-wrap gap-1.5" role="group" aria-label="Priority">
            {['low', 'medium', 'high'].map((value) => (
              <button key={value} type="button" aria-pressed={data.priority === value} onClick={() => setData('priority', value)} className={cn(chip(data.priority === value), 'capitalize')}>
                {value}
              </button>
            ))}
          </div>
          {users && (
            <DealAssignment
              value={{ assigned_user_id: data.assigned_user_id, assigned_team_id: data.assigned_team_id }}
              onChange={(next) => setData((current) => ({ ...current, ...next }))}
              users={users}
              teams={teams ?? []}
              errors={{ assigned_user_id: errors.assigned_user_id, assigned_team_id: errors.assigned_team_id }}
            />
          )}
        </div>
      </details>

      {otherErrors.length > 0 && (
        <p role="alert" className="text-[12.5px] font-semibold text-red-600">
          {otherErrors.join(' ')}
        </p>
      )}
    </div>
  );
}
