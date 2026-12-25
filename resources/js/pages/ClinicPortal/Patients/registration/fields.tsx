import { useId, useState, type ReactNode } from 'react';
import { Check, Plus, X } from 'lucide-react';
import { FOCUS, GroupLabel, PButton } from '@/clinic/patients/kit';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { REFERRAL_SOURCES, validPhone } from '@/pages/Clinic/Reception/intake/PatientFields';
import { ageFromDob, type FieldState } from './types';

/*
 * The one set of patient fields, used by Add patient and Edit: the same
 * labels, the same checks and the clinic's own field settings (required,
 * optional, hidden). The server checks everything again.
 */

export type PatientValues = {
  first_name: string;
  middle_name: string;
  last_name: string;
  gender: string;
  date_of_birth: string;
  /** The birth date is not known: an approximate age is given instead. */
  dob_unknown: boolean;
  age: string;
  blood_group: string;
  phone: string;
  alternate_phone: string;
  email: string;
  preferred_channel: string;
  address: string;
  locality: string;
  city: string;
  state: string;
  pincode: string;
  country: string;
  emergency_contact_name: string;
  emergency_contact_phone: string;
  referral_source: string;
};

export const EMPTY_VALUES: PatientValues = {
  first_name: '',
  middle_name: '',
  last_name: '',
  // Never preselected: a gender nobody chose would be recorded as fact.
  gender: '',
  date_of_birth: '',
  dob_unknown: false,
  age: '',
  blood_group: '',
  phone: '',
  alternate_phone: '',
  email: '',
  preferred_channel: '',
  address: '',
  locality: '',
  city: '',
  state: '',
  pincode: '',
  country: '',
  emergency_contact_name: '',
  emergency_contact_phone: '',
  referral_source: '',
};

/** The clinic's setting a form field follows (`PatientFieldConfigService`). */
const CONFIG_KEY: Partial<Record<keyof PatientValues, string>> = {
  last_name: 'last_name',
  gender: 'gender',
  date_of_birth: 'date_of_birth',
  age: 'date_of_birth',
  blood_group: 'blood_group',
  alternate_phone: 'alternate_phone',
  email: 'email',
  address: 'address',
  locality: 'address_locality',
  city: 'address_city',
  state: 'address_state',
  pincode: 'address_pincode',
  country: 'address_country',
  emergency_contact_name: 'emergency_contact',
  emergency_contact_phone: 'emergency_contact',
  referral_source: 'referral_source',
};

export type StateOf = (config: string) => FieldState;

export const fieldState = (stateOf: StateOf, field: keyof PatientValues): FieldState => {
  const key = CONFIG_KEY[field];

  return key ? stateOf(key) : 'optional';
};

export function validateValues(values: PatientValues, stateOf: StateOf): Record<string, string> {
  const found: Record<string, string> = {};
  const need = (field: keyof PatientValues) => fieldState(stateOf, field) === 'required';

  if (!values.first_name.trim()) {
    found.first_name = 'Enter the first name.';
  }
  if (need('last_name') && !values.last_name.trim()) {
    found.last_name = 'Enter the last name.';
  }
  if (need('gender') && !values.gender) {
    found.gender = 'Choose a gender.';
  }
  if (fieldState(stateOf, 'date_of_birth') !== 'hidden') {
    if (values.dob_unknown) {
      const age = Number(values.age);
      if (values.age === '' || Number.isNaN(age) || age < 0 || age > 120) {
        found.age = 'Enter an age from 0 to 120.';
      }
    } else if (need('date_of_birth') && !values.date_of_birth) {
      found.date_of_birth = 'Enter the date of birth.';
    }
  }
  if (!values.phone.trim()) {
    found.phone = 'Enter the mobile number.';
  } else if (!validPhone(values.phone)) {
    found.phone = 'Enter a valid mobile number, for example 98765 43210.';
  }
  for (const field of ['alternate_phone', 'emergency_contact_phone'] as const) {
    if (values[field].trim() && !validPhone(values[field])) {
      found[field] = 'Enter a valid number.';
    }
  }
  if (values.email.trim() && !/^\S+@\S+\.\S+$/.test(values.email.trim())) {
    found.email = 'Enter a valid email address.';
  }
  for (const field of ['blood_group', 'alternate_phone', 'email', 'address', 'locality', 'city', 'state', 'pincode', 'country', 'emergency_contact_name', 'referral_source'] as const) {
    if (need(field) && !values[field].trim() && !found[field]) {
      found[field] = 'This clinic requires it.';
    }
  }

  return found;
}

