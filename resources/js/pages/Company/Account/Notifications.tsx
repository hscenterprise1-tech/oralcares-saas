import React from 'react';
import { Link } from '@inertiajs/react';
import {
  AlarmClock,
  AlertTriangle,
  BadgeCheck,
  Bell,
  BellOff,
  Boxes,
  Briefcase,
  CheckCheck,
  CheckCircle2,
  ConciergeBell,
  CreditCard,
  FileText,
  FlaskConical,
  Info,
  ListChecks,
  Pill,
  ScrollText,
  Settings,
  ShieldAlert,
  Siren,
  SlidersHorizontal,
  Stethoscope,
  UserRound,
  Workflow,
  type LucideIcon,
} from 'lucide-react';
import {
  CompanyShell,
  CrmButton,
  CrmPageHead,
  CrmPageStat,
  CrmSelect,
} from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { moduleSettingsHref } from '@/ovs/layouts/sidebar-configs';
import { useModuleRail } from '@/pages/Company/design/useModuleRail';
import { notificationApi } from './notificationApi';

/**
 * The reader's own notifications.
 *
 * Same API, filters and actions as the Blade page this replaces. What changed is
 * that it sits in the Company shell and a notification's category is a colour
 * and an icon, so a screen of them can be scanned instead of read line by line.
 */

interface NotificationItem {
  id: string;
  category: string | null;
  read_at: string | null;
  created_at: string;
  /** The API also carries these at the top level; `data` is the older home. */
  title?: string | null;
  actions?: Array<{ label: string; url: string }> | null;
  data: {
    title?: string;
    message?: string;
    actions?: Array<{ label: string; url: string }>;
  };
}

interface Page {
  data: NotificationItem[];
}

/* Every value of the server's NotificationCategory enum. */
const CATEGORY: Record<string, { label: string; icon: LucideIcon; hue: string }> = {
  crm: { label: 'CRM', icon: Briefcase, hue: '#F59245' },
  task: { label: 'Task', icon: ListChecks, hue: '#2AA79B' },
  approval: { label: 'Approval', icon: BadgeCheck, hue: '#EF5B39' },
  reminder: { label: 'Reminder', icon: AlarmClock, hue: '#E0A02E' },
  subscription: { label: 'Subscription', icon: CreditCard, hue: '#235496' },
  billing: { label: 'Billing', icon: FileText, hue: '#2AA79B' },
  workflow: { label: 'Workflow', icon: Workflow, hue: '#235496' },
  patient: { label: 'Patient', icon: UserRound, hue: '#235496' },
  doctor: { label: 'Doctor', icon: Stethoscope, hue: '#235496' },
  reception: { label: 'Reception', icon: ConciergeBell, hue: '#0E8793' },
  lab: { label: 'Lab', icon: FlaskConical, hue: '#0B6B76' },
  prescription: { label: 'Prescription', icon: Pill, hue: '#0B6B76' },
  inventory: { label: 'Inventory', icon: Boxes, hue: '#E0894A' },
  information: { label: 'Information', icon: Info, hue: '#235496' },
  success: { label: 'Success', icon: CheckCircle2, hue: '#2FA96B' },
  warning: { label: 'Warning', icon: AlertTriangle, hue: '#E0A02E' },
  critical: { label: 'Critical', icon: Siren, hue: '#D6364B' },
  security: { label: 'Security', icon: ShieldAlert, hue: '#D6364B' },
  audit: { label: 'Audit', icon: ScrollText, hue: '#235496' },
  system: { label: 'System', icon: Settings, hue: '#565F73' },
};

const FALLBACK = { label: 'Notification', icon: Bell, hue: '#235496' };

const formatTime = (value: string): string =>
  new Date(value).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

function RowActions({ isUnread, onRead, onArchive }: { isUnread: boolean; onRead: () => void; onArchive: () => void }) {
  return (
    <div className="flex gap-3 text-[12px] font-semibold">
      {isUnread && (
        <button type="button" onClick={onRead} className="text-[#235496] hover:underline">
          Mark read
        </button>
      )}
      <button type="button" onClick={onArchive} className="text-ovs-crm-text-muted hover:text-ovs-crm-text-primary">
        Archive
      </button>
    </div>
  );
}

