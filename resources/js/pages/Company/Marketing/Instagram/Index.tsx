import React, { useEffect, useState } from 'react';
import { useForm, router, usePoll } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { usePermissions } from '@/hooks/usePermissions';
import {
  CrmPageHead,
  CrmPageStat,
  CrmSection,
  CrmRing,
  CrmStatusPill,
  CrmButton,
  CrmInput,
  CrmTextarea,
  CrmPagination,
  CrmTabs,
  CrmTile,
  CrmItem,
  CrmEmpty,
  CrmNotice,
  CrmPanel,
  CrmSuggestion,
  washStyle,
  inkOf,
  useCrmConfirm,
  type CrmStatusTone,
} from '@/pages/Company/design';
import { InstagramIcon } from '@/components/icons/InstagramIcon';
import {
  BellRing,
  Cake,
  CheckCircle2,
  Clock,
  Eye,
  Layers,
  Lightbulb,
  Loader2,
  PartyPopper,
  Pencil,
  RotateCcw,
  Send,
  Settings as SettingsIcon,
  Sparkles,
  Tag,
  Users,
  Wand2,
  XCircle,
} from 'lucide-react';

interface InstagramPost {
  id: number;
  topic: string | null;
  topic_source: 'auto' | 'manual';
  caption: string | null;
  image_url: string | null;
  status: 'generating' | 'pending_approval' | 'approved' | 'scheduled' | 'publishing' | 'published' | 'rejected' | 'failed';
  scheduled_at: string | null;
  published_at: string | null;
  rejection_reason: string | null;
  error_message: string | null;
  approved_by: { id: number; name: string } | null;
  created_at: string;
}

