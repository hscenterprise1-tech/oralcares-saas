import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import * as Popover from '@radix-ui/react-popover';
import * as Tooltip from '@radix-ui/react-tooltip';
import { AlertTriangle, Building2, CalendarClock, ChevronDown, ChevronsUpDown, MapPin, PanelLeftClose, PanelLeftOpen } from 'lucide-react';
import { cn } from '@/lib/utils';
import { clinicDisplayName, isCurrent } from '../context';
import { specialtyTone, TONE } from '../ds/tones';
import type { ClinicContextProps, NavDestination, OwnerSubscription, PortalLinks } from '../types';
import { iconFor } from '../ui/visuals';
import { BranchList } from './BranchSwitcher';
import { useDentalGreeting } from '../ui/RoleGreeting';

interface SidebarGroup {
  key: string;
  label: string;
  order: number;
  items: NavDestination[];
}

/**
 * The server's sidebar entries (`ClinicNavigation`) grouped as it says (`sidebar_group`: the owner's responsibilities,
 * or Main / Manage for everyone else), each group in the server's order; an entry with no group is not in the sidebar.
 */
export function groupsOf(entries: NavDestination[]): SidebarGroup[] {
  const groups: SidebarGroup[] = [];

  for (const entry of entries) {
    if (!entry.sidebar_group) {
      continue;
    }

    let group = groups.find((candidate) => candidate.key === entry.sidebar_group);
    if (!group) {
      group = { key: entry.sidebar_group, label: entry.sidebar_group_label ?? '', order: entry.sidebar_group_order, items: [] };
      groups.push(group);
    }
    group.items.push(entry);
  }

  return groups.sort((a, b) => a.order - b.order).map((group) => ({ ...group, items: [...group.items].sort((a, b) => a.sidebar_order - b.sidebar_order) }));
}

/** The one sidebar item the open page belongs to: the entry with the longest matching address, or the destination it is a tab of. */
export function currentKeyOf(entries: NavDestination[], currentUrl: string): string | null {
  const length = (href: string): number => {
    try {
      return new URL(href, 'http://x').pathname.replace(/\/+$/, '').length;
    } catch {
      return href.length;
    }
  };
  const match = entries
    .filter((entry) => entry.available && entry.href !== null && isCurrent(entry.href, currentUrl))
    .sort((a, b) => length(b.href as string) - length(a.href as string))[0];

  return match ? (match.sidebar_group ? match.key : match.sidebar_parent) : null;
}

const COLLAPSED_KEY = 'clinic.sidebar.collapsed-groups';

/** Which groups the member has folded, kept in this browser only; the group holding the open page is always open. */
function useFoldedGroups(): [string[], (key: string) => void] {
  const [folded, setFolded] = useState<string[]>([]);

  useEffect(() => {
    try {
      const saved = JSON.parse(window.localStorage.getItem(COLLAPSED_KEY) ?? '[]');
      if (Array.isArray(saved)) {
        setFolded(saved.filter((key): key is string => typeof key === 'string'));
      }
    } catch {
      // A blocked or damaged store only means nothing is folded.
    }
  }, []);

  const toggle = (key: string) =>
    setFolded((current) => {
      const next = current.includes(key) ? current.filter((candidate) => candidate !== key) : [...current, key];
      try {
        window.localStorage.setItem(COLLAPSED_KEY, JSON.stringify(next));
      } catch {
        // Not saved; it still folds for this visit.
      }

      return next;
    });

  return [folded, toggle];
}

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0EA5A4] focus-visible:ring-offset-2';

/** The small card at the foot, a soft teal-to-blue wash on the white panel. */
const CARD = 'bg-gradient-to-br from-[#ECFEFF] to-[#EFF6FF] ring-1 ring-inset ring-[#D5EAF2]';

