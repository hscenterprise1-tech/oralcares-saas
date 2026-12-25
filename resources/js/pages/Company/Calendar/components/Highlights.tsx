import React from 'react';
import { Check, Plus, Video } from 'lucide-react';
import { cn } from '@/lib/utils';
import { GROUPS, KINDS, SURFACE, clockOf, formatDay, isToDo, minutesUntil, parseDay, type CalendarEvent, type Group, type Outlook } from '../calendar';
import { ArrowCircle, completeTask, relativeTime } from './EventCard';

/*
 * The three cards a view opens with: one coloured card saying what matters, and
 * two figures. Day, week and month all use this frame, so they read as one page.
 */

const FRAME = 'mb-3.5 grid grid-cols-2 gap-2.5 sm:gap-3.5 min-[900px]:grid-cols-[2fr_1fr_1fr]';

/* Where the page has a side column (340px, as in Index), the last card is that wide too, so its edge is the side column's edge. */
const FRAME_WITH_SIDE = cn(FRAME, 'min-[1080px]:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_340px]');

const HERO_BUTTON =
  'inline-flex shrink-0 items-center gap-2 rounded-full bg-white px-4 py-2.5 text-[12.5px] font-semibold text-[#4B2FA8] shadow-[0_10px_22px_-10px_rgba(40,10,90,.6)] transition hover:-translate-y-px focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white';

const GLASS = 'rounded-full bg-black/20 px-3 py-1.5 text-[11.5px] font-semibold backdrop-blur';

const SHADE = '[text-shadow:0_1px_8px_rgba(30,15,70,.35)]';

function Hero({ label, gradient, children }: { label: string; gradient: string; children: React.ReactNode }) {
  return (
    <section
      aria-label={label}
      className="relative col-span-2 flex min-h-[170px] min-w-0 flex-col justify-between gap-4 overflow-hidden rounded-[26px] p-4 text-white shadow-[0_18px_40px_-20px_rgba(80,70,200,.7)] sm:min-h-[184px] sm:p-5 min-[900px]:col-span-1"
      style={{ background: gradient }}
    >
      {/* A soft dark layer under the glow keeps white text at 5:1 or better on every stop of the gradient. */}
      <span aria-hidden="true" className="absolute inset-0" style={{ background: 'linear-gradient(180deg, rgba(20,10,60,.10), rgba(20,10,60,.22))' }} />
      <span aria-hidden="true" className="absolute -right-16 -top-20 h-64 w-64 rounded-full" style={{ background: 'radial-gradient(circle, rgba(255,255,255,.26), transparent 65%)' }} />
      <span
        aria-hidden="true"
        className="absolute bottom-0 right-0 h-full w-1/2 opacity-50 [mask-image:linear-gradient(135deg,transparent_35%,#000)]"
        style={{ backgroundImage: 'radial-gradient(rgba(255,255,255,.6) 1.2px, transparent 1.4px)', backgroundSize: '12px 12px' }}
      />
      {children}
    </section>
  );
}

/* Every figure card has the same three rows at the same heights, so two side by side line up. */
function Stat({
  label,
  action,
  value,
  visual,
  caption,
}: {
  label: string;
  action?: { label: string; run: () => void };
  value: React.ReactNode;
  visual?: React.ReactNode;
  caption: string;
}) {
  return (
    <section aria-label={label} className={cn(SURFACE, 'flex min-w-0 flex-col gap-2 p-4 sm:p-5')}>
      <div className="flex h-[34px] items-center justify-between gap-2">
        <h2 className="truncate text-[12.5px] font-medium text-ovs-crm-text-secondary">{label}</h2>
        {action && <ArrowCircle label={action.label} onClick={action.run} tone="soft" />}
      </div>
      <div className="flex h-[56px] items-end justify-between gap-2.5 sm:h-[68px]">
        {value}
        {visual}
      </div>
      <p className="min-h-[34px] text-[12px] leading-[17px] text-ovs-crm-text-secondary min-[900px]:min-h-[17px]">{caption}</p>
    </section>
  );
}

