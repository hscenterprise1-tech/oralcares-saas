import { useEffect, useRef, useState } from 'react';
import { ERROR_COPY, errorKind, requestJson } from '@/clinic/http';
import { ErrorBlock, FOCUS, SkeletonRows } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { longDate, minutesOf, timeOf } from '../lib/dates';
import type { Slot } from '../lib/types';

const PERIODS: [string, (hour: number) => boolean][] = [
  ['Morning', (hour) => hour < 12],
  ['Afternoon', (hour) => hour >= 12 && hour < 17],
  ['Evening', (hour) => hour >= 17],
];

/**
 * The free times for a date, from the server's availability engine: the
 * doctor's schedule, breaks, leave, existing bookings, the service's length and
 * the rooms they need. Past and taken times are never offered. With "any
 * doctor", each time names who is free.
 */
export function SlotPicker({
  url,
  date,
  providerId,
  serviceId,
  appointmentId,
  value,
  onChange,
  preferStart,
}: {
  url: string;
  date: string;
  /** Null for any available doctor. */
  providerId: number | null;
  serviceId: number | null;
  /** When moving an appointment: its own time counts as free. */
  appointmentId?: number;
  value: Slot | null;
  onChange: (slot: Slot | null) => void;
  /** A time to pick as soon as the slots arrive, when it is free. */
  preferStart?: string | null;
}) {
  const [slots, setSlots] = useState<Slot[] | null>(null);
  const [duration, setDuration] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const abort = useRef<AbortController | null>(null);

  useEffect(() => {
    if (!date) {
      return;
    }
    abort.current?.abort();
    const controller = new AbortController();
    abort.current = controller;
    setSlots(null);
    setError(null);
    onChange(null);
    requestJson<{ duration_minutes: number; slots: Slot[] }>('GET', url, {
      query: { from: date, days: 1, provider_id: providerId, service_id: serviceId, appointment_id: appointmentId, limit: 120 },
      signal: controller.signal,
    })
      .then((result) => {
        setSlots(result.slots);
        setDuration(result.duration_minutes);
        const preferred = preferStart ? result.slots.find((slot) => slot.start === preferStart) : undefined;
        if (preferred) {
          onChange(preferred);
        }
      })
      .catch((exception) => {
        const kind = errorKind(exception);
        if (kind !== 'aborted') {
          setError(ERROR_COPY[kind]);
        }
      });

    return () => controller.abort();
    // `onChange` is the parent's setter; a new identity must not refetch.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [url, date, providerId, serviceId, appointmentId]);

  const anyProvider = providerId === null;
  // One choice per time with "any": the first doctor free then.
  const shown = anyProvider ? (slots ?? []).filter((slot, index, all) => all.findIndex((other) => other.start === slot.start) === index) : (slots ?? []);
  const others = (start: string) => (slots ?? []).filter((slot) => slot.start === start).length - 1;

  return (
    <div>
      <div className="mb-2 flex items-baseline justify-between gap-2">
        <p className="text-[13px] font-bold">Free times on {longDate(date)}</p>
        {duration && <p className="text-[12px] font-semibold text-[#6E6E73]">{duration} min each</p>}
      </div>
      {error ? (
        <ErrorBlock>{error}</ErrorBlock>
      ) : slots === null ? (
        <SkeletonRows rows={2} />
      ) : shown.length === 0 ? (
        <p className="rounded-2xl bg-[#FFFBEB] px-4 py-3 text-[13px] font-semibold text-[#92500A]">
          No free time that day{anyProvider ? '' : ' with this doctor'}. Try another date{anyProvider ? '' : ' or any available doctor'}.
        </p>
      ) : (
        <div role="radiogroup" aria-label="Free times" className="max-h-[240px] space-y-2.5 overflow-y-auto rounded-[18px] bg-[#F6F9F9] p-2.5">
          {PERIODS.map(([period, within]) => {
            const times = shown.filter((slot) => within(Math.floor(minutesOf(slot.start) / 60)));

            return times.length === 0 ? null : (
              <div key={period}>
                <p className="mb-1 text-[12px] font-bold uppercase tracking-[0.06em] text-[#475569]">{period}</p>
                <div className="grid grid-cols-2 gap-1.5 sm:grid-cols-4">
                  {times.map((slot) => {
                    const selected = value?.start === slot.start && (!anyProvider || value.provider_id === slot.provider_id);
                    const more = anyProvider ? others(slot.start) : 0;

                    return (
                      <button
                        key={`${slot.provider_id}-${slot.start}`}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        onClick={() => onChange(slot)}
                        className={cn('flex min-h-11 min-w-0 flex-col items-center justify-center rounded-2xl border px-2 py-1.5', FOCUS, selected ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7E4] bg-white hover:border-[#0F766E]')}
                      >
                        <span className="text-[13.5px] font-bold tabular-nums">{timeOf(slot.start)}</span>
                        {anyProvider && (
                          <span className={cn('max-w-full truncate text-[12px] font-semibold', selected ? 'text-white/85' : 'text-[#6E6E73]')}>
                            {slot.provider_name}
                            {more > 0 ? ` +${more}` : ''}
                          </span>
                        )}
                      </button>
                    );
                  })}
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
