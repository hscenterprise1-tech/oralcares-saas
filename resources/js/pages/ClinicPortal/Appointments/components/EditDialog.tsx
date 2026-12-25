import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { ArrowRight, Pencil } from 'lucide-react';
import { ERROR_COPY, errorKind, requestJson } from '@/clinic/http';
import { ErrorBlock, GroupLabel, Notice, PatientDialog, PButton, SkeletonRows } from '@/clinic/patients/kit';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { longDate, timeOf } from '../lib/dates';
import { personName, type AppointmentItem, type CalendarProps, type Slot } from '../lib/types';
import { SlotPicker } from './SlotPicker';

/** `AppointmentEditController::options`. */
interface Options {
  branches: { id: number; name: string }[];
  providers: { id: number; name: string }[];
  services: { id: number; name: string; duration_minutes: number | null }[];
  rooms: { id: number; name: string }[];
  current: { room_id: number | null; notes: string | null; service_id: number | null };
}

interface Form {
  branch_id: number;
  practitioner_id: string;
  service_id: string;
  room_id: string;
  date: string;
  time: string;
  duration: string;
  notes: string;
  name: string;
  phone: string;
  reason: string;
}

const BOX = 'space-y-3 rounded-[18px] border border-[#E6EFED] p-3.5';

/**
 * Change one booking's details. The server checks the doctor, chair, hours and leave again on save and says why when
 * a time cannot be had. Nothing is saved until the changes are confirmed.
 */
export function EditDialog({ appointment, props, onClose }: { appointment: AppointmentItem | null; props: CalendarProps; onClose: () => void }) {
  return appointment ? <EditForm key={appointment.id} appointment={appointment} props={props} onClose={onClose} /> : null;
}

