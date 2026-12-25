import { useEffect, useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { BellRing, CalendarPlus, MessageCircle, Phone, Plus, Trash2 } from 'lucide-react';
import { PatientPicker } from '@/clinic';
import { BTN_SM, Chip, EmptyBlock, ErrorBlock, PatientDialog, PButton } from '@/clinic/patients/kit';
import { Checkbox, Field, Input, Select } from '@/clinic/ui/controls';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { shortDate } from '../lib/dates';
import type { BookingDraft, CalendarProps, PatientRef, WaitlistEntry } from '../lib/types';

const PERIOD_LABEL = { morning: 'Morning', afternoon: 'Afternoon', evening: 'Evening' } as const;

/** WhatsApp needs the country code; a ten-digit number is an Indian one. */
function whatsappLink(phone: string): string {
  const digits = phone.replace(/\D/g, '');

  return `https://wa.me/${digits.length === 10 ? `91${digits}` : digits}`;
}

/** Who is waiting for a time at this branch, longest wait first. "Book" opens the booking filled in and takes them off. */
export function WaitlistDialog({ open, onOpenChange, props, onBook }: { open: boolean; onOpenChange: (open: boolean) => void; props: CalendarProps; onBook: (draft: BookingDraft) => void }) {
  const { waitlist, can, today, links } = props;
  const [adding, setAdding] = useState(false);
  const [removing, setRemoving] = useState<number | null>(null);
  const [problem, setProblem] = useState<string | null>(null);

  useEffect(() => {
    if (open) {
      setAdding(false);
      setRemoving(null);
      setProblem(null);
    }
  }, [open]);

  if (!open) {
    return null;
  }

  const book = (entry: WaitlistEntry) => {
    onOpenChange(false);
    onBook({
      providerId: entry.provider_id,
      start: entry.wanted_date && entry.wanted_date >= today ? `${entry.wanted_date}T00:00:00` : undefined,
      patient: entry.patient_id ? { id: entry.patient_id, name: entry.name, uhid: null, phone: entry.phone } : null,
      newCase: entry.patient_id ? undefined : { name: entry.name, phone: entry.phone ?? '' },
      waitlistId: entry.id,
    });
  };

  const remove = (entry: WaitlistEntry) =>
    router.delete(links.waitlistEntry.replace('__ID__', String(entry.id)), {
      preserveScroll: true,
      preserveState: true,
      onError: (errors) => setProblem(Object.values(errors)[0] ?? 'Not removed.'),
      onFinish: () => setRemoving(null),
    });

  return (
    <PatientDialog
      title="Waiting list"
      description={`People waiting for a time at ${props.branch.name}. When a booking is cancelled, you are told who it suits.`}
      icon={BellRing}
      tone="amber"
      size="lg"
      onClose={() => onOpenChange(false)}
      footer={
        <>
          <PButton variant="ghost" onClick={() => onOpenChange(false)}>
            Close
          </PButton>
          {can.create && !adding && (
            <PButton variant="primary" icon={Plus} onClick={() => setAdding(true)}>
              Add someone
            </PButton>
          )}
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      {adding && <AddForm props={props} onDone={() => setAdding(false)} />}

      {waitlist.length === 0 ? (
        !adding && (
          <EmptyBlock icon={BellRing} tone="amber" title="Nobody is waiting">
            When someone cannot get the time they want, add them here.
          </EmptyBlock>
        )
      ) : (
        <ul className="space-y-2">
          {waitlist.map((entry) => (
            <li key={entry.id} className="rounded-[18px] border border-[#E6EFED] p-3">
              <div className="flex items-start gap-3">
                <PersonAvatar name={entry.name} />
                <div className="min-w-0 flex-1">
                  <p className="flex flex-wrap items-baseline gap-2">
                    <span className="text-[14.5px] font-bold">{entry.name}</span>
                    {entry.phone && <span className="text-[13px] font-semibold tabular-nums text-[#6E6E73]">{entry.phone}</span>}
                  </p>
                  <p className="mt-1 flex flex-wrap gap-1">
                    <Chip tone="teal">{entry.provider_name ?? 'Any doctor'}</Chip>
                    <Chip tone="blue">{entry.wanted_date ? shortDate(entry.wanted_date) : 'Any day'}</Chip>
                    <Chip tone="violet">{entry.wanted_period ? PERIOD_LABEL[entry.wanted_period] : 'Any time'}</Chip>
                    {entry.wanted_date && entry.wanted_date < today && <Chip tone="rose">That day has passed</Chip>}
                  </p>
                  {entry.note && <p className="mt-1 text-[12.5px] text-[#475569]">Note: {entry.note}</p>}
                  <p className="mt-0.5 text-[12px] text-[#6E6E73]">Added {entry.added_on === today ? 'today' : shortDate(entry.added_on)}</p>
                </div>
              </div>
              <div className="mt-2.5 flex flex-wrap items-center gap-1.5">
                {removing === entry.id ? (
                  <>
                    <span className="text-[13px] font-bold">Take off the list?</span>
                    <PButton variant="small" className="text-[#BE123C]" onClick={() => remove(entry)}>
                      Remove
                    </PButton>
                    <PButton variant="small" onClick={() => setRemoving(null)}>
                      Keep
                    </PButton>
                  </>
                ) : (
                  <>
                    {can.create && (
                      <PButton variant="small" icon={CalendarPlus} onClick={() => book(entry)}>
                        Book
                      </PButton>
                    )}
                    {entry.phone && (
                      <>
                        <a href={`tel:${entry.phone}`} aria-label={`Call ${entry.name}`} className={BTN_SM}>
                          <Phone className="h-3.5 w-3.5" aria-hidden="true" /> Call
                        </a>
                        <a href={whatsappLink(entry.phone)} target="_blank" rel="noopener noreferrer" aria-label={`WhatsApp ${entry.name}`} className={BTN_SM}>
                          <MessageCircle className="h-3.5 w-3.5" aria-hidden="true" /> WhatsApp
                        </a>
                      </>
                    )}
                    {can.create && (
                      <PButton variant="small" icon={Trash2} className="ml-auto text-[#BE123C]" onClick={() => setRemoving(entry.id)} aria-label={`Remove ${entry.name}`}>
                        Remove
                      </PButton>
                    )}
                  </>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}
    </PatientDialog>
  );
}

function AddForm({ props, onDone }: { props: CalendarProps; onDone: () => void }) {
  const { providers, links, today } = props;
  const [registered, setRegistered] = useState(false);
  const [patient, setPatient] = useState<PatientRef | null>(null);
  const [data, setData] = useState({ name: '', phone: '', practitioner_id: '', wanted_date: '', wanted_period: '', note: '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);
  const set = (key: keyof typeof data, value: string) => setData((current) => ({ ...current, [key]: value }));

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (registered && !patient) {
      setErrors({ patient_id: 'Choose a patient.' });

      return;
    }
    setSaving(true);
    router.post(
      links.waitlist,
      {
        patient_id: registered ? (patient?.id ?? null) : null,
        name: registered ? null : data.name,
        phone: data.phone || null,
        practitioner_id: data.practitioner_id || null,
        wanted_date: data.wanted_date || null,
        wanted_period: data.wanted_period || null,
        note: data.note || null,
      },
      {
        preserveScroll: true,
        preserveState: true,
        onSuccess: onDone,
        onError: (received) => setErrors(received as Record<string, string>),
        onFinish: () => setSaving(false),
      },
    );
  };

  return (
    <form onSubmit={submit} noValidate className="space-y-3 rounded-[18px] border border-[#99D5CC] bg-[#F6FDFB] p-3.5">
      <Checkbox checked={registered} onCheckedChange={setRegistered} label="Already a registered patient" />
      {registered ? (
        <div className="space-y-2">
          <PatientPicker searchUrl={links.patientSearch} value={patient} onChange={setPatient} error={errors.patient_id ?? errors.name} />
          {errors.phone && (
            <Field label="Mobile" htmlFor="wl-phone" error={errors.phone}>
              <Input id="wl-phone" inputMode="tel" value={data.phone} onChange={(event) => set('phone', event.target.value)} autoComplete="off" />
            </Field>
          )}
        </div>
      ) : (
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Name" htmlFor="wl-name" error={errors.name}>
            <Input id="wl-name" value={data.name} onChange={(event) => set('name', event.target.value)} autoComplete="off" />
          </Field>
          <Field label="Mobile" htmlFor="wl-phone" error={errors.phone}>
            <Input id="wl-phone" inputMode="tel" value={data.phone} onChange={(event) => set('phone', event.target.value)} autoComplete="off" />
          </Field>
        </div>
      )}
      <div className="grid gap-3 sm:grid-cols-3">
        <Field label="Doctor" htmlFor="wl-doctor" error={errors.practitioner_id}>
          <Select id="wl-doctor" value={data.practitioner_id} onChange={(event) => set('practitioner_id', event.target.value)} options={[{ value: '', label: 'Any doctor' }, ...providers.map((provider) => ({ value: String(provider.id), label: provider.name }))]} />
        </Field>
        <Field label="Day (optional)" htmlFor="wl-date" error={errors.wanted_date}>
          <Input id="wl-date" type="date" min={today} value={data.wanted_date} onChange={(event) => set('wanted_date', event.target.value)} />
        </Field>
        <Field label="Time of day" htmlFor="wl-period">
          <Select id="wl-period" value={data.wanted_period} onChange={(event) => set('wanted_period', event.target.value)} options={[{ value: '', label: 'Any time' }, ...Object.entries(PERIOD_LABEL).map(([value, label]) => ({ value, label }))]} />
        </Field>
      </div>
      <Field label="Note (optional)" htmlFor="wl-note" error={errors.note}>
        <Input id="wl-note" maxLength={200} value={data.note} onChange={(event) => set('note', event.target.value)} />
      </Field>
      <div className="flex justify-end gap-2">
        <PButton variant="ghost" onClick={onDone}>
          Cancel
        </PButton>
        <PButton variant="primary" type="submit" loading={saving}>
          Add to list
        </PButton>
      </div>
    </form>
  );
}
