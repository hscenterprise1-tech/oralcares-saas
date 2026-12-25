import { useEffect, useRef, useState } from 'react';
import { Search } from 'lucide-react';
import { ERROR_COPY, errorKind, requestJson } from '@/clinic/http';
import { ErrorBlock, Notice, PatientDialog, PButton, SkeletonRows } from '@/clinic/patients/kit';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { shortDate, timeOf } from '../lib/dates';
import { humanize } from '../lib/status';
import { offers, type BookingDraft, type CalendarProps, type Slot } from '../lib/types';
import { ProviderAvatar } from './parts';

/** The earliest free times for a service, with any or a chosen doctor, from a date. Each result opens the booking filled in. */
export function FindNextDialog({ open, onOpenChange, props, onBook }: { open: boolean; onOpenChange: (open: boolean) => void; props: CalendarProps; onBook: (draft: BookingDraft) => void }) {
  const { providers, services, options, links, today, settings } = props;
  const [serviceId, setServiceId] = useState('');
  const [providerId, setProviderId] = useState('');
  const [from, setFrom] = useState(today);
  const [period, setPeriod] = useState('any');
  const [result, setResult] = useState<{ duration_minutes: number; slots: Slot[] } | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const abort = useRef<AbortController | null>(null);

  useEffect(() => {
    if (open) {
      setResult(null);
      setError(null);
      setFrom(today);
    }
  }, [open, today]);

  if (!open) {
    return null;
  }

  const search = async () => {
    abort.current?.abort();
    const controller = new AbortController();
    abort.current = controller;
    setLoading(true);
    setError(null);
    try {
      setResult(
        await requestJson('GET', links.availability, {
          query: { provider_id: providerId || null, service_id: serviceId || null, from, days: 14, period, limit: 12 },
          signal: controller.signal,
        }),
      );
    } catch (exception) {
      const kind = errorKind(exception);
      if (kind !== 'aborted') {
        setError(ERROR_COPY[kind]);
      }
    } finally {
      if (abort.current === controller) {
        setLoading(false);
      }
    }
  };

  return (
    <PatientDialog
      title="Find next free time"
      description="The earliest free times in the next two weeks, from each doctor’s schedule, leave and bookings."
      icon={Search}
      tone="green"
      size="lg"
      onClose={() => onOpenChange(false)}
      footer={
        <>
          <PButton variant="ghost" onClick={() => onOpenChange(false)}>
            Close
          </PButton>
          <PButton variant="primary" icon={Search} loading={loading} onClick={() => void search()}>
            Find times
          </PButton>
        </>
      }
    >
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Service" htmlFor="fn-service">
          <Select
            id="fn-service"
            value={serviceId}
            onChange={(event) => setServiceId(event.target.value)}
            options={[{ value: '', label: `General appointment (${settings.default_duration_minutes} min)` }, ...services.map((service) => ({ value: String(service.id), label: `${service.name}${service.duration_minutes ? ` · ${service.duration_minutes} min` : ''}` }))]}
          />
        </Field>
        <Field label="Doctor / therapist" htmlFor="fn-provider">
          <Select
            id="fn-provider"
            value={providerId}
            onChange={(event) => setProviderId(event.target.value)}
            options={[{ value: '', label: 'Any available' }, ...providers.filter((provider) => offers(provider, serviceId ? Number(serviceId) : null)).map((provider) => ({ value: String(provider.id), label: provider.name }))]}
          />
        </Field>
        <Field label="From" htmlFor="fn-from">
          <Input id="fn-from" type="date" min={today} value={from} onChange={(event) => setFrom(event.target.value || today)} />
        </Field>
        <Field label="Time of day" htmlFor="fn-period">
          <Select id="fn-period" value={period} onChange={(event) => setPeriod(event.target.value)} options={options.periods.map((value) => ({ value, label: value === 'any' ? 'Any time' : humanize(value) }))} />
        </Field>
      </div>

      <div aria-live="polite">
        {loading ? (
          <SkeletonRows rows={3} />
        ) : error ? (
          <ErrorBlock onRetry={() => void search()}>{error}</ErrorBlock>
        ) : result && result.slots.length === 0 ? (
          <Notice tone="amber">No free {result.duration_minutes}-minute time in the next two weeks. Try another doctor or a later date.</Notice>
        ) : result ? (
          <ul className="grid gap-2 sm:grid-cols-2">
            {result.slots.map((slot) => (
              <li key={`${slot.provider_id}-${slot.start}`} className="flex items-center gap-2.5 rounded-[18px] border border-[#E6EFED] p-3">
                <ProviderAvatar id={slot.provider_id} name={slot.provider_name} />
                <span className="min-w-0 flex-1">
                  <span className="block text-[13.5px] font-bold">
                    {shortDate(slot.start.slice(0, 10))}, {timeOf(slot.start)}
                  </span>
                  <span className="block truncate text-[12px] text-[#6E6E73]">
                    {slot.provider_name} · {result.duration_minutes} min
                  </span>
                </span>
                <PButton variant="small" onClick={() => onBook({ start: slot.start, providerId: slot.provider_id, serviceId: serviceId ? Number(serviceId) : null })}>
                  Book
                </PButton>
              </li>
            ))}
          </ul>
        ) : null}
      </div>
    </PatientDialog>
  );
}
