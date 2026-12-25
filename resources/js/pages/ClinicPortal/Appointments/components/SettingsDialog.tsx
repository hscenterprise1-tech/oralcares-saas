import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { Check, Copy, Settings2 } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import { ErrorBlock, FOCUS, GroupLabel, Notice, PatientDialog, PButton } from '@/clinic/patients/kit';
import { Segments } from '@/clinic/patients/records';
import { Field, Input, Select, Switch } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import type { AppointmentSettings, CalendarProps } from '../lib/types';

const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const SLOTS = [5, 10, 15, 20, 30, 60];
const BOX = 'space-y-3 rounded-[18px] border border-[#E6EFED] p-3.5';

type Form = Omit<AppointmentSettings, 'configured'>;
type Part = 'times' | 'rules' | 'online';

/**
 * The clinic's appointment rules. Branch opening hours and each doctor's own
 * schedule stay in Branches and Staff; the days and hours here apply to a
 * branch that has not set its own.
 */
export function SettingsDialog({ open, onOpenChange, props }: { open: boolean; onOpenChange: (open: boolean) => void; props: CalendarProps }) {
  const [form, setForm] = useState<Form>(() => strip(props.settings));
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);
  const [part, setPart] = useState<Part>('times');

  useEffect(() => {
    if (open) {
      setForm(strip(props.settings));
      setErrors({});
    }
  }, [open, props.settings]);

  if (!open) {
    return null;
  }

  const set = <K extends keyof Form>(key: K, value: Form[K]) => setForm((current) => ({ ...current, [key]: value }));
  const number = (key: keyof Form, id: string, label: string, min: number, max: number, hint?: string) => (
    <Field label={label} htmlFor={id} hint={hint}>
      <Input id={id} type="number" min={min} max={max} value={form[key] as number} onChange={(event) => set(key, Number(event.target.value) as never)} />
    </Field>
  );
  const time = (key: 'day_start' | 'day_end' | 'break_start' | 'break_end', id: string, label: string) => (
    <Field label={label} htmlFor={id}>
      <Input id={id} type="time" value={form[key] ?? ''} onChange={(event) => set(key, (event.target.value || null) as never)} />
    </Field>
  );

  const submit = () => {
    setSaving(true);
    router.put(props.links.settings, form as unknown as Record<string, never>, {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => onOpenChange(false),
      onError: (received) => setErrors(received as Record<string, string>),
      onFinish: () => setSaving(false),
    });
  };

  const firstError = Object.values(errors)[0];

  return (
    <PatientDialog
      title="Appointment settings"
      description="For every branch of the clinic. Each change is recorded in the settings audit."
      icon={Settings2}
      size="lg"
      busy={saving}
      onClose={() => onOpenChange(false)}
      footer={
        <>
          <PButton variant="ghost" onClick={() => onOpenChange(false)} disabled={saving}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={saving} onClick={submit}>
            Save settings
          </PButton>
        </>
      }
    >
      {firstError && <ErrorBlock>{firstError}</ErrorBlock>}
      <Segments
        label="Settings"
        value={part}
        onChange={setPart}
        options={[
          { key: 'times', label: 'Days and slots' },
          { key: 'rules', label: 'Rules' },
          { key: 'online', label: 'Online booking' },
        ]}
      />

      {part === 'times' && (
        <>
          <section className={BOX}>
            <GroupLabel>Working days</GroupLabel>
            <div className="flex flex-wrap gap-1.5" role="group" aria-label="Working days">
              {DAYS.map((label, day) => {
                const on = form.working_days.includes(day);

                return (
                  <button
                    key={label}
                    type="button"
                    aria-pressed={on}
                    onClick={() => set('working_days', on ? form.working_days.filter((value) => value !== day) : [...form.working_days, day].sort())}
                    className={cn('min-h-11 min-w-14 rounded-full border px-3 text-[13px] font-bold sm:min-h-10', FOCUS, on ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7E4] bg-white text-[#475569]')}
                  >
                    {label}
                  </button>
                );
              })}
            </div>
            <p className="text-[12.5px] text-[#6E6E73]">Used where a branch has no opening hours of its own.</p>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
              {time('day_start', 'st-start', 'Opens')}
              {time('day_end', 'st-end', 'Closes')}
              {time('break_start', 'st-break-start', 'Break from')}
              {time('break_end', 'st-break-end', 'Break until')}
            </div>
          </section>
          <section className={BOX}>
            <GroupLabel>Slots</GroupLabel>
            <div className="grid gap-3 sm:grid-cols-3">
              <Field label="Slot length" htmlFor="st-slot">
                <Select id="st-slot" value={String(form.slot_minutes)} onChange={(event) => set('slot_minutes', Number(event.target.value))} options={SLOTS.map((value) => ({ value: String(value), label: `${value} min` }))} />
              </Field>
              {number('default_duration_minutes', 'st-default', 'Default length', 5, 480, 'When no service sets one.')}
              {number('buffer_minutes', 'st-buffer', 'Buffer between', 0, 120, 'Minutes kept free.')}
            </div>
          </section>
        </>
      )}

      {part === 'rules' && (
        <section className={BOX}>
          <GroupLabel>Cancellation, no-show and repeats</GroupLabel>
          <div className="grid gap-3 sm:grid-cols-3">
            {number('cancellation_notice_hours', 'st-notice', 'Cancellation notice (hours)', 0, 168, 'Later ones are marked late.')}
            {number('no_show_after_minutes', 'st-noshow', 'No-show after (min)', 5, 240)}
            {number('max_recurring_occurrences', 'st-repeats', 'Most repeats', 2, 52)}
          </div>
          <Switch checked={form.recurring_enabled} onCheckedChange={(value) => set('recurring_enabled', value)} label="Recurring appointments" />
        </section>
      )}

      {part === 'online' && (
        <section className={BOX}>
          <Switch checked={form.online_booking_enabled} onCheckedChange={(value) => set('online_booking_enabled', value)} label="Online booking" description="Patients book from your own public page. Each booking appears as a new case." />
          {form.online_booking_enabled && (props.settings.online_booking_enabled ? <BookingLink url={props.links.booking} /> : <Notice tone="slate">Save, then open these settings again to copy your booking link.</Notice>)}
        </section>
      )}
    </PatientDialog>
  );
}

/** The link to give patients: copied into a message or a website, or printed as the QR code at the desk. */
function BookingLink({ url }: { url: string }) {
  const [copied, setCopied] = useState(false);

  return (
    <div className="flex flex-wrap items-center gap-4 rounded-[18px] bg-[#F6FDFB] p-3">
      <div className="rounded-2xl bg-white p-2 shadow-sm">
        <QRCodeSVG value={url} size={96} title="QR code for your booking page" />
      </div>
      <div className="min-w-0 flex-1">
        <p className="text-[14px] font-bold">Patients book here</p>
        <a href={url} target="_blank" rel="noopener noreferrer" className="block break-all text-[13px] font-bold text-[#0F766E] underline">
          {url}
        </a>
        <p className="mt-0.5 text-[12.5px] text-[#6E6E73]">Send it on WhatsApp, add it to your website, or print the code for the desk.</p>
        <PButton
          variant="small"
          className="mt-2"
          icon={copied ? Check : Copy}
          onClick={() => {
            void navigator.clipboard?.writeText(url).then(() => setCopied(true));
          }}
        >
          {copied ? 'Copied' : 'Copy link'}
        </PButton>
      </div>
    </div>
  );
}

function strip(settings: AppointmentSettings): Form {
  // eslint-disable-next-line @typescript-eslint/no-unused-vars
  const { configured, ...rest } = settings;

  return rest;
}