export type FieldProps = {
  values: PatientValues;
  errors: Record<string, string>;
  stateOf: StateOf;
  set: <K extends keyof PatientValues>(field: K, value: PatientValues[K]) => void;
};

/** A segmented choice of a few values, keyboard operable as radio buttons. */
export function Segmented({ value, options, onChange, label, invalid }: { value: string; options: { value: string; label: string }[]; onChange: (value: string) => void; label: string; invalid?: boolean }) {
  return (
    <div role="radiogroup" aria-label={label} aria-invalid={invalid || undefined} className={cn('flex min-h-11 w-full gap-1 rounded-full bg-[#F1F6F5] p-1', invalid && 'ring-1 ring-[#BE123C]')}>
      {options.map((option) => (
        <button
          key={option.value}
          type="button"
          role="radio"
          aria-checked={value === option.value}
          onClick={() => onChange(option.value)}
          className={cn('flex-1 rounded-full px-2 text-[13.5px] font-bold', FOCUS, value === option.value ? 'bg-[#0F766E] text-white' : 'text-[#475569] hover:text-[#063F3B]')}
        >
          {option.label}
        </button>
      ))}
    </div>
  );
}

function Text({
  field,
  label,
  values,
  errors,
  stateOf,
  set,
  type = 'text',
  inputMode,
  max = 100,
  placeholder,
  autoComplete,
  autoFocus,
  required,
  hint,
  className,
}: FieldProps & {
  field: Exclude<keyof PatientValues, 'dob_unknown'>;
  label: string;
  type?: string;
  inputMode?: 'tel' | 'numeric' | 'email';
  max?: number;
  placeholder?: string;
  autoComplete?: string;
  autoFocus?: boolean;
  required?: boolean;
  hint?: string;
  className?: string;
}) {
  const id = useId();
  if (fieldState(stateOf, field) === 'hidden') {
    return null;
  }

  return (
    <Field label={label} htmlFor={id} required={required ?? fieldState(stateOf, field) === 'required'} error={errors[field]} hint={hint} className={className}>
      <Input id={id} type={type} inputMode={inputMode} maxLength={max} placeholder={placeholder} autoComplete={autoComplete} autoFocus={autoFocus} value={values[field]} invalid={!!errors[field]} onChange={(event) => set(field, event.target.value)} />
    </Field>
  );
}

