import {
  CrmShell,
  CrmDisclosure,
  CrmPageHead,
  humanize,
  CrmPageStat,
  CrmTabs,
  CrmButton,
  CrmSelect,
  CrmModal,
  CrmFormField,
  CrmInput,
  CrmTextarea,
  CrmTable,
  CrmBadge as CrmBadgeCanonical,
  type CrmColumn,
} from './components';
import { CrmAvatar, CrmEmpty, CrmItem, CrmStatusPill, CrmHairlineBar } from '@/pages/Company/design';
import React, { useState, useMemo } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { MyWorkUnclaimed, type UnclaimedLead } from './components/MyWorkUnclaimed';
import { TodaysFocusCard } from './components/TodaysFocusCard';
import { MyTasksCard, UpcomingCard, type RailTask, type RailUpcoming } from './components/MyWorkRail';
import { TaskModal, type Task as EditableTask } from './components/TaskModal';
import {
  Calendar,
  Clock,
  Phone,
  MessageSquare,
  AlertTriangle,
  CheckCircle2,
  ExternalLink,
  Plus,
  Search,
  Filter,
  FileText,
  Video,
  Layers,
  ArrowRight,
  TrendingUp,
  RefreshCw,
  UserCheck,
  ChevronRight,
  Target,
  Users,
  Check,
  X,
  ShieldAlert,
} from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * A ten-digit Indian mobile number into a `wa.me` address.
 *
 * Mirrors `DealPageService::outreach()`'s `wa_number` composition: strip
 * everything but digits, prefix `91` for a bare ten-digit number, and pass an
 * already-longer number through as-is. Anything shorter is left null rather
 * than guessed at.
 */
function waNumber(phone?: string | null): string | null {
  if (!phone) return null;
  const digits = phone.replace(/\D/g, '');
  if (digits.length === 10) return `91${digits}`;
  if (digits.length >= 11) return digits;
  return null;
}

interface FollowUpItem {
  id: number;
  lead_id: number;
  company_name: string;
  contact_name: string;
  city?: string | null;
  phone?: string;
  stage: string;
  stage_key: string;
  priority: string;
  due_date: string;
  time_ago: string;
  notes?: string;
}

interface DemoItem {
  id: number;
  lead_id: number;
  company_name: string;
  contact_name: string;
  phone?: string;
  presenter?: string | null;
  scheduled_at: string;
  is_today: boolean;
  demo_mode: string;
  meeting_platform: string | null;
  meeting_platform_label: string | null;
  /** In person. Drives which of the two demo tabs this lands in. */
  is_field_visit: boolean;
  meeting_link?: string;
  meeting_id?: string | null;
  passcode?: string | null;
  location?: string | null;
  confirmation_status: string;
  notes?: string;
}

interface TrialTelemetry {
  patients: number;
  prescriptions: number;
  invoices: number;
  appointments: number;
  users_total: number;
  logins_7d: number;
}

interface TrialItem {
  id: number;
  lead_id: number;
  company_name: string;
  contact_name: string;
  phone?: string;
  plan: string;
  start_date: string;
  end_date: string;
  days_remaining: number;
  is_ending_soon: boolean;
  hours_remaining?: number | null;
  is_expiring_48h?: boolean;
  usage_percent: number;
  telemetry?: TrialTelemetry | null;
  next_action?: string;
}

interface PendingApprovalItem {
  id: number;
  type: 'trial_extension' | 'quotation_discount';
  lead_id: number;
  company_name: string;
  contact_name: string;
  city?: string | null;
  requested_by: string;
  time_ago: string;
  /** trial_extension only */
  trial_id?: number;
  additional_days?: number;
  reason?: string;
  /** quotation_discount only */
  quotation_id?: number;
  quotation_number?: string;
  discount?: number;
  discount_percent?: number;
}

interface QuotationItem {
  id: number;
  lead_id: number;
  company_name: string;
  contact_name: string;
  quotation_number: string;
  version: number;
  grand_total: number;
  status: string;
  valid_until?: string;
  is_expiring_soon: boolean;
}

interface NeedsActionItem {
  id: number;
  company_name: string;
  contact_name: string;
  phone?: string;
  stage: string;
  stage_key: string;
  priority: string;
  last_contact: string;
  expected_mrr: number;
}

interface WinbackItem {
  id: number;
  company_name: string;
  contact_name: string;
  phone?: string;
  loss_reason: string;
  last_contact: string;
  scheduled_winback: string;
}

interface AssignedLeadItem {
  id: number;
  company_name: string;
  contact_name: string;
  email?: string;
  phone?: string;
  stage: string;
  stage_key: string;
  priority: string;
  expected_mrr: number;
  health_score: number;
  next_followup_at?: string;
  last_contact: string;
}

interface WorkloadCounts {
  overdue_followups: number;
  due_today_followups: number;
  upcoming_followups: number;
  demos: number;
  active_trials: number;
  quotations: number;
  needs_next_action: number;
  winbacks: number;
  total_assigned_leads: number;
}

interface MyWorkspaceProps {
  /** Leads in the organization that nobody owns — the work when none is yours. */
  unclaimed?: { count: number; items: UnclaimedLead[] };
  /** Who is looking, so a lead can be claimed without a round trip to pick a name. */
  currentUserId?: number | null;
  workload: {
    counts: WorkloadCounts;
    followups: {
      overdue: FollowUpItem[];
      due_today: FollowUpItem[];
      upcoming: FollowUpItem[];
    };
    demos: DemoItem[];
    trials: TrialItem[];
    quotations: QuotationItem[];
    needs_next_action: NeedsActionItem[];
    winbacks: WinbackItem[];
    assigned_leads: AssignedLeadItem[];
  };
  filters?: {
    search?: string;
    stage?: string;
  };
  todays_focus?: TodaysFocus;
  tasks?: TaskItem[];
  /** Open tasks belonging to somebody else — only ever populated for an admin. */
  other_tasks?: Array<{
    id: number;
    title: string;
    type: string;
    due_label: string;
    is_overdue: boolean;
    owner?: string | null;
  }>;
  upcoming?: UpcomingItem[];
  recent_activity?: RecentActivityItem[];
  /**
   * The one queue on this page that is not assigned-to-me-only: whoever can
   * approve a trial extension sees every pending request their tenant holds,
   * because a manager cannot act on their team's asks by only ever seeing
   * their own leads.
   */
  pending_approvals?: { items: PendingApprovalItem[]; count: number };
  /** Whether the acting user holds `crm.trials.approve-extension`. */
  can_approve_extensions?: boolean;
}

