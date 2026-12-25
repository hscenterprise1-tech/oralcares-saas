/** "3 days ago", "today", "Never": how long ago something happened, for a list. */
export function ago(iso: string | null | undefined): string {
  if (!iso) {
    return 'Never';
  }
  const then = new Date(iso.includes('T') ? iso : iso.replace(' ', 'T'));
  const days = Math.floor((Date.now() - then.getTime()) / 86_400_000);
  if (Number.isNaN(days)) {
    return '—';
  }
  if (days <= 0) {
    return 'Today';
  }
  if (days === 1) {
    return 'Yesterday';
  }
  if (days < 30) {
    return `${days} days ago`;
  }

  return then.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
}

export const shortDate = (iso: string | null | undefined): string =>
  iso ? new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';

/** "staff.status_changed" → "Staff status changed". */
export const eventLabel = (event: string): string => {
  const text = event.replace(/[._]/g, ' ').trim();

  return text.charAt(0).toUpperCase() + text.slice(1);
};