function Big({ children, small, tone = 'text-ovs-crm-text-primary' }: { children: React.ReactNode; small?: string; tone?: string }) {
  return (
    <p className={cn('text-[44px] font-light leading-[0.9] tracking-[-0.05em] tabular-nums sm:text-[54px]', tone)}>
      {children}
      {small && <span className="ml-1 text-[18px] tracking-[-0.01em] text-ovs-crm-text-muted sm:text-[20px]">{small}</span>}
    </p>
  );
}

function Ring({ share }: { share: number }) {
  const around = 2 * Math.PI * 27;

  return (
    <svg viewBox="0 0 64 64" className="h-[50px] w-[50px] shrink-0 sm:h-[64px] sm:w-[64px]" aria-hidden="true">
      <defs>
        <linearGradient id="calendar-ring" x1="0" y1="0" x2="1" y2="1">
          <stop stopColor="#2FC4A8" />
          <stop offset="1" stopColor="#4D7CFE" />
        </linearGradient>
      </defs>
      <circle cx="32" cy="32" r="27" fill="none" stroke="#ECEEF4" strokeWidth="6" />
      {share > 0 && (
        <circle cx="32" cy="32" r="27" fill="none" stroke="url(#calendar-ring)" strokeWidth="6" strokeLinecap="round" strokeDasharray={`${share * around} ${around}`} transform="rotate(-90 32 32)" />
      )}
    </svg>
  );
}

function Sparkline({ values }: { values: number[] }) {
  const top = Math.max(1, ...values);
  const points = values.map((value, index) => `${((index / Math.max(1, values.length - 1)) * 160).toFixed(1)},${(31 - (value / top) * 27).toFixed(1)}`);

  return (
    <svg viewBox="0 0 160 34" preserveAspectRatio="none" className="h-[34px] w-1/2 min-w-0 sm:h-[44px]" aria-hidden="true">
      <polygon points={`0,34 ${points.join(' ')} 160,34`} fill="#F2746B" opacity="0.13" />
      <polyline points={points.join(' ')} fill="none" stroke="#F2746B" strokeWidth="2" strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
    </svg>
  );
}

function Bars({ values }: { values: number[] }) {
  const top = Math.max(1, ...values);

  return (
    <div className="flex h-full w-full items-end justify-between gap-1 sm:gap-1.5" aria-hidden="true">
      {values.map((value, index) => (
        <span
          key={index}
          className="max-w-[22px] flex-1 rounded-[8px]"
          style={{
            height: `${value === 0 ? 8 : Math.max(18, (value / top) * 100)}%`,
            background: value === 0 ? '#ECEEF4' : value === top ? 'linear-gradient(180deg, #7C6CF0, #4F3FC4)' : 'linear-gradient(180deg, #C7BEFA, #A597F4)',
          }}
        />
      ))}
    </div>
  );
}

/** The next thing ahead: the soonest one later today, otherwise the first of the days to come. */
export const nextUp = (upcoming: CalendarEvent[], today: string) => {
  const ahead = upcoming.filter((event) => KINDS[event.kind].group !== 'time');

  return ahead.find((event) => !event.all_day && event.at.startsWith(today) && minutesUntil(event) >= 0)
    ?? ahead.find((event) => event.all_day || !event.at.startsWith(today))
    ?? null;
};

const whenLabel = (event: CalendarEvent, today: string) => {
  const away = Math.round((parseDay(event.at).getTime() - parseDay(today).getTime()) / 86400000);

  if (away === 0) return event.all_day ? 'today' : relativeTime(minutesUntil(event)).toLowerCase();
  if (away === 1) return 'tomorrow';
  return `in ${away} days`;
};

