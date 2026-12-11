import { useEffect, useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { MessageCircle, Phone, Plus, Trash2 } from 'lucide-react';
import { cn } from '@/lib/utils';
import { Button, IconButton } from '@/clinic/ui/Button';
import { Field, inputClass, Modal, selectClass } from '@/clinic/ui/Modal';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { PatientPicker } from '@/clinic';
import { shortDate } from '../lib/dates';
import type { BookingDraft, CalendarProps, PatientRef, WaitlistEntry } from '../lib/types';

const PERIOD_LABEL = { morning: 'Morning', afternoon: 'Afternoon', evening: 'Evening' } as const;

const CONTACT =
  'inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-clinic-border bg-white text-clinic-ink hover:bg-clinic-inset focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-clinic-brand-strong [@media(pointer:coarse)]:h-11 [@media(pointer:coarse)]:w-11';

/** WhatsApp needs the country code; a ten-digit number is an Indian one. */
function whatsappLink(phone: string): string {
  const digits = phone.replace(/\D/g, '');

  return `https://wa.me/${digits.length === 10 ? `91${digits}` : digits}`;
}

/**
 * Who is waiting for a time at this branch, longest wait first. "Book" opens
 * the usual booking form already filled in; booking takes them off the list.
 */
export function WaitlistDialog({
  open,
  onOpenChange,
  props,
  onBook,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  props: CalendarProps;
  onBook: (draft: BookingDraft) => void;
}) {
  const { waitlist, can, today, links } = props;
  const [adding, setAdding] = useState(false);
  const [removing, setRemoving] = useState<number | null>(null);

  useEffect(() => {
    if (open) {
      setAdding(false);
      setRemoving(null);
    }
  }, [open]);

  const book = (entry: WaitlistEntry) => {
    onOpenChange(false);
    onBook({
      providerId: entry.provider_id,
      start: entry.wanted_date && entry.wanted_date >= today ? `${entry.wanted_date}T00:00:00` : undefined,
      patient: entry.patient_id ? { id: entry.patient_id, name: entry.name, uhid: null, phone: entry.phone } : null,
      newCase: entry.patient_id ? undefined : { name: entry.name, phone: entry.phone },
      waitlistId: entry.id,
    });
  };

  const remove = (entry: WaitlistEntry) =>
    router.delete(links.waitlistEntry.replace('__ID__', String(entry.id)), {
      preserveScroll: true,
      preserveState: true,
      onFinish: () => setRemoving(null),
    });

  return (
    <Modal
      open={open}
      onOpenChange={onOpenChange}
      size="lg"
      title="Waiting list"
      description={`People waiting for a time at ${props.branch.name}. When you cancel a booking, you are told who it suits.`}
      footer={
        <>
          <Button tone="ghost" onClick={() => onOpenChange(false)}>
            Close
          </Button>
          {can.create && !adding && (
            <Button tone="primary" icon={Plus} onClick={() => setAdding(true)}>
              Add someone
            </Button>
          )}
        </>
      }
    >
      {adding && <AddForm props={props} onDone={() => setAdding(false)} />}

      {waitlist.length === 0 ? (
        !adding && (
          <p className="rounded-2xl bg-clinic-inset px-4 py-5 text-center text-[13px] text-clinic-secondary">
            Nobody is waiting. When someone cannot get the time they want, add them here.
          </p>
        )
      ) : (
        <ul className="divide-y divide-clinic-border">
          {waitlist.map((entry) => (
            <li key={entry.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:gap-3">
              <div className="flex min-w-0 flex-1 items-start gap-3">
                <PersonAvatar name={entry.name} />
                <div className="min-w-0">
                  <p className="text-[14px] font-bold text-clinic-ink">
                    {entry.name} <span className="text-[12.5px] font-medium tabular-nums text-clinic-secondary">{entry.phone}</span>
                  </p>
                  <p className="text-[12.5px] text-clinic-secondary">
                    {[
                      entry.provider_name ?? 'Any doctor',
                      entry.wanted_date ? shortDate(entry.wanted_date) : 'Any day',
                      entry.wanted_period ? PERIOD_LABEL[entry.wanted_period] : 'Any time',
                    ].join(' · ')}
                  </p>
                  {entry.note && <p className="text-[12px] text-clinic-secondary">Note: {entry.note}</p>}
                  <p className={cn('text-[11.5px]', entry.wanted_date && entry.wanted_date < today ? 'font-semibold text-amber-700' : 'text-clinic-muted')}>
                    {entry.wanted_date && entry.wanted_date < today ? 'The day they wanted has passed.' : `Added ${entry.added_on === today ? 'today' : shortDate(entry.added_on)}`}
                  </p>
                </div>
              </div>
              {removing === entry.id ? (
                <div className="flex items-center gap-1.5 pl-[52px] sm:pl-0">
                  <span className="text-[12.5px] font-semibold text-clinic-ink">Take off the list?</span>
                  <Button size="sm" tone="danger" onClick={() => remove(entry)}>
                    Remove
                  </Button>
                  <Button size="sm" tone="ghost" onClick={() => setRemoving(null)}>
                    Keep
                  </Button>
                </div>
              ) : (
                <div className="flex items-center gap-1.5 pl-[52px] sm:pl-0">
                  <a href={`tel:${entry.phone}`} aria-label={`Call ${entry.name}`} title="Call" className={CONTACT}>
                    <Phone className="h-4 w-4" aria-hidden="true" />
                  </a>
                  <a href={whatsappLink(entry.phone)} target="_blank" rel="noopener noreferrer" aria-label={`WhatsApp ${entry.name}`} title="WhatsApp" className={CONTACT}>
                    <MessageCircle className="h-4 w-4" aria-hidden="true" />
                  </a>
                  {can.create && (
                    <>
                      <Button size="sm" tone="primary" onClick={() => book(entry)}>
                        Book
                      </Button>
                      <IconButton icon={Trash2} label={`Remove ${entry.name}`} onClick={() => setRemoving(entry.id)} />
                    </>
                  )}
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
    </Modal>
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
    <form onSubmit={submit} noValidate className="mb-3 space-y-3 rounded-2xl border border-clinic-border bg-clinic-canvas p-3">
      <label className="flex min-h-9 cursor-pointer items-center gap-2 text-[12.5px] font-semibold text-clinic-ink">
        <input type="checkbox" checked={registered} onChange={(e) => setRegistered(e.target.checked)} className="h-4 w-4 rounded border-clinic-border-strong" />
        Already a registered patient
      </label>
      {registered ? (
        <div className="space-y-2">
          <PatientPicker searchUrl={links.patientSearch} value={patient} onChange={setPatient} error={errors.patient_id ?? errors.name} />
          {errors.phone && (
            <Field label="Mobile" htmlFor="wl-phone" error={errors.phone}>
              <input id="wl-phone" inputMode="tel" className={inputClass} value={data.phone} onChange={(e) => set('phone', e.target.value)} autoComplete="off" />
            </Field>
          )}
        </div>
      ) : (
        <div className="grid gap-3 sm:grid-cols-2">
          <Field label="Name" htmlFor="wl-name" error={errors.name}>
            <input id="wl-name" className={inputClass} value={data.name} onChange={(e) => set('name', e.target.value)} autoComplete="off" />
          </Field>
          <Field label="Mobile" htmlFor="wl-phone" error={errors.phone}>
            <input id="wl-phone" inputMode="tel" className={inputClass} value={data.phone} onChange={(e) => set('phone', e.target.value)} autoComplete="off" />
          </Field>
        </div>
      )}
      <div className="grid gap-3 sm:grid-cols-3">
        <Field label="Doctor" htmlFor="wl-doctor" error={errors.practitioner_id}>
          <select id="wl-doctor" className={selectClass} value={data.practitioner_id} onChange={(e) => set('practitioner_id', e.target.value)}>
            <option value="">Any doctor</option>
            {providers.map((provider) => (
              <option key={provider.id} value={provider.id}>
                {provider.name}
              </option>
            ))}
          </select>
        </Field>
        <Field label="Day (optional)" htmlFor="wl-date" error={errors.wanted_date}>
          <input id="wl-date" type="date" min={today} className={inputClass} value={data.wanted_date} onChange={(e) => set('wanted_date', e.target.value)} />
        </Field>
        <Field label="Time of day" htmlFor="wl-period">
          <select id="wl-period" className={selectClass} value={data.wanted_period} onChange={(e) => set('wanted_period', e.target.value)}>
            <option value="">Any time</option>
            {Object.entries(PERIOD_LABEL).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
        </Field>
      </div>
      <Field label="Note (optional)" htmlFor="wl-note" error={errors.note}>
        <input id="wl-note" maxLength={200} className={inputClass} value={data.note} onChange={(e) => set('note', e.target.value)} />
      </Field>
      <div className="flex justify-end gap-2">
        <Button tone="ghost" onClick={onDone}>
          Cancel
        </Button>
        <Button tone="primary" type="submit" loading={saving} loadingLabel="Adding…">
          Add to list
        </Button>
      </div>
    </form>
  );
}
