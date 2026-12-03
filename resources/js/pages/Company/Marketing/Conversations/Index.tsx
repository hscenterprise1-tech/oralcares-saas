import React, { useEffect, useRef, useState } from 'react';
import { Link, useForm, router, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { MarketingShell } from '../components/MarketingShell';
import { QuickReplies } from './QuickReplies';
import {
  CrmPageHead,
  CrmButton,
  CrmInput,
  CrmSelect,
  CrmFormField,
  CrmAvatar,
  CrmBadge,
  CrmModal,
  CrmPagination,
  CrmEmpty,
  CrmItem,
  CrmTile,
  CrmChip,
  washStyle,
} from '@/pages/Company/design';
import {
  AlertCircle,
  ArrowLeft,
  ArrowUp,
  Building2,
  Check,
  CheckCheck,
  CircleCheck,
  Clock,
  ExternalLink,
  Inbox,
  Link2,
  MapPin,
  Megaphone,
  MessageSquare,
  Paperclip,
  RotateCcw,
  Search,
  Send,
  ShieldAlert,
  Smartphone,
  StickyNote,
  UserCheck,
  UserPlus,
  Users,
} from 'lucide-react';

interface MarketingTag {
  id: number;
  name: string;
  slug: string;
}

interface MarketingContact {
  id: number;
  name: string;
  phone: string;
  organization: string | null;
  city: string | null;
  marketing_status: 'active' | 'opted_out' | 'suppressed';
  tags: MarketingTag[];
}

interface CrmLead {
  id: number;
  company_name: string;
  contact_name: string;
  phone: string;
  status: string;
  priority: string;
  source: string;
}

interface AssignedUser {
  id: number;
  name: string;
}

interface WhatsAppAccountRef {
  id: number;
  verified_name: string | null;
  display_phone_number: string;
  /** What the line is for — marketing, sales, onboarding, support, clinic pool. */
  purpose: string | null;
  /** Label, else verified name, else the number. Never empty. */
  display_name: string;
}

/*
 * The five line purposes, and the hue each one wears.
 *
 * Mirrors the WhatsAppNumberPurpose enum on the server. Kept as a small map
 * rather than fetched, because these are a fixed vocabulary the product is
 * built around — but the server remains the authority on which one a line has.
 */
const PURPOSE_LABEL: Record<string, string> = {
  marketing: 'Marketing',
  sales: 'Sales',
  onboarding: 'Onboarding',
  support: 'Support',
  clinic_pool: 'Clinic pool',
};

const PURPOSE_TONE: Record<string, 'violet' | 'amber' | 'teal' | 'coral' | 'slate'> = {
  marketing: 'violet',
  sales: 'amber',
  onboarding: 'teal',
  support: 'coral',
  clinic_pool: 'slate',
};

interface CampaignContext {
  id: number;
  name: string;
}

interface ConversationItem {
  id: number;
  phone: string;
  normalized_phone: string;
  unread_count: number;
  status: string;
  last_message_at: string | null;
  assigned_user_id: number | null;
  contact?: MarketingContact | null;
  /*
   * Snake_case, because that is what Eloquent sends.
   *
   * These were declared in camelCase and read in camelCase, so they typechecked
   * and were always undefined — the sender number, the assignee's name and the
   * "already a lead" marker were dead on the page for as long as the file has
   * existed. The server is the contract; the interface follows it.
   */
  crm_lead?: CrmLead | null;
  assigned_user?: AssignedUser | null;
  whatsapp_account?: WhatsAppAccountRef | null;
  campaign_context?: CampaignContext | null;
}

interface MessageItem {
  id: number;
  provider_message_id: string;
  direction: 'inbound' | 'outbound';
  message_type: string;
  body: string;
  status: 'queued' | 'sent' | 'delivered' | 'read' | 'failed' | 'received';
  created_at: string;
  /** A picture or file on the message; `available` is false while it is still being fetched. */
  media?: {
    kind: string;
    filename: string | null;
    mime_type: string | null;
    available: boolean;
    url: string | null;
  } | null;
}

interface PaginatedData<T> {
  data: T[];
  current_page: number;
  total: number;
  last_page: number;
  from: number | null;
  to: number | null;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface PaginatedMessages {
  data: MessageItem[];
  current_page: number;
  last_page: number;
}

interface ConversationStats {
  total: number;
  unread: number;
  needs_reply: number;
  closed?: number;
  mine: number;
  unclaimed: number;
}

type ConversationFilter = 'all' | 'unread' | 'needs_reply' | 'closed';

interface ConversationNote {
  id: number;
  body: string;
  author: string | null;
  created_at: string;
}

interface IndexProps {
  conversations: PaginatedData<ConversationItem>;
  activeConversation: ConversationItem | null;
  messages: PaginatedMessages | null;
  activeLead: CrmLead | null;
  currentUserId: number | null;
  currentUserName?: string | null;
  canShareQuickReplies?: boolean;
  isMasterAdmin: boolean;
  assignableUsers: AssignedUser[];
  stats: ConversationStats;
  /** Every WhatsApp line, so a reader can pick the one they want. */
  lineOptions: {
    value: string;
    label: string;
    purpose: string | null;
    purpose_label: string | null;
  }[];
  filters: {
    search: string;
    filter: ConversationFilter;
    purpose: string | null;
    account: string | null;
    conversation_id: number | null;
  };
}

/** Every contact state that means "do not send them a marketing message" — the one place this UI reads that rule from. */
const COMPLIANCE_BLOCKED_STATUSES: MarketingContact['marketing_status'][] = ['opted_out', 'suppressed'];

const sameDay = (a: Date, b: Date) => a.toDateString() === b.toDateString();

/** The divider between two days of a conversation. */
const dayLabel = (iso: string) => {
  const date = new Date(iso);
  const today = new Date();
  const yesterday = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 1);

  if (sameDay(date, today)) return 'Today';
  if (sameDay(date, yesterday)) return 'Yesterday';

  return date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
};

/** When a thread last moved: the time today, otherwise the date. */
const threadTime = (iso: string | null) => {
  if (! iso) return '';
  const date = new Date(iso);

  return sameDay(date, new Date())
    ? date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
    : date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
};

/** How far a message of ours has got. */
const TICKS: Record<string, React.ElementType> = {
  queued: Clock,
  sent: Check,
  delivered: CheckCheck,
  read: CheckCheck,
  failed: AlertCircle,
};

/* Our own bubbles take the module's two colours, deepened so white text reads on them. */
const OUTBOUND_BUBBLE =
  'linear-gradient(135deg, color-mix(in srgb, var(--crm-accent, #8B5CF6) 80%, #17123F), color-mix(in srgb, var(--crm-accent-2, #E8649E) 70%, #17123F))';

const CHAT_GROUND: React.CSSProperties = {
  backgroundColor: 'color-mix(in srgb, var(--crm-accent, #8B5CF6) 5%, #F8F9FD)',
  backgroundImage: 'radial-gradient(color-mix(in srgb, var(--crm-accent, #8B5CF6) 18%, transparent) 1px, transparent 1.3px)',
  backgroundSize: '18px 18px',
};

const PANE = 'min-h-0 flex-col rounded-[26px] bg-white shadow-ovs-crmPanel';

export default function ConversationsWorkspace({
  conversations,
  activeConversation,
  messages,
  activeLead,
  currentUserId,
  currentUserName,
  canShareQuickReplies = false,
  isMasterAdmin,
  assignableUsers,
  stats,
  lineOptions = [],
  filters,
}: IndexProps) {
  const [search, setSearch] = useState(filters.search || '');
  const activeFilter = filters.filter || 'all';
  const activeLine = filters.account ? String(filters.account) : null;
  const [showCreateLeadModal, setShowCreateLeadModal] = useState(false);
  const [showLinkLeadModal, setShowLinkLeadModal] = useState(false);
  const [showNotes, setShowNotes] = useState(false);
  const [notes, setNotes] = useState<ConversationNote[]>([]);
  const noteForm = useForm({ body: '' });

  const loadNotes = async (conversationId: number) => {
    try {
      const res = await fetch(`/company/marketing/conversations/${conversationId}/notes`, {
        headers: { Accept: 'application/json' },
      });
      setNotes(res.ok ? await res.json() : []);
    } catch {
      setNotes([]);
    }
  };

  const setConversationStatus = (conversationId: number, status: 'open' | 'closed') => {
    router.post(`/company/marketing/conversations/${conversationId}/status/${status}`, {}, { preserveScroll: true });
  };

  // Whether somebody pressed a thread: a phone then shows it in place of the list.
  const { url } = usePage();
  const chatOpen = /[?&]conversation_id=/.test(url);

  // The visible message list — seeded from the page's initial (most recent)
  // page, then grown backward as "Load earlier" pulls older pages in. Reset
  // whenever the active conversation itself changes.
  const [visibleMessages, setVisibleMessages] = useState<MessageItem[]>(messages?.data ?? []);
  const [earlierPage, setEarlierPage] = useState<{ hasMore: boolean; nextPage: number }>({
    hasMore: (messages?.current_page ?? 1) < (messages?.last_page ?? 1),
    nextPage: (messages?.current_page ?? 1) + 1,
  });
  const [loadingEarlier, setLoadingEarlier] = useState(false);
  const lastConversationId = useRef<number | null>(activeConversation?.id ?? null);

  useEffect(() => {
    if (activeConversation?.id !== lastConversationId.current) {
      lastConversationId.current = activeConversation?.id ?? null;
      setVisibleMessages(messages?.data ?? []);
      setEarlierPage({
        hasMore: (messages?.current_page ?? 1) < (messages?.last_page ?? 1),
        nextPage: (messages?.current_page ?? 1) + 1,
      });

      return;
    }

    /*
     * The same thread came back with newer messages — a reply just sent, or one
     * that arrived. Add and update those, keeping the earlier pages already read.
     */
    setVisibleMessages((current) => {
      const byId = new Map(current.map((message) => [message.id, message]));
      (messages?.data ?? []).forEach((message) => byId.set(message.id, message));

      return [...byId.values()].sort((a, b) => a.created_at.localeCompare(b.created_at) || a.id - b.id);
    });
  }, [activeConversation?.id, messages]);

  /* A chat opens at its latest message; loading earlier ones leaves the reader where they are. */
  const log = useRef<HTMLDivElement>(null);
  const newest = visibleMessages.length > 0 ? visibleMessages[visibleMessages.length - 1].id : null;

  useEffect(() => {
    if (log.current) log.current.scrollTop = log.current.scrollHeight;
  }, [activeConversation?.id, newest, chatOpen]);

  const loadEarlierMessages = async () => {
    if (!activeConversation || loadingEarlier || !earlierPage.hasMore) return;
    setLoadingEarlier(true);
    try {
      const res = await fetch(
        `/company/marketing/conversations/${activeConversation.id}/messages?message_page=${earlierPage.nextPage}`
      );
      if (res.ok) {
        const page: PaginatedMessages = await res.json();
        setVisibleMessages((prev) => [...page.data, ...prev]);
        setEarlierPage({ hasMore: page.current_page < page.last_page, nextPage: page.current_page + 1 });
      }
    } finally {
      setLoadingEarlier(false);
    }
  };

  const complianceBlocked = activeConversation?.contact
    ? COMPLIANCE_BLOCKED_STATUSES.includes(activeConversation.contact.marketing_status)
    : false;

  // Reply Form
  const attachInput = useRef<HTMLInputElement>(null);
  const replyForm = useForm<{ message: string; attachment: File | null }>({
    message: '',
    attachment: null,
  });

  // Create Lead Form
  const createLeadForm = useForm({
    company_name: '',
    contact_name: '',
    phone: '',
    status: 'new',
    priority: 'medium',
    source: 'whatsapp',
  });

  // Link Lead Form
  const linkLeadForm = useForm({
    lead_id: '',
  });

  const [searchedLeads, setSearchedLeads] = useState<CrmLead[]>([]);
  const [isSearchingLeads, setIsSearchingLeads] = useState(false);

  useEffect(() => {
    if (activeConversation) {
      createLeadForm.setData({
        company_name: activeConversation.contact?.organization || activeConversation.contact?.name || '',
        contact_name: activeConversation.contact?.name || '',
        phone: activeConversation.phone,
        status: 'new',
        priority: 'medium',
        source: 'whatsapp',
      });
    }
  }, [activeConversation]);

  // Typing waits for a pause before asking the server anything — same
  // debounced-search idiom as Contacts, so the field stays instant while
  // the request is held back.
  const searchTimer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  const handleSearchChange = (value: string) => {
    setSearch(value);
    clearTimeout(searchTimer.current);
    searchTimer.current = setTimeout(() => {
      // Search kept dropping the chosen line, same as the segment did.
      go({ search: value });
    }, 300);
  };

  useEffect(() => () => clearTimeout(searchTimer.current), []);

  /*
   * Every navigation carries the whole filter state.
   *
   * Changing the segment used to drop the purpose, and choosing a line used to
   * drop the segment — so the two controls quietly undid each other and a
   * reader could not hold "unread, on the support line" at once.
   */
  const go = (changes: { search?: string; filter?: string; account?: string | null }) => {
    const next = {
      search: changes.search ?? search,
      filter: changes.filter ?? activeFilter,
      account: changes.account === undefined ? activeLine : changes.account,
    };

    router.get(
      '/company/marketing/conversations',
      Object.fromEntries(Object.entries(next).filter(([, value]) => value)),
      { preserveState: true }
    );
  };

  const handleFilterChange = (key: string) => go({ filter: key });

  const handleLineChange = (value: string) => go({ account: value === 'all' ? null : value });

  const handleSelectConversation = (id: number) => {
    router.get(
      '/company/marketing/conversations',
      Object.fromEntries(
        Object.entries({ search, filter: activeFilter, account: activeLine, conversation_id: id }).filter(([, value]) => value)
      ),
      { preserveState: true }
    );
  };

  const handleSendReply = (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeConversation || (!replyForm.data.message.trim() && !replyForm.data.attachment)) return;

    replyForm.post(`/company/marketing/conversations/${activeConversation.id}/reply`, {
      preserveScroll: true,
      forceFormData: true,
      onSuccess: () => {
        replyForm.reset('message', 'attachment');
        if (attachInput.current) attachInput.current.value = '';
      },
    });
  };

  const handleCreateLead = (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeConversation) return;

    createLeadForm.post(`/company/marketing/conversations/${activeConversation.id}/create-lead`, {
      onSuccess: () => setShowCreateLeadModal(false),
    });
  };

  const handleAssign = (conversationId: number, assignedUserId: number | null) => {
    router.post(
      `/company/marketing/conversations/${conversationId}/assign`,
      { assigned_user_id: assignedUserId },
      { preserveScroll: true }
    );
  };

  const handleLinkLead = (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeConversation) return;

    linkLeadForm.post(`/company/marketing/conversations/${activeConversation.id}/link-lead`, {
      onSuccess: () => setShowLinkLeadModal(false),
    });
  };

  const searchLeadsQuery = async (term: string) => {
    if (!term.trim()) return;
    setIsSearchingLeads(true);
    try {
      const res = await fetch(`/company/marketing/conversations/search-leads?q=${encodeURIComponent(term)}`);
      if (res.ok) {
        const json = await res.json();
        setSearchedLeads(json);
      }
    } finally {
      setIsSearchingLeads(false);
    }
  };

  const formatMessageTime = (isoString: string) => {
    try {
      const d = new Date(isoString);
      return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    } catch {
      return isoString;
    }
  };

  /*
   * An inbox that fills the window: the threads, the conversation, and who it is
   * with. The reply box is always on screen, because an answer typed below the
   * fold is an inbox that looks broken. A phone shows one pane at a time — the
   * list, or the thread somebody pressed.
   */
  const tabs: { key: ConversationFilter; label: string; count: number }[] = [
    { key: 'all', label: 'All', count: stats.total },
    { key: 'unread', label: 'Unread', count: stats.unread },
    { key: 'needs_reply', label: 'Needs reply', count: stats.needs_reply },
    { key: 'closed', label: 'Closed', count: stats.closed ?? 0 },
  ];

  const figures = [
    { label: 'waiting', value: stats.unread, icon: MessageSquare, hue: '#E5484D' },
    { label: 'yours', value: stats.mine, icon: UserCheck, hue: '#1F9D66' },
    { label: 'unclaimed', value: stats.unclaimed, icon: Users, hue: '#E8912D' },
  ];

  const contact = activeConversation?.contact;
  const activeName = contact?.name || activeConversation?.phone || '';
  const line = activeConversation?.whatsapp_account;

  return (
    <MarketingShell title="Conversations">
      <CrmPageHead
        eyebrow="Marketing"
        title="Conversations"
        className={cn(chatOpen && 'hidden md:block')}
        actions={
          <ul className="flex flex-wrap gap-1 sm:gap-2" aria-label="Inbox at a glance">
            {figures.map((figure) => (
              <li key={figure.label} className="flex items-center gap-1.5 rounded-full bg-white py-1 pl-1 pr-2.5 shadow-ovs-crmPanel sm:gap-2 sm:py-1.5 sm:pl-1.5 sm:pr-3.5">
                <CrmTile icon={figure.icon} hue={figure.hue} size="sm" className="!h-7 !w-7 !rounded-full sm:!h-9 sm:!w-9" />
                <span className="text-[19px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary sm:text-[22px]">{figure.value}</span>
                <span className="text-[12px] text-ovs-crm-text-secondary">{figure.label}</span>
              </li>
            ))}
          </ul>
        }
      />

      <div
        className={cn(
          'grid min-h-[520px] grid-cols-1 gap-3.5 [grid-template-rows:minmax(0,1fr)] md:grid-cols-[272px_minmax(0,1fr)] lg:grid-cols-[320px_minmax(0,1fr)] xl:grid-cols-[330px_minmax(0,1fr)_300px]',
          chatOpen ? 'h-[calc(100dvh-142px)] md:h-[calc(100dvh-248px)]' : 'h-[calc(100dvh-278px)] md:h-[calc(100dvh-248px)]'
        )}
      >
        {/* ═══ Threads ══════════════════════════════════════════════════ */}
        <section aria-label="Threads" className={cn(PANE, 'crm-rise', chatOpen ? 'hidden md:flex' : 'flex')}>
          <div className="shrink-0 space-y-2.5 p-3.5 pb-2.5">
            <label className="relative block">
              <span className="sr-only">Search name or number</span>
              <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ovs-crm-text-muted" aria-hidden="true" />
              <CrmInput
                type="search"
                value={search}
                onChange={(e) => handleSearchChange(e.target.value)}
                placeholder="Search name or number"
                className="w-full !rounded-full pl-10"
              />
            </label>

            <div className="grid grid-cols-4 gap-1.5" role="group" aria-label="Show">
              {tabs.map((tab) => {
                const on = activeFilter === tab.key;

                return (
                  <button
                    key={tab.key}
                    type="button"
                    aria-pressed={on}
                    onClick={() => handleFilterChange(tab.key)}
                    className={cn(
                      'flex min-w-0 flex-col items-center justify-center rounded-[18px] px-1 py-2 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30',
                      on ? 'crm-hero' : 'crm-soft hover:shadow-ovs-crmCard'
                    )}
                  >
                    <span className="text-[22px] font-light leading-[24px] tracking-[-0.04em] tabular-nums">{tab.count}</span>
                    <span className={cn('mt-0.5 max-w-full text-center text-[10.5px] font-semibold leading-[13px]', ! on && 'text-ovs-crm-text-secondary')}>
                      {tab.label}
                    </span>
                  </button>
                );
              })}
            </div>

            {/*
              * Shown whenever there is more than one line to choose between. Two
              * numbers are two numbers, whatever they are for.
              */}
            {lineOptions.length > 1 && (
              <div className="flex items-center gap-2">
                <CrmSelect
                  aria-label="Show conversations on one line"
                  value={activeLine ?? 'all'}
                  onValueChange={handleLineChange}
                  className="w-full"
                  placeholder="All lines"
                  options={[
                    { value: 'all', label: 'All lines' },
                    ...lineOptions.map((option) => ({
                      value: option.value,
                      label: option.purpose_label
                        ? `${option.label} · ${option.purpose_label}`
                        : option.label,
                    })),
                  ]}
                />
                {activeLine && (
                  <button
                    type="button"
                    onClick={() => handleLineChange('all')}
                    className="shrink-0 text-[12px] font-semibold text-ovs-crm-text-secondary underline underline-offset-2"
                  >
                    Clear
                  </button>
                )}
              </div>
            )}
          </div>

          {conversations.data.length === 0 ? (
            <div className="min-h-0 flex-1 overflow-y-auto px-3.5 pb-3.5">
              <CrmEmpty
                compact
                icon={Inbox}
                title={search ? 'No match' : 'Nothing here'}
                description={search ? 'No thread matches that search.' : 'No conversations yet.'}
              />
            </div>
          ) : (
            <ul className="rail-scroll min-h-0 flex-1 space-y-2 overflow-y-auto px-3.5 pb-3.5 pt-0.5">
              {conversations.data.map((conversation) => {
                const active = activeConversation?.id === conversation.id;
                const name = conversation.contact?.name || conversation.phone;
                const mine = conversation.assigned_user_id === currentUserId;
                const blocked = conversation.contact ? COMPLIANCE_BLOCKED_STATUSES.includes(conversation.contact.marketing_status) : false;
                const hue = blocked ? '#E5484D' : mine ? '#8B5CF6' : conversation.assigned_user ? '#2F6BE4' : '#E8912D';

                return (
                  <li key={conversation.id}>
                    <button
                      type="button"
                      onClick={() => handleSelectConversation(conversation.id)}
                      aria-current={active ? 'true' : undefined}
                      className={cn(
                        'flex w-full items-start gap-3 rounded-[20px] p-3 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30',
                        active ? 'crm-hero' : 'hover:shadow-ovs-crmCard'
                      )}
                      style={active ? undefined : washStyle(hue, conversation.unread_count > 0 ? 18 : 10)}
                    >
                      <CrmAvatar name={name} size="lg" ring />

                      <span className="min-w-0 flex-1">
                        <span className="flex items-baseline justify-between gap-2">
                          <span className="min-w-0 truncate text-[14px] font-semibold leading-[19px]">{name}</span>
                          <span className={cn('shrink-0 text-[11px] tabular-nums', ! active && 'text-ovs-crm-text-secondary')}>
                            {threadTime(conversation.last_message_at)}
                          </span>
                        </span>
                        <span className={cn('block truncate text-[12px] leading-[17px]', ! active && 'text-ovs-crm-text-secondary')}>
                          {mine ? 'Yours' : conversation.assigned_user ? conversation.assigned_user.name : 'Unclaimed'}
                          {conversation.whatsapp_account ? ` · ${conversation.whatsapp_account.display_name}` : ''}
                        </span>

                        {(conversation.campaign_context || conversation.crm_lead || blocked || conversation.unread_count > 0) && (
                          <span className="mt-1.5 flex flex-wrap items-center gap-1.5 [text-shadow:none]">
                            {conversation.unread_count > 0 && (
                              <span className="rounded-full bg-ovs-crm-ink px-2 py-0.5 text-[11px] font-semibold tabular-nums text-white">
                                {conversation.unread_count} new
                              </span>
                            )}
                            {conversation.campaign_context && (
                              <span className="inline-flex max-w-full items-center gap-1 rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-[#5B3FBF]">
                                <Megaphone className="h-3 w-3 shrink-0" aria-hidden="true" />
                                <span className="truncate">{conversation.campaign_context.name}</span>
                              </span>
                            )}
                            {conversation.crm_lead && (
                              <span className="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-[#0F6A44]">Already a lead</span>
                            )}
                            {blocked && (
                              <span className="inline-flex items-center gap-1 rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-[#A8221B]">
                                <ShieldAlert className="h-3 w-3" aria-hidden="true" />
                                Blocked
                              </span>
                            )}
                          </span>
                        )}
                      </span>
                    </button>
                  </li>
                );
              })}
            </ul>
          )}

          {/*
            * The server has always paginated this list at twenty. Scrolling
            * inside the panel moves through the current page — this moves
            * between pages.
            */}
          {conversations.last_page > 1 && (
            <div className="shrink-0 px-3.5 pb-3">
              <CrmPagination
                links={conversations.links}
                from={conversations.from}
                to={conversations.to}
                total={conversations.total}
              />
            </div>
          )}
        </section>

        {/* ═══ The conversation ═════════════════════════════════════════ */}
        {activeConversation ? (
          <section aria-label={`Conversation with ${activeName}`} className={cn(PANE, 'crm-rise', chatOpen ? 'flex' : 'hidden md:flex')}>
            {/* Who, and who owns them */}
            <div className="crm-record-head shrink-0 rounded-t-[26px] p-3.5 sm:p-4">
              <div className="flex items-center gap-3">
                <button
                  type="button"
                  onClick={() => go({})}
                  aria-label="Back to all threads"
                  className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-white shadow-ovs-crmCard md:hidden"
                >
                  <ArrowLeft className="h-4 w-4" aria-hidden="true" />
                </button>
                <CrmAvatar name={activeName} size="lg" ring />
                <div className="min-w-0 flex-1">
                  <h2 className="truncate text-[17px] font-semibold leading-[22px] tracking-[-0.02em] text-ovs-crm-text-primary">
                    {activeName}
                  </h2>
                  <p className="truncate text-[12px] tabular-nums text-ovs-crm-text-secondary">
                    {activeConversation.phone}
                    {contact?.organization && contact.organization.trim().toLowerCase() !== (contact.name ?? '').trim().toLowerCase() ? ` · ${contact.organization}` : ''}
                  </p>
                </div>
                {activeLead ? (
                  <CrmButton size="sm" tone="primary" icon={ExternalLink} aria-label="Open lead" className="!h-9 !min-w-9" href={`/company/crm/leads/${activeLead.id}`}>
                    <span className="hidden sm:inline">Open lead</span>
                  </CrmButton>
                ) : (
                  <CrmButton size="sm" tone="primary" icon={UserPlus} aria-label="Create lead" className="!h-9 !min-w-9" onClick={() => setShowCreateLeadModal(true)}>
                    <span className="hidden sm:inline">Create lead</span>
                  </CrmButton>
                )}
              </div>

              {/* One line on a phone, swiped sideways, so the messages keep their room. */}
              <div className="rail-scroll mt-3 flex items-center gap-2 overflow-x-auto pb-0.5 sm:flex-wrap sm:overflow-visible">
                {isMasterAdmin ? (
                  <CrmSelect
                    aria-label="Assign this conversation"
                    value={activeConversation.assigned_user ? String(activeConversation.assigned_user.id) : 'unassigned'}
                    onChange={(e) =>
                      handleAssign(
                        activeConversation.id,
                        e.target.value === 'unassigned' ? null : Number(e.target.value)
                      )
                    }
                    className="!h-8 w-auto shrink-0 !rounded-full !text-[12px]"
                  >
                    <option value="unassigned">Unassigned</option>
                    {assignableUsers.map((user) => (
                      <option key={user.id} value={String(user.id)}>
                        {user.name}
                      </option>
                    ))}
                  </CrmSelect>
                ) : (
                  !activeConversation.assigned_user_id && (
                    <CrmButton size="sm" icon={UserCheck} onClick={() => handleAssign(activeConversation.id, currentUserId)}>
                      Claim
                    </CrmButton>
                  )
                )}

                <CrmButton
                  size="sm"
                  icon={StickyNote}
                  onClick={() => {
                    setShowNotes(true);
                    loadNotes(activeConversation.id);
                  }}
                >
                  Notes
                </CrmButton>
                <CrmButton
                  size="sm"
                  icon={activeConversation.status === 'closed' ? RotateCcw : CircleCheck}
                  onClick={() =>
                    setConversationStatus(
                      activeConversation.id,
                      activeConversation.status === 'closed' ? 'open' : 'closed'
                    )
                  }
                >
                  {activeConversation.status === 'closed' ? 'Reopen' : 'Close'}
                </CrmButton>
                {! activeLead && (
                  <CrmButton size="sm" icon={Link2} onClick={() => setShowLinkLeadModal(true)}>
                    Link a lead
                  </CrmButton>
                )}

                {/*
                  * With four or five lines running, the number alone does not say
                  * whether this is a marketing enquiry or a clinic asking for
                  * help. The purpose does, and keeps the same colour everywhere.
                  */}
                {line && (
                  <span className="ml-auto inline-flex max-w-full shrink-0 items-center gap-1.5 text-[11.5px] font-semibold text-ovs-crm-text-secondary">
                    <Smartphone className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span className="truncate">{line.display_name}</span>
                    {line.purpose && (
                      <CrmBadge tone={PURPOSE_TONE[line.purpose] ?? 'slate'}>
                        {PURPOSE_LABEL[line.purpose] ?? line.purpose}
                      </CrmBadge>
                    )}
                  </span>
                )}
              </div>
            </div>

            {/*
              * Shown up front, not just as an error after a failed send — a rep
              * should know before typing, not after being told no.
              */}
            {complianceBlocked && contact && (
              <div className="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 text-[12.5px] font-medium text-ovs-crm-danger-text" style={washStyle('#E5484D', 16)} role="status">
                <CrmTile icon={ShieldAlert} hue="#E5484D" size="sm" />
                <span className="min-w-0 flex-1 basis-[200px]">
                  {contact.marketing_status === 'opted_out'
                    ? 'This contact opted out — no marketing message can be sent to them.'
                    : 'This contact is suppressed — no marketing message can be sent to them.'}
                </span>
                <Link
                  href={`/company/marketing/suppression?search=${encodeURIComponent(activeConversation.phone)}`}
                  className="shrink-0 font-semibold underline hover:no-underline"
                >
                  Review in Suppression
                </Link>
              </div>
            )}

            {/* The messages */}
            <div ref={log} className="min-h-0 flex-1 overflow-y-auto px-3.5 py-4 sm:px-5" style={CHAT_GROUND} aria-live="polite">
              {earlierPage.hasMore && (
                <div className="mb-3 flex justify-center">
                  <CrmButton size="sm" icon={ArrowUp} loading={loadingEarlier} onClick={loadEarlierMessages}>
                    Load earlier messages
                  </CrmButton>
                </div>
              )}

              {visibleMessages.length === 0 ? (
                <CrmEmpty compact icon={MessageSquare} title="Nothing said yet" description="Write the first message below." />
              ) : (
                <ol className="space-y-2.5">
                  {visibleMessages.map((message, index) => {
                    const outbound = message.direction === 'outbound';
                    const newDay = index === 0 || ! sameDay(new Date(visibleMessages[index - 1].created_at), new Date(message.created_at));
                    const Tick = TICKS[message.status];

                    return (
                      <React.Fragment key={message.id}>
                        {newDay && (
                          <li className="flex justify-center py-1" aria-label={dayLabel(message.created_at)}>
                            <span className="rounded-full bg-white px-3 py-1 text-[11px] font-semibold text-ovs-crm-text-secondary shadow-ovs-crmCard">
                              {dayLabel(message.created_at)}
                            </span>
                          </li>
                        )}
                        <li className={cn('flex', outbound ? 'justify-end' : 'justify-start')}>
                          <div
                            className={cn(
                              'max-w-[85%] rounded-[20px] px-3.5 py-2.5 sm:max-w-[74%]',
                              outbound
                                ? 'rounded-br-[6px] text-white shadow-[0_10px_22px_-14px_rgba(60,30,140,.7)]'
                                : 'rounded-bl-[6px] bg-white text-ovs-crm-text-primary shadow-ovs-crmCard'
                            )}
                            style={outbound ? { background: OUTBOUND_BUBBLE } : undefined}
                          >
                            {message.media && (
                              <div className="mb-1.5">
                                {!message.media.available ? (
                                  <p className="text-[12.5px] italic opacity-80">
                                    {message.media.kind === 'image' ? 'Picture' : 'File'} is being fetched…
                                  </p>
                                ) : message.media.kind === 'image' || message.media.kind === 'sticker' ? (
                                  <a href={message.media.url ?? '#'} target="_blank" rel="noreferrer">
                                    <img
                                      src={message.media.url ?? ''}
                                      alt={message.media.filename ?? 'Picture sent in this conversation'}
                                      className="max-h-60 w-full max-w-[260px] rounded-[14px] object-cover"
                                      loading="lazy"
                                    />
                                  </a>
                                ) : (
                                  <a
                                    href={message.media.url ?? '#'}
                                    target="_blank"
                                    rel="noreferrer"
                                    className={cn(
                                      'inline-flex max-w-full items-center gap-2 rounded-[14px] px-3 py-2 text-[12.5px] font-semibold underline-offset-2 hover:underline',
                                      outbound ? 'bg-white/20' : 'crm-soft'
                                    )}
                                  >
                                    <Paperclip className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    <span className="truncate">{message.media.filename ?? 'Open the file'}</span>
                                  </a>
                                )}
                              </div>
                            )}
                            {message.body && (
                              <p className="whitespace-pre-wrap break-words text-[13.5px] leading-[20px]">{message.body}</p>
                            )}
                            <p
                              className={cn(
                                'mt-1 flex items-center justify-end gap-1 text-[11px] tabular-nums',
                                outbound ? 'text-white/85' : 'text-ovs-crm-text-muted'
                              )}
                            >
                              {formatMessageTime(message.created_at)}
                              {outbound && (
                                <span className={cn('inline-flex items-center gap-1', message.status === 'failed' && 'font-semibold text-[#FFD2CC]')}>
                                  {Tick && <Tick className={cn('h-3.5 w-3.5', message.status === 'read' && 'text-[#8FE3FF]')} aria-hidden="true" />}
                                  {message.status}
                                </span>
                              )}
                            </p>
                          </div>
                        </li>
                      </React.Fragment>
                    );
                  })}
                </ol>
              )}
            </div>

            {/*
              * Meta only allows a free-text reply inside 24 hours of the
              * contact's last message; outside that window a message has to be
              * an approved template.
              */}
            <form onSubmit={handleSendReply} className="shrink-0 p-3">
              <input
                ref={attachInput}
                type="file"
                accept=".jpg,.jpeg,.png,.pdf"
                className="hidden"
                onChange={(e) => replyForm.setData('attachment', e.target.files?.[0] ?? null)}
              />
              {replyForm.data.attachment && (
                <p className="crm-soft mb-2 flex items-center gap-2 rounded-full px-3 py-1.5 text-[12px] font-semibold text-ovs-crm-text-primary">
                  <Paperclip className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                  <span className="min-w-0 flex-1 truncate">{replyForm.data.attachment.name}</span>
                  <button
                    type="button"
                    className="shrink-0 underline"
                    onClick={() => {
                      replyForm.setData('attachment', null);
                      if (attachInput.current) attachInput.current.value = '';
                    }}
                  >
                    Remove
                  </button>
                </p>
              )}
              {replyForm.errors.attachment && (
                <p className="mb-2 px-2 text-[12px] text-ovs-semantic-danger">{replyForm.errors.attachment}</p>
              )}

              <div className="flex items-center gap-1.5">
                <CrmButton
                  type="button"
                  icon={Paperclip}
                  aria-label="Attach a picture or PDF"
                  className="!w-[42px] !px-0"
                  disabled={complianceBlocked}
                  onClick={() => attachInput.current?.click()}
                />
                <QuickReplies
                  contactName={contact?.name}
                  repName={currentUserName}
                  message={replyForm.data.message}
                  canShare={canShareQuickReplies}
                  disabled={complianceBlocked}
                  onPick={(text) => replyForm.setData('message', text)}
                />
                <div className="min-w-0 flex-1">
                  <CrmInput
                    value={replyForm.data.message}
                    onChange={(e) => replyForm.setData('message', e.target.value)}
                    placeholder={
                      complianceBlocked
                        ? 'Sending is blocked for this contact'
                        : replyForm.data.attachment
                          ? 'Add a caption (optional)'
                          : 'Write a reply…'
                    }
                    aria-label="Reply message"
                    disabled={complianceBlocked}
                    className="w-full !rounded-full"
                  />
                </div>
                <CrmButton
                  tone="primary"
                  type="submit"
                  icon={Send}
                  aria-label="Send"
                  className="!w-[42px] !px-0 sm:!w-auto sm:!px-[18px]"
                  loading={replyForm.processing}
                  disabled={complianceBlocked || (!replyForm.data.message.trim() && !replyForm.data.attachment)}
                >
                  <span className="hidden sm:inline">Send</span>
                </CrmButton>
              </div>
            </form>
          </section>
        ) : (
          <section className={cn(PANE, 'justify-center p-4 hidden md:flex')}>
            <CrmEmpty icon={MessageSquare} title="Pick a thread" description="Choose one on the left to read it and reply." />
          </section>
        )}

        {/*
          * Who this is, beside the thread, so a reply is written knowing whether
          * they are a lead, which campaign reached them and who owns the thread.
          * Hidden below xl, where the thread needs the width.
          */}
        {activeConversation && (
          <aside className="rail-scroll hidden min-h-0 flex-col gap-3 overflow-y-auto xl:flex" aria-label="About this contact">
            <div className="crm-hero crm-rise flex shrink-0 flex-col items-center rounded-[26px] p-5 text-center">
              <CrmAvatar name={activeName} size="xl" ring />
              <h3 className="mt-3 break-words text-[20px] font-light leading-[26px] tracking-[-0.03em] [text-shadow:0_1px_10px_rgba(25,12,60,.35)]">
                {contact?.name || 'Unknown contact'}
              </h3>
              <p className="text-[12.5px] tabular-nums [text-shadow:0_1px_8px_rgba(25,12,60,.35)]">{activeConversation.phone}</p>
              {contact && (
                <span
                  className={cn(
                    'mt-3 rounded-full bg-white px-3 py-1 text-[11.5px] font-semibold',
                    contact.marketing_status === 'active' ? 'text-[#0F6A44]' : 'text-[#A8221B]'
                  )}
                >
                  {contact.marketing_status === 'active'
                    ? 'Can be messaged'
                    : contact.marketing_status === 'opted_out'
                      ? 'Opted out'
                      : 'Suppressed'}
                </span>
              )}
            </div>

            <div className="shrink-0 space-y-2 rounded-[26px] bg-white p-3 shadow-ovs-crmPanel">
              {activeLead ? (
                <CrmItem
                  compact
                  icon={UserCheck}
                  hue="#1F9D66"
                  kicker="In the CRM"
                  title={activeLead.company_name}
                  meta={<span className="capitalize">{String(activeLead.status).replace(/_/g, ' ')} · {activeLead.priority} priority</span>}
                  href={`/company/crm/leads/${activeLead.id}`}
                />
              ) : (
                <CrmItem compact icon={UserPlus} hue="#E8912D" kicker="In the CRM" title="Not a lead yet" meta="Create one when they show interest." />
              )}

              {activeConversation.campaign_context && (
                <CrmItem
                  compact
                  icon={Megaphone}
                  hue="#8B5CF6"
                  kicker="Came from"
                  title={activeConversation.campaign_context.name}
                  href={`/company/marketing/campaigns/${activeConversation.campaign_context.id}`}
                />
              )}

              {[
                { label: 'Owner', value: activeConversation.assigned_user?.name ?? 'Unclaimed', icon: UserCheck, hue: '#2F6BE4' },
                { label: 'Line', value: line?.display_name, icon: Smartphone, hue: '#2A9DB0' },
                { label: 'Organisation', value: contact?.organization, icon: Building2, hue: '#7C6FE0' },
                { label: 'City', value: contact?.city, icon: MapPin, hue: '#C2478C' },
              ]
                .filter((row) => row.value)
                .map((row) => (
                  <CrmItem key={row.label} compact icon={row.icon} hue={row.hue} kicker={row.label} title={row.value} />
                ))}

              {contact && contact.tags.length > 0 && (
                <div className="flex flex-wrap gap-1.5 px-1 pt-1">
                  {contact.tags.map((tag) => (
                    <CrmChip key={tag.id} dot>
                      {tag.name}
                    </CrmChip>
                  ))}
                </div>
              )}

              {contact && (
                <CrmButton className="w-full" href={`/company/marketing/contacts/${contact.id}`}>
                  Open the contact
                </CrmButton>
              )}
            </div>
          </aside>
        )}
      </div>

      {/* ═══ Create a lead ══════════════════════════════════════════════ */}
      <CrmModal
        open={showCreateLeadModal}
        onClose={() => setShowCreateLeadModal(false)}
        size="sm"
        title="Hand this over to the CRM"
        description={
          activeConversation
            ? `${activeName} becomes a lead a rep can work.`
            : undefined
        }
        footer={
          <>
            <CrmButton onClick={() => setShowCreateLeadModal(false)}>Cancel</CrmButton>
            <CrmButton
              tone="primary"
              type="submit"
              form="create-lead"
              icon={UserPlus}
              loading={createLeadForm.processing}
            >
              Create lead
            </CrmButton>
          </>
        }
      >
        <form id="create-lead" onSubmit={handleCreateLead} className="space-y-4">
          <CrmFormField label="Organisation" hint="What the lead will be called in the CRM.">
            <CrmInput
              required
              value={createLeadForm.data.company_name}
              onChange={(e) => createLeadForm.setData('company_name', e.target.value)}
              placeholder="Sunrise Dental Clinic"
            />
          </CrmFormField>

          <CrmFormField label="Contact name">
            <CrmInput
              value={createLeadForm.data.contact_name}
              onChange={(e) => createLeadForm.setData('contact_name', e.target.value)}
              placeholder="Dr. Ramesh Rao"
            />
          </CrmFormField>
        </form>
      </CrmModal>

      {/* ═══ Private notes ══════════════════════════════════════════════ */}
      <CrmModal
        open={showNotes}
        onClose={() => setShowNotes(false)}
        size="sm"
        title="Notes"
        description="Only your team sees these. They are never sent to the customer."
        footer={<CrmButton onClick={() => setShowNotes(false)}>Done</CrmButton>}
      >
        {notes.length === 0 ? (
          <CrmEmpty compact icon={StickyNote} hue="#E8912D" title="No notes yet" className="mb-4" />
        ) : (
          <ul className="mb-4 max-h-64 space-y-2 overflow-y-auto">
            {notes.map((note) => (
              <CrmItem
                key={note.id}
                as="li"
                compact
                icon={StickyNote}
                hue="#E8912D"
                kicker={`${note.author ?? 'Someone'} · ${new Date(note.created_at).toLocaleString('en-IN')}`}
                title={<span className="whitespace-pre-wrap font-medium">{note.body}</span>}
              />
            ))}
          </ul>
        )}
        <form
          onSubmit={(e) => {
            e.preventDefault();
            if (!activeConversation) return;
            noteForm.post(`/company/marketing/conversations/${activeConversation.id}/notes`, {
              preserveScroll: true,
              onSuccess: () => {
                noteForm.reset();
                loadNotes(activeConversation.id);
              },
            });
          }}
          className="flex items-end gap-2"
        >
          <CrmInput
            required
            maxLength={2000}
            value={noteForm.data.body}
            onChange={(e) => noteForm.setData('body', e.target.value)}
            placeholder="Add a note"
            aria-label="Add a note"
          />
          <CrmButton tone="primary" type="submit" loading={noteForm.processing}>
            Add
          </CrmButton>
        </form>
      </CrmModal>

      {/* ═══ Link an existing lead ══════════════════════════════════════ */}
      <CrmModal
        open={showLinkLeadModal}
        onClose={() => setShowLinkLeadModal(false)}
        size="sm"
        title="Link an existing lead"
        description="Use this when the CRM already has this organisation, so you do not create a duplicate."
        footer={
          <>
            <CrmButton onClick={() => setShowLinkLeadModal(false)}>Cancel</CrmButton>
            <CrmButton
              tone="primary"
              type="submit"
              form="link-lead"
              icon={Link2}
              loading={linkLeadForm.processing}
              disabled={!linkLeadForm.data.lead_id}
            >
              Link it
            </CrmButton>
          </>
        }
      >
        <form id="link-lead" onSubmit={handleLinkLead} className="space-y-3">
          <CrmFormField label="Find the lead" hint="Search by organisation, contact or phone.">
            <CrmInput
              type="search"
              onChange={(e) => searchLeadsQuery(e.target.value)}
              placeholder="Start typing…"
              aria-label="Search CRM leads"
            />
          </CrmFormField>

          {isSearchingLeads ? (
            <CrmEmpty compact icon={Search} title="Searching…" />
          ) : searchedLeads.length === 0 ? (
            <CrmEmpty compact icon={Search} title="No matching lead yet" description="Type to search." />
          ) : (
            <ul className="max-h-64 space-y-2 overflow-y-auto">
              {searchedLeads.map((lead) => {
                const chosen = String(linkLeadForm.data.lead_id) === String(lead.id);

                return (
                  <li key={lead.id}>
                    <button
                      type="button"
                      onClick={() => linkLeadForm.setData('lead_id', String(lead.id))}
                      aria-pressed={chosen}
                      className={cn('flex w-full items-center gap-3 rounded-[18px] p-2.5 text-left transition', chosen ? 'crm-hero' : 'hover:shadow-ovs-crmCard')}
                      style={chosen ? undefined : washStyle()}
                    >
                      <CrmAvatar name={lead.company_name} size="md" ring />
                      <span className="min-w-0 flex-1">
                        <span className="block truncate text-[13.5px] font-semibold">{lead.company_name}</span>
                        <span className={cn('block truncate text-[12px]', ! chosen && 'text-ovs-crm-text-secondary')}>
                          {[lead.contact_name, lead.phone].filter(Boolean).join(' · ')}
                        </span>
                      </span>
                      {chosen && <Check className="h-4 w-4 shrink-0" aria-hidden="true" />}
                    </button>
                  </li>
                );
              })}
            </ul>
          )}
        </form>
      </CrmModal>
    </MarketingShell>
  );
}
