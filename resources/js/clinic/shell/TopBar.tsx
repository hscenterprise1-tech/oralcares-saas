import { Link } from '@inertiajs/react';
import { LifeBuoy, Menu as MenuIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { isCurrent, useNavigation } from '../context';
import type { AuthUser, ClinicContextProps, PortalLinks } from '../types';
import { AccountMenu } from './AccountMenu';
import { BAR_BUTTON } from './bar';
import { BranchSwitcher } from './BranchSwitcher';
import { GlobalSearch } from './GlobalSearch';
import { ModeChip } from './ModeChip';
import { NewMenu } from './NewMenu';
import { NotificationsMenu } from './NotificationsMenu';

/** The way to OralCares support, beside the bell. A phone finds it in the account menu instead. */
function SupportLink({ href, currentUrl }: { href: string; currentUrl: string }) {
  const current = isCurrent(href, currentUrl);

  return (
    <Link href={href} aria-label="Support" title="Support" aria-current={current ? 'page' : undefined} className={cn(BAR_BUTTON, 'max-sm:hidden', current && 'bg-white/[0.3]')}>
      <LifeBuoy className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
    </Link>
  );
}

/**
 * The portal's top bar, floating over the page in the hospital's deep teal,
 * left to right: the branch, when there is a choice to make; the one search,
 * which takes the room there is; "New"; Support and notifications; and the
 * account. Where the sidebar is hidden (tablet, phone) the wordmark stands
 * beside the menu button instead.
 *
 * It sits on the same 1560px measure as the page below it, so its edges line up
 * with the page's cards. Below md the search takes its own row under the bar;
 * that row is not part of the sticky bar, so on a phone it scrolls away with
 * the page.
 *
 * A member who works in one branch never sees a branch control: the server
 * keeps their branch as the session's context. The selector appears only
 * when they may open more than one, or as a warning when they have none.
 */
export function TopBar({ clinic, user, links, onOpenMenu, currentUrl, menuOnTablet = false }: { clinic: ClinicContextProps; user: AuthUser; links: PortalLinks; onOpenMenu: () => void; currentUrl: string; menuOnTablet?: boolean }) {
  const showsBranch = clinic.accessible_branch_count > 1 || !clinic.active_branch;
  const support = useNavigation().find((item) => item.key === 'support' && item.available && item.href !== null);

  return (
    <>
      {/* The page's colour behind the floating bar, so what scrolls under it never shows around its corners. */}
      <header className="sticky top-0 z-30 bg-gradient-to-b from-[#F4F8FB] from-70% to-[#F4F8FB]/0 px-3 pb-1.5 pt-2 sm:px-4 md:pt-3 lg:px-5">
        <div className="mx-auto flex h-16 w-full max-w-[1560px] items-center gap-1.5 rounded-[22px] bg-[linear-gradient(105deg,#0A3F4E_0%,#0E5F68_52%,#0F766E_100%)] px-2.5 text-white shadow-[0_18px_30px_-20px_rgba(6,63,78,0.85)] sm:gap-3 sm:px-3">
          <button type="button" onClick={onOpenMenu} aria-label="Open navigation" aria-haspopup="dialog" className={cn(BAR_BUTTON, menuOnTablet ? 'lg:hidden' : 'md:hidden')}>
            <MenuIcon className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
          </button>
          {/* Without the sidebar, the bar says where you are; a branch choice (or an owner-doctor's mode) takes that place. */}
          <span className={cn('shrink-0 pl-1 text-[18px] font-bold leading-none tracking-[-0.02em] text-white md:hidden', showsBranch && 'hidden', clinic.owner_mode.available && 'max-sm:hidden')} aria-hidden="true">
            OralCares
          </span>
          {showsBranch && (
            <div className="flex min-w-0 shrink md:max-w-[165px] lg:max-w-[240px] lg:shrink-0">
              <BranchSwitcher clinic={clinic} links={links} />
            </div>
          )}
          {/* On a tablet the field gives way so the bar never pushes the page sideways; its label still names every target. */}
          <GlobalSearch compact className="hidden min-w-0 max-w-[560px] flex-1 md:block lg:min-w-[200px]" />
          <div className="ml-auto flex shrink-0 items-center gap-1.5 sm:gap-2.5">
            <ModeChip clinic={clinic} links={links} />
            <NewMenu clinic={clinic} />
            {support?.href && <SupportLink href={support.href} currentUrl={currentUrl} />}
            <NotificationsMenu links={links} />
            <AccountMenu user={user} clinic={clinic} links={links} />
          </div>
        </div>
      </header>
      {/* Below md the search takes its own row rather than squeezing the bar; it scrolls with the page. */}
      <div className="px-3 pt-1 sm:px-4 md:hidden">
        <GlobalSearch compact />
      </div>
    </>
  );
}
