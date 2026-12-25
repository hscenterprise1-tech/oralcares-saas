import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import type { RequestPayload } from '@inertiajs/core';
import { CalendarClock, CalendarX2 } from 'lucide-react';
import { ErrorBlock, FOCUS, Notice, PatientDialog, PButton } from '@/clinic/patients/kit';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { shortDate, timeOf } from '../lib/dates';
import { personName, type AppointmentItem, type CalendarProps, type EditScope, type Slot } from '../lib/types';
import { SlotPicker } from './SlotPicker';

const SCOPES: { value: EditScope; label: string }[] = [
  { value: 'this', label: 'This appointment' },
  { value: 'following', label: 'This and the following ones' },
  { value: 'series', label: 'Every upcoming one in the series' },
];

function ScopePicker({ value, onChange }: { value: EditScope; onChange: (scope: EditScope) => void }) {
  return (
    <fieldset className="space-y-1.5">
      <legend className="mb-1.5 text-[13px] font-bold">Apply to</legend>
      {SCOPES.map((scope) => (
        <label key={scope.value} className={cn('flex min-h-11 cursor-pointer items-center gap-2.5 rounded-2xl border px-3 text-[13.5px] font-semibold', value === scope.value ? 'border-[#0F766E] bg-[#F0FDFA]' : 'border-[#E6EFED]')}>
          <input type="radio" name="scope" value={scope.value} checked={value === scope.value} onChange={() => onChange(scope.value)} className={cn('h-4 w-4 text-[#0F766E]', FOCUS)} />
          {scope.label}
        </label>
      ))}
    </fieldset>
  );
}

function send(url: string, data: RequestPayload, setSaving: (saving: boolean) => void, setError: (error: string | null) => void, onDone: () => void, fallback: string) {
  setSaving(true);
  setError(null);
  router.patch(url, data, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: onDone,
    onError: (errors) => setError(Object.values(errors)[0] ?? fallback),
    onFinish: () => setSaving(false),
  });
}

/** Reschedule through the same availability engine as booking: a date, then one of the free times, with the same or another doctor. */
export function RescheduleDialog({ appointment, props, onClose }: { appointment: AppointmentItem | null; props: CalendarProps; onClose: () => void }) {
  const [date, setDate] = useState('');
  const [providerId, setProviderId] = useState<number | null>(null);
  const [slot, setSlot] = useState<Slot | null>(null);
  const [scope, setScope] = useState<EditScope>('this');
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (!appointment) {
      return;
    }
    setReason('');
    const start = appointment.start.slice(0, 10);
    setDate(start < props.today ? props.today : start);
    setProviderId(appointment.provider_id);
    setSlot(null);
    setScope('this');
    setError(null);
  }, [appointment, props.today]);

  if (!appointment) {
    return null;
  }

  const submit = () => {
    if (!slot) {
      setError('Choose a free time.');

      return;
    }
    send(`${props.links.index}/${appointment.id}/reschedule`, { scheduled_at: slot.start.replace('T', ' '), practitioner_id: slot.provider_id, scope, reason: reason || null }, setSaving, setError, onClose, 'This could not be moved.');
  };

  return (
    <PatientDialog
      title="Reschedule"
      description={personName(appointment)}
      icon={CalendarClock}
      tone="blue"
      size="lg"
      busy={saving}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={saving}>
            Keep as is
          </PButton>
          <PButton variant="primary" loading={saving} disabled={!slot} onClick={submit}>
            Move appointment
          </PButton>
        </>
      }
    >
      <Notice tone="slate">
        Now {shortDate(appointment.start.slice(0, 10))}, {timeOf(appointment.start)} with {appointment.provider_name ?? 'no doctor'}
        {slot ? `. Moving to ${shortDate(slot.start.slice(0, 10))}, ${timeOf(slot.start)}${slot.provider_name ? ` with ${slot.provider_name}` : ''}.` : '.'}
      </Notice>
      {error && <ErrorBlock>{error}</ErrorBlock>}
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Date" htmlFor="rs-date">
          <Input id="rs-date" type="date" min={props.today} value={date} onChange={(event) => setDate(event.target.value || props.today)} />
        </Field>
        <Field label="Doctor / therapist" htmlFor="rs-provider">
          <Select
            id="rs-provider"
            value={providerId === null ? '' : String(providerId)}
            onChange={(event) => setProviderId(event.target.value ? Number(event.target.value) : null)}
            options={[{ value: '', label: 'Any available' }, ...props.providers.map((provider) => ({ value: String(provider.id), label: provider.name }))]}
          />
        </Field>
      </div>
      <SlotPicker url={props.links.availability} date={date} providerId={providerId} serviceId={appointment.service?.id ?? null} appointmentId={appointment.id} value={slot} onChange={setSlot} />
      {appointment.series_id && <ScopePicker value={scope} onChange={setScope} />}
      <Field label="Reason (optional)" htmlFor="rs-reason">
        <Input id="rs-reason" value={reason} maxLength={500} onChange={(event) => setReason(event.target.value)} />
      </Field>
    </PatientDialog>
  );
}

