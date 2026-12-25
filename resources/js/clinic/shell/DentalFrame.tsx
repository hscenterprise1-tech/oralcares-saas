import { useEffect, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import * as Tooltip from '@radix-ui/react-tooltip';
import { Menu as MenuIcon, Plus, RotateCcw, Search, UserPlus } from 'lucide-react';
import { cn } from '@/lib/utils';
import { clinicDisplayName, isCurrent } from '../context';
import type { AuthUser, ClinicContextProps, NavDestination, PortalLinks } from '../types';
import { iconFor } from '../ui/visuals';
import { AccountMenu } from './AccountMenu';
import { BAR_BUTTON } from './bar';
import { BranchSwitcher } from './BranchSwitcher';
import { GlobalSearch } from './GlobalSearch';
import { ModeChip } from './ModeChip';
import { useIntake } from './IntakeContext';
import { NewMenu, useNewActions } from './NewMenu';
import { NotificationsMenu } from './NotificationsMenu';
import { ClinicIdentity, currentKeyOf, groupsOf } from './Sidebar';

/*
 * A dental clinic's frame, in Apple's manner: a floating sidebar panel with the clinic at its head and each place in
 * its own coloured square, a flat frosted navigation bar with the page's name, and a floating tab bar on a phone.
 * What is listed comes from the server, exactly as in the shared frame; physiotherapy keeps that one.
 */

const FOCUS = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0F766E]';
const GLASS = 'border border-black/[0.06] bg-white/90 backdrop-blur-2xl backdrop-saturate-150';
const THREE_LINES = 'h-11 w-10 shrink-0 place-items-center rounded-full text-[#1D1D1F] hover:bg-black/[0.05]';
const SQUARES = ['bg-[#0A84FF]', 'bg-[#30D158]', 'bg-[#FF9F0A]', 'bg-[#BF5AF2]', 'bg-[#FF375F]', 'bg-[#5E5CE6]', 'bg-[#40C8E0]', 'bg-[#AC8E68]'];

/** Each place keeps one colour, by its position in the server's list, so neighbours never match. */
function squareAt(index: number): string {
  return SQUARES[index % SQUARES.length];
}

export function DentalSidebar({ clinic, links, currentUrl, onNavigate, inDrawer = false, compact = false }: { clinic: ClinicContextProps; links: PortalLinks; currentUrl: string; onNavigate?: () => void; inDrawer?: boolean; compact?: boolean; onToggleRail?: () => void }) {
  const groups = groupsOf(clinic.navigation);
  const currentKey = currentKeyOf(clinic.navigation, currentUrl);
  const places = groups.flatMap((group) => group.items.map((item) => item.key));
  const branch = clinic.active_branch;
  const branchName = branch ? (clinic.accessible_branch_count > 1 || !branch.name_is_default ? branch.display_name?.trim() || branch.name : null) : null;

  return (
    <div className={cn('h-full', inDrawer ? 'bg-white' : 'pb-3 pl-3')}>
      <div className={cn('flex h-full flex-col overflow-hidden', !inDrawer && 'rounded-[22px] border border-black/[0.06] bg-white shadow-[0_14px_34px_-24px_rgba(0,0,0,0.45)]')}>
        {/* The drawer covers the bar, so it carries the name itself; elsewhere the bar above does. */}
        {inDrawer && <span className="flex h-16 shrink-0 items-center border-b border-[#E5E5EA] pl-5 text-[20px] font-bold tracking-[-0.03em] text-[#0F766E]">OralCares</span>}

        <Tooltip.Provider delayDuration={150}>
          {/* Registering a patient is the front desk's main job: it is one click from every page, above the places. The drawer on a phone or tablet has the raised "+" in the tab bar instead. */}
          {!inDrawer && <StartCase compact={compact} />}
          <nav aria-label="Main" className={cn('min-h-0 flex-1 overflow-y-auto overscroll-contain py-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden', compact ? 'px-2' : 'px-3')}>
            {groups.map((group, index) => (
              <div key={group.key} className={cn(index > 0 && 'mt-4')}>
                {!compact && <p className="px-3 pb-1.5 text-[12px] font-semibold text-[#86868B]">{group.label}</p>}
                <ul className="space-y-1">
                  {group.items.map((item) => (
                    <li key={item.key}>
                      <Place item={item} square={squareAt(places.indexOf(item.key))} current={item.key === currentKey} compact={compact} onNavigate={onNavigate} />
                    </li>
                  ))}
                </ul>
              </div>
            ))}
          </nav>
        </Tooltip.Provider>

        {/* The clinic at the foot; it also changes the branch. */}
        {!compact && (
          <div className="shrink-0 border-t border-black/[0.06]">
            <ClinicIdentity clinic={clinic} links={links} name={clinicDisplayName(clinic)} branchName={branchName} supportHref={clinic.navigation.find((item) => item.key === 'support' && item.available)?.href ?? null} />
          </div>
        )}

      </div>
    </div>
  );
}