interface FocusItem {
  kind: string;
  rank: number;
  reason: string;
  title: string;
  detail: string;
  lead_id: number | null;
}

interface TodaysFocus {
  items: FocusItem[];
  total: number;
  is_clear: boolean;
}

interface TaskItem {
  id: number;
  title: string;
  description: string | null;
  type: string;
  priority: string;
  due_at: string | null;
  due_label: string;
  is_overdue: boolean;
  is_due_today: boolean;
  lead_id: number | null;
}

interface UpcomingItem {
  kind: string;
  title: string;
  occurs_at: string | null;
  date_label: string;
  time_label: string;
  is_today: boolean;
  lead_id: number | null;
}

interface RecentActivityItem {
  id: number;
  lead_id: number;
  type: string;
  description: string;
  time: string;
}

const UPCOMING_LABEL: Record<string, string> = {
  demo: 'Demo',
  followup: 'Follow-up',
  task: 'Task',
  trial_deadline: 'Trial ends',
  quotation_expiry: 'Quotation expires',
};

/*
 * Three tabs lead, and they are the three halves of a rep's day that need
 * different things of them: a call to join, a phone to pick up, a car to get
 * into. `demos` used to hold the first and the third together, which meant a
 * rep scanning for "what am I driving to" read past four Meet links to find it.
 *
 * The remaining four are unchanged and still follow, because each is a real
 * queue somebody works — they are just not what you open this page for.
 */
type TabKey =
  | 'approvals'
  | 'demos'
  | 'followups'
  | 'field_visits'
  | 'trials'
  | 'quotations'
  | 'needs_action'
  | 'winbacks'
  | 'leads';

