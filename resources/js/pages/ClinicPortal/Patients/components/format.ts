/*
 * How patient facts are written, the same on every patient page.
 */

const SEX: Record<string, string> = { male: 'Male', female: 'Female', other: 'Other' };

/** "34 y · Female", from whatever of the two the server has. */
export function ageSex(age: number | null | undefined, gender: string | null | undefined): string | null {
  const parts = [age !== null && age !== undefined ? `${age} y` : null, gender ? (SEX[gender] ?? gender) : null].filter(Boolean);

  return parts.length ? parts.join(' · ') : null;
}

/** A calendar date the way the clinic reads it: "3 Oct 2026". */
export function shortDate(value: string | null | undefined): string | null {
  if (!value) {
    return null;
  }
  const date = new Date(value.length === 10 ? `${value}T00:00:00` : value.replace(' ', 'T'));

  return Number.isNaN(date.getTime()) ? null : date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
}

/** "Today", "Yesterday", "5 days ago", else the date. */
export function lastSeen(value: string | null | undefined): string | null {
  if (!value) {
    return null;
  }
  const date = new Date(value.replace(' ', 'T'));
  if (Number.isNaN(date.getTime())) {
    return null;
  }
  const startOf = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
  const days = Math.round((startOf(new Date()) - startOf(date)) / 86_400_000);
  if (days <= 0) {
    return 'Today';
  }
  if (days === 1) {
    return 'Yesterday';
  }
  if (days < 7) {
    return `${days} days ago`;
  }

  return shortDate(value);
}

/**
 * A booking's day and time as the clinic wrote them (wall-clock "2026-12-14T14:00:00"): "Today", "Tomorrow" or
 * "Mon 14 Dec", and "2:00 pm". `today` is the clinic's own date, never the browser's.
 */
export function bookingWhen(value: string | null | undefined, today: string): { day: string; time: string } | null {
  if (!value || value.length < 16) {
    return null;
  }
  const dayKey = value.slice(0, 10);
  const [hours, minutes] = [Number(value.slice(11, 13)), Number(value.slice(14, 16))];
  const time = `${hours % 12 === 0 ? 12 : hours % 12}:${String(minutes).padStart(2, '0')} ${hours < 12 ? 'am' : 'pm'}`;
  const dayMs = Date.parse(`${dayKey}T00:00:00Z`);
  const gap = Math.round((dayMs - Date.parse(`${today}T00:00:00Z`)) / 86_400_000);
  if (Number.isNaN(dayMs)) {
    return null;
  }
  if (gap === 0) {
    return { day: 'Today', time };
  }
  if (gap === 1) {
    return { day: 'Tomorrow', time };
  }

  return { day: new Date(dayMs).toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' }), time };
}
