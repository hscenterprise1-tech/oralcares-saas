import { useEffect, useMemo, useRef, useState, type MouseEvent, type PointerEvent as ReactPointerEvent } from 'react';
import { AlertTriangle, Plus, Repeat } from 'lucide-react';
import { FOCUS } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { at, clock, clock12, dayNumber, minutesOf, toMinutes, weekdayShort } from '../lib/dates';
import { layoutOverlaps } from '../lib/layout';
import { statusStyle } from '../lib/status';
import { personName, type AppointmentItem, type BranchDay, type FreeTime, type Window } from '../lib/types';
import { ProviderAvatar } from './parts';

export interface MoveRequest {
  appointment: AppointmentItem;
  start: string;
  duration: number;
}

const DRAG_THRESHOLD = 5;
/** Width of the "available" column at the left of the Day view, which appointments keep clear of. */
const FREE_LANE = 196;

interface DragState {
  appointment: AppointmentItem;
  mode: 'move' | 'resize';
  pointerX: number;
  pointerY: number;
  date: string;
  start: number;
  duration: number;
  moved: boolean;
}

/**
 * The Day and Week grid: dates across, time down, every authorised doctor's
 * appointments together. Time nobody works is shaded, the clinic's break is
 * marked, a line shows the current time, and overlapping appointments sit side
 * by side. In Day view the open times show as "available". Appointments can be
 * dragged or resized; every drop is sent to the server, which re-checks it.
 */
