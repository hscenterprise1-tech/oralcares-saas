import React from 'react';
import { Link, router } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import { cn } from '@/lib/utils';
import { notificationApi } from '../Account/notificationApi';

interface RecentConversation {
  id: number;
  name: string;
  phone: string;
  unread_count: number;
  last_message_at: string | null;
  preview: string | null;
  from_us: boolean;
}

function ago(iso: string | null): string {
  if (! iso) return '';
  const minutes = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60_000));

  if (minutes < 1) return 'now';
  if (minutes < 60) return `${minutes}m`;
  if (minutes < 1_440) return `${Math.round(minutes / 60)}h`;
  if (minutes < 43_200) return `${Math.round(minutes / 1_440)}d`;

  return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
}

/**
 * The header's WhatsApp messages: a chat-bubble button with the unread count,
 * and a popup of the newest conversations.
 *
 * It was a plain link into the inbox, so seeing whether anyone had written
 * meant leaving the page. The popup shows the latest six; "View more" is the
 * way into the full inbox. Opening a row goes straight to that thread. The
 * endpoint never marks anything read — only the inbox does that.
 */
export function CrmMessagesPopup({
  open,
  onToggle,
  onClose,
}: {
  open: boolean;
  onToggle: () => void;
  onClose: () => void;
}) {
  const [unread, setUnread] = React.useState(0);
  const [items, setItems] = React.useState<RecentConversation[] | null>(null);
  const [failed, setFailed] = React.useState(false);

  const load = React.useCallback(() => {
    notificationApi<{ unread: number; conversations: RecentConversation[] }>('/company/marketing/conversations-recent')
      .then((payload) => {
        setUnread(payload.unread);
        setItems(payload.conversations);
        setFailed(false);
      })
      .catch(() => setFailed(true));
  }, []);

  /* The count on the button is kept fresh in the background, the list only when opened. */
  React.useEffect(() => {
    load();
    const timer = window.setInterval(load, 60_000);

    return () => window.clearInterval(timer);
  }, [load]);

  React.useEffect(() => {
    if (open) {
      load();
    }
  }, [open, load]);

  const openThread = (id: number) => {
    onClose();
    router.visit(`/company/marketing/conversations?conversation_id=${id}`);
  };

  return (
    <div className="relative hidden sm:block">
      <button
        type="button"
        onClick={(e) => { e.stopPropagation(); onToggle(); }}
        aria-expanded={open}
        aria-haspopup="menu"
        aria-label={unread > 0 ? `WhatsApp messages, ${unread} unread` : 'WhatsApp messages'}
        title="WhatsApp messages"
        className="relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-ovs-crm-border-soft bg-ovs-crm-surface-veil-strong text-ovs-crm-text-secondary backdrop-blur transition-all hover:bg-ovs-crm-surface hover:text-ovs-crm-text-primary"
      >
        <MessageCircle className="h-4 w-4" aria-hidden="true" />
        {unread > 0 && (
          <span className="absolute -right-0.5 -top-0.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-ovs-crm-accent-teal px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white">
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
          <div className="px-4 pb-2 pt-3.5">
            <p className="text-[15px] font-semibold text-ovs-crm-text-primary">WhatsApp messages</p>
            <p className="text-[12px] text-ovs-crm-text-secondary">
              {unread > 0 ? `${unread} conversation${unread === 1 ? '' : 's'} waiting` : 'Nothing waiting for you'}
            </p>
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
                Could not load messages. Try again in a moment.
              </p>
            )}

            {items !== null && items.length === 0 && (
              <p className="px-3 py-8 text-center text-[13px] text-ovs-crm-text-secondary">No open conversations.</p>
            )}

            {items?.map((item) => (
              <button
                key={item.id}
                type="button"
                role="menuitem"
                onClick={() => openThread(item.id)}
                className={cn(
                  'flex w-full items-start gap-3 rounded-2xl px-3 py-2.5 text-left transition-colors hover:bg-ovs-crm-surface-inset',
                  item.unread_count > 0 && 'bg-ovs-crm-surface-inset/60'
                )}
              >
                <span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-ovs-crm-accent-teal/15 text-[13px] font-bold text-ovs-crm-accent-teal">
                  {(item.name.match(/[A-Za-z]/)?.[0] ?? '#').toUpperCase()}
                </span>
                <span className="min-w-0 flex-1">
                  <span className={cn('block truncate text-[13.5px] text-ovs-crm-text-primary', item.unread_count > 0 ? 'font-semibold' : 'font-medium')}>
                    {item.name}
                  </span>
                  <span className="mt-0.5 line-clamp-1 block text-[12.5px] text-ovs-crm-text-secondary">
                    {item.from_us ? 'You: ' : ''}{item.preview ?? 'No messages yet'}
                  </span>
                </span>
                <span className="flex shrink-0 flex-col items-end gap-1 pt-0.5">
                  <span className="text-[11.5px] font-medium tabular-nums text-ovs-crm-text-muted">{ago(item.last_message_at)}</span>
                  {item.unread_count > 0 && (
                    <span className="flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-ovs-crm-accent-teal px-1 text-[10px] font-bold text-white">
                      {item.unread_count}
                    </span>
                  )}
                </span>
              </button>
            ))}
          </div>

          <Link
            href="/company/marketing/conversations"
            onClick={onClose}
            className="block border-t border-ovs-crm-border-soft px-4 py-3 text-center text-[13px] font-semibold text-ovs-crm-text-primary hover:bg-ovs-crm-surface-inset"
          >
            View more
          </Link>
        </div>
      )}
    </div>
  );
}
