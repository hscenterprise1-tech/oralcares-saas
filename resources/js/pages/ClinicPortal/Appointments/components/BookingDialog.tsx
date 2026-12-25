import { useEffect, useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { CalendarPlus, Repeat, UserPlus, Users } from 'lucide-react';
import { PatientPicker } from '@/clinic';
import { ErrorBlock, GroupLabel, PatientDialog, PButton } from '@/clinic/patients/kit';
import { Segments } from '@/clinic/patients/records';
import { Checkbox, Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { offers, type BookingDraft, type CalendarProps, type PatientRef, type Slot } from '../lib/types';
import { SlotPicker } from './SlotPicker';

type Errors = Record<string, string>;

const FREQUENCY: Record<string, string> = { daily: 'Day', weekly: 'Week', fortnightly: 'Two weeks', monthly: 'Month' };
const BOX = 'space-y-3 rounded-[18px] border border-[#E6EFED] p-3.5';

/**
 * New Appointment: who, what and with whom, then a free time. The length comes
 * from the service; the room or chair, the source and the visit type are worked
 * out on the server. A new caller is booked by name and mobile only and is
 * registered when they arrive.
 */
export function BookingDialog({ open, onOpenChange, draft, props }: { open: boolean; onOpenChange: (open: boolean) => void; draft: BookingDraft; props: CalendarProps }) {
  const { providers, services, settings, links, today, options } = props;
  const [mode, setMode] = useState<'existing' | 'new'>('existing');
  const [patient, setPatient] = useState<PatientRef | null>(null);
  const [newCase, setNewCase] = useState({ name: '', phone: '', not_a_duplicate: false });
  const [serviceId, setServiceId] = useState<number | null>(null);
  const [providerId, setProviderId] = useState<number | null>(null);
  const [date, setDate] = useState(today);
  const [slot, setSlot] = useState<Slot | null>(null);
  const [notes, setNotes] = useState('');
  const [recurring, setRecurring] = useState(false);
  const [frequency, setFrequency] = useState('weekly');
  const [occurrences, setOccurrences] = useState(4);
  const [errors, setErrors] = useState<Errors>({});
  const [saving, setSaving] = useState(false);

  // Fill from the draft each time the dialog opens.
  useEffect(() => {
    if (!open) {
      return;
    }
    setMode(draft.newCase ? 'new' : 'existing');
    setPatient(draft.patient ?? null);
    setNewCase({ name: draft.newCase?.name ?? '', phone: draft.newCase?.phone ?? '', not_a_duplicate: false });
    setServiceId(draft.serviceId ?? null);
    setProviderId(draft.providerId ?? (props.filters.providers.length === 1 ? props.filters.providers[0] : providers.length === 1 ? providers[0].id : null));
    setDate(draft.start ? draft.start.slice(0, 10) : props.date < today ? today : props.date);
    setSlot(null);
    setNotes('');
    setRecurring(false);
    setErrors({});
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, draft]);

  if (!open) {
    return null;
  }

  const submit = (event?: FormEvent) => {
    event?.preventDefault();
    if (!slot) {
      setErrors({ scheduled_at: 'Choose a free time.' });

      return;
    }
    setSaving(true);
    router.post(
      links.store,
      {
        patient_id: mode === 'existing' ? (patient?.id ?? null) : null,
        new_case: mode === 'new' ? newCase : null,
        service_id: serviceId,
        practitioner_id: slot.provider_id,
        scheduled_at: slot.start.replace('T', ' '),
        notes: notes || null,
        recurrence: recurring ? { frequency, occurrences } : null,
        waitlist_id: draft.waitlistId ?? null,
      },
      {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => onOpenChange(false),
        onError: (received) => setErrors(received as Errors),
        onFinish: () => setSaving(false),
      },
    );
  };

  const duplicateWarning = errors['new_case.phone']?.startsWith('Already registered');
  const topError = errors.scheduled_at ?? errors.recurrence ?? errors.practitioner_id ?? errors.service_id;

  return (
    <PatientDialog
      title="Book appointment"
      description={`At ${props.branch.name}. The service sets the length; the room is assigned automatically.`}
      icon={CalendarPlus}
      size="lg"
      busy={saving}
      onClose={() => onOpenChange(false)}
      footer={
        <>
          <PButton variant="ghost" onClick={() => onOpenChange(false)} disabled={saving}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={saving} disabled={!slot} onClick={() => submit()}>
            {recurring ? `Book ${occurrences} appointments` : 'Book appointment'}
          </PButton>
        </>
      }
    >
      <form onSubmit={submit} className="space-y-4" noValidate>
        {topError && <ErrorBlock>{topError}</ErrorBlock>}

        <section aria-label="Patient" className={BOX}>
          <div className="flex flex-wrap items-center justify-between gap-2">
            <GroupLabel>Patient</GroupLabel>
            <Segments
              label="Patient"
              value={mode}
              onChange={setMode}
              options={[
                { key: 'existing', label: 'Registered' },
                { key: 'new', label: 'New case' },
              ]}
            />
          </div>
          {mode === 'existing' ? (
            <>
              <p className="flex items-center gap-1.5 text-[12.5px] text-[#6E6E73]">
                <Users className="h-4 w-4" aria-hidden="true" /> Search by name, mobile or UHID.
              </p>
              <PatientPicker searchUrl={links.patientSearch} value={patient} onChange={setPatient} />
              {errors.patient_id && (
                <p role="alert" className="text-[12.5px] font-bold text-[#BE123C]">
                  {errors.patient_id}
                </p>
              )}
            </>
          ) : (
            <>
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Name" htmlFor="nc-name" error={errors['new_case.name']}>
                  <Input id="nc-name" value={newCase.name} onChange={(event) => setNewCase({ ...newCase, name: event.target.value })} autoComplete="off" />
                </Field>
                <Field label="Mobile" htmlFor="nc-phone" error={duplicateWarning ? null : errors['new_case.phone']}>
                  <Input id="nc-phone" inputMode="tel" value={newCase.phone} onChange={(event) => setNewCase({ ...newCase, phone: event.target.value, not_a_duplicate: false })} autoComplete="off" />
                </Field>
              </div>
              {duplicateWarning && (
                <div role="alert" className="space-y-2 rounded-2xl bg-[#FFFBEB] px-4 py-3 text-[13px] font-semibold text-[#92500A]">
                  <p>{errors['new_case.phone']}</p>
                  <Checkbox checked={newCase.not_a_duplicate} onCheckedChange={(checked) => setNewCase({ ...newCase, not_a_duplicate: checked })} label="This is a different person on the same number" />
                </div>
              )}
              <p className="flex items-center gap-1.5 text-[12.5px] text-[#6E6E73]">
                <UserPlus className="h-4 w-4 shrink-0" aria-hidden="true" /> They are registered and checked in when they arrive.
              </p>
            </>
          )}
        </section>

        <section aria-label="Visit" className={BOX}>
          <GroupLabel>Visit</GroupLabel>
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="Service" htmlFor="bk-service" hint={services.length === 0 ? 'No services yet: the default length is used.' : undefined}>
              <Select
                id="bk-service"
                value={serviceId === null ? '' : String(serviceId)}
                onChange={(event) => {
                  const next = event.target.value ? Number(event.target.value) : null;
                  setServiceId(next);
                  // A chosen doctor who does not offer the new service: back to any.
                  const chosen = providers.find((provider) => provider.id === providerId);
                  if (chosen && !offers(chosen, next)) {
                    setProviderId(null);
                  }
                }}
                options={[{ value: '', label: `General appointment (${settings.default_duration_minutes} min)` }, ...services.map((service) => ({ value: String(service.id), label: `${service.name}${service.duration_minutes ? ` · ${service.duration_minutes} min` : ''}` }))]}
              />
            </Field>
            <Field label="Doctor / therapist" htmlFor="bk-provider">
              <Select
                id="bk-provider"
                value={providerId === null ? '' : String(providerId)}
                onChange={(event) => setProviderId(event.target.value ? Number(event.target.value) : null)}
                options={[{ value: '', label: 'Any available' }, ...providers.filter((provider) => offers(provider, serviceId)).map((provider) => ({ value: String(provider.id), label: `${provider.name}${provider.specialty ? ` · ${provider.specialty}` : ''}` }))]}
              />
            </Field>
          </div>
          <Field label="Date" htmlFor="bk-date" className="sm:max-w-[240px]">
            <Input id="bk-date" type="date" min={today} value={date} onChange={(event) => setDate(event.target.value || today)} />
          </Field>
          <SlotPicker url={links.availability} date={date} providerId={providerId} serviceId={serviceId} value={slot} onChange={setSlot} preferStart={draft.start ?? null} />
        </section>

        <Field label="Notes (optional)" htmlFor="bk-notes" error={errors.notes}>
          <Textarea id="bk-notes" maxLength={1000} rows={2} value={notes} onChange={(event) => setNotes(event.target.value)} />
        </Field>

        {settings.recurring_enabled && (
          <section aria-label="Repeat" className={BOX}>
            <p className="flex items-center gap-2 text-[13px] font-bold">
              <Repeat className="h-4 w-4 text-[#0F766E]" aria-hidden="true" /> Repeat
            </p>
            <Checkbox checked={recurring} onCheckedChange={setRecurring} label="Repeat at the same time" />
            {recurring && (
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Every" htmlFor="bk-frequency">
                  <Select id="bk-frequency" value={frequency} onChange={(event) => setFrequency(event.target.value)} options={options.frequencies.map((value) => ({ value, label: FREQUENCY[value] ?? value }))} />
                </Field>
                <Field label="Appointments in total" htmlFor="bk-count" error={errors['recurrence.occurrences']}>
                  <Input id="bk-count" type="number" min={2} max={settings.max_recurring_occurrences} value={occurrences} onChange={(event) => setOccurrences(Math.max(2, Math.min(settings.max_recurring_occurrences, Number(event.target.value) || 2)))} />
                </Field>
              </div>
            )}
          </section>
        )}
      </form>
    </PatientDialog>
  );
}