export function DayHighlights({
  outlook,
  date,
  today,
  entries,
  onOpen,
  onShowDay,
  onShowOverdue,
  onAddTask,
}: {
  outlook: Outlook;
  date: string;
  today: string;
  /** Everything on the day on screen. */
  entries: CalendarEvent[];
  onOpen: (event: CalendarEvent) => void;
  onShowDay: () => void;
  onShowOverdue: () => void;
  onAddTask?: () => void;
}) {
  const next = nextUp(outlook.upcoming, today);
  const toDo = entries.filter(isToDo);
  const done = toDo.filter((event) => event.done).length;

  return (
    <div className={FRAME_WITH_SIDE}>
      <Hero label="Next up" gradient="linear-gradient(118deg, #4F3FC4 0%, #8E3AAE 42%, #B53A6A 72%, #B4551C 100%)">
        <div className="relative flex items-center justify-between gap-3">
          <span className={GLASS}>{next ? `Next up · ${whenLabel(next, today)}` : 'Next up'}</span>
          {next && <ArrowCircle label={`Details of ${next.title}`} onClick={() => onOpen(next)} tone="glass" />}
        </div>

        {next ? (
          <div className="relative flex flex-wrap items-end justify-between gap-3">
            <div className={cn('min-w-0 flex-1 basis-[220px]', SHADE)}>
              <p className="text-[42px] font-light leading-none tracking-[-0.05em] sm:text-[54px]">
                {next.all_day ? parseDay(next.at).getDate() : clockOf(next).time}
                <span className="ml-1.5 text-[20px] tracking-[-0.01em]">{next.all_day ? formatDay(next.at, { month: 'short' }) : clockOf(next).half}</span>
              </p>
              <p className="mt-2 break-words text-[15px] font-semibold leading-[20px] sm:text-[16px]">{next.title}</p>
              <p className="mt-0.5 break-words text-[12.5px] leading-[17px]">{next.facts.slice(0, 3).join(' · ')}</p>
            </div>

            {next.join_url ? (
              <a href={next.join_url} target="_blank" rel="noreferrer" className={HERO_BUTTON}>
                <Video className="h-4 w-4" aria-hidden="true" />
                Join call
              </a>
            ) : next.complete_url ? (
              <button type="button" className={HERO_BUTTON} onClick={() => completeTask(next.complete_url as string)}>
                <Check className="h-4 w-4" aria-hidden="true" />
                Mark done
              </button>
            ) : null}
          </div>
        ) : (
          <div className="relative flex flex-wrap items-end justify-between gap-3">
            <div className={SHADE}>
              <p className="text-[38px] font-light leading-none tracking-[-0.04em] sm:text-[44px]">All clear</p>
              <p className="mt-2 text-[13px]">Nothing is ahead in the next 7 days.</p>
            </div>
            {onAddTask && (
              <button type="button" className={HERO_BUTTON} onClick={onAddTask}>
                <Plus className="h-4 w-4" aria-hidden="true" />
                Plan something
              </button>
            )}
          </div>
        )}
      </Hero>

      <Stat
        label={date === today ? 'Today' : formatDay(date, { weekday: 'short', day: 'numeric', month: 'short' })}
        action={{ label: 'Show the day', run: onShowDay }}
        value={<Big small={`/${toDo.length}`}>{done}</Big>}
        visual={<Ring share={toDo.length === 0 ? 0 : done / toDo.length} />}
        caption={toDo.length === 0 ? (date < today ? 'Nothing was planned' : 'Nothing planned') : done === toDo.length ? 'All done' : 'done so far'}
      />

      <Stat
        label="Overdue"
        action={{ label: 'Show what is overdue', run: onShowOverdue }}
        value={<Big tone={outlook.overdue_count > 0 ? 'text-[#E5484D]' : 'text-[#12805A]'}>{outlook.overdue_count}</Big>}
        /* A line that never moved says nothing, so it is drawn only when the pile has grown. */
        visual={new Set(outlook.overdue_trend).size > 1 ? <Sparkline values={outlook.overdue_trend} /> : undefined}
        caption={
          outlook.overdue_count === 0
            ? 'Nothing is slipping'
            : new Set(outlook.overdue_trend).size > 1
              ? 'Growth over 14 days'
              : 'All older than 2 weeks'
        }
      />
    </div>
  );
}

