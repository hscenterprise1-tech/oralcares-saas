/**
 * What the calendar knows about its entries: their shape, their colours and how
 * dates are read.
 *
 * Dates are taken from the server's own timestamps rather than converted in the
 * browser, so an all-day renewal never slips a day for someone whose computer is
 * set to another time zone.
 */
import {
  Banknote,
  CheckSquare,
  FileText,
  Flag as FlagIcon,
  Gift,
  IndianRupee,
  LifeBuoy,
  Megaphone,
  PartyPopper,
  Phone,
  Receipt,
  RefreshCw,
  Umbrella,
  UserPlus,
  Video,
  Wallet,
  type LucideIcon,
} from 'lucide-react';

export type Kind =
  | 'holiday'
  | 'leave'
  | 'people'
  | 'demo'
  | 'task'
  | 'follow_up'
  | 'ticket'
  | 'campaign'
  | 'trial'
  | 'quotation'
  | 'lead'
  | 'renewal'
  | 'invoice'
  | 'payment'
  | 'expense'
  | 'payroll';

export type View = 'day' | 'week' | 'month';

export type Group = 'work' | 'sales' | 'money' | 'time';

export type Flag = 'overdue' | 'waiting' | 'optional';

export interface CalendarEvent {
  id: string;
  kind: Kind;
  title: string;
  detail: string | null;
  facts: string[];
  notes: string | null;
  amount: number | null;
  owner: { id: number; name: string } | null;
  flag: Flag | null;
  warnings: string[];
  at: string;
  all_day: boolean;
  href: string | null;
  complete_url: string | null;
  done: boolean;
  /** A record of something that took place, not work still ahead. */
  happened: boolean;
  minutes: number | null;
  join_url: string | null;
}

export interface Outlook {
  overdue: CalendarEvent[];
  overdue_count: number;
  overdue_trend: number[];
  upcoming: CalendarEvent[];
  upcoming_count: number;
}

/** The one raised surface every block of the page sits on. */
export const SURFACE = 'rounded-[26px] bg-white shadow-[0_1px_2px_rgba(16,24,40,.04),0_12px_32px_-12px_rgba(16,24,40,.14)]';

/*
 * Four colours, one for each family of entry. `dot` is the bright one, `from` and
 * `to` fill a block that carries white text, `ink` is text on `soft`.
 */
export const GROUPS: Record<Group, { label: string; dot: string; from: string; to: string; ink: string; soft: string }> = {
  work: { label: 'Work', dot: '#7C6CF0', from: '#7C6CF0', to: '#4F3FC4', ink: '#4331A8', soft: '#EFECFF' },
  sales: { label: 'Sales', dot: '#FFA94D', from: '#E07A12', to: '#A84E00', ink: '#8A4200', soft: '#FFF1E0' },
  money: { label: 'Money', dot: '#2FBF8F', from: '#179A70', to: '#0A6E50', ink: '#0A6449', soft: '#E2F7EF' },
  time: { label: 'Holiday and leave', dot: '#F5709A', from: '#E04C82', to: '#AC1F55', ink: '#99194A', soft: '#FFE8EF' },
};

/* In the order the filter lists them. */
export const KINDS: Record<Kind, { label: string; one: string; group: Group; icon: LucideIcon }> = {
  demo: { label: 'Demos', one: 'Demo', group: 'work', icon: Video },
  task: { label: 'Tasks', one: 'Task', group: 'work', icon: CheckSquare },
  follow_up: { label: 'Follow-ups', one: 'Follow-up', group: 'work', icon: Phone },
  ticket: { label: 'Support', one: 'Support', group: 'work', icon: LifeBuoy },
  campaign: { label: 'Campaigns', one: 'Campaign', group: 'work', icon: Megaphone },
  trial: { label: 'Trials', one: 'Trial', group: 'sales', icon: FlagIcon },
  quotation: { label: 'Quotes expiring', one: 'Quote', group: 'sales', icon: FileText },
  lead: { label: 'Leads', one: 'Lead', group: 'sales', icon: UserPlus },
  renewal: { label: 'Renewals', one: 'Renewal', group: 'sales', icon: RefreshCw },
  invoice: { label: 'Invoices due', one: 'Invoice', group: 'money', icon: IndianRupee },
  payment: { label: 'Payments', one: 'Payment', group: 'money', icon: Wallet },
  expense: { label: 'Expenses', one: 'Expense', group: 'money', icon: Receipt },
  payroll: { label: 'Payroll', one: 'Payroll', group: 'money', icon: Banknote },
  holiday: { label: 'Holidays', one: 'Holiday', group: 'time', icon: PartyPopper },
  leave: { label: 'Leave', one: 'Leave', group: 'time', icon: Umbrella },
  people: { label: 'Joinings', one: 'Joining', group: 'time', icon: Gift },
};

export const styleOf = (event: CalendarEvent) => GROUPS[KINDS[event.kind].group];

/** Something somebody has to do, as against a day that is simply marked. */
export const isToDo = (event: CalendarEvent) => KINDS[event.kind].group !== 'time' && !event.happened;

export const parseDay = (value: string) => {
  const [y, m, d] = value.slice(0, 10).split('-').map(Number);
  return new Date(y, m - 1, d);
};

export const dayKey = (date: Date) =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

export const addDays = (date: Date, days: number) => {
  const next = new Date(date);
  next.setDate(next.getDate() + days);
  return next;
};

export const daysBetween = (from: string, to: string) => {
  const days: string[] = [];
  for (let cursor = parseDay(from); dayKey(cursor) <= to.slice(0, 10); cursor = addDays(cursor, 1)) days.push(dayKey(cursor));
  return days;
};

export const formatDay = (key: string, options: Intl.DateTimeFormatOptions) =>
  parseDay(key).toLocaleDateString('en-IN', options);

export const longDay = (key: string) => formatDay(key, { weekday: 'long', day: 'numeric', month: 'long' });

/** "9:30" and "am", for places that set them in different sizes. */
export const clock = (hours: number, minutes: number) => ({
  time: `${hours % 12 || 12}:${String(minutes).padStart(2, '0')}`,
  half: hours < 12 ? 'am' : 'pm',
});

export const clockOf = (event: CalendarEvent) => {
  const [hours, minutes] = event.at.slice(11, 16).split(':').map(Number);
  return clock(hours, minutes);
};

export const timeOf = (event: CalendarEvent) => {
  if (event.all_day) return 'All day';

  const { time, half } = clockOf(event);
  return `${time} ${half}`;
};

/* The time is read as written, on this computer's clock, so "in 35 minutes" agrees with the time shown. */
export const minutesUntil = (event: CalendarEvent, now = new Date()) =>
  Math.round((new Date(event.at.slice(0, 16)).getTime() - now.getTime()) / 60000);

export const groupByDay = (events: CalendarEvent[]) => {
  const map = new Map<string, CalendarEvent[]>();

  for (const event of events) {
    const key = event.at.slice(0, 10);
    map.set(key, [...(map.get(key) ?? []), event]);
  }

  return map;
};

/** "3 planned" for a day still to come; "3 entries" for one that has gone, because nothing on it is a plan any more. */
export const planLabel = (count: number, day: string, today: string) => (day < today ? `${count} ${count === 1 ? 'entry' : 'entries'}` : `${count} planned`);

export const holidayOf = (events: CalendarEvent[]) => events.find((event) => event.kind === 'holiday');

export const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('');