/** New case and Repeat case at the head of the sidebar, for whoever the server lets start one here (the front office). */
function StartCase({ compact }: { compact: boolean }) {
  const intake = useIntake();

  if (!intake.available) {
    return null;
  }

  if (compact) {
    const mode = intake.canRegister ? 'new' : 'repeat';
    const label = intake.canRegister ? 'New case' : 'Repeat case';

    return (
      <div className="shrink-0 px-2 pt-3">
        <Tooltip.Root>
          <Tooltip.Trigger asChild>
            <button type="button" onClick={() => intake.open(mode)} aria-label={label} className={cn('mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-[#0F766E] text-white shadow-[0_8px_18px_-8px_rgba(15,118,110,0.7)] hover:bg-[#0B5F5B]', FOCUS)}>
              <Plus className="h-6 w-6" strokeWidth={2.4} aria-hidden="true" />
            </button>
          </Tooltip.Trigger>
          <Tooltip.Portal>
            <Tooltip.Content side="right" sideOffset={10} className="z-[70] rounded-lg bg-[#1D1D1F] px-2.5 py-1.5 text-[12px] font-semibold text-white">
              {label}
            </Tooltip.Content>
          </Tooltip.Portal>
        </Tooltip.Root>
      </div>
    );
  }

  return (
    <div className="shrink-0 space-y-2 px-3 pt-3">
      {intake.canRegister && (
        <button type="button" onClick={() => intake.open('new')} className={cn('flex h-12 w-full items-center justify-center gap-2 rounded-2xl bg-[#0F766E] text-[14.5px] font-semibold text-white shadow-[0_10px_20px_-10px_rgba(15,118,110,0.75)] hover:bg-[#0B5F5B]', FOCUS)}>
          <UserPlus className="h-[18px] w-[18px]" strokeWidth={2.2} aria-hidden="true" />
          New case
        </button>
      )}
      <button type="button" onClick={() => intake.open('repeat')} className={cn('flex h-11 w-full items-center justify-center gap-2 rounded-2xl bg-[#0F766E]/[0.09] text-[14px] font-semibold text-[#0B5F5B] hover:bg-[#0F766E]/[0.15]', FOCUS)}>
        <RotateCcw className="h-4 w-4" strokeWidth={2.2} aria-hidden="true" />
        Repeat case
      </button>
    </div>
  );
}

function Place({ item, square, current, compact, onNavigate }: { item: NavDestination; square: string; current: boolean; compact: boolean; onNavigate?: () => void }) {
  const Icon = iconFor(item.icon);
  const name = item.sidebar_label || item.label;
  const base = cn('flex items-center rounded-2xl text-[14.5px]', compact ? 'mx-auto h-12 w-12 justify-center' : 'h-12 w-full gap-3 px-2.5');
  const body = (
    <>
      <span aria-hidden="true" className={cn('grid h-8 w-8 shrink-0 place-items-center rounded-[10px] text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.35)]', square)}>
        <Icon className="h-[18px] w-[18px]" strokeWidth={2} />
      </span>
      {compact ? <span className="sr-only">{name}</span> : <span className="min-w-0 flex-1 truncate">{name}</span>}
    </>
  );
  const entry =
    !item.available || item.href === null ? (
      <span aria-disabled="true" className={cn(base, 'font-medium text-[#86868B] opacity-60')}>
        {body}
      </span>
    ) : (
      <Link href={item.href} onClick={onNavigate} aria-current={current ? 'page' : undefined} className={cn(base, FOCUS, current ? 'bg-[#0F766E]/[0.12] font-semibold text-[#0B5F5B]' : 'font-medium text-[#1D1D1F] hover:bg-black/[0.04]')}>
        {body}
      </Link>
    );

  if (!compact) {
    return entry;
  }

  return (
    <Tooltip.Root>
      <Tooltip.Trigger asChild>{entry}</Tooltip.Trigger>
      <Tooltip.Portal>
        <Tooltip.Content side="right" sideOffset={10} className="z-[70] rounded-lg bg-[#1D1D1F] px-2.5 py-1.5 text-[12px] font-semibold text-white">
          {name}
        </Tooltip.Content>
      </Tooltip.Portal>
    </Tooltip.Root>
  );
}