export default function Notifications() {
  const [items, setItems] = React.useState<NotificationItem[]>([]);
  const [page, setPage] = React.useState(1);
  const [loading, setLoading] = React.useState(true);
  const [loadingMore, setLoadingMore] = React.useState(false);
  const [hasMore, setHasMore] = React.useState(true);
  const [failed, setFailed] = React.useState(false);
  const [category, setCategory] = React.useState('');
  const [status, setStatus] = React.useState('');

  const load = React.useCallback(
    async (reset: boolean, nextPage: number) => {
      reset ? setLoading(true) : setLoadingMore(true);
      setFailed(false);

      try {
        const params = new URLSearchParams({ page: String(nextPage) });
        if (category) params.set('category', category);
        if (status) params.set('is_read', status);

        const result = await notificationApi<Page>(`/api/notifications?${params.toString()}`);

        if (result.data.length > 0) {
          setItems((current) => (reset ? result.data : [...current, ...result.data]));
          setPage(nextPage + 1);
          setHasMore(true);
        } else {
          if (reset) setItems([]);
          setHasMore(false);
        }
      } catch {
        setFailed(true);
      } finally {
        setLoading(false);
        setLoadingMore(false);
      }
    },
    [category, status],
  );

  React.useEffect(() => {
    void load(true, 1);
  }, [load]);

  const markRead = async (item: NotificationItem) => {
    await notificationApi(`/api/notifications/${item.id}/read`, { method: 'PATCH' });
    setItems((current) => current.map((entry) => (entry.id === item.id ? { ...entry, read_at: new Date().toISOString() } : entry)));
    window.dispatchEvent(new CustomEvent('notification-read'));
  };

  const markAllRead = async () => {
    await notificationApi('/api/notifications/mark-all-read', { method: 'POST' });
    setItems((current) => current.map((entry) => ({ ...entry, read_at: entry.read_at ?? new Date().toISOString() })));
    window.dispatchEvent(new CustomEvent('notification-read-all'));
  };

  const archive = async (item: NotificationItem) => {
    await notificationApi(`/api/notifications/${item.id}/archive`, { method: 'PATCH' });
    setItems((current) => current.filter((entry) => entry.id !== item.id));
  };

  const unread = items.filter((item) => ! item.read_at).length;

  const rail = useModuleRail('home');

  return (
    <CompanyShell
      title="Notifications"
      rail={rail}
      settingsHref={moduleSettingsHref('home')}
    >
      <CrmPageHead
        eyebrow="Account"
        title="Notifications"
        description="What the platform has told you, newest first."
        stats={
          <>
            <CrmPageStat icon={Bell} hue="#E0A02E" value={unread} caption="Unread" />
            <CrmPageStat icon={CheckCheck} hue="#2FA96B" value={items.length - unread} caption="Read" />
          </>
        }
        actions={
          <>
            <CrmButton icon={CheckCheck} onClick={() => void markAllRead()} disabled={unread === 0}>
              Mark all read
            </CrmButton>
            <Link
              href={route('notifications.preferences.show')}
              className="inline-flex h-10 items-center gap-2 rounded-full bg-ovs-crm-ink px-4 text-[13px] font-semibold text-white transition-colors hover:bg-ovs-crm-ink-soft"
            >
              <SlidersHorizontal className="h-4 w-4" aria-hidden />
              Preferences
            </Link>
          </>
        }
      />

      <div className="mb-4 flex flex-wrap items-center gap-2">
        <div className="w-full sm:w-52">
          <CrmSelect value={category} onChange={(e) => setCategory(e.target.value)} aria-label="Filter by category">
            <option value="">All categories</option>
            {Object.entries(CATEGORY).map(([key, entry]) => (
              <option key={key} value={key}>{entry.label}</option>
            ))}
          </CrmSelect>
        </div>
        <div className="w-full sm:w-40">
          <CrmSelect value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Filter by status">
            <option value="">All status</option>
            <option value="0">Unread</option>
            <option value="1">Read</option>
          </CrmSelect>
        </div>
      </div>

      <div className="overflow-hidden rounded-[28px] border border-ovs-crm-border bg-white crm-surface pb-1">
        {loading ? (
          <ul aria-busy="true" className="divide-y divide-ovs-crm-border">
            {[0, 1, 2, 3].map((row) => (
              <li key={row} className="flex items-center gap-4 px-5 py-4">
                <span className="h-11 w-11 animate-pulse rounded-2xl bg-ovs-crm-surface-inset" />
                <span className="flex-1 space-y-2">
                  <span className="block h-3.5 w-1/3 animate-pulse rounded bg-ovs-crm-surface-inset" />
                  <span className="block h-3 w-2/3 animate-pulse rounded bg-ovs-crm-surface-inset" />
                </span>
              </li>
            ))}
          </ul>
        ) : failed ? (
          <div className="px-6 py-14 text-center">
            <p className="text-[14px] font-semibold text-ovs-crm-text-primary">Could not load notifications</p>
            <p className="mt-1 text-[12.5px] text-ovs-crm-text-secondary">Check your connection and try again.</p>
            <div className="mt-4 flex justify-center">
              <CrmButton onClick={() => void load(true, 1)}>Try again</CrmButton>
            </div>
          </div>
        ) : items.length === 0 ? (
          <div className="flex flex-col items-center gap-2 px-6 py-14 text-center">
            <span className="grid h-12 w-12 place-items-center rounded-full bg-ovs-crm-surface-inset text-ovs-crm-text-muted">
              <BellOff className="h-6 w-6" aria-hidden />
            </span>
            <p className="text-[14px] font-semibold text-ovs-crm-text-primary">Nothing here</p>
            <p className="max-w-xs text-[12.5px] text-ovs-crm-text-secondary">
              {category || status ? 'No notification matches those filters.' : 'You have no notifications.'}
            </p>
          </div>
        ) : (
          <ul className="divide-y divide-ovs-crm-border">
            {items.map((item) => {
              const style = (item.category && CATEGORY[item.category]) || FALLBACK;
              const isUnread = ! item.read_at;

              return (
                <li
                  key={item.id}
                  className={cn('flex gap-3 px-4 py-4 transition-colors sm:gap-4 sm:px-5', isUnread ? 'bg-[#2354960D]' : 'hover:bg-ovs-crm-surface-muted')}
                >
                  <span
                    className="grid h-11 w-11 shrink-0 place-items-center rounded-2xl"
                    style={{ backgroundColor: `${style.hue}1A`, color: style.hue }}
                  >
                    <style.icon className="h-5 w-5" aria-hidden />
                  </span>

                  <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                      <p className={cn('text-[14px] text-ovs-crm-text-primary', isUnread ? 'font-semibold' : 'font-medium')}>
                        {item.data.title ?? item.title ?? style.label}
                      </p>
                      {isUnread && <span className="h-2 w-2 rounded-full bg-[#235496]" aria-label="Unread" />}
                      <span
                        className="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                        style={{ backgroundColor: `${style.hue}1A`, color: style.hue }}
                      >
                        {style.label}
                      </span>
                    </div>

                    {item.data.message && (
                      <p className="mt-1 text-[13px] leading-relaxed text-ovs-crm-text-secondary">{item.data.message}</p>
                    )}

                    {/* Below `sm` the time and actions sit under the message instead of squeezing it. */}
                    <div className="mt-2 flex items-center justify-between gap-3 sm:hidden">
                      <time className="text-[11.5px] tabular-nums text-ovs-crm-text-muted" dateTime={item.created_at}>
                        {formatTime(item.created_at)}
                      </time>
                      <RowActions isUnread={isUnread} onRead={() => void markRead(item)} onArchive={() => void archive(item)} />
                    </div>

                    {(item.data.actions ?? item.actions ?? []).length > 0 && (
                      <div className="mt-2.5 flex flex-wrap gap-2">
                        {(item.data.actions ?? item.actions ?? []).map((action) => (
                          <a
                            key={action.label}
                            href={action.url}
                            className="rounded-full border border-ovs-crm-border px-3 py-1 text-[12px] font-semibold text-ovs-crm-text-primary hover:bg-ovs-crm-surface-inset"
                          >
                            {action.label}
                          </a>
                        ))}
                      </div>
                    )}
                  </div>

                  <div className="hidden shrink-0 flex-col items-end gap-2 sm:flex">
                    <time className="text-[11.5px] tabular-nums text-ovs-crm-text-muted" dateTime={item.created_at}>
                      {formatTime(item.created_at)}
                    </time>
                    <RowActions isUnread={isUnread} onRead={() => void markRead(item)} onArchive={() => void archive(item)} />
                  </div>
                </li>
              );
            })}
          </ul>
        )}

        {! loading && ! failed && items.length > 0 && hasMore && (
          <div className="border-t border-ovs-crm-border p-3">
            <CrmButton className="w-full" onClick={() => void load(false, page)} loading={loadingMore}>
              Load more
            </CrmButton>
          </div>
        )}
      </div>
    </CompanyShell>
  );
}
