/**
 * The shape of what the server sends the Command Center. Every block is `null`
 * (or empty) when the viewer holds no permission for it, and the page draws
 * nothing for it rather than a zero.
 */

export type PeriodKey = "month" | "quarter" | "year";

export interface ContractStates {
    active: number;
    trial: number;
    suspended: number;
    expired: number;
    cancelled: number;
    pending: number;
    other: number;
    none: number;
}

export interface OverviewData {
    period: {
        key: PeriodKey;
        label: string;
        from: string;
        to: string;
        options: Array<{ value: PeriodKey; label: string }>;
    };
    organizations: {
        total: number;
        registered_in_period: number;
        states: ContractStates;
        inactive: number;
    } | null;
    footprint: {
        clinics: { total: number; active: number; inactive: number; suspended: number };
        branches: { total: number; active: number };
        specialties: Array<{ key: string; label: string; clinics: number }>;
        doctors: number | null;
        staff: number | null;
    } | null;
    pipeline: {
        new_leads: number;
        marketing_leads: number;
        won: number;
        lost: number;
        win_rate: number | null;
    } | null;
    subscriptions: {
        active: number;
        active_clinics: number;
        expired: number;
        cancelled: number;
        past_end_date: number;
        renewals_due: { d30: number; d60: number; d90: number };
        joined: number;
        renewed: number;
        left: number;
        renewal_rate: number | null;
        may_leave: number;
        in_onboarding: number;
        mrr: number | null;
        arr: number | null;
        arpu: number | null;
        mrr_change: number | null;
        mrr_unrecorded: number;
        mrr_history: Array<{ label: string; value: number }> | null;
        renewals_due_value: number | null;
    } | null;
    revenue: {
        collected: number;
        months: Array<{ label: string; value: number }>;
        refunded: number;
        refund_count: number;
        voided_count: number;
    } | null;
    receivables: {
        outstanding: number;
        bills: number;
        late: number;
        late_amount: number;
        ageing: Array<{ label: string; value: number }>;
    } | null;
    products: Array<{ plan: string; subscriptions: number; mrr: number }> | null;
    unavailable: Array<{ key: string; label: string; reason: string }>;
}

export interface ApprovalAction {
    key: "approve" | "reject";
    label: string;
    url: string;
    payload: Record<string, string>;
    note_field: string | null;
    note_required: boolean;
    destructive: boolean;
}

export interface ApprovalItem {
    id: string;
    type: string;
    title: string;
    requester: string | null;
    requested_at: string;
    requested_label: string | null;
    amount: number | null;
    impact: string | null;
    facts: Array<{ label: string; value: string | null }>;
    permission: string | null;
    can_decide: boolean;
    blocked_reason: string | null;
    history: Array<{ at: string | null; actor: string | null; event: string }>;
    actions: ApprovalAction[];
    href: string | null;
}

export interface ApprovalsData {
    total: number;
    escalations: number;
    attention: number;
    decidable: number;
    limit: number;
    types: Record<string, { label: string; count: number }>;
    items: ApprovalItem[];
    unavailable: Array<{ key: string; label: string; reason: string }>;
}

export interface WorklistRow {
    id?: number;
    name?: string;
    organization?: string | null;
    clinic?: string;
    ended?: string | null;
    ends?: string | null;
    stage?: string | null;
    attempts?: number;
    error?: string | null;
    failed_at?: string | null;
    health_score?: number | null;
    days_to_expiry?: number | null;
    href: string;
}

export interface OperationsData {
    customer_health: {
        accounts: number;
        high_risk: number;
        medium_risk: number;
        low_risk: number;
        average_score: number | null;
        snapshot_latest: string | null;
        snapshot_oldest: string | null;
        snapshot_is_stale: boolean;
        worklist: WorklistRow[];
    } | null;
    contracts: {
        by_status: Record<string, number>;
        active_past_end_date: number;
        worklist: WorklistRow[];
    } | null;
    entitlements: { seats_over: number; seats_near: number; branches_over: number; branches_near: number } | null;
    trials: { running: number; ending_soon: number; in_grace: number; worklist: WorklistRow[] } | null;
    provisioning: {
        last_30_days: Record<string, number>;
        failed_open: number;
        worklist: WorklistRow[];
    } | null;
    onboarding: { subscribed: number; completed: number; in_progress: number; completion_rate: number | null } | null;
    suspended: { clinics: number; contracts: number; worklist: WorklistRow[] } | null;
}

export type HealthState = "healthy" | "warning" | "critical" | "unavailable";

export interface HealthCheck {
    key: string;
    label: string;
    status: HealthState;
    summary: string;
    facts: Array<{ label: string; value: string }>;
    checked_at: string;
}

export interface HealthData {
    checks: HealthCheck[];
    overall: HealthState | null;
    counts: Partial<Record<HealthState, number>>;
    incidents: {
        window: string;
        failed_jobs: number | null;
        provisioning_failures: number | null;
        failed_deliveries: number | null;
        refused_actions: number | null;
        not_provided: string;
    } | null;
    checked_at: string;
}

export type AlertState = "open" | "acknowledged" | "resolved";

export interface AlertEvent {
    action: string;
    actor: string;
    at: string;
    note: string | null;
    assignee: string | null;
}

export interface AlertItem {
    ref: string;
    category: string;
    severity: "critical" | "warning" | "info";
    title: string;
    detail: string;
    href: string | null;
    since: string | null;
    state: AlertState;
    returned: boolean;
    acknowledged: { by: string; at: string; note: string | null } | null;
    owner: { id: number; name: string; by: string; at: string } | null;
    resolution: { by: string; at: string; note: string | null } | null;
    history: AlertEvent[];
}

export interface AlertsData {
    active: AlertItem[];
    silenced: AlertItem[];
    counts: { open: number; acknowledged: number; critical: number; silenced: number };
    history: Array<AlertEvent & { title: string }>;
    assignees: Array<{ id: number; name: string }>;
}

export interface QuickAction {
    key: string;
    label: string;
    hint: string;
    href: string;
    group: string;
}

export interface ActivityEntry {
    id: string;
    source: "timeline" | "security";
    at: string;
    actor: string;
    action: string;
    detail: string | null;
    entity: { label: string; id: number | string | null; href: string | null } | null;
}

/** Where the whole-book figures stand: counted, being counted behind older ones, never counted yet, unpicked, or failed. */
export type FiguresState = "ready" | "refreshing" | "preparing" | "waiting" | "failed";

export interface FiguresMeta {
    state: FiguresState;
    /** False before the first count: the overview and operations blocks are null. */
    has_figures: boolean;
    /** When the figures shown were counted. */
    computed_at: string | null;
    age_seconds: number | null;
    stale: boolean;
    refresh: {
        state: "queued" | "running" | "failed";
        requested_at: string | null;
        started_at: string | null;
        failed_at: string | null;
        message: string | null;
    } | null;
    /** Seconds until the page should ask again; null when there is nothing to wait for. */
    poll_seconds: number | null;
}

export interface CommandCenterData {
    viewer: { name: string; is_master_admin: boolean };
    generated_at: string;
    period: OverviewData["period"];
    figures: FiguresMeta;
    visible: Record<string, boolean>;
    overview: OverviewData | null;
    approvals: ApprovalsData;
    operations: OperationsData | null;
    health: HealthData;
    alerts: AlertsData;
    quick_actions: QuickAction[];
    activity: { entries: ActivityEntry[]; href: string; limit: number } | null;
    links: { dashboard: string | null };
}