/**
 * The portal's navigation (the approved design's sidebar): the OralCares
 * wordmark (type alone, no symbol), the Main and Additional destinations this
 * user may open, each with a plain line icon, and the clinic they are working
 * in. Neutral for every specialty: no tooth or specialty marks here, those
 * belong inside their own modules. A destination whose new
 * screen is not built yet is listed as coming soon instead of linking to a
 * placeholder. The list is the server's, and every route checks again.
 *
 * A clean white column; the current page is a pill in the Home banner's teal-to-blue. `compact` is the tablet's
 * rail: the same destinations as icon over a short name.
 * `inDrawer` leaves room in the header for the drawer's close button.
 *
 * The column scrolls as one only when the window is too short to hold it; nothing is ever hidden.
 */
export function Sidebar({ clinic, links, currentUrl, onNavigate, inDrawer = false, compact = false, onToggleRail }: { clinic: ClinicContextProps; links: PortalLinks; currentUrl: string; onNavigate?: () => void; inDrawer?: boolean; compact?: boolean; onToggleRail?: () => void }) {
  const name = clinicDisplayName(clinic);
  const groups = groupsOf(clinic.navigation);
  const currentKey = currentKeyOf(clinic.navigation, currentUrl);
  const [folded, toggleFolded] = useFoldedGroups();
  // Only a grouped sidebar (the owner's) folds; the plain Main / Manage list of everyone else stays as it was.
  const foldable = groups.length > 2;
  // The branch being worked, from the server's active branch (its display name, else its name). With one branch,
  // only a name somebody chose is worth saying — not provisioning's fallback (`name_is_default`); with several, always.
  // With none: the owner's all-branches view says so; anyone else shows no branch rather than a made-up one.
  const branch = clinic.active_branch;
  const branchName = branch
    ? clinic.accessible_branch_count > 1 || !branch.name_is_default
      ? branch.display_name?.trim() || branch.name
      : null
    : clinic.is_owner && clinic.accessible_branch_count > 1
      ? 'All branches'
      : null;

  return (
    <div
      className={cn('flex h-full flex-col overflow-y-auto overscroll-contain bg-white text-cx-nav-ink [scrollbar-width:none] [&::-webkit-scrollbar]:hidden', !inDrawer && 'border-r border-[#E6EDF3]')}
    >
      {/* The wordmark: type alone, no symbol, level with the middle of the top bar. */}
      <div className={cn('flex shrink-0 items-center', inDrawer ? 'h-16' : 'h-[60px] pt-2', compact ? 'flex-col justify-center gap-1 px-1' : 'px-4', inDrawer && 'pr-16')}>
        <span className={cn('font-bold leading-none tracking-[-0.02em] text-[#0F766E]', compact ? 'text-[13px]' : 'text-[19px]')}>OralCares</span>
        {onToggleRail && !inDrawer && (
          <button
            type="button"
            onClick={onToggleRail}
            aria-label={compact ? 'Expand the sidebar' : 'Collapse the sidebar to icons'}
            className={cn('hidden h-9 w-9 shrink-0 items-center justify-center rounded-lg text-cx-nav-muted hover:bg-[#F0F9FA] hover:text-[#0F766E] lg:flex', FOCUS, !compact && 'ml-auto')}
          >
            {compact ? <PanelLeftOpen className="h-[18px] w-[18px]" strokeWidth={1.75} aria-hidden="true" /> : <PanelLeftClose className="h-[18px] w-[18px]" strokeWidth={1.75} aria-hidden="true" />}
          </button>
        )}
      </div>

      <Tooltip.Provider delayDuration={150}>
        <nav aria-label="Main" className={cn('flex-1 pb-4', compact ? 'px-2' : 'px-2.5')}>
          {groups.map((group, index) => {
            const holdsCurrent = group.items.some((item) => item.key === currentKey);
            const open = !foldable || compact || holdsCurrent || !folded.includes(group.key);

            return (
              <div key={group.key} className={cn(index > 0 && (compact ? 'mt-3 border-t border-[#EAF0F5] pt-3' : foldable ? 'mt-2' : 'mt-4'))}>
                {!compact &&
                  (foldable ? (
                    <button
                      type="button"
                      onClick={() => !holdsCurrent && toggleFolded(group.key)}
                      aria-expanded={open}
                      aria-controls={`sidebar-group-${group.key}`}
                      className={cn('flex w-full items-center justify-between rounded-lg px-2.5 py-1 text-left text-[10.5px] font-semibold uppercase tracking-[0.1em] text-[#6B7A8C] hover:text-[#0F766E]', FOCUS)}
                    >
                      {group.label}
                      <ChevronDown aria-hidden="true" className={cn('h-3.5 w-3.5 motion-safe:transition-transform', !open && '-rotate-90')} strokeWidth={2} />
                    </button>
                  ) : (
                    <p className="px-2.5 pb-1.5 text-[10.5px] font-semibold uppercase tracking-[0.1em] text-[#8A97A8]">{group.label}</p>
                  ))}
                {open && (
                  <ul id={`sidebar-group-${group.key}`} className="mt-0.5 space-y-0.5">
                    {group.items.map((item) => (
                      <li key={item.key}>
                        <SidebarItem item={item} compact={compact} current={item.key === currentKey} onNavigate={onNavigate} />
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            );
          })}
        </nav>
      </Tooltip.Provider>

      {/* The clinic being worked, from the server's clinic and branch context; the plan only when it needs the owner. */}
      {!compact && <ClinicIdentity
        clinic={clinic}
        links={links}
        name={name}
        branchName={branchName}
        supportHref={clinic.navigation.find((item) => item.key === 'support' && item.available)?.href ?? null}
      />}
    </div>
  );
}

/**
 * One destination: a line icon and its name. In the rail it is the icon alone, named by a tooltip (and for screen
 * readers). A page not built yet is muted with a small "Soon" tag and is not a link.
 */
function SidebarItem({ item, current, compact, onNavigate }: { item: NavDestination; current: boolean; compact: boolean; onNavigate?: () => void }) {
  const Icon = iconFor(item.icon);
  const name = item.sidebar_label || item.label;
  const base = cn('flex w-full rounded-lg font-medium', compact ? 'mx-auto h-11 w-11 items-center justify-center' : 'h-9 items-center gap-2.5 px-2.5 text-[13px]');
  const tile = <Icon aria-hidden="true" className="h-[17px] w-[17px] shrink-0" strokeWidth={1.75} />;
  const label = compact ? <span className="sr-only">{name}</span> : <span className="min-w-0 flex-1 truncate">{name}</span>;

  const entry =
    !item.available || item.href === null ? (
      <span aria-disabled="true" title={compact ? undefined : `${name}: coming soon`} className={cn(base, 'cursor-default text-cx-nav-muted opacity-60')}>
        {tile}
        {label}
        {!compact && <span className="rounded-full bg-[#EEF2F7] px-2 py-0.5 text-[10.5px]">Soon</span>}
      </span>
    ) : (
      <Link
        href={item.href}
        onClick={onNavigate}
        aria-current={current ? 'page' : undefined}
        title={compact ? undefined : name}
        className={cn(base, FOCUS, 'motion-safe:transition-colors motion-safe:duration-150', current ? 'bg-gradient-to-r from-[#0F766E] to-[#0891B2] font-semibold text-white shadow-[0_12px_20px_-12px_#0891B2]' : 'text-[#334155] hover:bg-[#F0F9FA] hover:text-[#0F766E]')}
      >
        {tile}
        {label}
      </Link>
    );

  if (!compact) {
    return entry;
  }

  return (
    <Tooltip.Root>
      <Tooltip.Trigger asChild>{entry}</Tooltip.Trigger>
      <Tooltip.Portal>
        <Tooltip.Content side="right" sideOffset={10} className="z-[70] rounded-lg bg-cx-navy px-2.5 py-1.5 text-[12px] font-semibold text-white shadow-cx-raised">
          {!item.available || item.href === null ? `${name}: coming soon` : name}
        </Tooltip.Content>
      </Tooltip.Portal>
    </Tooltip.Root>
  );
}

/** Days left as a person says them. */
function daysLeft(days: number | null): string | null {
  if (days === null) {
    return null;
  }

  return days === 0 ? 'ends today' : days === 1 ? '1 day left' : `${days} days left`;
}

/** The plan's one line: what the state is until when, in the resolver's own terms; no date is invented. */
function subscriptionLine(subscription: OwnerSubscription): string {
  const date = subscription.ends_on ? new Date(`${subscription.ends_on}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : null;
  const left = daysLeft(subscription.days_remaining);
  const join = (lead: string) => [lead, left].filter(Boolean).join(' · ');

  switch (subscription.state) {
    case 'active':
      return date ? join(`Paid until ${date}`) : 'No end date on record';
    case 'trial':
      return date ? join(`Trial ends ${date}`) : 'Trial';
    case 'grace':
      return date ? join(`Access ends ${date}`) : 'Grace period';
    case 'lapsed':
      return 'Access has ended';
    default:
      return 'No subscription on record';
  }
}

/**
 * Whether the plan needs the owner now: a grace period, a lapsed plan, or a
 * term (paid or trial) ending within 14 days. Anything else, including no
 * plan on record, is the Command Center's Plan card to explain, not a warning
 * to repeat on every page.
 */
function planNeedsOwner(subscription: OwnerSubscription | null): boolean {
  return (
    subscription !== null &&
    (subscription.state === 'grace' ||
      subscription.state === 'lapsed' ||
      ((subscription.state === 'active' || subscription.state === 'trial') && subscription.days_remaining !== null && subscription.days_remaining <= 14))
  );
}

/** The plan in one quiet line for the owner when nothing is wrong (a term with days left); null otherwise. */
function planNote(subscription: OwnerSubscription | null): string | null {
  if (subscription === null || planNeedsOwner(subscription) || (subscription.state !== 'active' && subscription.state !== 'trial') || subscription.days_remaining === null) {
    return null;
  }

  return [subscription.plan ?? (subscription.state === 'trial' ? 'Trial' : 'Plan'), daysLeft(subscription.days_remaining)].filter(Boolean).join(' · ');
}

/** What the clinic practises, as words (never a mark): the registry's keys, named for people. */
const SPECIALTY_NAMES: Record<string, string> = { dental: 'Dental', physiotherapy: 'Physiotherapy' };

function specialtyName(key: string): string {
  return SPECIALTY_NAMES[key] ?? key.replace(/[_-]+/g, ' ').replace(/^\w/, (letter) => letter.toUpperCase());
}

/**
 * The foot of the sidebar: the clinic as one of the dashboard's cards — its
 * own logo where it has one, its name, the branch, and what it practises as
 * small pastel words. Where there is more than one branch to work in, the card
 * is also the way to change it (the top bar's branch list, opening upward).
 * Below it, for the owner: one warning in amber or rose with the way to ask
 * support when the plan needs them (`planNeedsOwner`), else the plan's days
 * left in one quiet line. On a short window the card keeps only the essentials.
 */
export function ClinicIdentity({
  popoverSide = 'top',
  clinic,
  links,
  name,
  branchName,
  supportHref,
}: {
  clinic: ClinicContextProps;
  links: PortalLinks;
  name: string;
  branchName: string | null;
  supportHref: string | null;
  popoverSide?: 'top' | 'bottom';
}) {
  const [choosing, setChoosing] = useState(false);
  const dental = useDentalGreeting();
  const subscription = clinic.owner_subscription ?? null;
  const warning = planNeedsOwner(subscription) ? subscription : null;
  const severe = warning !== null && (warning.state === 'lapsed' || warning.state === 'grace');
  const note = planNote(subscription);
  const switchable = clinic.accessible_branch_count > 1;

  const body = (
    <>
      {/* The clinic's own logo where it has one; otherwise a plain building mark on the dashboard's wash, never a medical symbol. */}
      <span
        className="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-gradient-to-br from-[#E8F5F4] via-[#F3F1FE] to-[#E6F6F2] ring-1 ring-inset ring-[#E2E4F6] [@media(max-height:700px)]:h-9 [@media(max-height:700px)]:w-9"
        aria-hidden="true"
      >
        {clinic.logo_url ? <img src={clinic.logo_url} alt="" className="h-full w-full bg-white object-contain p-1" /> : <Building2 className="h-5 w-5 text-cx-nav-blue" strokeWidth={1.75} />}
      </span>
      <span className="min-w-0 flex-1 text-left">
        <span className="line-clamp-2 break-words text-[13.5px] font-semibold leading-[1.3] text-cx-nav-ink" title={name}>
          <span className="sr-only">Clinic: </span>
          {name}
        </span>
        {branchName && (
          <span className="mt-0.5 flex min-w-0 items-center gap-1 text-[12px] text-cx-nav-muted" title={branchName}>
            <MapPin className="h-3 w-3 shrink-0" strokeWidth={1.75} aria-hidden="true" />
            <span className="sr-only">Branch: </span>
            <span className="truncate">{branchName}</span>
          </span>
        )}
        {clinic.specialties.length > 0 && (
          <span className="mt-1.5 flex flex-wrap gap-1 [@media(max-height:700px)]:hidden">
            <span className="sr-only">Practises: </span>
            {clinic.specialties.map((key) => (
              <span key={key} className={cn('rounded-full px-2 py-px text-[11px] font-semibold', TONE[specialtyTone(key)].soft, TONE[specialtyTone(key)].ink)}>
                {specialtyName(key)}
              </span>
            ))}
          </span>
        )}
      </span>
    </>
  );

  return (
    <section aria-label="Clinic" className="shrink-0 space-y-2 p-3">
      {warning && (
        <div role="status" className={cn('rounded-lg px-3 py-2.5', severe ? 'bg-cx-rose-bg' : 'bg-cx-amber-bg')}>
          <p className={cn('flex items-center gap-1.5 text-[12.5px] font-semibold', severe ? 'text-cx-rose-ink' : 'text-cx-amber-ink')}>
            <AlertTriangle className="h-3.5 w-3.5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
            <span className="min-w-0 truncate">{warning.plan ?? 'Plan'}</span>
          </p>
          <p className="mt-0.5 text-[12px] leading-snug text-cx-text-2">{subscriptionLine(warning)}</p>
          {supportHref && (
            <Link href={supportHref} className={cn('-mb-2 inline-flex min-h-11 items-center rounded text-[12px] font-semibold text-cx-nav-teal-strong hover:underline', FOCUS)}>
              Ask support about your plan
            </Link>
          )}
        </div>
      )}

      {switchable ? (
        <Popover.Root open={choosing} onOpenChange={setChoosing}>
          <Popover.Trigger
            aria-label={`${name}${branchName ? `, ${branchName}` : ''}. Change branch`}
            className={cn(
              'group flex w-full items-center gap-3 rounded-2xl p-3 motion-safe:transition-shadow motion-safe:duration-150 hover:shadow-[0_1px_2px_rgba(15,23,42,0.06),0_14px_28px_-18px_rgba(23,59,96,0.5)] data-[state=open]:ring-cx-nav-blue/40 [@media(max-height:700px)]:p-2.5',
              CARD,
              FOCUS,
            )}
          >
            {body}
            <ChevronsUpDown className="h-4 w-4 shrink-0 text-cx-nav-muted motion-safe:transition-colors group-hover:text-cx-nav-blue" strokeWidth={1.75} aria-hidden="true" />
          </Popover.Trigger>
          <Popover.Portal>
            <Popover.Content
              side={popoverSide}
              align="start"
              sideOffset={8}
              collisionPadding={16}
              className={cn('z-[60] w-[min(320px,calc(100vw-32px))] rounded-2xl border border-cx-nav-line bg-white shadow-cx-raised focus:outline-none motion-safe:animate-in motion-safe:fade-in-0 motion-safe:slide-in-from-bottom-1', dental && 'apple-sheet apple-branches')}
            >
              <BranchList clinic={clinic} links={links} onDone={() => setChoosing(false)} />
            </Popover.Content>
          </Popover.Portal>
        </Popover.Root>
      ) : (
        <div className={cn('flex items-center gap-3 rounded-2xl p-3 [@media(max-height:700px)]:p-2.5', CARD)}>{body}</div>
      )}

      {note && (
        <p className="flex items-center gap-1.5 px-1 text-[11.5px] text-cx-nav-muted [@media(max-height:700px)]:hidden">
          <CalendarClock className="h-3.5 w-3.5 shrink-0" strokeWidth={1.75} aria-hidden="true" />
          <span className="sr-only">Plan: </span>
          <span className="truncate">{note}</span>
        </p>
      )}
    </section>
  );
}