export function IdentityFields(props: FieldProps & { autoFocus?: boolean }) {
  const { values, errors, stateOf, set, autoFocus } = props;
  const id = useId();
  const age = !values.dob_unknown && values.date_of_birth ? ageFromDob(values.date_of_birth) : null;

  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-6">
      <Text {...props} field="first_name" label="First name" required autoFocus={autoFocus} autoComplete="given-name" className="sm:col-span-2" />
      <Field label="Middle name" htmlFor={`${id}-middle`} error={errors.middle_name} className="sm:col-span-2">
        <Input id={`${id}-middle`} maxLength={100} autoComplete="additional-name" value={values.middle_name} onChange={(event) => set('middle_name', event.target.value)} />
      </Field>
      <Text {...props} field="last_name" label="Last name" autoComplete="family-name" className="sm:col-span-2" />

      {stateOf('gender') !== 'hidden' && (
        <Field label="Gender" required={stateOf('gender') === 'required'} error={errors.gender} className="sm:col-span-3">
          <Segmented label="Gender" invalid={!!errors.gender} value={values.gender} onChange={(value) => set('gender', value)} options={[{ value: 'female', label: 'Female' }, { value: 'male', label: 'Male' }, { value: 'other', label: 'Other' }]} />
        </Field>
      )}
      {stateOf('blood_group') !== 'hidden' && (
        <Field label="Blood group" htmlFor={`${id}-blood`} required={stateOf('blood_group') === 'required'} error={errors.blood_group} className="sm:col-span-3">
          <Select id={`${id}-blood`} value={values.blood_group} placeholder="Not known" onChange={(event) => set('blood_group', event.target.value)} options={['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'].map((value) => ({ value, label: value }))} />
        </Field>
      )}

      {stateOf('date_of_birth') !== 'hidden' && (
        <>
          <Field label="How is the age known?" className="sm:col-span-3">
            <Segmented label="How is the age known?" value={values.dob_unknown ? 'age' : 'dob'} onChange={(value) => set('dob_unknown', value === 'age')} options={[{ value: 'dob', label: 'Birth date' }, { value: 'age', label: 'Age only' }]} />
          </Field>
          {values.dob_unknown ? (
            <Text {...props} field="age" label="Age in years" required inputMode="numeric" max={3} className="sm:col-span-3" />
          ) : (
            <Field label="Date of birth" htmlFor={`${id}-dob`} required={stateOf('date_of_birth') === 'required'} error={errors.date_of_birth} hint={age !== null ? `${age} ${age === 1 ? 'year' : 'years'} old` : undefined} className="sm:col-span-3">
              <Input id={`${id}-dob`} type="date" max={new Date().toISOString().slice(0, 10)} value={values.date_of_birth} invalid={!!errors.date_of_birth} onChange={(event) => set('date_of_birth', event.target.value)} />
            </Field>
          )}
        </>
      )}
    </div>
  );
}

export function ContactFields(props: FieldProps & { channels: string[] }) {
  const { values, errors, stateOf, set, channels } = props;
  const id = useId();

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-6">
        <Text {...props} field="phone" label="Mobile number" required type="tel" inputMode="tel" max={20} autoComplete="tel" hint="Checked against existing patients as you type." className="sm:col-span-3" />
        <Text {...props} field="alternate_phone" label="Alternate number" type="tel" inputMode="tel" max={20} className="sm:col-span-3" />
        <Text {...props} field="email" label="Email" type="email" inputMode="email" max={255} autoComplete="email" className="sm:col-span-3" />
        {channels.length > 0 && (
          <Field label="Preferred way to reach them" htmlFor={`${id}-channel`} error={errors.preferred_channel} className="sm:col-span-3">
            <Select id={`${id}-channel`} value={values.preferred_channel} placeholder="No preference" onChange={(event) => set('preferred_channel', event.target.value)} options={channels.map((value) => ({ value, label: value === 'whatsapp' ? 'WhatsApp' : value.charAt(0).toUpperCase() + value.slice(1) }))} />
          </Field>
        )}
      </div>

      {['address', 'address_locality', 'address_city', 'address_state', 'address_pincode', 'address_country'].some((key) => stateOf(key) !== 'hidden') && (
        <>
          <GroupLabel>Address</GroupLabel>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-6">
            <Text {...props} field="address" label="House and street" max={500} autoComplete="street-address" className="sm:col-span-6" />
            <Text {...props} field="locality" label="Area or locality" max={120} className="sm:col-span-2" />
            <Text {...props} field="city" label="City" autoComplete="address-level2" className="sm:col-span-2" />
            <Text {...props} field="state" label="State" autoComplete="address-level1" className="sm:col-span-2" />
            <Text {...props} field="pincode" label="PIN code" inputMode="numeric" max={10} autoComplete="postal-code" className="sm:col-span-2" />
            <Text {...props} field="country" label="Country" max={80} className="sm:col-span-2" />
          </div>
        </>
      )}

      {stateOf('emergency_contact') !== 'hidden' && (
        <>
          <GroupLabel>Emergency contact</GroupLabel>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-6">
            <Text {...props} field="emergency_contact_name" label="Name" className="sm:col-span-3" />
            <Text {...props} field="emergency_contact_phone" label="Phone" type="tel" inputMode="tel" max={20} required={false} className="sm:col-span-3" />
          </div>
        </>
      )}

      {stateOf('referral_source') !== 'hidden' && (
        <Field label="How did they hear about the clinic?" htmlFor={`${id}-referral`} required={stateOf('referral_source') === 'required'} error={errors.referral_source} className="sm:max-w-sm">
          <Select id={`${id}-referral`} value={values.referral_source} placeholder="Not asked" onChange={(event) => set('referral_source', event.target.value)} options={REFERRAL_SOURCES} />
        </Field>
      )}
    </div>
  );
}