export default function MyWorkspace({
  unclaimed,
  currentUserId = null,
  workload,
  filters = {},
  todays_focus,
  tasks = [],
  other_tasks = [],
  upcoming = [],
  recent_activity = [],
  pending_approvals = { items: [], count: 0 },
  can_approve_extensions = false,
}: MyWorkspaceProps) {
  /*
   * Upcoming and My tasks were listing the same rows.
   *
   * Every open task appeared in the upcoming feed by date and again, in full,
   * in the tasks card right beneath it — the same title twice, labelled "Task"
   * in one and "Follow Up" in the other. Tasks have their own card now, so the
   * feed carries the things that have no other home.
   */
  const upcomingWithoutTasks = upcoming.filter((item) => item.kind !== 'task' && item.kind !== 'followup');

  const [taskModalOpen, setTaskModalOpen] = useState(false);
  const [taskType, setTaskType] = useState('all');
  const [taskPriority, setTaskPriority] = useState('all');
  const [editingTask, setEditingTask] = useState<EditableTask | null>(null);
  const [searchQuery, setSearchQuery] = useState(filters.search || '');
  const [selectedStage, setSelectedStage] = useState(filters.stage || 'all');

  /* Approving is one click; rejecting asks why, same as Deal 360's own extend hero does. */
  const [rejectingApproval, setRejectingApproval] = useState<PendingApprovalItem | null>(null);
  /*
   * Both endpoints validate a required reason under a different name
   * (`rejection_reason` for a trial extension, `reason` for a quotation
   * discount) — one textarea sets both keys so the reject button does not
   * need to know which one the server is about to read.
   */
  const rejectForm = useForm({ reason: '', rejection_reason: '' });

  const approveApproval = (item: PendingApprovalItem) => {
    const url = item.type === 'quotation_discount'
      ? `/company/crm/quotations/${item.quotation_id}/approve`
      : `/company/crm/trials/${item.trial_id}/extension-requests/${item.id}/approve`;
    router.post(url, {}, { preserveScroll: true });
  };

  /* All-optional on the server, so a bare post is enough to close the loop out. */
  const markFollowupDone = (leadId: number) => {
    router.post(`/company/crm/leads/${leadId}/followup/complete`, {}, { preserveScroll: true });
  };

  const [reschedulingDemo, setReschedulingDemo] = useState<DemoItem | null>(null);
  const rescheduleForm = useForm({ scheduled_at: '', notes: '' });

  const counts = workload?.counts || {
    overdue_followups: 0,
    due_today_followups: 0,
    upcoming_followups: 0,
    demos: 0,
    active_trials: 0,
    quotations: 0,
    needs_next_action: 0,
    winbacks: 0,
    total_assigned_leads: 0,
  };

  const totalUrgentFollowups = counts.overdue_followups + counts.due_today_followups;

  /*
   * "Nothing of my own today" — not "no leads at all". Someone can own a
   * hundred deals and still have an empty day, and it is the day this page is
   * about.
   */
  /*
   * Only the queues that have something in them.
   *
   * All seven rendered unconditionally, so a rep with a clear day was shown
   * "Follow-ups 0 · Demos 0 · Trials 0 · Quotations 0 · Needs an action 0 ·
   * Win-backs 0 · My leads 0" — seven controls that could each only open an
   * empty list. A tab that cannot show anything is not information, it is a
   * dead end with a number on it.
   */
  /*
   * Split by how the rep gets there, not by record type.
   *
   * A Meet link and a clinic address are answers to different questions asked
   * at different times of day, and they were the same list.
   */
  const remoteDemos = (workload?.demos ?? []).filter((d) => !d.is_field_visit);
  const fieldVisits = (workload?.demos ?? []).filter((d) => d.is_field_visit);
  const demosToday = (workload?.demos ?? []).filter((d) => d.is_today).length;
  const expiringTrials48h = (workload?.trials ?? []).filter((t) => t.is_expiring_48h).length;

  const visibleTabs = (
    [
      /*
       * Leads even when empty, for anyone who can act on it — an approver
       * checks this queue the way they check email, not only when it has
       * something in it.
       */
      { key: 'approvals' as const, label: 'Approvals', count: pending_approvals.items.length, alwaysVisible: can_approve_extensions },
      { key: 'demos' as const, label: "Today's demos", count: remoteDemos.length },
      { key: 'followups' as const, label: 'Calls & follow-ups', count: totalUrgentFollowups },
      { key: 'field_visits' as const, label: 'Field visits', count: fieldVisits.length },
      { key: 'trials' as const, label: 'Trials', count: counts.active_trials },
      { key: 'quotations' as const, label: 'Quotations', count: counts.quotations },
      { key: 'needs_action' as const, label: 'Needs an action', count: counts.needs_next_action },
      { key: 'winbacks' as const, label: 'Win-backs', count: counts.winbacks },
      { key: 'leads' as const, label: 'My leads', count: counts.total_assigned_leads },
    ]
  ).filter((tab) => tab.count > 0 || tab.alwaysVisible);

  const [activeTab, setActiveTab] = useState<TabKey>(visibleTabs[0]?.key ?? 'followups');

  const hasNothingAssigned =
    (todays_focus?.total ?? 0) === 0 && tasks.length === 0 && counts.total_assigned_leads === 0;

  /* The task list after the kind/priority filters the Tasks page used to own. */
  const visibleTasks = useMemo(
    () =>
      tasks.filter(
        (task) =>
          (taskType === 'all' || task.type === taskType) &&
          (taskPriority === 'all' || task.priority === taskPriority)
      ),
    [tasks, taskType, taskPriority]
  );



  /**
   * Open a row.
   *
   * This used to fill a right-hand context sheet with a summary of the lead,
   * whose own primary action was "open the full page" — so the sheet was a
   * detour on the way to somewhere the reader was already going. It now goes
   * straight there, which also gives the destination a real URL.
   */
  const openLead = (lead: { id: number }) => {
    router.visit(`/company/crm/leads/${lead.id}`);
  };

  // Filter assigned leads locally for instant search
  const filteredAssignedLeads = (workload?.assigned_leads || []).filter((lead) => {
    const matchesSearch =
      !searchQuery ||
      lead.company_name.toLowerCase().includes(searchQuery.toLowerCase()) ||
      lead.contact_name.toLowerCase().includes(searchQuery.toLowerCase()) ||
      (lead.phone && lead.phone.includes(searchQuery));
    const matchesStage = selectedStage === 'all' || lead.stage_key === selectedStage;
    return matchesSearch && matchesStage;
  });

  /*
   * Figures earn their place by being non-zero.
   *
   * On a clear morning this row read "0 / 0 / 0" across the most prominent
   * line on the screen, repeating what the empty sections below already said.
   */
  const headStats = [
    /*
     * The cockpit's own four counters, always on — including at zero —
     * because "how many calls are due" is what this row exists to answer,
     * not a figure that only shows up on a busy day. Approvals is the one
     * exception: it stays off this row entirely for anyone without approval
     * authority, the same way "Leads assigned to you" stays off for someone
     * with none — a count nobody here can act on is not information.
     */
    <CrmPageStat
      key="calls-due"
      icon={Phone}
      hue="#2F6BE4"
      value={totalUrgentFollowups}
      chip={counts.overdue_followups > 0 ? `${counts.overdue_followups} overdue` : undefined}
      chipHue="#EF5B39"
      caption="Calls due today"
    />,
    <CrmPageStat key="demos-today" icon={Video} hue="#7C6FE0" value={demosToday} caption="Demos today" />,
    <CrmPageStat
      key="expiring-trials"
      icon={AlertTriangle}
      hue="#E0B21E"
      value={expiringTrials48h}
      chipHue={expiringTrials48h > 0 ? '#EF5B39' : undefined}
      caption="Trials expiring in 48h"
    />,
    can_approve_extensions && (
      <CrmPageStat key="approvals-pending" icon={ShieldAlert} hue="#EF5B39" value={pending_approvals.count} caption="Approvals pending" />
    ),
    counts.total_assigned_leads > 0 && (
      <CrmPageStat key="leads" icon={Users} hue="#F59245" value={counts.total_assigned_leads} caption="Leads assigned to you" />
    ),
    tasks.length > 0 && (
      <CrmPageStat key="tasks" icon={CheckCircle2} hue="#2FA96B" value={tasks.length} caption="Open tasks" />
    ),
  ].filter(Boolean);

  return (
    <CrmShell title="My work">
      <CrmPageHead
        eyebrow="CRM"
        title="My work"
        stats={headStats.length > 0 ? <>{headStats}</> : undefined}
        // Deals directly, not through the /company/crm/leads redirect.
        actions={
          <CrmButton icon={Users} href="/company/crm/deals">
            All deals
          </CrmButton>
        }
      />


      <div className="space-y-6 pb-12">
        {/*
          * Unclaimed leads open the page only when there is nothing of your own
          * to do.
          *
          * Putting them first unconditionally was wrong: a page called "My work"
          * that greets you with other people's unowned leads is not your work,
          * and it pushed the thing you actually came for below the fold. When
          * you do have a day's work, this belongs after it — still visible,
          * because an unowned lead going cold is worth knowing about, just not
          * ahead of your own.
          */}
        {unclaimed && hasNothingAssigned && (
          <MyWorkUnclaimed unclaimed={unclaimed} currentUserId={currentUserId ?? null} />
        )}

        <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-12">
          <div className="space-y-6 xl:col-span-8">
          {/* TODAY'S FOCUS — the single prioritised queue for the day */}
          {todays_focus && (
            <TodaysFocusCard items={todays_focus.items} total={todays_focus.total} isClear={todays_focus.is_clear} />
          )}


          <div className={cn('space-y-6', visibleTabs.length === 0 && 'hidden')}>
          {/*
            * The strip disappears entirely when every queue is empty, rather than
            * rendering a row of controls that can only open nothing.
            */}
          {visibleTabs.length > 0 && (
            <CrmTabs value={activeTab} onChange={(key) => setActiveTab(key)} tabs={visibleTabs} />
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 0: PENDING MANAGEMENT APPROVALS */}
          {/* ------------------------------------------------------------- */}
          {visibleTabs.length > 0 && activeTab === 'approvals' && (
            <ApprovalsTab
              items={pending_approvals.items}
              onApprove={approveApproval}
              onReject={(item) => setRejectingApproval(item)}
            />
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 1: FOLLOW-UPS & OVERDUE QUEUE */}
          {/* ------------------------------------------------------------- */}
          {visibleTabs.length > 0 && activeTab === 'followups' && (
            <div className="space-y-6">
              {/* OVERDUE FOLLOW-UPS */}
              <WorkGroup
                title="Overdue follow-ups"
                count={workload.followups.overdue.length}
                aside={workload.followups.overdue.length > 0 ? <CrmStatusPill tone="bad">Contact now</CrmStatusPill> : undefined}
              >
                {workload.followups.overdue.length === 0 ? (
                  <CrmEmpty compact icon={CheckCircle2} hue="#1F9D66" title="No overdue follow-ups" description="Great job! Everything is on time." />
                ) : (
                  <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                    {workload.followups.overdue.map((item) => (
                      <FollowUpCard key={item.id} item={item} hue="#E5484D" when={item.time_ago} onInspect={() => openLead(item)} onDone={() => markFollowupDone(item.lead_id)} />
                    ))}
                  </ul>
                )}
              </WorkGroup>

              {/* DUE TODAY FOLLOW-UPS */}
              <WorkGroup title="Due today" count={workload.followups.due_today.length}>
                {workload.followups.due_today.length === 0 ? (
                  <CrmEmpty compact icon={Clock} hue="#E8912D" title="Nothing more today" description="No more follow-ups scheduled for today." />
                ) : (
                  <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                    {workload.followups.due_today.map((item) => (
                      <FollowUpCard key={item.id} item={item} hue="#E8912D" when="Today" onInspect={() => openLead(item)} onDone={() => markFollowupDone(item.lead_id)} />
                    ))}
                  </ul>
                )}
              </WorkGroup>

              {/* UPCOMING FOLLOW-UPS */}
              {workload.followups.upcoming.length > 0 && (
                <WorkGroup title="Upcoming, next 7 days" count={workload.followups.upcoming.length}>
                  <ul className="grid grid-cols-1 gap-2.5 md:grid-cols-2">
                    {workload.followups.upcoming.map((item) => (
                      <CrmItem
                        key={item.id}
                        as="li"
                        compact
                        hue="#2F6BE4"
                        leading={<CrmAvatar name={item.company_name} size="md" />}
                        kicker={item.due_date}
                        title={item.company_name}
                        meta={`${item.contact_name} · ${item.stage}`}
                        onClick={() => openLead(item)}
                      />
                    ))}
                  </ul>
                </WorkGroup>
              )}
            </div>
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 2: DEMOS */}
          {/* ------------------------------------------------------------- */}
          {visibleTabs.length > 0 && activeTab === 'demos' && (
            <DemoTab
              demos={remoteDemos}
              heading="Today's demos"
              emptyTitle="No online demos scheduled for you."
              emptyHint="A demo is scheduled from the deal it belongs to."
              onReschedule={setReschedulingDemo}
            />
          )}

          {visibleTabs.length > 0 && activeTab === 'field_visits' && (
            <DemoTab
              demos={fieldVisits}
              heading="Field visits"
              emptyTitle="No clinic visits scheduled for you."
              emptyHint="Book one from a deal and choose &lsquo;In person&rsquo;."
              onReschedule={setReschedulingDemo}
            />
          )}
          {/* ------------------------------------------------------------- */}
          {/* TAB 3: ACTIVE TRIALS */}
          {/* ------------------------------------------------------------- */}
          {visibleTabs.length > 0 && activeTab === 'trials' && (
            <WorkGroup title="My active trials" count={workload.trials.length}>
              {workload.trials.length === 0 ? (
                <CrmEmpty icon={Layers} title="No active trials" description="No active trials assigned to you currently." />
              ) : (
                <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                  {workload.trials.map((trial) => {
                    const hue = trial.is_expiring_48h ? '#E5484D' : trial.is_ending_soon ? '#E8912D' : '#1F9D66';

                    return (
                      <CrmItem
                        key={trial.id}
                        as="li"
                        hue={hue}
                        leading={<CrmAvatar name={trial.company_name} size="lg" />}
                        kicker={`Ends ${trial.end_date}`}
                        title={<button type="button" onClick={() => openLead(trial)} className="text-left hover:underline">{trial.company_name}</button>}
                        meta={`${trial.contact_name}${trial.phone ? ` · ${trial.phone}` : ''}`}
                        value={trial.is_expiring_48h ? `${trial.hours_remaining}h` : trial.days_remaining}
                        valueHint={trial.is_expiring_48h ? 'left' : 'days left'}
                        actions={
                          <>
                            <CrmButton size="sm" href={`/company/crm/leads/${trial.lead_id}`}>View trial</CrmButton>
                            <CrmButton size="sm" tone="primary" href={`/company/crm/leads/${trial.lead_id}`}>Extend request</CrmButton>
                          </>
                        }
                      >
                        <div className="mt-3">
                          <div className="mb-1 flex justify-between text-[11.5px] font-semibold text-ovs-crm-text-secondary">
                            <span>Usage</span>
                            <span>{trial.usage_percent}%</span>
                          </div>
                          <CrmHairlineBar className="!bg-white" value={trial.usage_percent} max={100} color={hue} />
                        </div>

                        {trial.telemetry && (
                          <dl className="mt-2.5 grid grid-cols-3 gap-2 text-center">
                            {[
                              { label: 'Patients', value: trial.telemetry.patients },
                              { label: 'Rx', value: trial.telemetry.prescriptions },
                              { label: 'Invoices', value: trial.telemetry.invoices },
                            ].map((figure) => (
                              <div key={figure.label} className="rounded-[14px] bg-white px-1 py-2">
                                <dd className="text-[22px] font-light leading-none tracking-[-0.03em] tabular-nums text-ovs-crm-text-primary">{figure.value}</dd>
                                <dt className="mt-1 text-[11px] text-ovs-crm-text-secondary">{figure.label}</dt>
                              </div>
                            ))}
                          </dl>
                        )}

                        <p className="mt-2.5 rounded-[14px] bg-white px-3 py-2 text-[12px] leading-[17px] text-ovs-crm-text-secondary">
                          <strong className="font-semibold text-ovs-crm-text-primary">Next:</strong> {trial.next_action}
                        </p>
                      </CrmItem>
                    );
                  })}
                </ul>
              )}
            </WorkGroup>
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 4: QUOTATIONS */}
          {/* ------------------------------------------------------------- */}
          {visibleTabs.length > 0 && activeTab === 'quotations' && (
            /*
              * No "new quotation" button here: a quotation is raised against a
              * deal, and every line below opens the deal where that happens.
              */
            <WorkGroup title="My quotations" count={workload.quotations.length}>
              {workload.quotations.length === 0 ? (
                <CrmEmpty icon={FileText} hue="#7C6FE0" title="No quotations" description="No quotations currently in progress." />
              ) : (
                <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                  {workload.quotations.map((quote) => {
                    const hue = quote.status === 'approved' ? '#1F9D66' : quote.is_expiring_soon ? '#E5484D' : '#7C6FE0';

                    return (
                      <CrmItem
                        key={quote.id}
                        as="li"
                        icon={FileText}
                        hue={hue}
                        kicker={`${quote.quotation_number} · v${quote.version}`}
                        title={<button type="button" onClick={() => openLead(quote)} className="text-left hover:underline">{quote.company_name}</button>}
                        meta={quote.valid_until ? `Valid until ${quote.valid_until}` : undefined}
                        value={`₹${quote.grand_total.toLocaleString('en-IN')}`}
                        badges={<CrmStatusPill tone={quote.status === 'approved' ? 'good' : quote.is_expiring_soon ? 'bad' : 'info'} className="!bg-white capitalize">{quote.status}</CrmStatusPill>}
                        href={`/company/crm/leads/${quote.lead_id}`}
                        openLabel={`Open the deal for ${quote.company_name}`}
                      />
                    );
                  })}
                </ul>
              )}
            </WorkGroup>
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 5: NEEDS NEXT ACTION */}
          {/* ------------------------------------------------------------- */}
          {visibleTabs.length > 0 && activeTab === 'needs_action' && (
            <WorkGroup
              title="Leads without a next action"
              count={workload.needs_next_action.length}
              description="These assigned leads have no follow-up date. Set one so they keep moving."
            >
              {workload.needs_next_action.length === 0 ? (
                <CrmEmpty icon={CheckCircle2} hue="#1F9D66" title="All scheduled" description="Every active assigned lead has a next action." />
              ) : (
                <ul className="space-y-2.5">
                  {workload.needs_next_action.map((lead) => (
                    <CrmItem
                      key={lead.id}
                      as="li"
                      hue="#E8912D"
                      leading={<CrmAvatar name={lead.company_name} size="lg" />}
                      kicker={`Last contact: ${lead.last_contact}`}
                      title={<button type="button" onClick={() => openLead(lead)} className="text-left hover:underline">{lead.company_name}</button>}
                      meta={`${lead.contact_name}${lead.phone ? ` · ${lead.phone}` : ''}`}
                      badges={
                        <>
                          <CrmStatusPill tone="neutral" className="!bg-white capitalize">{lead.stage}</CrmStatusPill>
                          <CrmButton size="sm" tone="primary" icon={Calendar} className="ml-auto" href={`/company/crm/leads/${lead.id}`}>
                            Schedule follow-up
                          </CrmButton>
                        </>
                      }
                    />
                  ))}
                </ul>
              )}
            </WorkGroup>
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 6: WIN-BACKS */}
          {/* ------------------------------------------------------------- */}
          {visibleTabs.length > 0 && activeTab === 'winbacks' && (
            <WorkGroup title="Win-backs" count={workload.winbacks.length}>
              {workload.winbacks.length === 0 ? (
                <CrmEmpty icon={RefreshCw} title="Nothing to win back" description="No lost leads currently assigned for win-back." />
              ) : (
                <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                  {workload.winbacks.map((item) => (
                    <CrmItem
                      key={item.id}
                      as="li"
                      hue="#C2478C"
                      leading={<CrmAvatar name={item.company_name} size="lg" />}
                      kicker={`Win back on ${item.scheduled_winback}`}
                      title={<button type="button" onClick={() => openLead(item)} className="text-left hover:underline">{item.company_name}</button>}
                      meta={`${item.contact_name}${item.phone ? ` · ${item.phone}` : ''}`}
                      actions={<CrmButton size="sm" tone="primary" icon={RefreshCw} href={`/company/crm/leads/${item.id}`}>Re-engage</CrmButton>}
                    >
                      <p className="mt-2.5 rounded-[14px] bg-white px-3 py-2 text-[12px] leading-[17px] text-ovs-crm-text-secondary">
                        <strong className="font-semibold text-ovs-crm-text-primary">Lost because:</strong> {item.loss_reason}
                      </p>
                    </CrmItem>
                  ))}
                </ul>
              )}
            </WorkGroup>
          )}

          {/* ------------------------------------------------------------- */}
          {/* TAB 7: ALL ASSIGNED LEADS */}
          {/* ------------------------------------------------------------- */}
          {visibleTabs.length > 0 && activeTab === 'leads' && (
            <div className="space-y-4">
              {/* Search & Stage Filter Bar */}
              <div className="crm-soft flex flex-col gap-2.5 rounded-[22px] p-3 sm:flex-row sm:items-center">
                <label className="relative block min-w-0 flex-1">
                  <span className="sr-only">Search my leads</span>
                  <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ovs-crm-text-muted" aria-hidden="true" />
                  <CrmInput
                    type="search"
                    placeholder="Search my leads by name, contact, phone..."
                    value={searchQuery}
                    onChange={(e) => setSearchQuery(e.target.value)}
                    className="w-full !rounded-full pl-10"
                  />
                </label>

                <CrmSelect aria-label="Stage" value={selectedStage} onChange={(e) => setSelectedStage(e.target.value)} className="w-full sm:w-52">
                  <option value="all">All Stages</option>
                  <option value="lead">New Lead</option>
                  <option value="qualified">Qualified</option>
                  <option value="demo_scheduled">Demo Scheduled</option>
                  <option value="demo_completed">Demo Done</option>
                  <option value="quotation">Quotation Sent</option>
                  <option value="trial">Active Trial</option>
                </CrmSelect>
              </div>

              {filteredAssignedLeads.length === 0 ? (
                <CrmEmpty icon={UserCheck} title="No match" description="No leads match your filter criteria." />
              ) : (
                <ul className="space-y-2.5">
                  {filteredAssignedLeads.map((lead) => {
                    const hue = lead.health_score >= 80 ? '#1F9D66' : lead.health_score >= 50 ? '#E8912D' : '#E5484D';

                    return (
                      <CrmItem
                        key={lead.id}
                        as="li"
                        hue={hue}
                        leading={<CrmAvatar name={lead.company_name} size="lg" />}
                        kicker={lead.next_followup_at ? `Next: ${lead.next_followup_at}` : 'Unscheduled'}
                        title={lead.company_name}
                        href={`/company/crm/leads/${lead.id}`}
                        meta={`${lead.contact_name}${lead.phone ? ` · ${lead.phone}` : ''}`}
                        value={lead.health_score}
                        valueHint="health"
                        badges={
                          <>
                            <CrmStatusPill tone="neutral" className="!bg-white capitalize">{lead.stage}</CrmStatusPill>
                            <CrmButton size="sm" className="ml-auto" onClick={() => openLead(lead)}>Inspect</CrmButton>
                          </>
                        }
                      />
                    );
                  })}
                </ul>
              )}
            </div>
          )}

          </div>

          </div>

          <div className="space-y-6 xl:col-span-4">
            <MyTasksCard
              tasks={tasks as unknown as RailTask[]}
              visibleTasks={visibleTasks as unknown as RailTask[]}
              taskType={taskType}
              onTaskType={setTaskType}
              taskPriority={taskPriority}
              onTaskPriority={setTaskPriority}
              onNew={() => {
                setEditingTask(null);
                setTaskModalOpen(true);
              }}
              onEdit={(task) => {
                setEditingTask(task as unknown as EditableTask);
                setTaskModalOpen(true);
              }}
            />
            <UpcomingCard items={upcomingWithoutTasks as unknown as RailUpcoming[]} />
          {/*
            * Everyone else's open tasks.
            *
            * The standalone Tasks page showed an admin every task in the
            * company. Folding it in here would have dropped that view, so it
            * comes along — collapsed, below your own, and absent entirely for
            * anyone whose tasks are only their own.
            */}
          {other_tasks.length > 0 && (
            <CrmDisclosure
              label="Other people's tasks"
              count={other_tasks.length}
              >
              <div className="space-y-2">
                {other_tasks.map((task) => (
                  <CrmItem
                    key={task.id}
                    compact
                    icon={CheckCircle2}
                    hue={task.is_overdue ? '#E5484D' : '#2A9DB0'}
                    title={task.title}
                    meta={[humanize(task.type), task.owner ?? 'Nobody assigned'].join(' · ')}
                    badges={
                      <CrmStatusPill tone={task.is_overdue ? 'bad' : 'neutral'} className="!bg-white">
                        {task.is_overdue ? 'Overdue' : task.due_label}
                      </CrmStatusPill>
                    }
                  />
                ))}
              </div>
            </CrmDisclosure>
          )}


            <CrmDisclosure label="My recent activity" count={recent_activity.length}>
              {/*
                * The heading moved into the disclosure's own label, which left an
                * icon floating alone above the list with nothing to label. An icon
                * on its own is decoration pretending to be a control.
                */}
              {recent_activity.length === 0 ? (
                <CrmEmpty compact icon={Clock} title="Nothing yet" description="You have not logged any CRM activity yet." />
              ) : (
                <div className="space-y-2">
                  {recent_activity.slice(0, 10).map((item) => (
                    <CrmItem
                      key={item.id}
                      compact
                      icon={Clock}
                      hue="#7C6FE0"
                      kicker={item.time}
                      title={<span className="font-medium">{item.description}</span>}
                      href={`/company/crm/leads/${item.lead_id}`}
                      openLabel="Open the deal"
                    />
                  ))}
                </div>
              )}
            </CrmDisclosure>
          </div>
        </div>

        {unclaimed && ! hasNothingAssigned && (
          <MyWorkUnclaimed unclaimed={unclaimed} currentUserId={currentUserId ?? null} />
        )}

      </div>

      <TaskModal


        isOpen={taskModalOpen}


        onClose={() => setTaskModalOpen(false)}


        task={editingTask}


      />

      <CrmModal
        open={rejectingApproval !== null}
        onClose={() => setRejectingApproval(null)}
        title={rejectingApproval?.type === 'quotation_discount' ? 'Reject the discount' : 'Reject the extension request'}
        description="The person who asked will see why."
        footer={
          <>
            <CrmButton onClick={() => setRejectingApproval(null)}>Cancel</CrmButton>
            <CrmButton
              tone="primary"
              loading={rejectForm.processing}
              onClick={() => {
                if (!rejectingApproval) return;

                const url = rejectingApproval.type === 'quotation_discount'
                  ? `/company/crm/quotations/${rejectingApproval.quotation_id}/reject`
                  : `/company/crm/trials/${rejectingApproval.trial_id}/extension-requests/${rejectingApproval.id}/reject`;

                rejectForm.post(url, {
                  preserveScroll: true,
                  onSuccess: () => {
                    setRejectingApproval(null);
                    rejectForm.reset();
                  },
                });
              }}
            >
              Reject
            </CrmButton>
          </>
        }
      >
        <CrmFormField label="Reason" required error={rejectForm.errors.reason || rejectForm.errors.rejection_reason}>
          <CrmTextarea
            rows={2}
            value={rejectForm.data.reason}
            onChange={(e) => rejectForm.setData((data) => ({ ...data, reason: e.target.value, rejection_reason: e.target.value }))}
          />
        </CrmFormField>
      </CrmModal>

      <CrmModal
        open={reschedulingDemo !== null}
        onClose={() => setReschedulingDemo(null)}
        title="Reschedule this demo"
        description={reschedulingDemo?.company_name}
        footer={
          <>
            <CrmButton onClick={() => setReschedulingDemo(null)}>Cancel</CrmButton>
            <CrmButton
              tone="primary"
              loading={rescheduleForm.processing}
              onClick={() => {
                if (!reschedulingDemo) return;

                rescheduleForm.post(`/company/crm/demos/${reschedulingDemo.id}/reschedule`, {
                  preserveScroll: true,
                  onSuccess: () => {
                    setReschedulingDemo(null);
                    rescheduleForm.reset();
                  },
                });
              }}
            >
              Reschedule
            </CrmButton>
          </>
        }
      >
        <div className="space-y-4">
          <CrmFormField label="New date & time" required error={rescheduleForm.errors.scheduled_at}>
            <CrmInput
              type="datetime-local"
              value={rescheduleForm.data.scheduled_at}
              onChange={(e) => rescheduleForm.setData('scheduled_at', e.target.value)}
            />
          </CrmFormField>
          <CrmFormField label="Notes" hint="Optional — visible on the deal's activity log.">
            <CrmTextarea
              rows={2}
              value={rescheduleForm.data.notes}
              onChange={(e) => rescheduleForm.setData('notes', e.target.value)}
            />
          </CrmFormField>
        </div>
      </CrmModal>

    </CrmShell>
  );
}

/**
 * One demo list, rendered twice.
 *
 * Today's demos and Field visits are the same record shown to a rep with a
 * different question in mind, so they are one component with different copy
 * rather than two near-identical blocks that drift apart the first time
 * somebody fixes a bug in one of them.
 *
 * The join control is the only part that genuinely differs: a remote demo gets
 * a link, a clinic visit gets the address. Showing "No meeting link set" on a
 * visit — which the single combined list used to do — reads as a fault when
 * nothing is wrong.
 */
function DemoTab({
  demos,
  heading,
  emptyTitle,
  emptyHint,
  onReschedule,
}: {
  demos: DemoItem[];
  heading: string;
  emptyTitle: string;
  emptyHint: string;
  onReschedule: (demo: DemoItem) => void;
}) {
  return (
    <WorkGroup title={heading} count={demos.length}>
      {demos.length === 0 ? (
        <CrmEmpty icon={Video} hue="#2A9DB0" title={emptyTitle} description={emptyHint} />
      ) : (
        <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
          {demos.map((demo) => (
            <CrmItem
              key={demo.id}
              as="li"
              icon={Video}
              hue={demo.is_today ? '#2F6BE4' : '#2A9DB0'}
              kicker={demo.scheduled_at}
              /*
                * By `lead_id`, not `id`: the demo's own number opened whichever
                * deal happened to share it.
                */
              title={<Link href={`/company/crm/leads/${demo.lead_id}`} className="hover:underline">{demo.company_name}</Link>}
              meta={
                <>
                  Contact: {demo.contact_name} {demo.phone && `· ${demo.phone}`}
                  {demo.presenter && <span className="block">Presenter: {demo.presenter}</span>}
                  {demo.is_field_visit && <span className="block">{demo.location || 'No address recorded'}</span>}
                </>
              }
              badges={
                <>
                  <CrmStatusPill tone="info" className="!bg-white">{demo.meeting_platform_label ?? demo.demo_mode}</CrmStatusPill>
                  <CrmStatusPill tone={demo.confirmation_status === 'confirmed' ? 'good' : 'warn'} className="!bg-white capitalize">{demo.confirmation_status}</CrmStatusPill>
                  {/* Only shown when there is one — most Meet calls have neither. */}
                  {demo.passcode && <CrmStatusPill tone="neutral" className="!bg-white">Passcode {demo.passcode}</CrmStatusPill>}
                </>
              }
              actions={
                <>
                  {! demo.is_field_visit && (demo.meeting_link ? (
                    <CrmButton size="sm" tone="primary" icon={ExternalLink} href={demo.meeting_link} external target="_blank">
                      Join {demo.meeting_platform_label ?? 'meeting'}
                    </CrmButton>
                  ) : (
                    <span className="mr-auto text-[12px] text-ovs-crm-text-secondary">No meeting link set</span>
                  ))}
                  <CrmButton size="sm" icon={RefreshCw} onClick={() => onReschedule(demo)}>Reschedule</CrmButton>
                  <CrmButton size="sm" href={`/company/crm/leads/${demo.lead_id}`}>Lead record</CrmButton>
                </>
              }
            >
              {demo.notes && (
                <p className="mt-2.5 line-clamp-2 rounded-[14px] bg-white px-3 py-2 text-[12px] leading-[17px] text-ovs-crm-text-secondary">{demo.notes}</p>
              )}
            </CrmItem>
          ))}
        </ul>
      )}
    </WorkGroup>
  );
}

/** A named run of work: what it is, how many, and the lines. */
function WorkGroup({
  title,
  count,
  description,
  aside,
  children,
}: {
  title: string;
  count: number;
  description?: string;
  aside?: React.ReactNode;
  children: React.ReactNode;
}) {
  return (
    <section className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="min-w-0">
          <h3 className="flex items-center gap-2.5 text-[19px] font-light tracking-[-0.025em] text-ovs-crm-text-primary">
            {title}
            <span className="rounded-full bg-ovs-crm-ink px-2.5 py-0.5 text-[12px] font-semibold tabular-nums tracking-normal text-white">{count}</span>
          </h3>
          {description && <p className="mt-0.5 text-[12.5px] text-ovs-crm-text-secondary">{description}</p>}
        </div>
        {aside}
      </div>
      {children}
    </section>
  );
}

/** One follow-up: who, why, and the four things a rep does about it. */
function FollowUpCard({
  item,
  hue,
  when,
  onInspect,
  onDone,
}: {
  item: { company_name: string; contact_name: string; phone?: string | null; city?: string | null; notes?: string | null; stage: string; lead_id: number };
  hue: string;
  when: string;
  onInspect: () => void;
  onDone: () => void;
}) {
  const whatsapp = waNumber(item.phone);

  return (
    <CrmItem
      as="li"
      hue={hue}
      leading={<CrmAvatar name={item.company_name} size="lg" />}
      kicker={when}
      title={<button type="button" onClick={onInspect} className="text-left hover:underline">{item.company_name}</button>}
      meta={[item.contact_name, item.phone, item.city].filter(Boolean).join(' · ')}
      badges={<CrmStatusPill tone="neutral" className="!bg-white capitalize">{item.stage}</CrmStatusPill>}
      actions={
        <>
          {item.phone && (
            <CrmButton size="sm" icon={Phone} href={`tel:${item.phone}`} external>Call</CrmButton>
          )}
          {whatsapp && (
            <CrmButton size="sm" icon={MessageSquare} href={`https://wa.me/${whatsapp}`} external target="_blank">WhatsApp</CrmButton>
          )}
          <CrmButton size="sm" icon={CheckCircle2} onClick={onDone}>Mark done</CrmButton>
          <CrmButton size="sm" tone="primary" href={`/company/crm/leads/${item.lead_id}`}>Open lead</CrmButton>
        </>
      }
    >
      {item.notes && (
        <p className="mt-2.5 line-clamp-2 rounded-[14px] bg-white px-3 py-2 text-[12px] leading-[17px] text-ovs-crm-text-secondary">{item.notes}</p>
      )}
    </CrmItem>
  );
}

/**
 * Pending Management Approvals.
 *
 * The one queue on this page built from the canonical design system rather
 * than the page's older, local `Card`/`Badge`/`Button` set — every other tab
 * predates that system and stays in its own established style rather than
 * being rewritten as a side effect of this feature; this tab is new, so it
 * uses the primitives directly, per the brief.
 */
function ApprovalsTab({
  items,
  onApprove,
  onReject,
}: {
  items: PendingApprovalItem[];
  onApprove: (item: PendingApprovalItem) => void;
  onReject: (item: PendingApprovalItem) => void;
}) {
  const [approvingKey, setApprovingKey] = useState<string | null>(null);

  if (items.length === 0) {
    return (
      <CrmEmpty
        icon={CheckCircle2}
        hue="#1F9D66"
        title="Nothing waiting on you"
        description="A trial extension or quotation discount appears here the moment someone asks for approval."
      />
    );
  }

  return (
    <WorkGroup title="Pending approvals" count={items.length}>
      <ul className="space-y-2.5">
        {items.map((item) => {
          const key = `${item.type}-${item.id}`;
          const isDiscount = item.type === 'quotation_discount';

          return (
            <CrmItem
              key={key}
              as="li"
              hue={isDiscount ? '#E8912D' : '#7C6FE0'}
              leading={<CrmAvatar name={item.company_name} size="lg" />}
              kicker={`${item.requested_by} asked ${item.time_ago}${isDiscount && item.quotation_number ? ` · ${item.quotation_number}` : ''}`}
              title={<Link href={`/company/crm/leads/${item.lead_id}`} className="hover:underline">{item.company_name}</Link>}
              meta={[item.contact_name, item.city].filter(Boolean).join(' · ')}
              value={isDiscount ? `₹${item.discount?.toLocaleString('en-IN')}` : `+${item.additional_days}`}
              valueHint={isDiscount ? `off (${item.discount_percent?.toFixed(1)}%)` : 'days'}
              actions={
                <>
                  <CrmButton
                    size="sm"
                    tone="primary"
                    icon={Check}
                    loading={approvingKey === key}
                    disabled={approvingKey !== null}
                    onClick={() => {
                      setApprovingKey(key);
                      onApprove(item);
                    }}
                  >
                    Approve
                  </CrmButton>
                  <CrmButton size="sm" tone="danger" icon={X} disabled={approvingKey !== null} onClick={() => onReject(item)}>
                    Reject
                  </CrmButton>
                </>
              }
            >
              {!isDiscount && item.reason && (
                <p className="mt-2.5 line-clamp-2 rounded-[14px] bg-white px-3 py-2 text-[12px] leading-[17px] text-ovs-crm-text-secondary">“{item.reason}”</p>
              )}
            </CrmItem>
          );
        })}
      </ul>
    </WorkGroup>
  );
}
