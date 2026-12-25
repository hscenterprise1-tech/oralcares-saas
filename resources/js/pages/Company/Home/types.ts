/** The shape of a role home page, as RoleHomeDashboard and RoleHomeController send it. */
export interface RoleHomeStat {
    key: string;
    label: string;
    value: number | string;
    hint: string | null;
    href: string | null;
    tone: "good" | "watch" | "bad" | "neutral";
}

export interface RoleHomeRow {
    title: string;
    detail?: string | null;
    meta?: string | null;
    href?: string | null;
}

export interface RoleHomePanel {
    key: string;
    title: string;
    description: string;
    count: number;
    empty: string;
    rows: RoleHomeRow[];
    href: string | null;
}

export interface RoleHomeNote {
    key: string;
    label: string;
    reason: string;
}

export interface RoleHomeData {
    key: "hr" | "support" | "operations" | "admin";
    title: string;
    intro: string;
    stats: RoleHomeStat[];
    panels: RoleHomePanel[];
    notes: RoleHomeNote[];
}

export type PeriodPreset = "today" | "yesterday" | "week" | "month" | "quarter" | "custom";

export interface HomePeriodData {
    preset: PeriodPreset;
    from: string;
    to: string;
    label: string;
    today: string;
    notice: string | null;
    presets: Record<PeriodPreset, string>;
}

/** Every deferred section arrives in one of these, so a failure is local to its section. */
export interface Envelope<T> {
    status: "ok" | "error";
    data: T | null;
    message: string | null;
}

export interface StatSection {
    title: string;
    intro: string;
    stats: RoleHomeStat[];
    notes: RoleHomeNote[];
}

export interface TeamSection {
    title: string;
    intro: string;
    scope: string;
    columns: string[];
    rows: Array<{ title: string; detail?: string | null; href?: string | null; values: Array<number | string> }>;
    empty: string;
}

export interface HomeNotificationItem {
    id: string;
    title: string;
    message: string | null;
    priority: string;
    urgent: boolean;
    category: string;
    read: boolean;
    at: string | null;
    href: string | null;
}

export interface HomeNotificationsData {
    unread: number;
    items: HomeNotificationItem[];
    href: string;
    more: boolean;
}

export interface HomeSections {
    flow?: Envelope<StatSection | null>;
    personal?: Envelope<StatSection | null>;
    team?: Envelope<TeamSection | null>;
    queues?: Envelope<RoleHomePanel[] | null>;
    notifications?: Envelope<HomeNotificationsData | null>;
}
