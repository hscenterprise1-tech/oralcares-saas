/** The Command Center's payload (`App\Support\Dashboard\OwnerCommandCenter`). The server is the contract. */

export type SectionState = 'ready' | 'error';

export interface Failed {
  state: 'error';
}

export interface Figure {
  key: string;
  label: string;
  value: number;
  detail?: string | null;
  href: string | null;
}

export interface TodaySection {
  state: 'ready';
  figures: Figure[];
}

export interface MineSection {
  state: 'ready';
  figures: Figure[];
  queue: {
    id: string;
    time: string | null;
    primary: string;
    secondary: string | null;
    status: string;
  }[];
  today_href: string | null;
}

export interface MoneyCell {
  value: number;
  count?: number;
  href?: string | null;
}

export interface MoneyPeriod {
  billed: MoneyCell;
  collected: MoneyCell;
  refunded: MoneyCell;
  adjusted: MoneyCell;
  net_collected: MoneyCell;
  discounts: MoneyCell;
  /** Payments received by method, largest first: the same rows as `collected`, which is their sum. */
  methods: PaymentMethodRow[];
  /** The clinic's desk methods that took nothing in the period, by label. */
  unused_methods: string[];
}

/** One payment method's share of what was collected; `href` opens the Collections list for that method. */
export interface PaymentMethodRow {
  key: string;
  label: string;
  amount: number;
  count: number;
  href?: string | null;
}

/** One clinic day of the money trend: bills issued (not cancelled) and payments received. */
export interface TrendDay {
  date: string;
  billed: number;
  collected: number;
}

export interface MoneySection {
  state: 'ready';
  currency: string;
  today: MoneyPeriod;
  month: MoneyPeriod;
  outstanding: MoneyCell;
  /** Billed and collected over the period before (yesterday; last month's same days). */
  compare?: { today: { billed: number; collected: number }; month: { billed: number; collected: number } };
  summary_href: string | null;
  trend: TrendDay[];
  /** This month for all branches, the owner's target for it, and last month over the same days. */
  target?: { target: number | null; collected: number; last_month: number; days_left: number; save_href: string };
  /** Set only when the last 7 full days brought in far less than the 7 before. */
  drop?: { recent: number; before: number } | null;
}

export interface SpendingBucket {
  count: number;
  amount: number;
  href: string | null;
}

export interface SpendingSection {
  state: 'ready';
  currency: string;
  /** This month as the Expenses list counts it: spent is approved plus paid; the top categories of that spend. */
  month?: {
    spent: number;
    paid: number;
    href: string | null;
    categories: { name: string; total: number }[];
  };
  /** Approved and paid expenses dated today. */
  today?: { spent: number };
  to_decide: SpendingBucket;
  to_pay: SpendingBucket;
}

export interface DecisionItem {
  id: string;
  primary: string;
  secondary: string | null;
  count: number;
  status: string;
  href: string | null;
}

export interface DecisionsSection {
  state: 'ready';
  total: number;
  items: DecisionItem[];
}

export interface BranchesSection {
  state: 'ready';
  currency: string;
  rows: {
    id: number;
    label: string;
    values: {
      label: string;
      value: number;
      tone: string;
      format?: 'currency';
    }[];
  }[];
}

export interface Seat {
  key: string;
  label: string;
  used: number;
  allowed: number | null;
}

export interface PeopleSection {
  state: 'ready';
  plan: {
    name: string | null;
    status: string | null;
    ends_at: string | null;
    grace_ends_at: string | null;
  } | null;
  seats: Seat[];
  without_login: number;
  on_leave_today: number;
  /** The access window as the platform enforces it; `none` when there is no subscription. */
  subscription: {
    state: 'active' | 'trial' | 'grace' | 'lapsed' | 'none';
    plan: string | null;
    ends_on: string | null;
    days_remaining: number | null;
  } | null;
  workforce: {
    staff: number;
    practitioners: number;
    all_branches: number;
    some_branches: number;
  };
  modules: { key: string; label: string }[];
  specialties: { key: string; label: string }[];
}

export interface TrailItem {
  id: number;
  time: string;
  primary: string;
  secondary: string | null;
  status: 'alert' | 'info';
  /** The event's family (billing, expense, payroll, access, deletion, owner_mode, auth). */
  kind?: string;
}

export interface TrailSection {
  state: 'ready';
  total: number;
  items: TrailItem[];
}

export interface StockSection {
  state: 'ready';
  items: number;
  out: number;
  low: number;
  expiring_soon: number;
  expired: number;
  attention: { name: string; unit: string; on_hand: number; status: string; expiring: boolean; expired: boolean; branch: string | null }[];
  href: string | null;
}

export interface PracticeSection {
  state: 'ready';
  new_patients: { this_month: number; last_month: number; href: string | null };
  visits: { kept: number; missed: number; cancelled: number; missed_rate: number | null; href: string | null };
  follow_ups_overdue: { value: number; href: string | null };
}

/** Dental cases still running; sent only to a dental clinic that has some. */
export interface DentalSection {
  state: 'ready';
  cases: { key: 'root_canal' | 'implant' | 'braces'; label: string; count: number }[];
  href: string | null;
}

export interface DoctorsSection {
  state: 'ready';
  currency: string;
  /** `billed` and `today_billed` are null for anyone but the owner. */
  rows: { id: number; name: string; visits: number; today_visits: number; billed: number | null; today_billed: number | null }[];
  href: string | null;
}

export interface ScheduleSection {
  state: 'ready';
  total: number;
  rows: { id: number; time: string; patient: string; doctor: string | null; status: string; href: string | null }[];
  href: string | null;
  /** Appointments that still fit in today, per doctor; null when no doctor takes bookings. */
  free?: { total: number; doctors: { id: number; name: string; free: number; next: string | null }[] } | null;
}

export interface DuesSection {
  state: 'ready';
  currency: string;
  total: number;
  patients: number;
  rows: { id: number; patient: string; phone: string | null; due: number; bills: number; days: number | null; href: string | null }[];
  href: string | null;
}

export interface CallbacksSection {
  state: 'ready';
  follow_ups: number;
  missed: number;
  rows: { key: string; patient: string; phone: string | null; kind: 'follow_up' | 'missed'; on: string; reason: string | null; href: string | null }[];
  href: string | null;
}

export interface ClosuresSection {
  state: 'ready';
  items: { date: string; name: string }[];
  total: number;
  href: string | null;
}

/** What is still missing before the clinic works fully; sent to the owner only, and only when something is. */
export interface SetupSection {
  state: 'ready';
  items: { id: string; title: string; detail: string; href: string | null }[];
  /** A new clinic's way to its first patient; null once done or after its first weeks. */
  steps?: { id: string; title: string; detail: string; done: boolean; href: string | null }[] | null;
}

export interface Sections {
  setup?: SetupSection | Failed;
  schedule?: ScheduleSection | Failed;
  dues?: DuesSection | Failed;
  callbacks?: CallbacksSection | Failed;
  stock?: StockSection | Failed;
  practice?: PracticeSection | Failed;
  dental?: DentalSection | Failed;
  doctors?: DoctorsSection | Failed;
  closures?: ClosuresSection | Failed;
  mine?: MineSection | Failed;
  today?: TodaySection | Failed;
  money?: MoneySection | Failed;
  spending?: SpendingSection | Failed;
  decisions?: DecisionsSection | Failed;
  branches?: BranchesSection | Failed;
  people?: PeopleSection | Failed;
  security?: TrailSection | Failed;
  activity?: TrailSection | Failed;
}
