import { useEffect, useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { FileText, HeartPulse, MessageCircle, Paperclip, Phone, ShieldCheck, Smile, Trash2, Upload, UserPlus, UserRound, UsersRound, type LucideIcon } from 'lucide-react';
import { BTN, BTN_SM, Chip, ErrorBlock, FOCUS, Hero, Notice, PatientDialog, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Checkbox, Field, Select, Switch, Textarea } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { requestKey, useDuplicateSuggestions } from '@/pages/Clinic/Reception/intake/PatientFields';
import { ChoiceList, ContactFields, EMPTY_VALUES, IdentityFields, NotesField, validateValues, type Choice, type PatientValues } from './registration/fields';
import type { DuplicateMatch, FieldState, PractitionerOption, SpecialtyOption } from './registration/types';

type Entry = { key: string; name: string };

interface CreateProps {
  practitioners: PractitionerOption[];
  specialties: SpecialtyOption[];
  branch: { id: number; name: string } | null;
  form: {
    fields: Record<string, { state: FieldState }>;
    catalogue: { conditions: Entry[]; allergies: Entry[]; medications: Entry[]; surgical_history?: Entry[]; family_history?: Entry[] };
    quick_care: { allergy_status: string };
    can: { record_clinical: boolean };
  } | null;
  channels?: string[];
  consentMethods?: string[];
  can: { documents: boolean };
  links: { index: string };
}

type Health = {
  conditions: Choice[];
  allergies: Choice[];
  allergy_none: boolean;
  medications: Choice[];
  surgical: Choice[];
  family: Choice[];
  notes: string;
  dental: Choice[];
  dentalHistory: string;
  physio: string;
};

const EMPTY_HEALTH: Health = { conditions: [], allergies: [], allergy_none: false, medications: [], surgical: [], family: [], notes: '', dental: [], dentalHistory: '', physio: '' };

const DENTAL_COMPLAINTS = ['Tooth pain', 'Sensitivity', 'Bleeding gums', 'Previous root canal', 'Dental implant', 'Braces or aligners', 'Grinding', 'Cavities or fillings'].map((name) => ({ key: name, name }));

const DOCUMENT_TYPES = [
  { value: 'medical_report', label: 'Report or prescription' },
  { value: 'xray', label: 'X-ray or scan' },
  { value: 'intraoral_photo', label: 'Mouth photo' },
  { value: 'lab_report', label: 'Lab report' },
  { value: 'id_proof', label: 'ID proof' },
  { value: 'other', label: 'Other' },
];

const METHOD_LABEL: Record<string, string> = { verbal: 'Said so at the desk', written: 'Signed form', digital: 'Online or on a screen', imported: 'From older records' };

const NOTES_MAX = 1000;

export default function PatientsCreate(props: CreateProps) {
  return (
    <ClinicPortalShell title="Add patient">
      <Registration {...props} />
    </ClinicPortalShell>
  );
}

function Section({ id, title, icon, tone, caption, children }: { id: string; title: string; icon: LucideIcon; tone: Tone; caption?: string; children: ReactNode }) {
  return (
    <div id={id} className="scroll-mt-28">
      <SectionCard title={title} icon={icon} tone={tone} caption={caption}>
        {children}
      </SectionCard>
    </div>
  );
}

function Registration({ practitioners, specialties, branch, form, channels = [], consentMethods = [], can, links }: CreateProps) {
  const page = usePage<{ flash?: { possible_duplicates?: DuplicateMatch[] | null } }>();
  const stateOf = (field: string): FieldState => form?.fields?.[field]?.state ?? 'optional';
  const clinical = form?.can.record_clinical ?? false;
  const dental = specialties.some((item) => /dental|ortho/i.test(item.key));
  const physio = specialties.some((item) => /physio/i.test(item.key));

  const [values, setValues] = useState<PatientValues>(EMPTY_VALUES);
  const [health, setHealth] = useState<Health>(EMPTY_HEALTH);
  const [doctor, setDoctor] = useState('');
  const [consent, setConsent] = useState({ given: false, method: 'verbal' });
  const [files, setFiles] = useState<{ file: File; type: string }[]>([]);
  const [fileProblem, setFileProblem] = useState<string | null>(null);
  const [override, setOverride] = useState({ confirmed: false, reason: '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [discarding, setDiscarding] = useState(false);
  const key = useRef(requestKey());
  const leaving = useRef(false);

  const set = <K extends keyof PatientValues>(field: K, value: PatientValues[K]) => {
    setValues((current) => ({ ...current, [field]: value }));
    setErrors((current) => ({ ...current, [field]: '' }));
  };
  const note = <K extends keyof Health>(field: K, value: Health[K]) => {
    setHealth((current) => ({ ...current, [field]: value }));
    setErrors((current) => ({ ...current, [field]: '' }));
  };
  const fields = { values, errors, stateOf, set };

  const [matches, setMatches] = useDuplicateSuggestions(values as unknown as Parameters<typeof useDuplicateSuggestions>[0], true);
  const flashed = page.props.flash?.possible_duplicates;
  useEffect(() => {
    if (flashed && flashed.length > 0) {
      setMatches(flashed);
    }
  }, [flashed, setMatches]);
  useEffect(() => {
    if (matches.length === 0) {
      setOverride({ confirmed: false, reason: '' });
    }
  }, [matches.length]);

  const dirty = JSON.stringify(values) !== JSON.stringify(EMPTY_VALUES) || JSON.stringify(health) !== JSON.stringify(EMPTY_HEALTH) || files.length > 0;
  useEffect(() => {
    if (!dirty) {
      return;
    }
    const removeBefore = router.on('before', (event) => {
      if (leaving.current || event.detail.visit.method !== 'get') {
        return;
      }
      if (!window.confirm('Leave without registering this patient? What you entered will be lost.')) {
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

  const addFiles = (list: FileList | null) => {
    const picked = Array.from(list ?? []);
    const good = picked.filter((file) => /\.(pdf|jpe?g|png|webp)$/i.test(file.name) && file.size <= 10 * 1024 * 1024);
    setFileProblem(good.length < picked.length ? 'Only PDF, JPG, PNG or WEBP files up to 10 MB can be added.' : files.length + good.length > 5 ? 'Up to 5 files at registration; add more from the patient record.' : null);
    setFiles((current) => [...current, ...good.map((file) => ({ file, type: 'medical_report' }))].slice(0, 5));
  };

  /** The dental and physiotherapy answers are kept as labelled lines of the medical notes. */
  const notes = () =>
    [
      health.notes.trim(),
      health.dental.length ? `[Dental complaints]: ${health.dental.map((item) => item.label).join(', ')}` : null,
      health.dentalHistory.trim() ? `[Dental history]: ${health.dentalHistory.trim()}` : null,
      health.physio.trim() ? `[Physiotherapy]: ${health.physio.trim()}` : null,
    ]
      .filter(Boolean)
      .join('\n');

  const fail = (found: Record<string, string>, message: string) => {
    setErrors(found);
    setProblem(message);
    window.requestAnimationFrame(() => {
      const target = document.querySelector<HTMLElement>('main [aria-invalid="true"], main [role="alert"]');
      target?.scrollIntoView({ block: 'center', behavior: 'smooth' });
      target?.focus?.();
    });
  };

  const submit = (event?: FormEvent) => {
    event?.preventDefault();
    if (saving) {
      return;
    }
    const found = validateValues(values, stateOf);
    if (stateOf('doctor_id') === 'required' && !doctor) {
      found.doctor_id = 'Choose a doctor.';
    }
    if (clinical) {
      const required: [keyof Health, string, Choice[]][] = [
        ['conditions', 'medical_conditions', health.conditions],
        ['allergies', 'allergies', health.allergies],
        ['medications', 'medications', health.medications],
        ['surgical', 'surgical_history', health.surgical],
        ['family', 'family_history', health.family],
      ];
      required.forEach(([field, config, list]) => {
        if (stateOf(config) === 'required' && list.length === 0) {
          found[field] = 'This clinic requires it.';
        }
      });
      if (form?.quick_care.allergy_status === 'required' && health.allergies.length === 0 && !health.allergy_none) {
        found.allergies = 'Record the allergies, or confirm there are none.';
      }
    }
    if (notes().length > NOTES_MAX) {
      found.notes = `The notes, with the dental answers, are ${notes().length} characters; ${NOTES_MAX} fit.`;
    }
    if (matches.length > 0 && (!override.confirmed || override.reason.trim().length < 3)) {
      found.duplicate = 'Say this is a different person, and why, or open the existing record.';
    }
    if (Object.keys(found).length > 0) {
      fail(found, 'Some details need attention.');

      return;
    }

    const data = new FormData();
    data.append('surface', 'full_page');
    data.append('idempotency_key', key.current);
    (Object.keys(EMPTY_VALUES) as (keyof PatientValues)[]).forEach((field) => {
      if (field === 'dob_unknown' || field === 'age' || field === 'date_of_birth') {
        return;
      }
      const value = values[field].trim();
      if (value) {
        data.append(field, value);
      }
    });
    if (values.dob_unknown && values.age) {
      data.append('age', values.age);
    } else if (!values.dob_unknown && values.date_of_birth) {
      data.append('date_of_birth', values.date_of_birth);
    }
    if (doctor) {
      data.append('doctor_id', doctor);
    }
    if (clinical) {
      const lists: [string, Choice[]][] = [
        ['medical_conditions', health.conditions],
        ['allergies', health.allergies],
        ['medications', health.medications],
        ['surgical_history', health.surgical],
        ['family_history', health.family],
      ];
      lists.forEach(([name, list]) =>
        list.forEach((item, index) => {
          if (item.key) {
            data.append(`${name}[${index}][key]`, item.key);
          }
          data.append(`${name}[${index}][label]`, item.label);
        }),
      );
      if (health.allergies.length === 0 && health.allergy_none) {
        data.append('allergy_status', 'none_known');
      }
    }
    if (notes()) {
      data.append('notes', notes());
    }
    specialties.forEach((item) => data.append('specialties[]', item.key));
    data.append('communication_consent', consent.given ? '1' : '0');
    if (consent.given) {
      data.append('consent_capture_method', consent.method);
    }
    if (matches.length > 0) {
      matches.forEach((match) => data.append('duplicate_acknowledged_ids[]', String(match.id)));
      data.append('duplicate_reason', override.reason.trim());
    }
    files.forEach((item, index) => {
      data.append(`documents[${index}]`, item.file);
      data.append(`document_types[${index}]`, item.type);
    });

    setProblem(null);
    router.post(route('clinic.patients.store'), data as never, {
      preserveScroll: true,
      onStart: () => {
        setSaving(true);
        leaving.current = true;
      },
      onFinish: () => {
        setSaving(false);
        leaving.current = false;
      },
      onSuccess: () => {
        key.current = requestKey();
      },
      onError: (server) => {
        const found = server as Record<string, string>;
        // The health lists are named as the server names them.
        fail({ ...found, conditions: found.medical_conditions ?? '', surgical: found.surgical_history ?? '', family: found.family_history ?? '' }, found.duplicate || found.duplicate_reason || Object.values(found)[0] || 'Some details need attention.');
      },
      onNetworkError: () => {
        setProblem('No connection: the patient was not registered. What you entered is still here.');

        return false;
      },
      onHttpException: () => {
        setProblem('The server could not save the patient. Nothing was registered; try again.');

        return false;
      },
    });
  };

  const sections: { id: string; label: string; icon: LucideIcon; show: boolean }[] = [
    { id: 'identity', label: 'Identity', icon: UserRound, show: true },
    { id: 'contact', label: 'Contact', icon: Phone, show: true },
    { id: 'health', label: 'Health', icon: HeartPulse, show: clinical },
    { id: 'dental', label: dental ? 'Dental' : 'Physiotherapy', icon: Smile, show: dental || physio },
    { id: 'consent', label: 'Consent', icon: MessageCircle, show: true },
    { id: 'documents', label: 'Documents', icon: Paperclip, show: can.documents },
  ];
  const jump = (id: string) => document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });

  return (
    <div className="mx-auto w-full max-w-[1280px] space-y-4 pb-10">
      <Hero
        eyebrow="Patient management"
        title="Add a patient"
        description={`A permanent record${branch ? ` at ${branch.name}` : ''}. The patient ID is given automatically.`}
        back={{ href: links.index, label: 'Patients' }}
      />

      {problem && <ErrorBlock>{problem}</ErrorBlock>}

      <div className="grid items-start gap-4 lg:grid-cols-[220px_minmax(0,1fr)]">
        <nav aria-label="Form sections" className="apple-card sticky top-24 hidden rounded-[22px] p-2 lg:block">
          <ul className="space-y-1">
            {sections
              .filter((item) => item.show)
              .map(({ id, label, icon: Icon }) => (
                <li key={id}>
                  <button type="button" onClick={() => jump(id)} className={cn('flex min-h-10 w-full items-center gap-2.5 rounded-full px-3 text-left text-[13.5px] font-bold text-[#475569] hover:bg-[#F0FDFA] hover:text-[#063F3B]', FOCUS)}>
                    <Icon className="h-4 w-4 text-[#0F766E]" aria-hidden="true" />
                    {label}
                  </button>
                </li>
              ))}
          </ul>
        </nav>

        <form noValidate onSubmit={submit} className="min-w-0 space-y-4">
          <Section id="identity" title="Identity" icon={UserRound} tone="blue" caption="Who the patient is.">
            <IdentityFields {...fields} autoFocus />
          </Section>

          <Section id="contact" title="Contact" icon={Phone} tone="teal" caption="The mobile number finds them again.">
            <ContactFields {...fields} channels={channels} />

            {stateOf('doctor_id') !== 'hidden' && practitioners.length > 0 && (
              <Field label="Doctor" htmlFor="register-doctor" required={stateOf('doctor_id') === 'required'} error={errors.doctor_id} hint="Choosing a doctor also opens today’s first visit." className="mt-4 sm:max-w-sm">
                <Select id="register-doctor" value={doctor} placeholder="Not chosen" onChange={(event) => setDoctor(event.target.value)} options={practitioners.map((item) => ({ value: String(item.id), label: item.name }))} />
              </Field>
            )}

            {matches.length > 0 && (
              <div role="alert" className="mt-4 space-y-3 rounded-[18px] bg-[#FFFBEB] p-4">
                <p className="flex items-center gap-2 text-[14px] font-bold text-[#92400E]">
                  <UsersRound className="h-5 w-5" aria-hidden="true" />
                  This may already be a patient here
                </p>
                <ul className="space-y-2">
                  {matches.map((match) => (
                    <li key={match.id} className="flex flex-wrap items-center gap-2 rounded-2xl bg-white px-3 py-2.5">
                      <div className="min-w-0 flex-1 basis-[180px]">
                        <p className="text-[13.5px] font-bold">
                          {match.name} {match.uhid && <span className="font-semibold text-[#6E6E73]">{match.uhid}</span>}
                        </p>
                        <p className="text-[12.5px] text-[#6E6E73]">{[match.phone_hint, match.age !== null ? `${match.age} y` : null, match.last_seen ? `seen at ${match.last_seen.branch}` : null].filter(Boolean).join(' · ')}</p>
                      </div>
                      {match.restricted ? (
                        <Chip tone="slate">Another branch: ask them to share it</Chip>
                      ) : (
                        <Link href={route('clinic.patients.show', match.id)} className={BTN_SM}>
                          Open record
                        </Link>
                      )}
                    </li>
                  ))}
                </ul>
                <Checkbox checked={override.confirmed} onCheckedChange={(on: boolean) => setOverride((current) => ({ ...current, confirmed: on }))} label="This is a different person" />
                {override.confirmed && (
                  <Field label="Why?" htmlFor="override-reason" required>
                    <Textarea id="override-reason" rows={2} maxLength={500} value={override.reason} placeholder="For example: child using a parent’s mobile." onChange={(event) => setOverride((current) => ({ ...current, reason: event.target.value }))} />
                  </Field>
                )}
                {errors.duplicate && <p className="text-[12.5px] font-bold text-[#BE123C]">{errors.duplicate}</p>}
              </div>
            )}
          </Section>

          {clinical && (
            <Section id="health" title="Health and safety" icon={HeartPulse} tone="rose" caption="What the doctor must know before treating.">
              <div className="space-y-5">
                {stateOf('allergies') !== 'hidden' && (
                  <ChoiceList label="Allergies" required={stateOf('allergies') === 'required' || form?.quick_care.allergy_status === 'required'} chosen={health.allergies} suggestions={form?.catalogue.allergies} onChange={(next) => setHealth((current) => ({ ...current, allergies: next, allergy_none: next.length ? false : current.allergy_none }))} placeholder="Another allergy, e.g. latex" error={errors.allergies}>
                    <div className="mb-2">
                      <Checkbox checked={health.allergy_none} disabled={health.allergies.length > 0} onCheckedChange={(on: boolean) => note('allergy_none', on)} label="No known allergies" />
                    </div>
                  </ChoiceList>
                )}
                {stateOf('medical_conditions') !== 'hidden' && <ChoiceList label="Medical conditions" required={stateOf('medical_conditions') === 'required'} chosen={health.conditions} suggestions={form?.catalogue.conditions} onChange={(next) => note('conditions', next)} placeholder="Another condition" error={errors.conditions} />}
                {stateOf('medications') !== 'hidden' && <ChoiceList label="Medicines they take" required={stateOf('medications') === 'required'} chosen={health.medications} suggestions={form?.catalogue.medications} onChange={(next) => note('medications', next)} placeholder="Medicine name" error={errors.medications} />}
                {stateOf('surgical_history') !== 'hidden' && <ChoiceList label="Past surgery" required={stateOf('surgical_history') === 'required'} chosen={health.surgical} suggestions={form?.catalogue.surgical_history} onChange={(next) => note('surgical', next)} placeholder="Operation" error={errors.surgical} />}
                {stateOf('family_history') !== 'hidden' && <ChoiceList label="Family history" required={stateOf('family_history') === 'required'} chosen={health.family} suggestions={form?.catalogue.family_history} onChange={(next) => note('family', next)} placeholder="Condition in the family" error={errors.family} />}
                <NotesField label="Medical notes" value={health.notes} onChange={(value) => note('notes', value)} max={NOTES_MAX} placeholder="Anything else that matters for treatment." error={errors.notes} />
              </div>
            </Section>
          )}

          {(dental || physio) && (
            <Section id="dental" title={dental ? 'Dental' : 'Physiotherapy'} icon={Smile} tone="violet" caption="Why they came, in their words. Charting happens in the consultation.">
              <div className="space-y-4">
                {dental && (
                  <>
                    <ChoiceList label="Dental complaints" chosen={health.dental} suggestions={DENTAL_COMPLAINTS} onChange={(next) => note('dental', next)} placeholder="Another complaint" />
                    <NotesField label="Past dental treatment" value={health.dentalHistory} onChange={(value) => note('dentalHistory', value)} max={400} />
                  </>
                )}
                {physio && <NotesField label="Physiotherapy: what hurts, since when" value={health.physio} onChange={(value) => note('physio', value)} max={400} />}
              </div>
            </Section>
          )}

          <Section id="consent" title="Messages and consent" icon={MessageCircle} tone="green" caption="WhatsApp and other messages follow this.">
            <Switch checked={consent.given} onCheckedChange={(on: boolean) => setConsent((current) => ({ ...current, given: on }))} label="The patient agrees to receive messages on WhatsApp" />
            {consent.given && consentMethods.length > 0 && (
              <Field label="How did they agree?" htmlFor="consent-method" className="mt-3 sm:max-w-sm">
                <Select id="consent-method" value={consent.method} onChange={(event) => setConsent((current) => ({ ...current, method: event.target.value }))} options={consentMethods.map((value) => ({ value, label: METHOD_LABEL[value] ?? value }))} />
              </Field>
            )}
          </Section>

          {can.documents && (
            <Section id="documents" title="Documents" icon={Paperclip} tone="amber" caption="Reports, X-rays or an ID they brought. Each file is scanned.">
              <label className={cn(BTN, 'cursor-pointer focus-within:ring-2 focus-within:ring-[#0EA5A4]')}>
                <Upload className="h-4 w-4" aria-hidden="true" /> Choose files
                <input
                  type="file"
                  multiple
                  accept=".pdf,.jpg,.jpeg,.png,.webp"
                  className="sr-only"
                  onChange={(event) => {
                    addFiles(event.target.files);
                    event.target.value = '';
                  }}
                />
              </label>
              {(fileProblem || errors.documents) && (
                <div className="mt-3">
                  <Notice tone="rose">{fileProblem || errors.documents}</Notice>
                </div>
              )}
              {files.length > 0 && (
                <ul className="mt-3 space-y-2">
                  {files.map((item, index) => (
                    <li key={`${item.file.name}-${index}`} className="flex flex-wrap items-center gap-2 rounded-2xl border border-[#E6EFED] px-3 py-2">
                      <FileText className="h-4 w-4 shrink-0 text-[#0F766E]" aria-hidden="true" />
                      <span className="min-w-0 flex-1 basis-[160px] truncate text-[13.5px] font-bold">{item.file.name}</span>
                      <Select aria-label={`Type of ${item.file.name}`} value={item.type} onChange={(event) => setFiles((current) => current.map((file, at) => (at === index ? { ...file, type: event.target.value } : file)))} options={DOCUMENT_TYPES} />
                      <button type="button" aria-label={`Remove ${item.file.name}`} onClick={() => setFiles((current) => current.filter((_, at) => at !== index))} className={cn(BTN_SM, 'w-9 px-0 text-[#BE123C]')}>
                        <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </Section>
          )}

          <div className="apple-card sticky bottom-[calc(env(safe-area-inset-bottom)+88px)] lg:bottom-3 z-20 flex flex-wrap items-center gap-2 rounded-[22px] p-3">
            <p className="mr-auto hidden items-center gap-2 px-1 text-[13px] font-semibold text-[#6E6E73] sm:flex">
              <ShieldCheck className="h-4 w-4 text-[#0F766E]" aria-hidden="true" />
              {matches.length > 0 ? 'Check the possible duplicate before saving.' : 'Existing patients are checked before saving.'}
            </p>
            <PButton variant="ghost" onClick={() => (dirty ? setDiscarding(true) : router.visit(links.index))} disabled={saving}>
              Cancel
            </PButton>
            <PButton type="submit" variant="primary" icon={UserPlus} loading={saving} className="grow sm:grow-0">
              {saving ? 'Registering…' : 'Register patient'}
            </PButton>
          </div>
        </form>
      </div>

      {discarding && (
        <PatientDialog
          title="Discard this registration?"
          description="Nothing has been saved. What you entered will be lost."
          icon={Trash2}
          tone="rose"
          size="sm"
          onClose={() => setDiscarding(false)}
          footer={
            <>
              <PButton onClick={() => setDiscarding(false)}>Keep editing</PButton>
              <PButton
                variant="danger"
                onClick={() => {
                  leaving.current = true;
                  router.visit(links.index);
                }}
              >
                Discard
              </PButton>
            </>
          }
        >
          <p className="text-[13.5px] text-[#475569]">The patient has not been registered.</p>
        </PatientDialog>
      )}
    </div>
  );
}
