import type { AppleTone } from '@/clinic/ui/AppleStat';
import type { Numbers } from '@/pages/ClinicPortal/CommandCenter/numbers';
import type { CallbacksSection, SetupSection } from '@/pages/ClinicPortal/CommandCenter/types';

/** The dashboard payload, as `App\Support\Dashboards` sends it. The server decides what is in it. */

export type Tone = AppleTone;

export interface Kpi {
    key: string;
    label: string;
    value: number;
    format: 'number' | 'money';
    icon: string;
    tone: Tone;
    href: string | null;
    note: string | null;
}

export type PopupName = 'search' | 'doctors' | 'expense' | 'upload' | 'closing';

export interface ActionItem {
    key: string;
    label: string;
    icon: string;
    tone: Tone;
    href: string | null;
    popup: PopupName | null;
    intake: 'new' | 'repeat' | null;
}

export interface QueuePopup {
    kind: 'queue';
    title: string;
    facts: { label: string; value: string }[];
    alerts: string[];
    patient_href: string | null;
    desk_href: string | null;
    status_url: string | null;
    called: boolean;
}

export interface BillPopup {
    kind: 'bill';
    id: number;
}

export interface UploadPopup {
    kind: 'upload';
    patient: { id: number; name: string };
    order_item_id: number | null;
    url: string;
}

export type RowPopup = QueuePopup | BillPopup | UploadPopup;

export interface ListRow {
    id: string | number;
    primary: string;
    secondary?: string | null;
    badge?: string | null;
    tone?: Tone | null;
    value?: string | number | null;
    money?: boolean;
    href?: string | null;
    popup?: RowPopup | null;
}

export interface TableRow {
    id: string | number;
    cells: Record<string, string | number | null>;
    href?: string | null;
    popup?: RowPopup | null;
}

export interface BarRow {
    label: string;
    value: number;
    note?: string | null;
    href?: string | null;
    money?: boolean;
}

interface Base {
    id: string;
    title: string;
}

interface CardBase extends Base {
    icon: string;
    tone: Tone;
}

/** One widget's data. `id` is its place in the registry. */
export type WidgetData =
    | (Kpi & { id: string; type: 'kpi' })
    | (ActionItem & { id: string; type: 'action' })
    | (Base & { type: 'error' })
    | (CardBase & { type: 'stats'; items: Kpi[]; href: string | null })
    | (CardBase & { type: 'list'; rows: ListRow[]; empty: string; href: string | null; total: number | null })
    | (CardBase & { type: 'table'; columns: { key: string; label: string; money?: boolean }[]; rows: TableRow[]; empty: string; href: string | null })
    | (CardBase & { type: 'bars'; rows: BarRow[]; empty: string; money: boolean; href: string | null })
    | (CardBase & { type: 'chart'; series: { key: string; label: string; tone: Tone }[]; points: ({ label: string } & Record<string, string | number>)[]; money: boolean; note: string | null })
    | (Base & {
          type: 'month_money';
          money: { currency: string; target: { collected: number; last_month: number; target: number | null; days_left: number; save_href: string | null } };
      })
    | (Base & { type: 'numbers' })
    | (CardBase & { type: 'callbacks'; callbacks: CallbacksSection })
    | (CardBase & { type: 'dental'; cases: { key: string; label: string; count: number }[]; href: string | null })
    | (Base & { type: 'setup'; steps: NonNullable<SetupSection['steps']> });

export interface WidgetMeta {
    id: string;
    name: string;
    section: string;
    type: WidgetData['type'];
    full: boolean;
    hidden: boolean;
}

export interface DoctorRow {
    id: number;
    primary: string;
    secondary: string;
    badge: string;
    tone: Tone;
}

export interface Popups {
    patients: string | null;
    doctors: DoctorRow[] | null;
    expense: {
        url: string;
        categories: { id: number; name: string }[];
        methods: string[] | Record<string, string>;
        branch_id: number | null;
        branch: string | null;
        today: string;
    } | null;
    bill_url: string | null;
    closing_url: string | null;
    upload: { types: Record<string, string>; kinds: Record<string, string> } | null;
}

export interface Range {
    preset: 'today' | '7d' | '30d' | 'month' | 'custom';
    from: string;
    to: string;
    label: string;
    today: string;
}

export interface DashboardProps {
    title: string;
    section_labels: Record<string, string>;
    layout: WidgetMeta[];
    /** By section, for the sections that hold an analysis. */
    ranges: Record<string, Range>;
    actions: Record<string, WidgetData>;
    /** Deferred: undefined until the figures arrive. */
    widgets?: Record<string, WidgetData>;
    popups: Popups;
    scope: {
        branch: { id: number; name: string } | null;
        all_branches: boolean;
        needs_branch: boolean;
    };
    numbers?: Numbers | null;
}
