import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { CalendarDays, Phone, Save, Stethoscope, UserRound } from 'lucide-react';
import { BTN, Chip, ErrorBlock, Hero, PButton, SectionCard } from '@/clinic/patients/kit';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { shortDate } from './components/format';
import { ContactFields, EMPTY_VALUES, fieldState, IdentityFields, validateValues, type PatientValues } from './registration/fields';
import type { FieldState } from './registration/types';

export interface EditablePatient {
  id: number;
  uhid: string | null;
  status: string;
  first_name: string;
  middle_name: string;
  last_name: string;
  gender: string;
  date_of_birth: string;
  age: number | null;
  age_is_estimated: boolean;
  blood_group: string;
  phone: string;
  alternate_phone: string;
  email: string;
  address: string;
  locality: string;
  city: string;
  state: string;
  pincode: string;
  country: string;
  preferred_channel: string;
  emergency_contact_name: string;
  emergency_contact_phone: string;
  referral_source: string;
  current_practitioner_name: string | null;
  registered_on: string | null;
}

interface EditProps {
  patient: EditablePatient;
  fieldConfig?: Record<string, FieldState>;
  channels?: string[];
  links?: { index: string; show?: string };
}

export default function PatientEdit(props: EditProps) {
  const name = [props.patient.first_name, props.patient.last_name].filter(Boolean).join(' ');

  return (
    <ClinicPortalShell title={`Edit ${name}`}>
      <EditForm {...props} />
    </ClinicPortalShell>
  );
}

/**
 * A patient's identity and contact details, with the same fields as Add
 * patient. The medical record, documents and assigned doctor are kept in
 * Patient 360. A field this clinic hides is never sent, so it keeps its value.
 */
function EditForm({ patient, fieldConfig = {}, channels = [], links }: EditProps) {
  const profileUrl = links?.show ?? route('clinic.patients.show', patient.id);
  const stateOf = (field: string): FieldState => fieldConfig[field] ?? 'optional';
  const initial = useMemo<PatientValues>(() => {
    const values = { ...EMPTY_VALUES };
    (Object.keys(EMPTY_VALUES) as (keyof PatientValues)[]).forEach((field) => {
      if (field !== 'dob_unknown' && field !== 'age') {
        values[field] = String(patient[field] ?? '');
      }
    });
    values.dob_unknown = patient.age_is_estimated && patient.age !== null;
    values.age = values.dob_unknown ? String(patient.age) : '';

    return values;
  }, [patient]);

  const [values, setValues] = useState(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const leaving = useRef(false);
  const dirty = JSON.stringify(values) !== JSON.stringify(initial);

  const set = <K extends keyof PatientValues>(field: K, value: PatientValues[K]) => {
    setValues((current) => ({ ...current, [field]: value }));
    setErrors((current) => ({ ...current, [field]: '' }));
  };

  useEffect(() => {
    if (!dirty) {
      return;
    }
    const removeBefore = router.on('before', (event) => {
      if (leaving.current || event.detail.visit.method !== 'get') {
        return;
      }
      if (!window.confirm('Leave without saving? Your changes will be lost.')) {
        event.preventDefault();
      }
    });
    const onUnload = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener('beforeunload', onUnload);

    return () => {
      removeBefore();
      window.removeEventListener('beforeunload', onUnload);
    };
  }, [dirty]);

  const payload = () => {
    const data: Record<string, string | number | null> = {
      first_name: values.first_name.trim(),
      middle_name: values.middle_name.trim() || null,
      phone: values.phone.trim(),
      preferred_channel: values.preferred_channel || null,
    };
    (Object.keys(EMPTY_VALUES) as (keyof PatientValues)[]).forEach((field) => {
      if (['first_name', 'middle_name', 'phone', 'preferred_channel', 'dob_unknown', 'age', 'date_of_birth'].includes(field) || fieldState(stateOf, field) === 'hidden') {
        return;
      }
      data[field] = String(values[field]).trim() || null;
    });
    if (stateOf('date_of_birth') !== 'hidden') {
      data.date_of_birth = values.dob_unknown ? null : values.date_of_birth || null;
      if (values.dob_unknown) {
        data.age = Number(values.age);
      }
    }

    return data;
  };

  const fail = (message: string, found: Record<string, string> = {}) => {
    leaving.current = false;
    setSaving(false);
    setErrors(found);
    setProblem(message);
    window.requestAnimationFrame(() => document.querySelector<HTMLElement>('main [aria-invalid="true"], main [role="alert"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
  };

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (saving) {
      return;
    }
    const found = validateValues(values, stateOf);
    if (Object.keys(found).length > 0) {
      fail('Some details need attention.', found);

      return;
    }
    setProblem(null);
    setSaving(true);
    leaving.current = true;
    router.put(route('clinic.patients.update', patient.id), payload(), {
      preserveScroll: true,
      onError: (server) => fail('Some details need attention.', server as Record<string, string>),
      onFinish: () => setSaving(false),
      onNetworkError: () => {
        fail('No connection: the details were not saved. Try again.');

        return false;
      },
    });
  };

  const fields = { values, errors, stateOf, set };
  const fullName = [values.first_name, values.middle_name, values.last_name].filter((part) => part.trim()).join(' ') || 'patient';

  return (
    <div className="mx-auto w-full max-w-[1080px] space-y-4 pb-10">
      <Hero eyebrow="Edit details" title={fullName} description="The patient ID never changes. Medical history, documents and the doctor are changed on the patient record." back={{ href: profileUrl, label: 'Patient record' }}>
        <div className="flex flex-wrap gap-1.5">
          {patient.uhid && <Chip tone="teal">{patient.uhid}</Chip>}
          {patient.registered_on && (
            <Chip tone="slate">
              <CalendarDays className="h-3 w-3" aria-hidden="true" /> Registered {shortDate(patient.registered_on)}
            </Chip>
          )}
          {patient.current_practitioner_name && (
            <Chip tone="blue">
              <Stethoscope className="h-3 w-3" aria-hidden="true" /> {patient.current_practitioner_name}
            </Chip>
          )}
        </div>
      </Hero>

      {problem && <ErrorBlock>{problem}</ErrorBlock>}

      <form noValidate onSubmit={submit} className="space-y-4">
        <SectionCard title="Identity" icon={UserRound} tone="blue">
          <IdentityFields {...fields} />
        </SectionCard>
        <SectionCard title="Contact" icon={Phone} tone="teal">
          <ContactFields {...fields} channels={channels} />
        </SectionCard>

        <div className="apple-card sticky bottom-[calc(env(safe-area-inset-bottom)+88px)] lg:bottom-3 z-20 flex flex-wrap items-center gap-2 rounded-[22px] p-3">
          <p className="mr-auto px-1 text-[13px] font-semibold text-[#6E6E73]">{dirty ? 'You have unsaved changes.' : 'Nothing has changed yet.'}</p>
          <Link href={profileUrl} className={BTN}>
            Cancel
          </Link>
          <PButton type="submit" variant="primary" icon={Save} loading={saving} disabled={!dirty}>
            {saving ? 'Saving…' : 'Save changes'}
          </PButton>
        </div>
      </form>
    </div>
  );
}