/** The opening cards of a week or a month: how much there is, how much is done, and when it is busy. */
export function PeriodHighlights({
  period,
  entries,
  bars,
  busiest,
  onAddTask,
}: {
  period: 'week' | 'month';
  entries: CalendarEvent[];
  /** Entries on each day of a week, or in each week of a month. */
  bars: number[];
  /** The busiest of those, in words. */
  busiest: string | null;
  onAddTask?: () => void;
}) {
  const toDo = entries.filter(isToDo);
  const done = toDo.filter((event) => event.done).length;
  const families = (Object.keys(GROUPS) as Group[])
    .map((group) => ({ group, count: entries.filter((event) => KINDS[event.kind].group === group).length }))
    .filter((family) => family.count > 0);

  return (
    <div className={period === 'week' ? FRAME_WITH_SIDE : FRAME}>
      <Hero
        label={`This ${period}`}
        gradient={
          period === 'week'
            ? 'linear-gradient(118deg, #2F4FB8 0%, #4F3FC4 44%, #8E3AAE 74%, #B53A6A 100%)'
            : 'linear-gradient(118deg, #0F6F6E 0%, #2A5FB4 42%, #4F3FC4 76%, #8E3AAE 100%)'
        }
      >
        <div className="relative flex items-center justify-between gap-3">
          <span className={GLASS}>{period === 'week' ? 'The week' : 'The month'}</span>
          {/* A phone already has Add right above this card. */}
          {onAddTask && (
            <button type="button" className={cn(HERO_BUTTON, 'hidden sm:inline-flex')} onClick={onAddTask}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              Plan something
            </button>
          )}
        </div>

        <div className={cn('relative', SHADE)}>
          <p className="text-[42px] font-light leading-none tracking-[-0.05em] sm:text-[54px]">
            {entries.length}
            <span className="ml-2 text-[18px] tracking-[-0.01em] sm:text-[20px]">{entries.length === 1 ? 'entry' : 'entries'}</span>
          </p>
          <div className="mt-2.5 flex flex-wrap gap-1.5 [text-shadow:none]">
            {families.length === 0 && <span className="text-[13px]">Nothing is planned yet.</span>}
            {families.map(({ group, count }) => (
              <span key={group} className={cn(GLASS, 'flex items-center gap-1.5')}>
                <span className="h-2 w-2 rounded-full ring-1 ring-white" style={{ backgroundColor: GROUPS[group].dot }} aria-hidden="true" />
                {GROUPS[group].label} {count}
              </span>
            ))}
          </div>
        </div>
      </Hero>

      <Stat
        label="Done"
        value={<Big small={`/${toDo.length}`}>{done}</Big>}
        visual={<Ring share={toDo.length === 0 ? 0 : done / toDo.length} />}
        caption={toDo.length === 0 ? 'Nothing to do' : done === toDo.length ? 'All done' : `${toDo.length - done} still open`}
      />

      <Stat
        label={period === 'week' ? 'Day by day' : 'Week by week'}
        value={<Bars values={bars} />}
        caption={busiest ? `Most ${busiest}` : 'A quiet stretch'}
      />
    </div>
  );
}

export function HighlightsSkeleton() {
  return (
    <div className={cn(FRAME_WITH_SIDE, 'animate-pulse')} aria-label="Loading highlights">
      <div className="col-span-2 h-[184px] rounded-[26px] bg-[#E4DEFB] min-[900px]:col-span-1" />
      <div className={cn(SURFACE, 'h-[184px]')} />
      <div className={cn(SURFACE, 'h-[184px]')} />
    </div>
  );
}