interface PaginatedPosts {
  data: InstagramPost[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number | null;
  to: number | null;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

type TabKey = 'needs_review' | 'approved_scheduled' | 'history';

interface ActiveAccount {
  username: string | null;
  instagram_business_account_id: string | null;
  logo_url: string | null;
  status: 'connected' | 'disconnected' | 'error';
}

interface IndexProps {
  posts: PaginatedPosts;
  tab: TabKey;
  counts: {
    needs_review: number;
    approved_scheduled: number;
    history: number;
    published: number;
  };
  account: ActiveAccount | null;
  hasConnectedAccount: boolean;
  autoFillEnabled: boolean;
  bufferStatus: { ready: number; target: number };
}

/** Post status → pill tone. */
const POST_TONE: Record<string, CrmStatusTone> = {
  generating: 'neutral',
  pending_approval: 'warn',
  approved: 'good',
  scheduled: 'warn',
  publishing: 'warn',
  published: 'good',
  rejected: 'neutral',
  failed: 'bad',
};

/** … and what to call it, in words a person would use. */
const POST_LABEL: Record<string, string> = {
  generating: 'Drafting',
  pending_approval: 'Needs review',
  approved: 'Publishing',
  scheduled: 'Scheduled',
  publishing: 'Publishing',
  published: 'Published',
  rejected: 'Rejected',
  failed: 'Failed',
};

/** The colour a post's card is washed in, by where it has got to. */
const POST_HUE: Record<InstagramPost['status'], string> = {
  generating: '#7C6FE0',
  pending_approval: '#E8912D',
  approved: '#2F6BE4',
  scheduled: '#2F6BE4',
  publishing: '#2F6BE4',
  published: '#1F9D66',
  rejected: '#6B7488',
  failed: '#E5484D',
};

const TAB_COPY: Record<TabKey, { title: string; description: string; emptyTitle: string; empty: string; hue: string }> = {
  needs_review: {
    title: 'Needs review',
    description: 'Waiting on a decision — edit, schedule, reject, or publish',
    emptyTitle: 'All caught up',
    empty: 'Nothing waiting on you right now. Ask for a topic above, or switch auto top-up on in settings.',
    hue: '#DD2A7B',
  },
  approved_scheduled: {
    title: 'Approved & scheduled',
    description: 'Already decided — on its way out',
    emptyTitle: 'Nothing in the queue',
    empty: 'Nothing approved or scheduled yet — items land here once you approve a draft.',
    hue: '#2F6BE4',
  },
  history: {
    title: 'Published & history',
    description: 'What already happened — published, rejected and failed posts',
    emptyTitle: 'No history yet',
    empty: 'Nothing has been published, rejected or failed yet.',
    hue: '#1F9D66',
  },
};

/** Occasions worth a post of their own — a tap fills the topic box so nobody starts from a blank field. */
const TOPIC_IDEAS = [
  { topic: 'Festival greeting', icon: PartyPopper, hue: '#E0932E' },
  { topic: 'Offer for clinics', icon: Tag, hue: '#1F9D66' },
  { topic: 'Meet the team', icon: Users, hue: '#2F6BE4' },
  { topic: 'Tip for running a clinic', icon: Lightbulb, hue: '#2A9DB0' },
  { topic: 'Customer milestone', icon: Cake, hue: '#C2478C' },
  { topic: 'Feature spotlight', icon: BellRing, hue: '#7C6FE0' },
];

/** What happens to a draft, so nobody wonders whether asking for one publishes it. */
const STEPS = [
  { title: 'We write it', hint: 'Caption and picture are made in the background', icon: Sparkles, hue: '#7C6FE0' },
  { title: 'You decide', hint: 'Edit it, give it a time, or turn it down', icon: Eye, hue: '#E8912D' },
  { title: 'It goes out', hint: 'Nothing publishes without your approval', icon: Send, hue: '#1F9D66' },
];

const INSTAGRAM_GRADIENT = 'linear-gradient(135deg, #F58529 0%, #DD2A7B 52%, #8134AF 100%)';

const formatDateTime = (iso: string) => {
  const d = new Date(iso);

  return Number.isNaN(d.getTime())
    ? iso
    : d.toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
};

export default function InstagramQueue({
  posts,
  tab,
  counts,
  account,
  hasConnectedAccount,
  autoFillEnabled,
  bufferStatus,
}: IndexProps) {
  const [editingId, setEditingId] = useState<number | null>(null);
  const [editCaption, setEditCaption] = useState('');
  const [schedulingId, setSchedulingId] = useState<number | null>(null);
  // Tracks which post's "Publish" request is in flight — router.post() here
  // has no useForm() of its own to carry a .processing flag, so this is
  // what the button's disabled/loading state reads instead.
  const [publishingId, setPublishingId] = useState<number | null>(null);

  const generateForm = useForm({ topic: '' });
  const scheduleForm = useForm({ scheduled_at: '' });
  const rejectForm = useForm({ rejection_reason: '' });
  const [rejectingId, setRejectingId] = useState<number | null>(null);
  const { confirm, dialog: confirmDialog } = useCrmConfirm();
  /* Drafting, editing and publishing are sending on the company's behalf. */
  const mayPublish = usePermissions().hasPermission('send-marketing-campaigns');

  /*
   * Drafting and publishing happen in the background, so a post that is still
   * being written would sit on "Drafting" until somebody refreshed. Poll only
   * while something is actually in flight, and only for what changes.
   */
  const inFlight = posts.data.some((post) => ['generating', 'approved', 'publishing'].includes(post.status));
  const { start: startPolling, stop: stopPolling } = usePoll(
    4000,
    { only: ['posts', 'counts', 'bufferStatus'] },
    { autoStart: false }
  );

  useEffect(() => {
    if (inFlight) {
      startPolling();
    } else {
      stopPolling();
    }

    return () => stopPolling();
  }, [inFlight]);

  const handleGenerate = (e: React.FormEvent) => {
    e.preventDefault();
    generateForm.post('/company/marketing/instagram/generate', {
      onSuccess: () => generateForm.reset(),
    });
  };

  const startEdit = (post: InstagramPost) => {
    setEditingId(post.id);
    setEditCaption(post.caption || '');
  };

  const saveEdit = (id: number) => {
    router.put(`/company/marketing/instagram/${id}`, { caption: editCaption }, {
      onSuccess: () => setEditingId(null),
      preserveScroll: true,
    });
  };

  /* Publishing is outward-facing and cannot be recalled, so it asks first. */
  const handleApproveNow = (id: number) => {
    if (publishingId === id) return;

    confirm({
      title: hasConnectedAccount ? `Publish this post to @${account?.username ?? 'Instagram'} now?` : 'Approve and queue this post?',
      description: hasConnectedAccount
        ? 'It goes live straight away and cannot be recalled from here.'
        : 'No Instagram account is connected, so it will wait and publish as soon as one is.',
      confirmLabel: hasConnectedAccount ? 'Publish now' : 'Approve',
      onConfirm: () => {
        setPublishingId(id);
        router.post(`/company/marketing/instagram/${id}/approve`, {}, {
          preserveScroll: true,
          onFinish: () => setPublishingId(null),
        });
      },
    });
  };

  const handleRetry = (id: number) => {
    router.post(`/company/marketing/instagram/${id}/retry`, {}, { preserveScroll: true });
  };

  const handleSchedule = (id: number) => {
    scheduleForm.post(`/company/marketing/instagram/${id}/approve`, {
      preserveScroll: true,
      onSuccess: () => {
        setSchedulingId(null);
        scheduleForm.reset();
      },
    });
  };

  const handleReject = (id: number) => {
    rejectForm.post(`/company/marketing/instagram/${id}/reject`, {
      preserveScroll: true,
      onSuccess: () => {
        setRejectingId(null);
        rejectForm.reset();
      },
    });
  };

  /*
   * Tabs are a server round-trip, not a client-side filter — each one is its
   * own paginated slice, so history can grow without ever shipping the whole
   * table to the browser. Leaving `page` out of the request is what resets
   * pagination: a fresh tab always starts its own paginator at page 1.
   */
  const setTab = (nextTab: TabKey) => {
    if (nextTab === tab) return;
    router.get(
      '/company/marketing/instagram',
      { tab: nextTab },
      { preserveScroll: true, preserveState: true, replace: true, only: ['posts', 'tab'] }
    );
  };

  const copy = TAB_COPY[tab];
  const slots = Math.min(Math.max(bufferStatus.target, 0), 12);

  return (
    <MarketingShell title="Instagram">
      <CrmPageHead
        eyebrow="Marketing"
        title="Instagram"
        stats={
          <>
            <CrmPageStat
              icon={Sparkles}
              value={counts.needs_review}
              caption="Need your decision"
            />
            <CrmPageStat
              icon={Clock}
              value={counts.approved_scheduled}
              caption="Approved or scheduled"
            />
            <CrmPageStat
              icon={CheckCircle2}
              value={counts.published}
              caption="Published"
            />
          </>
        }
      />

      {/*
        * Which account this page is actually managing, said once. Nothing can
        * reach Instagram until one is connected, but drafts still generate and
        * can be reviewed — they queue — so a missing account is stated here as
        * a fact to fix rather than as a second banner further down.
        */}
      <CrmNotice
        className="crm-rise mb-3.5 shadow-ovs-crmPanel"
        hue={hasConnectedAccount ? '#8134AF' : '#E8912D'}
        leading={
          account?.logo_url ? (
            <img src={account.logo_url} alt="" className="h-14 w-14 shrink-0 rounded-[19px] object-cover" />
          ) : (
            <span
              className="grid h-14 w-14 shrink-0 place-items-center rounded-[19px] text-white shadow-[0_12px_24px_-12px_#DD2A7B]"
              style={{ background: INSTAGRAM_GRADIENT }}
              aria-hidden="true"
            >
              <InstagramIcon className="h-7 w-7" />
            </span>
          )
        }
        title={account?.username ? `@${account.username}` : 'Connect Instagram to publish'}
        badges={
          <CrmStatusPill tone={hasConnectedAccount ? 'good' : 'warn'} className="!bg-white">
            {hasConnectedAccount ? 'Connected' : 'Not connected'}
          </CrmStatusPill>
        }
        actions={
          <CrmButton
            tone={hasConnectedAccount ? undefined : 'primary'}
            icon={SettingsIcon}
            href="/company/marketing/instagram/settings"
          >
            {hasConnectedAccount ? 'Settings' : 'Connect'}
          </CrmButton>
        }
      >
        {hasConnectedAccount
          ? `Business account ${account?.instagram_business_account_id ?? ''}`
          : 'Drafts still generate and you can review them. Approving one queues it, and it publishes as soon as an account is connected.'}
      </CrmNotice>

      <div className="mb-4 grid grid-cols-1 gap-3.5 lg:grid-cols-12">
        <CrmSection
          step={1}
          title="Draft buffer"
          description={autoFillEnabled ? 'Topped up automatically as you approve' : 'Auto top-up is off — drafts only appear when you ask'}
          icon={Layers}
          hue="#7C6FE0"
          className="flex flex-col lg:col-span-4"
          bodyClassName="flex flex-1 flex-col items-center justify-center gap-5"
        >
          <CrmRing
            value={bufferStatus.ready}
            max={Math.max(bufferStatus.target, 1)}
            color="#7C6FE0"
            size={164}
            thickness={12}
            caption={
              <>
                <span className="text-[48px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary">
                  {bufferStatus.ready}
                  <span className="text-[18px] tracking-[-0.01em] text-ovs-crm-text-muted">/{bufferStatus.target}</span>
                </span>
                <span className="mt-1 text-[12px] text-ovs-crm-text-secondary">drafts ready</span>
              </>
            }
          />

          {slots > 0 && (
            <ul className="grid w-full grid-cols-[repeat(auto-fit,minmax(48px,1fr))] gap-2" aria-label="Draft slots">
              {Array.from({ length: slots }, (_, index) => {
                const filled = index < bufferStatus.ready;

                return (
                  <li
                    key={index}
                    title={filled ? 'Draft ready' : 'Empty slot'}
                    className={
                      filled
                        ? 'grid h-12 place-items-center rounded-[16px] text-white'
                        : 'grid h-12 place-items-center rounded-[16px] border border-dashed border-[#C9C2F2] bg-[#F7F5FF] text-[13px] font-semibold text-[#6A5CC4]'
                    }
                    style={filled ? { background: 'linear-gradient(145deg, #8B7CF0, #4F3FC4)' } : undefined}
                  >
                    {filled ? <CheckCircle2 className="h-5 w-5" aria-label="Ready" /> : index + 1}
                  </li>
                );
              })}
            </ul>
          )}

          {!autoFillEnabled && (
            <CrmButton size="sm" href="/company/marketing/instagram/settings">
              Turn on auto top-up
            </CrmButton>
          )}
        </CrmSection>

        {/*
          * The manual topic box. Routine content is the AI's own choice; this
          * is for the occasion posts — a festival, a launch — that need
          * steering, which is why it says so rather than sitting there as an
          * unexplained text field.
          */}
        <CrmSection
          step={2}
          title="Ask for something specific"
          description={mayPublish ? 'For an occasion the AI would not think of on its own — a festival, a launch, an offer.' : 'Drafting and publishing posts needs the campaign sending permission.'}
          icon={Wand2}
          hue="#DD2A7B"
          className="lg:col-span-8"
        >
          <fieldset disabled={! mayPublish} className="contents">
          <CrmPanel hue="#DD2A7B" className="!p-3">
            <form onSubmit={handleGenerate} className="flex flex-wrap items-center gap-2.5">
              <div className="min-w-0 flex-1 basis-[220px]">
                <CrmInput
                  value={generateForm.data.topic}
                  onChange={(e) => generateForm.setData('topic', e.target.value)}
                  placeholder="Diwali greeting for our customers"
                  aria-label="Topic for the post"
                />
              </div>
              <CrmButton
                tone="primary"
                type="submit"
                icon={Sparkles}
                loading={generateForm.processing}
                disabled={!generateForm.data.topic.trim()}
                className="w-full sm:w-auto"
              >
                Draft it
              </CrmButton>
            </form>
          </CrmPanel>

          <p className="mb-2 mt-4 text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">Quick ideas</p>
          <div className="grid grid-cols-2 gap-2 sm:grid-cols-3" aria-label="Topic ideas">
            {TOPIC_IDEAS.map((idea) => (
              <CrmSuggestion
                key={idea.topic}
                icon={idea.icon}
                hue={idea.hue}
                label={idea.topic}
                selected={generateForm.data.topic === idea.topic}
                onClick={() => generateForm.setData('topic', idea.topic)}
              />
            ))}
          </div>
          </fieldset>

          <ol className="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-3">
            {STEPS.map((step, index) => (
              <li key={step.title} className="flex gap-2.5 rounded-[18px] p-3 sm:flex-col" style={washStyle(step.hue, 9)}>
                <CrmTile icon={step.icon} hue={step.hue} size="sm" />
                <div className="min-w-0">
                  <p className="text-[11px] font-bold uppercase tracking-[0.08em]" style={{ color: inkOf(step.hue) }}>
                    Step {index + 1}
                  </p>
                  <p className="text-[13.5px] font-semibold leading-[18px] text-ovs-crm-text-primary">{step.title}</p>
                  <p className="mt-0.5 text-[12px] leading-[16px] text-ovs-crm-text-secondary">{step.hint}</p>
                </div>
              </li>
            ))}
          </ol>
        </CrmSection>
      </div>

      {/* ═══ The content pipeline ══════════════════════════════════════ */}
      <div className="mb-3.5">
        <CrmTabs
          value={tab}
          onChange={setTab}
          tabs={[
            { key: 'needs_review', label: 'Needs review', count: counts.needs_review },
            { key: 'approved_scheduled', label: 'Approved & scheduled', count: counts.approved_scheduled },
            { key: 'history', label: 'Published & history', count: counts.history },
          ]}
        />
      </div>

      <CrmSection step={3} title={copy.title} description={copy.description} icon={InstagramIcon} hue={copy.hue}>
        {posts.data.length === 0 ? (
          <CrmEmpty
            icon={InstagramIcon}
            hue={copy.hue}
            title={copy.emptyTitle}
            description={copy.empty}
            action={
              tab === 'needs_review' && !autoFillEnabled ? (
                <CrmButton size="sm" tone="primary" href="/company/marketing/instagram/settings">
                  Turn on auto top-up
                </CrmButton>
              ) : undefined
            }
          />
        ) : (
          <div className="grid grid-cols-1 gap-3.5 md:grid-cols-2 xl:grid-cols-3">
            {posts.data.map((post) => {
              const editing = editingId === post.id;
              const scheduling = schedulingId === post.id;
              const rejecting = rejectingId === post.id;
              const reviewable = post.status === 'pending_approval';
              const hue = POST_HUE[post.status] ?? '#6B7488';

              return (
                <article
                  key={post.id}
                  className="flex min-w-0 flex-col overflow-hidden rounded-[24px] shadow-ovs-crmCard"
                  style={washStyle(hue, 10)}
                >
                  <div className="relative p-2.5 pb-0">
                    {post.image_url ? (
                      <img
                        src={post.image_url}
                        alt={post.topic ?? 'Generated post image'}
                        className="aspect-square w-full rounded-[18px] object-cover"
                      />
                    ) : (
                      <div
                        className="relative flex aspect-[4/3] w-full flex-col items-center justify-center gap-2 overflow-hidden rounded-[18px] text-white"
                        style={{ background: INSTAGRAM_GRADIENT }}
                      >
                        <span
                          aria-hidden="true"
                          className="absolute inset-0 opacity-40"
                          style={{ backgroundImage: 'radial-gradient(rgba(255,255,255,.7) 1.2px, transparent 1.4px)', backgroundSize: '14px 14px' }}
                        />
                        {post.status === 'generating' ? (
                          <>
                            <Loader2 className="relative h-8 w-8 animate-spin" aria-hidden="true" />
                            <span className="relative text-[13px] font-semibold">Drawing the picture…</span>
                          </>
                        ) : (
                          <InstagramIcon className="relative h-10 w-10" />
                        )}
                      </div>
                    )}
                    <span className="absolute left-5 top-5">
                      <CrmStatusPill tone={POST_TONE[post.status] ?? 'neutral'} className="!bg-white shadow-ovs-crmCard">
                        {POST_LABEL[post.status] ?? post.status}
                      </CrmStatusPill>
                    </span>
                  </div>

                  <div className="flex min-h-0 flex-1 flex-col gap-3 p-4">
                    <p className="break-words text-[11px] font-bold uppercase leading-[15px] tracking-[0.08em]" style={{ color: inkOf(hue) }}>
                      {post.topic ?? 'AI picked the topic'}
                      {post.topic_source === 'auto' ? ' · auto' : ''}
                    </p>

                    {editing ? (
                      <CrmTextarea
                        rows={5}
                        value={editCaption}
                        onChange={(e) => setEditCaption(e.target.value)}
                        aria-label="Caption"
                      />
                    ) : (
                      <p className="line-clamp-5 whitespace-pre-wrap break-words text-[13.5px] leading-[20px] text-ovs-crm-text-primary">
                        {post.caption ?? 'Caption is still being written…'}
                      </p>
                    )}

                    {/* Monitoring tab: when this goes out and who signed off — no actions to take, just status. */}
                    {tab === 'approved_scheduled' && (
                      <CrmItem
                        className="!bg-none !p-2.5 ring-1 ring-ovs-crm-border/60"
                        hue={hue}
                        icon={Clock}
                        title={
                          post.status === 'scheduled' && post.scheduled_at
                            ? `Scheduled for ${formatDateTime(post.scheduled_at)}`
                            : post.status === 'publishing'
                              ? 'Publishing now…'
                              : 'Approved — publishing shortly'
                        }
                        meta={post.approved_by ? `Approved by ${post.approved_by.name}` : undefined}
                      />
                    )}

                    {/* History tab: the record — when it went out, or why it didn't. */}
                    {tab === 'history' && post.status === 'published' && post.published_at && (
                      <CrmItem
                        className="!bg-none !p-2.5 ring-1 ring-ovs-crm-border/60"
                        hue={hue}
                        icon={CheckCircle2}
                        title={`Published ${formatDateTime(post.published_at)}`}
                        meta={post.approved_by ? `Approved by ${post.approved_by.name}` : undefined}
                      />
                    )}

                    {post.rejection_reason && (
                      <p className="rounded-[14px] bg-white px-3 py-2.5 text-[12.5px] leading-[18px] text-ovs-crm-text-primary ring-1 ring-ovs-crm-border/60">
                        Rejected: {post.rejection_reason}
                      </p>
                    )}

                    {post.error_message && (
                      <p className="break-words rounded-[14px] bg-ovs-crm-danger-soft px-3 py-2.5 text-[12.5px] leading-[18px] text-ovs-crm-danger-text">
                        {post.error_message}
                      </p>
                    )}

                    {scheduling && (
                      <CrmPanel hue="#2F6BE4" title="When should it go out?" className="!p-3">
                        <div className="flex flex-wrap items-center gap-2">
                          <CrmInput
                            type="datetime-local"
                            min={new Date(Date.now() + 10 * 60 * 1000 - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16)}
                            value={scheduleForm.data.scheduled_at}
                            onChange={(e) => scheduleForm.setData('scheduled_at', e.target.value)}
                            aria-label="When to publish"
                            className="min-w-0 flex-1 basis-[180px]"
                          />
                          <CrmButton
                            size="sm"
                            tone="primary"
                            onClick={() => handleSchedule(post.id)}
                            loading={scheduleForm.processing}
                            disabled={!scheduleForm.data.scheduled_at || scheduleForm.processing}
                          >
                            Set
                          </CrmButton>
                        </div>
                      </CrmPanel>
                    )}

                    {rejecting && (
                      <CrmPanel hue="#E5484D" title="Why not this one?" className="!p-3">
                        <div className="flex flex-wrap items-center gap-2">
                          <CrmInput
                            value={rejectForm.data.rejection_reason}
                            onChange={(e) => rejectForm.setData('rejection_reason', e.target.value)}
                            placeholder="Why not?"
                            aria-label="Reason for rejecting"
                            className="min-w-0 flex-1 basis-[180px]"
                          />
                          <CrmButton
                            size="sm"
                            tone="danger"
                            onClick={() => handleReject(post.id)}
                            disabled={!rejectForm.data.rejection_reason.trim()}
                          >
                            Reject
                          </CrmButton>
                        </div>
                      </CrmPanel>
                    )}

                    {post.status === 'failed' && mayPublish && (
                      <div className="mt-auto pt-1">
                        <CrmButton tone="primary" icon={RotateCcw} onClick={() => handleRetry(post.id)} className="w-full">
                          Try again
                        </CrmButton>
                      </div>
                    )}

                    {reviewable && mayPublish && (
                      <div className="mt-auto flex flex-wrap items-center gap-1.5 pt-1">
                        {editing ? (
                          <>
                            <CrmButton size="sm" onClick={() => setEditingId(null)}>
                              Cancel
                            </CrmButton>
                            <CrmButton size="sm" tone="primary" onClick={() => saveEdit(post.id)}>
                              Save caption
                            </CrmButton>
                          </>
                        ) : (
                          <>
                            <CrmButton
                              tone="primary"
                              icon={CheckCircle2}
                              onClick={() => handleApproveNow(post.id)}
                              loading={publishingId === post.id}
                              disabled={publishingId === post.id}
                              className="w-full"
                            >
                              Publish
                            </CrmButton>
                            <CrmButton size="sm" icon={Pencil} onClick={() => startEdit(post)} className="flex-1">
                              Edit
                            </CrmButton>
                            <CrmButton
                              size="sm"
                              icon={Clock}
                              onClick={() => setSchedulingId(scheduling ? null : post.id)}
                              className="flex-1"
                            >
                              Schedule
                            </CrmButton>
                            <CrmButton
                              size="sm"
                              icon={XCircle}
                              onClick={() => setRejectingId(rejecting ? null : post.id)}
                              className="flex-1"
                            >
                              Reject
                            </CrmButton>
                          </>
                        )}
                      </div>
                    )}
                  </div>
                </article>
              );
            })}
          </div>
        )}

        <CrmPagination
          links={posts.links}
          from={posts.from}
          to={posts.to}
          total={posts.total}
          className="mt-4"
        />
      </CrmSection>

      {confirmDialog}
    </MarketingShell>
  );
}