function EditForm({ appointment, props, onClose }: { appointment: AppointmentItem; props: CalendarProps; onClose: () => void }) {
  const initial: Form = {
    branch_id: props.branch.id,
    practitioner_id: appointment.provider_id === null ? '' : String(appointment.provider_id),
    service_id: appointment.service ? String(appointment.service.id) : '',
    room_id: '',
    date: appointment.start.slice(0, 10),
    time: appointment.start.slice(11, 16),
    duration: String(appointment.duration_minutes),
    notes: appointment.notes ?? '',
    name: appointment.new_case?.name ?? '',
    phone: appointment.new_case?.phone ?? '',
    reason: '',
  };
  const [form, setForm] = useState<Form>(initial);
  const [options, setOptions] = useState<Options | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [slot, setSlot] = useState<Slot | null>(null);
  const [showSlots, setShowSlots] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);
  const set = <K extends keyof Form>(key: K, value: Form[K]) => setForm((current) => ({ ...current, [key]: value }));

  useEffect(() => {
    const controller = new AbortController();
    setOptions(null);
    setLoadError(null);
    requestJson<Options>('GET', `${props.links.index}/${appointment.id}/edit-options`, { query: { branch_id: form.branch_id }, signal: controller.signal })
      .then((result) => {
        setOptions(result);
        // The chair on the booking is chosen only while looking at its own branch.
        setForm((current) => ({ ...current, room_id: current.branch_id === props.branch.id && result.current.room_id ? String(result.current.room_id) : '' }));
      })
      .catch((exception) => {
        const kind = errorKind(exception);
        if (kind !== 'aborted') {
          setLoadError(ERROR_COPY[kind]);
        }
      });

    return () => controller.abort();
  }, [form.branch_id, appointment.id, props.links.index, props.branch.id]);

  const nameOf = (list: { id: number; name: string }[] | undefined, id: string, none: string) => list?.find((row) => String(row.id) === id)?.name ?? none;
  const when = `${longDate(form.date)}, ${timeOf(`${form.date}T${form.time}:00`)}`;
  const changes: [string, string, string][] = (
    [
      ['Date and time', `${longDate(initial.date)}, ${timeOf(appointment.start)}`, when],
      ['Length', `${initial.duration} min`, `${form.duration} min`],
      ['Branch', props.branch.name, nameOf(options?.branches, String(form.branch_id), props.branch.name)],
      ['Doctor', appointment.provider_name ?? 'None', nameOf(options?.providers, form.practitioner_id, 'None')],
      ['Service', appointment.service?.name ?? 'General appointment', form.service_id === initial.service_id ? (appointment.service?.name ?? 'General appointment') : nameOf(options?.services, form.service_id, 'General appointment')],
      ['Chair or room', appointment.resource?.name ?? 'None', form.room_id ? nameOf(options?.rooms, form.room_id, 'None') : (appointment.resource?.name ?? 'None')],
      ['Notes', initial.notes || 'None', form.notes || 'None'],
      ['Name', initial.name, form.name],
      ['Mobile', initial.phone || 'None', form.phone || 'None'],
    ] as [string, string, string][]
  ).filter(([, before, after]) => before !== after);
  const movesTime = form.date !== initial.date || form.time !== initial.time || form.practitioner_id !== initial.practitioner_id || form.branch_id !== initial.branch_id;

  const save = () => {
    setSaving(true);
    router.patch(
      `${props.links.index}/${appointment.id}`,
      {
        branch_id: form.branch_id,
        practitioner_id: Number(form.practitioner_id),
        service_id: form.service_id ? Number(form.service_id) : null,
        room_id: form.room_id ? Number(form.room_id) : null,
        scheduled_at: `${form.date} ${form.time}`,
        duration_minutes: Number(form.duration),
        notes: form.notes || null,
        reason: form.reason || null,
        ...(appointment.patient ? {} : { name: form.name, phone: form.phone || null }),
      },
      {
        preserveScroll: true,
        preserveState: true,
        onSuccess: onClose,
        onError: (received) => {
          setErrors(received as Record<string, string>);
          setConfirming(false);
        },
        onFinish: () => setSaving(false),
      },
    );
  };

  const firstError = Object.values(errors)[0];

  return (
    <PatientDialog
      title={confirming ? 'Save these changes?' : 'Edit appointment'}
      description={`${personName(appointment)} · ${appointment.reference}`}
      icon={Pencil}
      tone="blue"
      size="lg"
      busy={saving}
      onClose={onClose}
      footer={
        confirming ? (
          <>
            <PButton variant="ghost" onClick={() => setConfirming(false)} disabled={saving}>
              Back
            </PButton>
            <PButton variant="primary" loading={saving} onClick={save}>
              Confirm and save
            </PButton>
          </>
        ) : (
          <>
            <PButton variant="ghost" onClick={onClose}>
              Cancel
            </PButton>
            <PButton
              variant="primary"
              disabled={!options || changes.length === 0 || !form.practitioner_id || !form.date || !form.time || !form.duration || (!appointment.patient && !form.name.trim())}
              onClick={() => {
                setErrors({});
                setConfirming(true);
              }}
            >
              Review changes
            </PButton>
          </>
        )
      }
    >
      {firstError && <ErrorBlock>{firstError}</ErrorBlock>}
      {confirming ? (
        <>
          <ul className="space-y-2">
            {changes.map(([label, before, after]) => (
              <li key={label} className="rounded-[18px] border border-[#E6EFED] p-3">
                <p className="text-[12px] font-bold uppercase tracking-[0.06em] text-[#475569]">{label}</p>
                <p className="mt-1 flex flex-wrap items-center gap-2 text-[13.5px]">
                  <span className="text-[#6E6E73] line-through">{before}</span>
                  <ArrowRight className="h-4 w-4 text-[#0F766E]" aria-hidden="true" />
                  <span className="font-bold">{after}</span>
                </p>
              </li>
            ))}
          </ul>
          {movesTime && appointment.patient && <Notice tone="teal">The reminder moves with the appointment, and the patient is told the new details where messages are switched on.</Notice>}
          {appointment.series_id && <Notice tone="slate">Only this appointment changes. To move the whole series, use Reschedule.</Notice>}
          <Field label="Reason for the change (optional)" htmlFor="ed-reason">
            <Textarea id="ed-reason" rows={2} maxLength={500} value={form.reason} onChange={(event) => set('reason', event.target.value)} />
          </Field>
        </>
      ) : loadError ? (
        <ErrorBlock>{loadError}</ErrorBlock>
      ) : !options ? (
        <SkeletonRows rows={4} />
      ) : (
        <>
          {!appointment.patient && (
            <section aria-label="New case" className={BOX}>
              <GroupLabel>New case</GroupLabel>
              <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Name" htmlFor="ed-name" error={errors.name}>
                  <Input id="ed-name" value={form.name} maxLength={150} onChange={(event) => set('name', event.target.value)} />
                </Field>
                <Field label="Mobile" htmlFor="ed-phone" error={errors.phone}>
                  <Input id="ed-phone" inputMode="tel" value={form.phone} onChange={(event) => set('phone', event.target.value)} />
                </Field>
              </div>
            </section>
          )}
          <section aria-label="Who and where" className={BOX}>
            <GroupLabel>Who and where</GroupLabel>
            <div className="grid gap-3 sm:grid-cols-2">
              {options.branches.length > 1 && (
                <Field label="Branch" htmlFor="ed-branch" error={errors.branch_id}>
                  <Select id="ed-branch" value={String(form.branch_id)} onChange={(event) => setForm((current) => ({ ...current, branch_id: Number(event.target.value), room_id: '' }))} options={options.branches.map((row) => ({ value: String(row.id), label: row.name }))} />
                </Field>
              )}
              <Field label="Doctor / therapist" htmlFor="ed-doctor" error={errors.practitioner_id}>
                <Select id="ed-doctor" value={form.practitioner_id} onChange={(event) => set('practitioner_id', event.target.value)} options={[{ value: '', label: 'Choose' }, ...options.providers.map((row) => ({ value: String(row.id), label: row.name }))]} />
              </Field>
              <Field label="Service" htmlFor="ed-service" error={errors.service_id}>
                <Select
                  id="ed-service"
                  value={form.service_id}
                  onChange={(event) => set('service_id', event.target.value)}
                  options={[
                    { value: '', label: 'General appointment' },
                    ...options.services.map((row) => ({ value: String(row.id), label: row.name })),
                    ...(appointment.service && !options.services.some((row) => row.id === appointment.service?.id) ? [{ value: String(appointment.service.id), label: appointment.service.name }] : []),
                  ]}
                />
              </Field>
              {options.rooms.length > 0 && (
                <Field label="Chair or room" htmlFor="ed-room" error={errors.room_id}>
                  <Select id="ed-room" value={form.room_id} onChange={(event) => set('room_id', event.target.value)} options={[{ value: '', label: 'Choose automatically if moved' }, ...options.rooms.map((row) => ({ value: String(row.id), label: row.name }))]} />
                </Field>
              )}
            </div>
          </section>
          <section aria-label="When" className={BOX}>
            <GroupLabel>When</GroupLabel>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
              <Field label="Date" htmlFor="ed-date">
                <Input id="ed-date" type="date" min={props.today < initial.date ? props.today : initial.date} value={form.date} onChange={(event) => set('date', event.target.value)} />
              </Field>
              <Field label="Start time" htmlFor="ed-time" error={errors.scheduled_at}>
                <Input id="ed-time" type="time" value={form.time} onChange={(event) => set('time', event.target.value)} />
              </Field>
              <Field label="Length (min)" htmlFor="ed-duration" error={errors.duration_minutes}>
                <Input id="ed-duration" type="number" min={5} max={480} value={form.duration} onChange={(event) => set('duration', event.target.value)} />
              </Field>
            </div>
            {/* Free times are known for the branch on screen only; another branch's time is checked on save. */}
            {form.branch_id === props.branch.id && form.practitioner_id !== '' && (
              <>
                <PButton variant="small" aria-expanded={showSlots} onClick={() => setShowSlots(!showSlots)}>
                  {showSlots ? 'Hide free times' : 'Show free times'}
                </PButton>
                {showSlots && (
                  <SlotPicker
                    url={props.links.availability}
                    date={form.date}
                    providerId={Number(form.practitioner_id)}
                    serviceId={form.service_id ? Number(form.service_id) : null}
                    appointmentId={appointment.id}
                    value={slot}
                    onChange={(picked) => {
                      setSlot(picked);
                      if (picked) {
                        set('time', picked.start.slice(11, 16));
                      }
                    }}
                  />
                )}
              </>
            )}
          </section>
          <Field label="Notes" htmlFor="ed-notes" error={errors.notes}>
            <Textarea id="ed-notes" rows={2} maxLength={1000} value={form.notes} onChange={(event) => set('notes', event.target.value)} />
          </Field>
        </>
      )}
    </PatientDialog>
  );
}
