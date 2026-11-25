import React from 'react';
import { Link, router } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { cn } from '@/lib/utils';
import { notificationApi } from '../Account/notificationApi';

interface BellNotification {
  id: string;
  title?: string;
  data?: { title?: string; message?: string };
  category?: string;
  priority?: string;
  read_at: string | null;
  created_at: string;
  actions?: { label?: string; url?: string }[];
}

function ago(iso: string): string {
  const minutes = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60_000));

  if (minutes < 1) return 'now';
  if (minutes < 60) return `${minutes}m`;
  if (minutes < 1_440) return `${Math.round(minutes / 60)}h`;
  if (minutes < 43_200) return `${Math.round(minutes / 1_440)}d`;

  return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

/**
 * The header bell: the unread count on the badge, and the latest notifications
 * in a dropdown.
 *
 * It used to be a bare link to the full page with a dot, so there was no way
 * to tell what had arrived without leaving the screen. Opening an item marks it
 * read and follows its first action when it has one; "View all" goes to the
 * inbox.
 */
export function CrmNotificationBell({
  unread,
  open,
  onToggle,
  onClose,
}: {
  unread: number;
  open: boolean;
  onToggle: () => void;
  onClose: () => void;
}) {
  const [items, setItems] = React.useState<BellNotification[] | null>(null);
  const [failed, setFailed] = React.useState(false);

  const load = React.useCallback(() => {
    notificationApi<{ data?: BellNotification[] }>('/api/notifications?per_page=8')
      .then((payload) => {
        setItems(payload?.data ?? []);
        setFailed(false);
      })
      .catch(() => setFailed(true));
  }, []);

  React.useEffect(() => {
    if (open) {
      load();
    }
  }, [open, load]);

  const markRead = (id: string) =>
    notificationApi(`/api/notifications/${id}/read`, { method: 'PATCH' })
      .then(() => window.dispatchEvent(new Event('notification-read')))
      .catch(() => undefined);

  const markAll = () =>
    notificationApi('/api/notifications/mark-all-read', { method: 'POST' })
      .then(() => {
        window.dispatchEvent(new Event('notification-read-all'));
        load();
      })
      .catch(() => undefined);

  const openItem = (item: BellNotification) => {
    onClose();

    if (! item.read_at) {
      markRead(item.id);
    }

    const url = item.actions?.find((action) => action.url)?.url;
    router.visit(url ?? '/notifications');
  };

  return (
    <div className="relative">
      <button
        type="button"
        onClick={(e) => { e.stopPropagation(); onToggle(); }}
        aria-expanded={open}
        aria-haspopup="menu"
        aria-label={unread > 0 ? `Notifications, ${unread} unread` : 'Notifications'}
        title="Notifications"
        className="relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full max-sm:h-10 max-sm:w-10 border border-ovs-crm-border-soft bg-ovs-crm-surface-veil-strong text-ovs-crm-text-secondary backdrop-blur transition-all hover:bg-ovs-crm-surface hover:text-ovs-crm-text-primary"
      >
        <Bell className="h-4 w-4" aria-hidden="true" />
        {unread > 0 && (
          <span className="absolute -right-0.5 -top-0.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-ovs-crm-accent-coral px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white">
            {unread > 99 ? '99+' : unread}
          </span>
        )}
      </button>

      {open && (
        <div
          role="menu"
          onClick={(e) => e.stopPropagation()}
          className="fixed inset-x-3 top-[72px] z-40 overflow-hidden rounded-[24px] bg-ovs-crm-surface shadow-ovs-crmLift sm:absolute sm:inset-x-auto sm:right-0 sm:top-full sm:mt-2 sm:w-[380px]"
        >
          <div className="flex items-center justify-between px-4 pb-2 pt-3.5">
            <p className="text-[15px] font-semibold text-ovs-crm-text-primary">Notifications</p>
            {unread > 0 && (
              <button
                type="button"
                onClick={markAll}
                className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[12px] font-semibold text-ovs-crm-accent-blue hover:bg-ovs-crm-surface-inset"
              >
                <CheckCheck className="h-3.5 w-3.5" aria-hidden="true" />
                Mark all read
              </button>
            )}
          </div>

          <div className="max-h-[min(420px,60vh)] overflow-y-auto px-2 pb-1">
            {items === null && ! failed && (
              <div className="space-y-2 p-2" aria-busy="true">
                {[0, 1, 2].map((n) => (
                  <div key={n} className="h-14 animate-pulse rounded-2xl bg-ovs-crm-surface-inset" />
                ))}
              </div>
            )}

            {failed && (
              <p className="px-3 py-6 text-center text-[13px] text-ovs-crm-text-secondary">
                Could not load notifications. Try again in a moment.
              </p>
            )}

            {items !== null && items.length === 0 && (
              <p className="px-3 py-8 text-center text-[13px] text-ovs-crm-text-secondary">You are all caught up.</p>
            )}

            {items?.map((item) => (
              <button
                key={item.id}
                type="button"
                role="menuitem"
                onClick={() => openItem(item)}
                className={cn(
                  'flex w-full items-start gap-3 rounded-2xl px-3 py-2.5 text-left transition-colors hover:bg-ovs-crm-surface-inset',
                  ! item.read_at && 'bg-ovs-crm-surface-inset/60'
                )}
              >
                <span
                  className={cn('mt-1.5 h-2 w-2 shrink-0 rounded-full', item.read_at ? 'bg-transparent' : 'bg-ovs-crm-accent-coral')}
                  aria-hidden="true"
                />
                <span className="min-w-0 flex-1">
                  <span className={cn('block truncate text-[13.5px] text-ovs-crm-text-primary', item.read_at ? 'font-medium' : 'font-semibold')}>
                    {item.title ?? item.data?.title ?? 'Notification'}
                  </span>
                  {item.data?.message && (
                    <span className="mt-0.5 line-clamp-2 block text-[12.5px] leading-snug text-ovs-crm-text-secondary">
                      {item.data.message}
                    </span>
                  )}
                </span>
                <span className="shrink-0 pt-0.5 text-[11.5px] font-medium tabular-nums text-ovs-crm-text-muted">{ago(item.created_at)}</span>
              </button>
            ))}
          </div>

          <div className="flex border-t border-ovs-crm-border-soft">
            <Link
              href="/notifications"
              onClick={onClose}
              className="flex-1 px-4 py-3 text-center text-[13px] font-semibold text-ovs-crm-text-primary hover:bg-ovs-crm-surface-inset"
            >
              View all
            </Link>
            <Link
              href="/notifications/preferences"
              onClick={onClose}
              className="flex-1 border-l border-ovs-crm-border-soft px-4 py-3 text-center text-[13px] font-semibold text-ovs-crm-text-secondary hover:bg-ovs-crm-surface-inset"
            >
              Preferences
            </Link>
          </div>
        </div>
      )}
    </div>
  );
}
