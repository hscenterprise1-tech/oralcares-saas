import React from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { inr } from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { KINDS, initials, minutesUntil, styleOf, timeOf, type CalendarEvent } from '../calendar';

/** Finishes a task where it stands; the page reloads with it struck through. */
export const completeTask = (url: string, onSuccess?: () => void) =>
  router.post(url, {}, { preserveScroll: true, preserveState: true, onSuccess });

const TONE = {
  ok: 'bg-[#E3F6EC] text-[#0F6A44]',
  warn: 'bg-[#FFF1D1] text-[#7A4E00]',
  bad: 'bg-[#FFE4E0] text-[#A8221B]',
  plain: 'bg-white text-ovs-crm-text-secondary ring-1 ring-ovs-crm-border',
} as const;

export function Pill({ tone, children }: { tone: keyof typeof TONE; children: React.ReactNode }) {
  return (
    <span className={cn('inline-flex items-center gap-1.5 rounded-full px-2.5 py-[3px] text-[11px] font-semibold leading-[15px]', TONE[tone])}>
      <span className="h-1.5 w-1.5 shrink-0 rounded-full bg-current" aria-hidden="true" />
      {children}
    </span>
  );
}

export const relativeTime = (minutes: number) => {
  if (minutes < 1) return 'Now';
  if (minutes < 60) return `In ${minutes} minute${minutes === 1 ? '' : 's'}`;

  const hours = Math.round(minutes / 60);
  return `In ${hours} hour${hours === 1 ? '' : 's'}`;
};

/** What an entry needs somebody to know at a glance. */
export function StatusPills({ event, today }: { event: CalendarEvent; today: string }) {
  const isToday = event.at.slice(0, 10) === today;
  const soon = isToday && !event.all_day && !event.done && !event.happened ? minutesUntil(event) : null;

  return (
    <>
      {event.done && <Pill tone="ok">Done</Pill>}
      {event.flag === 'overdue' && <Pill tone="bad">Overdue</Pill>}
      {event.flag === 'waiting' && <Pill tone="warn">Waiting for approval</Pill>}
      {event.flag === 'optional' && <Pill tone="plain">Optional</Pill>}
      {soon !== null && soon >= 0 && <Pill tone="warn">{relativeTime(soon)}</Pill>}
      {event.kind === 'invoice' && isToday && !event.done && <Pill tone="warn">Due today</Pill>}
      {event.warnings.map((warning) => <Pill key={warning} tone="bad">{warning}</Pill>)}
    </>
  );
}

/** The rounded square that says what kind of entry this is. */
export function KindTile({ event, small = false }: { event: CalendarEvent; small?: boolean }) {
  const style = styleOf(event);
  const Icon = KINDS[event.kind].icon;

  return (
    <span
      className={cn('grid shrink-0 place-items-center text-white', small ? 'h-9 w-9 rounded-[13px]' : 'h-9 w-9 rounded-[13px] sm:h-11 sm:w-11 sm:rounded-[15px]')}
      style={{ background: `linear-gradient(145deg, ${style.from}, ${style.to})`, boxShadow: `0 8px 18px -9px ${style.from}` }}
    >
      <Icon className={small ? 'h-4 w-4' : 'h-[18px] w-[18px]'} aria-hidden="true" />
    </span>
  );
}

export function OwnerBadge({ name }: { name: string }) {
  return (
    <span
      title={name}
      className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-[#DDD5FF] text-[11px] font-semibold text-[#35246E] ring-2 ring-white"
    >
      {initials(name)}
    </span>
  );
}

/** The black circle that opens an entry's own page. */
export function ArrowCircle({ href, label, onClick, tone = 'ink' }: { href?: string | null; label: string; onClick?: () => void; tone?: 'ink' | 'soft' | 'glass' }) {
  /* "soft" and "glass" are for a circle sitting on a big card, where a solid black dot is too heavy. */
  const look = {
    ink: 'bg-ovs-crm-ink text-white',
    soft: 'bg-ovs-crm-ink/[0.07] text-ovs-crm-text-primary hover:bg-ovs-crm-ink hover:text-white',
    glass: 'bg-white/25 text-white backdrop-blur hover:bg-white/40',
  }[tone];
  const className = `grid h-8 w-8 shrink-0 place-items-center rounded-full ${look} transition hover:scale-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30 focus-visible:ring-offset-2 sm:h-[34px] sm:w-[34px]`;

  if (href) {
    return (
      <Link href={href} aria-label={label} className={className}>
        <ArrowUpRight className="h-4 w-4" aria-hidden="true" />
      </Link>
    );
  }

  return (
    <button type="button" onClick={onClick} aria-label={label} className={className}>
      <ArrowUpRight className="h-4 w-4" aria-hidden="true" />
    </button>
  );
}

/** Everything one entry says, written out in full. */
export function EventDetail({ event, today }: { event: CalendarEvent; today: string }) {
  const style = styleOf(event);

  return (
    <div className="rounded-[20px] p-4" style={{ background: `linear-gradient(100deg, ${style.soft}, #FFFFFF 90%)` }}>
      <div className="flex items-start gap-3">
        <KindTile event={event} />
        <div className="min-w-0 flex-1">
          <p className="text-[11px] font-bold uppercase tracking-[0.08em]" style={{ color: style.ink }}>
            {KINDS[event.kind].one} · {timeOf(event)}
          </p>
          <p className={cn('mt-0.5 break-words text-[15px] font-semibold leading-[21px] text-ovs-crm-text-primary', event.done && 'line-through')}>
            {event.title}
          </p>
        </div>
      </div>

      {event.facts.length > 0 && (
        <p className="mt-3 break-words text-[12.5px] leading-[18px] text-ovs-crm-text-secondary">{event.facts.join(' · ')}</p>
      )}

      {event.amount !== null && (
        <p className="mt-1 text-[28px] font-light leading-[34px] tracking-[-0.03em] text-ovs-crm-text-primary">{inr(event.amount)}</p>
      )}

      {event.notes && (
        <p className="mt-3 whitespace-pre-line break-words rounded-[14px] bg-white px-3 py-2.5 text-[12.5px] leading-[19px] text-ovs-crm-text-primary ring-1 ring-ovs-crm-border/70">
          {event.notes}
        </p>
      )}

      <div className="mt-3 flex flex-wrap gap-1.5 empty:hidden">
        <StatusPills event={event} today={today} />
      </div>
    </div>
  );
}