/** Confirms a drag or resize of a recurring appointment: the move can apply to the rest of the series. */
export function MoveScopeDialog({ move, props, onClose }: { move: { appointment: AppointmentItem; start: string; duration: number } | null; props: CalendarProps; onClose: () => void }) {
  const [scope, setScope] = useState<EditScope>('this');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setScope('this');
    setError(null);
  }, [move]);

  if (!move) {
    return null;
  }

  return (
    <PatientDialog
      title="Move recurring appointment"
      description={`${personName(move.appointment)} to ${shortDate(move.start.slice(0, 10))}, ${timeOf(move.start)}`}
      icon={CalendarClock}
      tone="blue"
      size="sm"
      busy={saving}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={saving}>
            Keep as is
          </PButton>
          <PButton
            variant="primary"
            loading={saving}
            onClick={() => send(`${props.links.index}/${move.appointment.id}/reschedule`, { scheduled_at: move.start.replace('T', ' '), duration_minutes: move.duration, scope }, setSaving, setError, onClose, 'This could not be moved.')}
          >
            Move
          </PButton>
        </>
      }
    >
      {error && <ErrorBlock>{error}</ErrorBlock>}
      <ScopePicker value={scope} onChange={setScope} />
    </PatientDialog>
  );
}

export function CancelDialog({ appointment, props, onClose }: { appointment: AppointmentItem | null; props: CalendarProps; onClose: () => void }) {
  const [reason, setReason] = useState('');
  const [scope, setScope] = useState<EditScope>('this');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setReason('');
    setScope('this');
    setError(null);
  }, [appointment]);

  if (!appointment) {
    return null;
  }

  const hoursAway = (Date.parse(`${appointment.start}Z`) - Date.parse(`${props.now}Z`)) / 3_600_000;
  const late = props.settings.cancellation_notice_hours > 0 && hoursAway < props.settings.cancellation_notice_hours;

  const submit = () => {
    setSaving(true);
    router.post(
      `${props.links.index}/${appointment.id}/cancel`,
      { reason: reason || null, scope },
      {
        preserveScroll: true,
        preserveState: true,
        onSuccess: onClose,
        onError: (errors) => setError(Object.values(errors)[0] ?? 'This could not be cancelled.'),
        onFinish: () => setSaving(false),
      },
    );
  };

  return (
    <PatientDialog
      title="Cancel appointment"
      description={`${personName(appointment)} · ${shortDate(appointment.start.slice(0, 10))}, ${timeOf(appointment.start)}`}
      icon={CalendarX2}
      tone="rose"
      busy={saving}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={saving}>
            Keep it
          </PButton>
          <PButton variant="danger" loading={saving} onClick={submit}>
            Cancel appointment
          </PButton>
        </>
      }
    >
      {late && <Notice tone="amber">This is within the clinic’s {props.settings.cancellation_notice_hours}-hour notice period. It is recorded as a late cancellation.</Notice>}
      {error && <ErrorBlock>{error}</ErrorBlock>}
      <Field label="Reason (optional)" htmlFor="cancel-reason">
        <Textarea id="cancel-reason" maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} />
      </Field>
      {appointment.series_id && <ScopePicker value={scope} onChange={setScope} />}
    </PatientDialog>
  );
}