export type Choice = { key?: string; label: string };

/** Names picked from the clinic's list, or typed where the clinic allows it; the server checks each. */
export function ChoiceList({ label, chosen, suggestions = [], onChange, placeholder, error, required, children }: { label: string; chosen: Choice[]; suggestions?: { key: string; name: string }[]; onChange: (next: Choice[]) => void; placeholder: string; error?: string; required?: boolean; children?: ReactNode }) {
  const id = useId();
  const [typed, setTyped] = useState('');
  const has = (name: string) => chosen.some((item) => item.label.toLowerCase() === name.toLowerCase());
  const add = () => {
    const name = typed.trim();
    if (name && !has(name)) {
      const listed = suggestions.find((item) => item.name.toLowerCase() === name.toLowerCase());
      onChange([...chosen, listed ? { key: listed.key, label: listed.name } : { label: name }]);
    }
    setTyped('');
  };
  const shown = suggestions.slice(0, 12);
  const custom = chosen.filter((item) => !shown.some((option) => option.name.toLowerCase() === item.label.toLowerCase()));

  return (
    <fieldset>
      <legend className="mb-1.5 text-[12px] font-semibold text-[#07364F]">
        {label}
        {required && <span className="ml-0.5 text-[#BE123C]">*</span>}
      </legend>
      {children}
      {shown.length > 0 && (
        <div className="flex flex-wrap gap-1.5">
          {shown.map((option) => {
            const on = has(option.name);

            return (
              <button
                key={option.key}
                type="button"
                aria-pressed={on}
                onClick={() => onChange(on ? chosen.filter((item) => item.label.toLowerCase() !== option.name.toLowerCase()) : [...chosen, { key: option.key, label: option.name }])}
                className={cn('inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3.5 text-[13px] font-bold', FOCUS, on ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7E4] bg-white text-[#1D1D1F] hover:bg-[#F0FDFA]')}
              >
                {on && <Check className="h-3.5 w-3.5" aria-hidden="true" />}
                {option.name}
              </button>
            );
          })}
        </div>
      )}
      {custom.length > 0 && (
        <div className="mt-2 flex flex-wrap gap-1.5">
          {custom.map((item) => (
            <button key={item.label} type="button" onClick={() => onChange(chosen.filter((other) => other !== item))} aria-label={`Remove ${item.label}`} className={cn('inline-flex min-h-9 items-center gap-1.5 rounded-full bg-[#0F766E] px-3.5 text-[13px] font-bold text-white', FOCUS)}>
              {item.label}
              <X className="h-3.5 w-3.5" aria-hidden="true" />
            </button>
          ))}
        </div>
      )}
      <div className="mt-2 flex gap-2">
        <label htmlFor={id} className="sr-only">
          Add to {label}
        </label>
        <Input
          id={id}
          value={typed}
          maxLength={160}
          placeholder={placeholder}
          onChange={(event) => setTyped(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === 'Enter') {
              event.preventDefault();
              add();
            }
          }}
        />
        <PButton icon={Plus} onClick={add}>
          Add
        </PButton>
      </div>
      {error && (
        <p role="alert" className="mt-1.5 text-[12px] font-medium text-[#BE123C]">
          {error}
        </p>
      )}
    </fieldset>
  );
}

export function NotesField({ label, value, onChange, max, placeholder, error }: { label: string; value: string; onChange: (value: string) => void; max: number; placeholder?: string; error?: string }) {
  const id = useId();

  return (
    <Field label={label} htmlFor={id} error={error} hint={`${value.length} of ${max}`}>
      <Textarea id={id} rows={3} maxLength={max} value={value} placeholder={placeholder} invalid={!!error} onChange={(event) => onChange(event.target.value)} />
    </Field>
  );
}
