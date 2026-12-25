import React, { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
  ArrowRight,
  CheckCircle2,
  ChevronDown,
  FileText,
  Hourglass,
  LucideIcon,
  PhoneCall,
  ShieldAlert,
  Sparkles,
  UserPlus,
  Video,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { inkOf } from '@/pages/Company/design';

/**
 * Today's Focus — the one prioritised queue for the day.
 *
 * The server already orders items by urgency; this groups them by what kind of
 * work they are, gives each kind its own colour and its own verb, and lets the
 * person narrow to one kind. A queue of eight identical white cards made every
 * item look equally important, which is the opposite of a priority list.
 */

export interface FocusItem {
  kind: string;
  rank: number;
  reason: string;
  title: string;
  detail: string;
  lead_id: number | null;
}

interface Props {
  items: FocusItem[];
  total: number;
  isClear: boolean;
}

interface KindStyle {
  label: string;
  plural: string;
  verb: string;
  icon: LucideIcon;
  hue: string;
}

const KINDS: Record<string, KindStyle> = {
  pending_approval: { label: 'Approval', plural: 'Approvals', verb: 'Review', icon: ShieldAlert, hue: '#EF5B39' },
  overdue_followup: { label: 'Overdue follow-up', plural: 'Overdue follow-ups', verb: 'Follow up', icon: PhoneCall, hue: '#D6364B' },
  demo_today: { label: 'Demo today', plural: 'Demos today', verb: 'Open demo', icon: Video, hue: '#235496' },
  trial_action: { label: 'Trial ending', plural: 'Trials ending', verb: 'Open trial', icon: Hourglass, hue: '#E0A02E' },
  quotation_followup: { label: 'Quotation', plural: 'Quotations awaiting reply', verb: 'Follow up', icon: FileText, hue: '#0B6B76' },
  new_assignment: { label: 'New lead', plural: 'New leads', verb: 'Start', icon: UserPlus, hue: '#2FA96B' },
  task_due: { label: 'Task', plural: 'Tasks due today', verb: 'Open', icon: CheckCircle2, hue: '#2AA79B' },
};

const FALLBACK: KindStyle = { label: 'Item', plural: 'Other', verb: 'Open', icon: Sparkles, hue: '#6B7488' };

/** How many rows a group shows before it folds the rest behind "show more". */
const VISIBLE_PER_GROUP = 3;

const styleFor = (kind: string): KindStyle => KINDS[kind] ?? FALLBACK;

export function TodaysFocusCard({ items, total, isClear }: Props) {
  const [only, setOnly] = useState<string | null>(null);
  const [expanded, setExpanded] = useState<Record<string, boolean>>({});

  /* Groups keep the order of their most urgent item, which is the server's order. */
  const groups = useMemo(() => {
    const byKind = new Map<string, FocusItem[]>();
    items.forEach((item) => {
      byKind.set(item.kind, [...(byKind.get(item.kind) ?? []), item]);
    });
    return [...byKind.entries()];
  }, [items]);

  const today = new Date().toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long' });
  const shown = only ? groups.filter(([kind]) => kind === only) : groups;

  return (
    <section className="overflow-hidden rounded-[28px] border border-ovs-crm-border bg-white crm-surface">
      <header
        className="px-5 pb-4 pt-5 sm:px-6"
        style={{ background: 'linear-gradient(135deg, #2AA79B1F 0%, #2354961A 55%, #23549614 100%)' }}
      >
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-[11px] font-semibold uppercase tracking-wide text-ovs-crm-text-muted">{today}</p>
            <h2 className="mt-0.5 text-[20px] font-semibold text-ovs-crm-text-primary">Today's Focus</h2>
            <p className="mt-0.5 text-[12.5px] text-ovs-crm-text-secondary">
              {isClear
                ? 'Nothing is overdue or due today.'
                : `${total} ${total === 1 ? 'thing needs' : 'things need'} you today, most urgent first.`}
            </p>
          </div>
          {!isClear && (
            <span className="rounded-full bg-white/80 px-3 py-1 text-[12px] font-semibold tabular-nums text-ovs-crm-text-primary shadow-sm">
              {total}
            </span>
          )}
        </div>

        {groups.length > 1 && (
          <div className="mt-4 flex flex-wrap gap-2" role="tablist" aria-label="Filter today's focus">
            <Chip active={only === null} hue="#1A2233" onClick={() => setOnly(null)}>
              All · {total}
            </Chip>
            {groups.map(([kind, list]) => (
              <Chip
                key={kind}
                active={only === kind}
                hue={styleFor(kind).hue}
                onClick={() => setOnly(only === kind ? null : kind)}
              >
                {styleFor(kind).plural} · {list.length}
              </Chip>
            ))}
          </div>
        )}
      </header>

      {isClear ? (
        <div className="flex flex-col items-center gap-2 px-6 py-10 text-center">
          <span className="grid h-12 w-12 place-items-center rounded-full bg-[#2FA96B1A] text-[#2FA96B]">
            <CheckCircle2 className="h-6 w-6" aria-hidden />
          </span>
          <p className="text-[14px] font-medium text-ovs-crm-text-primary">You're all caught up</p>
          <p className="max-w-xs text-[12.5px] text-ovs-crm-text-secondary">
            Nothing is overdue and nothing is due today. A good moment to work through your leads.
          </p>
        </div>
      ) : (
        <div className="divide-y divide-ovs-crm-border">
          {shown.map(([kind, list]) => {
            const style = styleFor(kind);
            const open = expanded[kind] || only === kind;
            const visible = open ? list : list.slice(0, VISIBLE_PER_GROUP);
            const hidden = list.length - visible.length;

            return (
              <div key={kind} className="px-3 py-3 sm:px-4">
                <p className="flex items-center gap-2 px-2 pb-1.5 text-[11px] font-semibold uppercase tracking-wide" style={{ color: inkOf(style.hue) }}>
                  <style.icon className="h-3.5 w-3.5" aria-hidden />
                  {style.plural}
                  <span className="rounded-full px-1.5 text-[11px] tabular-nums" style={{ backgroundColor: `${style.hue}1A` }}>
                    {list.length}
                  </span>
                </p>

                <ul className="space-y-1">
                  {visible.map((item, index) => (
                    <li key={`${item.kind}-${item.lead_id}-${index}`}>
                      <FocusRow item={item} style={style} />
                    </li>
                  ))}
                </ul>

                {hidden > 0 && (
                  <button
                    type="button"
                    onClick={() => setExpanded((current) => ({ ...current, [kind]: true }))}
                    className="mt-1 flex items-center gap-1 px-2 py-1 text-[12px] font-medium text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary"
                  >
                    <ChevronDown className="h-3.5 w-3.5" aria-hidden />
                    Show {hidden} more
                  </button>
                )}
              </div>
            );
          })}
        </div>
      )}
    </section>
  );
}

function Chip({
  active,
  hue,
  onClick,
  children,
}: {
  active: boolean;
  hue: string;
  onClick: () => void;
  children: React.ReactNode;
}) {
  return (
    <button
      type="button"
      role="tab"
      aria-selected={active}
      onClick={onClick}
      className={cn(
        'rounded-full border px-3 py-1 text-[12px] font-medium transition-colors',
        active ? 'text-white' : 'bg-white/70 text-ovs-crm-text-secondary hover:bg-white',
      )}
      style={active ? { backgroundColor: hue, borderColor: hue } : { borderColor: `${hue}40` }}
    >
      {children}
    </button>
  );
}

function FocusRow({ item, style }: { item: FocusItem; style: KindStyle }) {
  const body = (
    <>
      <span
        className="grid h-10 w-10 shrink-0 place-items-center rounded-2xl"
        style={{ backgroundColor: `${style.hue}1A`, color: inkOf(style.hue) }}
      >
        <style.icon className="h-[18px] w-[18px]" aria-hidden />
      </span>

      <span className="min-w-0 flex-1">
        <span className="block truncate text-[13.5px] font-semibold text-ovs-crm-text-primary">{item.title}</span>
        {/* Wraps on a phone: the reference number was being cut off at the edge. */}
        <span className="block break-words text-[12px] text-ovs-crm-text-secondary sm:truncate">
          {item.reason}
          {item.detail ? <span className="text-ovs-crm-text-muted"> · {item.detail}</span> : null}
        </span>
      </span>

      <span
        className="hidden shrink-0 items-center gap-1 rounded-full px-3 py-1.5 text-[12px] font-semibold sm:inline-flex"
        style={{ backgroundColor: `${style.hue}14`, color: inkOf(style.hue) }}
      >
        {style.verb}
        <ArrowRight className="h-3.5 w-3.5" aria-hidden />
      </span>
      <ArrowRight className="h-4 w-4 shrink-0 text-ovs-crm-text-muted sm:hidden" aria-hidden />
    </>
  );

  const className =
    'group flex items-center gap-3 rounded-2xl px-2 py-2 transition-colors hover:bg-ovs-crm-surface-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-brand';

  return item.lead_id ? (
    <Link href={`/company/crm/leads/${item.lead_id}`} className={className}>
      {body}
    </Link>
  ) : (
    <div className={className}>{body}</div>
  );
}