export function TimeGrid({
  dates,
  today,
  days,
  dayWindows,
  appointments,
  freeTimes,
  slotMinutes,
  dayStart,
  dayEnd,
  breakWindow,
  now,
  canCreate,
  canMove,
  onSelect,
  onCreate,
  onMove,
}: {
  dates: string[];
  today: string;
  days: Record<string, BranchDay>;
  dayWindows: Record<string, Window[]>;
  appointments: AppointmentItem[];
  /** Day view only; undefined while loading. */
  freeTimes?: FreeTime[];
  slotMinutes: number;
  dayStart: number;
  dayEnd: number;
  breakWindow: Window | null;
  now: string;
  canCreate: boolean;
  canMove: boolean;
  onSelect: (appointment: AppointmentItem) => void;
  onCreate: (start: string) => void;
  onMove: (request: MoveRequest) => void;
}) {
  const single = dates.length === 1;
  const hourPx = single ? 128 : 112;
  const pxPerMin = hourPx / 60;
  const scrollRef = useRef<HTMLDivElement>(null);
  const [drag, setDrag] = useState<DragState | null>(null);
  const dragRef = useRef<DragState | null>(null);
  const [nowMinutes, setNowMinutes] = useState(() => minutesOf(now));

  useEffect(() => {
    setNowMinutes(minutesOf(now));
    const timer = window.setInterval(() => setNowMinutes((minutes) => minutes + 1), 60_000);

    return () => window.clearInterval(timer);
  }, [now]);

  // Bookable windows per date; null when nothing is enforced (all bookable).
  const windowsFor = (date: string): Window[] | null => (days[date]?.enforced ? (dayWindows[date] ?? []) : null);
  const blockedReason = (date: string): string | null => {
    const day = days[date];

    return day && !day.open && day.enforced ? day.reason : null;
  };

  // The visible hours: the clinic's day, widened to fit every appointment.
  const [gridStart, gridEnd] = useMemo(() => {
    let start = dayStart;
    let end = dayEnd;
    appointments.forEach((appointment) => {
      start = Math.min(start, minutesOf(appointment.start));
      end = Math.max(end, minutesOf(appointment.start) + appointment.duration_minutes);
    });
    dates.forEach((date) =>
      (days[date]?.enforced ? (dayWindows[date] ?? []) : []).forEach(([from, to]) => {
        start = Math.min(start, from);
        end = Math.max(end, to);
      }),
    );

    return [Math.max(0, Math.floor(start / 60) * 60), Math.min(24 * 60, Math.ceil(end / 60) * 60)];
  }, [appointments, dates, days, dayWindows, dayStart, dayEnd]);

  const hours = useMemo(() => {
    const list: number[] = [];
    for (let minute = gridStart; minute < gridEnd; minute += 60) {
      list.push(minute);
    }

    return list;
  }, [gridStart, gridEnd]);

  const height = (gridEnd - gridStart) * pxPerMin;
  const top = (minutes: number) => (minutes - gridStart) * pxPerMin;

  // Open on the working day, or a little before the current time today.
  useEffect(() => {
    const target = dates.includes(today) ? nowMinutes - 90 : dayStart;
    scrollRef.current?.scrollTo({ top: Math.max(0, top(target)) });
    // Only when the range changes, not every minute.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [dates.join('|')]);

  const byDate = useMemo(() => {
    const map = new Map<string, AppointmentItem[]>();
    dates.forEach((date) => map.set(date, []));
    appointments.forEach((appointment) => map.get(appointment.start.slice(0, 10))?.push(appointment));

    return map;
  }, [appointments, dates]);

  const freeByDate = useMemo(() => {
    const map = new Map<string, FreeTime[]>();
    (freeTimes ?? []).forEach((free) => {
      const key = free.start.slice(0, 10);
      map.set(key, [...(map.get(key) ?? []), free]);
    });

    return map;
  }, [freeTimes]);

  const snap = (minutes: number) => Math.round(minutes / slotMinutes) * slotMinutes;

  const dateAt = (x: number, y: number): string | null => {
    const element = document.elementsFromPoint(x, y).find((node) => node instanceof HTMLElement && node.dataset.gridDate) as HTMLElement | undefined;

    return element?.dataset.gridDate ?? null;
  };

  const isBookable = (date: string, minutes: number): boolean => {
    if (blockedReason(date) || date < today || (date === today && minutes + slotMinutes <= nowMinutes)) {
      return false;
    }
    const windows = windowsFor(date);

    return windows === null || windows.some(([from, to]) => minutes >= from && minutes < to);
  };

  /** The same doctor's booking the dragged time would run into. A warning only: the server decides. */
  const clashOf = (state: DragState): AppointmentItem | undefined =>
    (byDate.get(state.date) ?? []).find(
      (other) =>
        other.id !== state.appointment.id &&
        other.provider_id === state.appointment.provider_id &&
        other.status !== 'cancelled' &&
        other.status !== 'no_show' &&
        minutesOf(other.start) < state.start + state.duration &&
        state.start < minutesOf(other.start) + other.duration_minutes,
    );

  const beginDrag = (event: ReactPointerEvent, appointment: AppointmentItem, mode: 'move' | 'resize') => {
    if (event.button !== 0) {
      return;
    }
    event.stopPropagation();
    dragRef.current = {
      appointment,
      mode,
      pointerX: event.clientX,
      pointerY: event.clientY,
      date: appointment.start.slice(0, 10),
      start: minutesOf(appointment.start),
      duration: appointment.duration_minutes,
      moved: false,
    };
    (event.currentTarget as HTMLElement).setPointerCapture?.(event.pointerId);
  };

  const continueDrag = (event: ReactPointerEvent) => {
    const state = dragRef.current;
    if (!state || !canMove || !state.appointment.upcoming) {
      return;
    }
    const dx = event.clientX - state.pointerX;
    const dy = event.clientY - state.pointerY;
    if (!state.moved && Math.hypot(dx, dy) < DRAG_THRESHOLD) {
      return;
    }
    const delta = snap(dy / pxPerMin);
    const original = minutesOf(state.appointment.start);
    const next: DragState = { ...state, moved: true };

    if (state.mode === 'resize') {
      next.duration = Math.max(slotMinutes, Math.min(8 * 60, state.appointment.duration_minutes + delta));
    } else {
      next.start = Math.max(gridStart, Math.min(gridEnd - state.duration, original + delta));
      next.date = dateAt(event.clientX, event.clientY) ?? state.date;
    }
    dragRef.current = next;
    setDrag(next);
  };

  const endDrag = () => {
    const state = dragRef.current;
    dragRef.current = null;
    setDrag(null);
    if (!state) {
      return;
    }
    if (!state.moved) {
      onSelect(state.appointment);

      return;
    }
    const start = at(state.date, state.start);
    if (start === state.appointment.start && state.duration === state.appointment.duration_minutes) {
      return;
    }
    onMove({ appointment: state.appointment, start, duration: state.duration });
  };

  const createAt = (event: MouseEvent<HTMLDivElement>, date: string) => {
    if (!canCreate || dragRef.current) {
      return;
    }
    const rect = event.currentTarget.getBoundingClientRect();
    const minutes = Math.floor(((event.clientY - rect.top) / pxPerMin + gridStart) / slotMinutes) * slotMinutes;
    if (isBookable(date, minutes)) {
      onCreate(at(date, minutes));
    }
  };

  const clash = drag?.moved ? clashOf(drag) : undefined;

  return (
    <div
      ref={scrollRef}
      className="relative max-h-[calc(100dvh-220px)] min-h-[480px] overflow-auto overscroll-contain"
      onPointerMove={continueDrag}
      onPointerUp={endDrag}
      onPointerCancel={() => {
        dragRef.current = null;
        setDrag(null);
      }}
    >
      <div style={{ minWidth: single ? undefined : 68 + 140 * dates.length }}>
        <div className="sticky top-0 z-20 flex border-b border-[#E6EFED] bg-white">
          <div className="sticky left-0 z-10 w-[68px] shrink-0 bg-white" />
          {dates.map((date) => {
            const isToday = date === today;
            const count = (byDate.get(date) ?? []).filter((item) => item.display_status !== 'cancelled').length;

            return (
              <div key={date} className={cn('flex min-w-0 flex-1 items-center justify-center gap-2 border-l border-[#EEF4F3] px-2 py-2.5', isToday && 'bg-[#F0FDFA]')}>
                <span className={cn('text-[12px] font-bold uppercase tracking-wide', isToday ? 'text-[#0F766E]' : 'text-[#475569]')}>{weekdayShort(date)}</span>
                <span className={cn('grid h-8 w-8 place-items-center rounded-full text-[14px] font-bold tabular-nums', isToday && 'bg-[#0F766E] text-white')}>{dayNumber(date)}</span>
                {count > 0 && <span className="rounded-full bg-[#EEF4F3] px-2 text-[12px] font-bold tabular-nums text-[#475569]">{count}</span>}
              </div>
            );
          })}
        </div>

        <div className="relative flex" style={{ height }}>
          <div className="sticky left-0 z-10 w-[68px] shrink-0 bg-white">
            {hours.map((minute) => (
              <div key={minute} className="absolute right-2 -translate-y-1/2 text-[12px] font-bold tabular-nums text-[#6E6E73]" style={{ top: top(minute) }}>
                {minute === gridStart ? '' : clock12(minute)}
              </div>
            ))}
          </div>

          {dates.map((date) => {
            const items = byDate.get(date) ?? [];
            const spans = items.map((item) => ({
              id: item.id,
              start: minutesOf(item.start),
              end: minutesOf(item.start) + Math.max(item.duration_minutes, slotMinutes),
              gaveUp: item.display_status === 'cancelled' || item.display_status === 'no_show',
            }));
            const meets = (a: (typeof spans)[number], b: (typeof spans)[number]) => a.start < b.end && b.start < a.end;
            // In a week column, a cancelled or missed booking whose time was taken again shrinks to a strip, so the live name stays readable.
            const strips = new Map(spans.filter((gone) => !single && gone.gaveUp && spans.some((live) => !live.gaveUp && meets(live, gone))).map((span) => [span.id, span]));
            const placed = layoutOverlaps(spans.filter((span) => !strips.has(span.id)));
            const blocked = blockedReason(date);
            const unavailable = blocked ? [[gridStart, gridEnd] as Window] : complement(windowsFor(date), gridStart, gridEnd);
            const isToday = date === today;
            const pastUntil = date < today ? gridEnd : isToday ? Math.min(gridEnd, Math.max(gridStart, nowMinutes)) : gridStart;
            const taken = items.filter((item) => item.display_status !== 'cancelled' && item.display_status !== 'no_show');

            return (
              <div
                key={date}
                data-grid-date={date}
                onClick={(event) => {
                  if (event.target === event.currentTarget || (event.target as HTMLElement).dataset.slotLayer) {
                    createAt(event, date);
                  }
                }}
                className={cn('relative min-w-0 flex-1 border-l border-[#EEF4F3]', canCreate && 'cursor-cell', isToday && !single && 'bg-[#F6FDFB]')}
              >
                {hours.map((minute) => (
                  <div key={minute} className="pointer-events-none absolute inset-x-0" style={{ top: top(minute) }}>
                    <div className="border-t border-[#E6EFED]" />
                    <div className="border-t border-dashed border-[#EEF4F3]" style={{ marginTop: hourPx / 2 - 1 }} />
                  </div>
                ))}

                {unavailable.map(([from, to]) => (
                  <div key={`off-${from}`} data-slot-layer="1" className="absolute inset-x-0 bg-[repeating-linear-gradient(135deg,rgba(100,116,139,0.10)_0_6px,rgba(100,116,139,0.03)_6px_12px)]" style={{ top: top(from), height: (to - from) * pxPerMin }} />
                ))}

                {pastUntil > gridStart && <div className="pointer-events-none absolute inset-x-0 top-0 bg-[#F1F5F9]/50" style={{ height: (pastUntil - gridStart) * pxPerMin }} />}

                {blocked && <div className="pointer-events-none absolute inset-x-2 top-3 z-[1] rounded-2xl bg-white px-2 py-2 text-center text-[12.5px] font-bold text-[#475569] shadow-sm">{blocked}</div>}

                {breakWindow && !blocked && breakWindow[1] > gridStart && breakWindow[0] < gridEnd && (
                  <div data-slot-layer="1" className="absolute inset-x-0 flex items-center justify-center bg-[#FFFBEB]" style={{ top: top(breakWindow[0]), height: (breakWindow[1] - breakWindow[0]) * pxPerMin }}>
                    <span className="pointer-events-none text-[12px] font-bold uppercase tracking-[0.1em] text-[#92500A]">Break</span>
                  </div>
                )}

                {/* Day view: the open half-hours, one tap to book. */}
                {single &&
                  canCreate &&
                  (freeByDate.get(date) ?? [])
                    .filter((free) => {
                      const minute = minutesOf(free.start);

                      return minute % 30 === 0 && !taken.some((item) => minutesOf(item.start) <= minute && minute < minutesOf(item.start) + item.duration_minutes);
                    })
                    .map((free) => (
                      <button
                        key={free.start}
                        type="button"
                        onClick={() => onCreate(free.start)}
                        aria-label={`${clock12(minutesOf(free.start))} available, ${free.providers} ${free.providers === 1 ? 'doctor' : 'doctors'} free. Book`}
                        className={cn('absolute left-2 z-[1] flex h-9 items-center gap-1 rounded-full border border-dashed border-[#6EE7B7] bg-[#ECFDF5] px-3 text-[12px] font-bold text-[#047857] hover:bg-[#D1FAE5]', FOCUS)}
                        style={{ top: top(minutesOf(free.start)) + 6 }}
                      >
                        <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                        {clock12(minutesOf(free.start))} free
                        {free.providers > 1 && <span className="font-semibold">({free.providers})</span>}
                      </button>
                    ))}

                {items.map((item, index) => {
                  if (strips.has(item.id)) {
                    const gone = `${statusStyle(item.display_status).label}: ${personName(item)}, ${clock12(minutesOf(item.start))}`;

                    return (
                      <button
                        key={item.id}
                        type="button"
                        onClick={() => onSelect(item)}
                        aria-label={gone}
                        title={gone}
                        className={cn('absolute right-0 z-[3] w-3 rounded-l-md bg-[#FDA4AF] hover:bg-[#FB7185]', FOCUS)}
                        style={{ top: top(minutesOf(item.start)) + 1, height: Math.max(item.duration_minutes, slotMinutes) * pxPerMin - 2 }}
                      />
                    );
                  }
                  const position = placed.get(item.id);
                  const columns = position?.columns ?? 1;
                  const room = [...strips.values()].some((strip) => meets(strip, spans[index])) ? '(100% - 14px)' : '100%';

                  return (
                    <AppointmentBlock
                      key={item.id}
                      item={item}
                      wide={single}
                      narrow={!single && columns > 1}
                      top={top(minutesOf(item.start))}
                      height={Math.max(item.duration_minutes, slotMinutes) * pxPerMin}
                      left={`calc(${room} * ${(position?.column ?? 0) / columns})`}
                      width={`calc(${room} / ${columns})`}
                      faded={drag?.appointment.id === item.id}
                      draggable={canMove && item.upcoming}
                      onPointerDown={(event, mode) => beginDrag(event, item, mode)}
                      onKeyOpen={() => onSelect(item)}
                    />
                  );
                })}

                {drag && drag.date === date && drag.moved && (
                  <div
                    className={cn('pointer-events-none absolute inset-x-1 z-20 rounded-2xl border-2 border-dashed px-2 py-1 text-[12px] font-bold', clash ? 'border-[#E11D48] bg-[#FFF1F2]/90 text-[#9F1239]' : 'border-[#0F766E] bg-[#F0FDFA]/90 text-[#0F766E]')}
                    style={{ top: top(drag.start), height: Math.max(drag.duration, slotMinutes) * pxPerMin }}
                  >
                    {clock(drag.start)}–{clock(drag.start + drag.duration)}
                    {clash && <span className="block">Overlaps {personName(clash)}</span>}
                  </div>
                )}

                {isToday && nowMinutes >= gridStart && nowMinutes <= gridEnd && (
                  <div className="pointer-events-none absolute inset-x-0 z-10" style={{ top: top(nowMinutes) }} aria-hidden="true">
                    <div className="relative border-t-2 border-[#E11D48]">
                      <span className="absolute -left-1 -top-[5px] h-2 w-2 rounded-full bg-[#E11D48]" />
                    </div>
                  </div>
                )}
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
}

/** One appointment: time, patient, service, doctor and status, as much as its height and width hold. */
function AppointmentBlock({
  item,
  wide,
  narrow,
  top,
  height,
  left,
  width,
  faded,
  draggable,
  onPointerDown,
  onKeyOpen,
}: {
  item: AppointmentItem;
  wide: boolean;
  /** Sharing a week column with an overlapping appointment. */
  narrow: boolean;
  top: number;
  height: number;
  left: string;
  width: string;
  faded: boolean;
  draggable: boolean;
  onPointerDown: (event: ReactPointerEvent, mode: 'move' | 'resize') => void;
  onKeyOpen: () => void;
}) {
  const style = statusStyle(item.display_status);
  const name = personName(item);
  const tiny = height < 46;
  const short = height < 76;
  const time = clock12(minutesOf(item.start));
  const label = `${time}, ${name}${item.new_case ? ', new patient' : ''}${item.service ? `, ${item.service.name}` : ''}${item.provider_name ? `, with ${item.provider_name}` : ''}, ${style.label}`;

  return (
    <div className="absolute z-[2] px-0.5 py-px" style={{ top, height, left, width, paddingLeft: wide ? FREE_LANE : undefined }}>
      <button
        type="button"
        aria-label={label}
        title={label}
        onPointerDown={(event) => onPointerDown(event, 'move')}
        onKeyDown={(event) => {
          if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            onKeyOpen();
          }
        }}
        className={cn('flex h-full w-full select-none overflow-hidden rounded-2xl text-left ring-1 ring-black/[0.06] hover:shadow-[0_8px_18px_-12px_rgba(16,24,40,0.45)]', FOCUS, style.card, draggable ? 'cursor-grab touch-none active:cursor-grabbing' : 'cursor-pointer', faded && 'opacity-40')}
      >
        <span className={cn('w-1.5 shrink-0', style.bar)} aria-hidden="true" />
        <span className={cn('flex min-w-0 flex-1 gap-2 px-2', tiny ? 'items-center' : 'py-1.5')}>
          <span className="min-w-0 flex-1 leading-tight">
            {narrow && !tiny && <span className="block text-[12px] font-bold tabular-nums">{time}</span>}
            <span className="flex min-w-0 items-center gap-1.5">
              {!(narrow && !tiny) && <span className="shrink-0 text-[12px] font-bold tabular-nums">{time}</span>}
              <span className="truncate text-[13px] font-bold">{name}</span>
              {item.new_case && wide && <span className="shrink-0 rounded-full bg-white px-1.5 text-[12px] font-bold">New</span>}
              {item.provider_on_leave && item.upcoming && <AlertTriangle className="h-3.5 w-3.5 shrink-0 text-[#B45309]" aria-label="Doctor on leave" />}
            </span>
            {!tiny && (
              <span className="mt-0.5 block truncate text-[12px] font-semibold opacity-85">
                {item.new_case && !wide ? 'New · ' : ''}
                {item.service?.name ?? 'Appointment'}
              </span>
            )}
            {!short && (
              <span className="mt-1 flex min-w-0 items-center gap-1.5">
                <ProviderAvatar id={item.provider_id} name={item.provider_name} size="sm" />
                {!narrow && <span className="truncate text-[12px] font-bold">{item.provider_name ?? 'No doctor'}</span>}
              </span>
            )}
          </span>
          {!tiny && wide && (
            <span className="flex shrink-0 flex-col items-end gap-1">
              <span className="rounded-full bg-white/85 px-2 py-0.5 text-[12px] font-bold">{style.label}</span>
              {item.series_id && <Repeat className="h-3.5 w-3.5 opacity-70" aria-label="Recurring" />}
            </span>
          )}
        </span>
      </button>
      {draggable && height >= 28 && (
        <span role="presentation" onPointerDown={(event) => onPointerDown(event, 'resize')} className="absolute bottom-0 right-3 h-2 cursor-ns-resize touch-none rounded-b-xl opacity-0 hover:bg-black/10 hover:opacity-100" style={{ left: wide ? FREE_LANE : 12 }} />
      )}
    </div>
  );
}

/** The parts of [from, to) not covered by any window. */
function complement(windows: Window[] | null, from: number, to: number): Window[] {
  if (windows === null) {
    return [];
  }
  const sorted = [...windows].sort((a, b) => a[0] - b[0]);
  const gaps: Window[] = [];
  let cursor = from;
  sorted.forEach(([start, end]) => {
    if (start > cursor) {
      gaps.push([cursor, Math.min(start, to)]);
    }
    cursor = Math.max(cursor, end);
  });
  if (cursor < to) {
    gaps.push([cursor, to]);
  }

  return gaps.filter(([start, end]) => end > start);
}

export function breakFrom(start: string | null, end: string | null): Window | null {
  return start && end ? [toMinutes(start), toMinutes(end)] : null;
}