export function DentalTopBar({ clinic, user, links, onOpenMenu, onToggleRail, railOnly = false }: { clinic: ClinicContextProps; user: AuthUser; links: PortalLinks; onOpenMenu: () => void; onToggleRail: () => void; railOnly?: boolean }) {
  const home = clinic.navigation.find((item) => item.available && item.href !== null)?.href ?? '#';

  return (
    <header className="clinic-bar fixed inset-x-3 top-3 z-30 rounded-[22px] border border-black/[0.06] bg-white shadow-[0_14px_34px_-24px_rgba(0,0,0,0.45)]">
      <div className="flex h-16 items-center gap-1 pr-2 sm:pr-3">
        {/* The name sits in the sidebar's own column, so the two share one dividing line. */}
        <div className={cn('flex h-full shrink-0 items-center gap-1 pl-2 sm:gap-2 sm:pl-3', !railOnly && 'lg:w-[240px]')}>
          {/* The three lines: a phone or tablet opens the sidebar over the page; a laptop hides it and brings it back. */}
          <button type="button" onClick={onOpenMenu} aria-label="Open navigation" aria-haspopup="dialog" className={cn(THREE_LINES, 'grid lg:hidden', FOCUS)}>
            <MenuIcon className="h-[22px] w-[22px]" strokeWidth={1.75} aria-hidden="true" />
          </button>
          <button type="button" onClick={onToggleRail} aria-label={railOnly ? 'Show the sidebar' : 'Hide the sidebar'} aria-expanded={!railOnly} className={cn(THREE_LINES, 'hidden lg:grid', FOCUS)}>
            <MenuIcon className="h-[22px] w-[22px]" strokeWidth={1.75} aria-hidden="true" />
          </button>
          <Link href={home} className={cn('rounded-lg text-[19px] font-bold tracking-[-0.035em] text-[#0F766E] sm:text-[23px]', FOCUS)}>
            OralCares
          </Link>
        </div>
        <div className="ml-auto flex min-w-0 flex-1 items-center justify-end gap-1 sm:gap-2 lg:pl-1.5">
          {/* From a laptop up the field is typed into where it is; a tablet or phone has no room, so it opens from an icon. */}
          <GlobalSearch className="mr-auto hidden w-full max-w-[640px] lg:block" />
          <SearchButton />
          {!clinic.active_branch && !clinic.is_owner && <BranchSwitcher clinic={clinic} links={links} />}
          <ModeChip clinic={clinic} links={links} />
          {/* Below a laptop the raised "+" in the tab bar is the same menu. */}
          <span className="hidden lg:contents">
            <NewMenu clinic={clinic} />
          </span>
          <NotificationsMenu links={links} />
          <AccountMenu user={user} clinic={clinic} links={links} />
        </div>
      </div>
    </header>
  );
}

/** The search stays closed until it is wanted: the button, or Ctrl+K / ⌘K. */
function SearchButton() {
  const [open, setOpen] = useState(false);
  const button = useRef<HTMLButtonElement>(null);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && button.current?.offsetParent) {
        event.preventDefault();
        setOpen(true);
      }
    };
    document.addEventListener('keydown', onKey);

    return () => document.removeEventListener('keydown', onKey);
  }, []);

  return (
    <Dialog.Root open={open} onOpenChange={setOpen}>
      <Dialog.Trigger ref={button} aria-label="Search" title="Search" className={cn('ml-auto grid h-11 w-11 shrink-0 place-items-center rounded-full text-[#1D1D1F] hover:bg-black/[0.05] lg:hidden', FOCUS)}>
        <Search className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
      </Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 z-40 bg-black/30 backdrop-blur-sm" />
        <Dialog.Content aria-describedby={undefined} className="fixed left-1/2 top-[12vh] z-50 w-[min(560px,calc(100vw-24px))] -translate-x-1/2 rounded-3xl bg-white p-3 shadow-[0_30px_70px_-30px_rgba(0,0,0,0.5)] focus:outline-none">
          <Dialog.Title className="sr-only">Search</Dialog.Title>
          <GlobalSearch onChosen={() => setOpen(false)} />
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}

/** The phone and tablet tab bar, app style: icons only, for the first five places. The rest are behind the three lines. */
export function DentalDock({ clinic, currentUrl }: { clinic: ClinicContextProps; currentUrl: string }) {
  // Whoever may start something (a case, a booking, a payment) gets a raised "+" in the middle, so four places remain around it.
  const canStart = useNewActions(clinic).length > 0;
  const items = clinic.navigation.filter((item) => item.section === 'main' && item.available && item.href !== null).slice(0, canStart ? 4 : 5);
  const middle = Math.ceil(items.length / 2);

  const place = (item: NavDestination) => {
    const Icon = iconFor(item.icon);
    const current = isCurrent(item.href as string, currentUrl);
    const name = item.sidebar_label || item.label;

    return (
      <Link key={item.key} href={item.href as string} prefetch aria-label={name} title={name} aria-current={current ? 'page' : undefined} className={cn('grid h-12 min-w-0 flex-1 place-items-center rounded-full transition duration-200 active:scale-90', current ? 'bg-[#0F766E] text-white' : 'text-[#3A3A3C]', FOCUS)}>
        <Icon className="h-6 w-6" strokeWidth={current ? 2.3 : 1.9} aria-hidden="true" />
      </Link>
    );
  };

  return (
    <div role="navigation" aria-label="Quick" className="pointer-events-none fixed inset-x-0 bottom-0 z-20 bg-gradient-to-t from-[#F2F2F7] from-40% to-[#F2F2F7]/0 px-4 pb-[calc(env(safe-area-inset-bottom)+10px)] pt-5 lg:hidden">
      <div className={cn(GLASS, 'pointer-events-auto mx-auto flex max-w-[420px] items-center gap-1 rounded-full p-1.5 shadow-[0_14px_34px_-14px_rgba(0,0,0,0.4)]')}>
        {items.slice(0, middle).map(place)}
        {canStart && (
          <span className="mx-1 flex shrink-0 justify-center">
            <NewMenu clinic={clinic} variant="dock" />
          </span>
        )}
        {items.slice(middle).map(place)}
      </div>
    </div>
  );
}
