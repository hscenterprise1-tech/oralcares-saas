import React from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Search, Plus, Bell, Menu, X, Settings, ChevronDown, UserRound, LogOut, Clock, CalendarCheck, ShieldCheck, MessageCircle } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { mayPrefetch } from './mayPrefetch';
import { CrmCanvas } from './CrmCanvas';
import { CrmCommandPalette } from './CrmCommandPalette';
import { CrmFlash } from './CrmFlash';
import { CrmNotificationBell } from './CrmNotificationBell';
import { CrmMessagesPopup } from './CrmMessagesPopup';
import { CrmModuleNav, moduleLabel, useCompanyModules } from './CrmModuleNav';
import { useNavAuthorization } from '@/hooks/useNavAuthorization';
import { CRM_DESTINATIONS, allCreate, moduleSettingsHref } from '@/ovs/layouts/sidebar-configs';
import { navMatchLength } from '@/ovs/layouts/sidebar-configs';
import type { ModuleNavItem } from '@/ovs/layouts/sidebar-configs';

/**
 * The CRM application shell.
 *
 * Two pieces of chrome:
 *
 *   - a translucent top bar carrying brand, the company module menu, and
 *     identity
 *   - a gradient mesh ground behind it
 *
 * The module menu is the whole company, not just the CRM: it reads the same
 * EXECUTIVE_NAV_GROUPS config the sidebar does, and each module reveals its
 * own contents on hover. Items are filtered by the user's permissions, so the
 * menu can never offer a surface the backend would refuse.
 */

/**
 * Board-level jumps that apply anywhere in the CRM — the floating left rail.
 *
 * Each tool carries its own hue, matching the destination's colour elsewhere in
 * the product, so the rail reads as a colour key rather than a row of grey
 * glyphs. The active tool inverts to ink instead.
 */
export interface ShellRailTool {
  icon: LucideIcon;
  label: string;
  href: string;
  hue: string;
  /** Other paths this tool owns, so its pages' children still light it. */
  also?: string[];
}

export interface ShellCreateItem {
  group?: string;
  label: string;
  href: string;
  icon: LucideIcon;
  permission: string;
}

/*
 * The rail is CRM_DESTINATIONS, projected — not a second copy of it.
 *
 * It had drifted into a longer, competing menu: Demos, Documents and Teams were
 * reachable here and nowhere else, so the product presented two navigations
 * that disagreed. Deriving both this and the palette from one constant is what
 * makes that class of drift impossible rather than merely fixed once.
 */
const CRM_RAIL: ShellRailTool[] = CRM_DESTINATIONS.map((destination) => ({
  icon: destination.icon as LucideIcon,
  label: destination.label,
  href: destination.href,
  hue: destination.hue,
  also: destination.also,
}));

/**
 * The reader's own things, reached from the avatar rather than from a module.
 *
 * Neither is a business destination: Profile is the account you are signed in
 * with, and the inbox is what the platform has sent you. They sat in the ADMIN
 * dropdown, which is how a personal setting ended up filed beside Packages.
 */
const ACCOUNT_LINKS: { label: string; href: string; icon: LucideIcon }[] = [
  { label: 'My profile', href: '/profile', icon: UserRound },
  { label: 'My space', href: '/company/me', icon: CalendarCheck },
  { label: 'Notification preferences', href: '/notifications/preferences', icon: Bell },
  { label: 'Two-factor sign-in', href: '/company/account/two-factor', icon: ShieldCheck },
];

/* Every create action in the product, grouped by module; the menu filters them by permission. */
const CRM_CREATE: ShellCreateItem[] = allCreate();

interface ShellPageProps {
  crm?: {
    is_manager?: boolean;
  };
  auth?: { user?: { name?: string; email?: string; role?: string; roles?: string[]; permissions?: string[] } };
  myDay?: { open: boolean } | null;
  [key: string]: unknown;
}

/** Circular icon control — the reference language's secondary button. */
export function CrmIconButton({
  icon: Icon,
  label,
  onClick,
  href,
  tone = 'default',
  size = 'md',
  badge,
  className,
}: {
  icon: LucideIcon;
  label: string;
  onClick?: () => void;
  href?: string;
  tone?: 'default' | 'ink' | 'ghost';
  size?: 'sm' | 'md' | 'lg';
  badge?: boolean;
  className?: string;
}) {
  const classes = cn(
    'relative inline-flex shrink-0 items-center justify-center rounded-full transition-all',
    size === 'sm' && 'h-8 w-8',
    size === 'md' && 'h-10 w-10',
    size === 'lg' && 'h-11 w-11',
    tone === 'ink' && 'bg-ovs-crm-ink text-white hover:bg-ovs-crm-ink-soft',
    tone === 'default' &&
      'border border-ovs-crm-border-soft bg-ovs-crm-surface-veil-strong text-ovs-crm-text-secondary backdrop-blur hover:bg-ovs-crm-surface hover:text-ovs-crm-text-primary',
    tone === 'ghost' && 'text-ovs-crm-text-secondary hover:bg-ovs-crm-surface hover:text-ovs-crm-text-primary',
    className
  );

  const inner = (
    <>
      <Icon className={size === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4'} aria-hidden="true" />
      {badge && (
        <span className="absolute right-2 top-2 h-2 w-2 rounded-full bg-ovs-crm-accent-coral ring-2 ring-white" />
      )}
      <span className="sr-only">{label}</span>
    </>
  );

  return href ? (
    <Link href={href} prefetch={mayPrefetch(href)} className={classes} aria-label={label}>{inner}</Link>
  ) : (
    <button type="button" onClick={onClick} className={classes} aria-label={label}>{inner}</button>
  );
}

/**
 * How many notifications the reader has not opened.
 *
 * The bell's dot used to be drawn unconditionally, so it was lit whether there
 * was one unread or none. This asks the notification API, again when the
 * notifications page marks something read, and once a minute so a new one
 * arrives without a reload. A failed request keeps the last known count rather
 * than lighting or clearing the dot on a guess.
 */
function useUnreadCount(): number {
  const [count, setCount] = React.useState(0);

  React.useEffect(() => {
    let cancelled = false;

    const refresh = () => {
      fetch('/api/notifications/unread-count', {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      })
        .then((response) => (response.ok ? response.json() : null))
        .then((data: { count?: number } | null) => {
          if (! cancelled && data && typeof data.count === 'number') {
            setCount(data.count);
          }
        })
        .catch(() => undefined);
    };

    refresh();
    const timer = window.setInterval(refresh, 60_000);
    window.addEventListener('notification-read', refresh);
    window.addEventListener('notification-read-all', refresh);

    return () => {
      cancelled = true;
      window.clearInterval(timer);
      window.removeEventListener('notification-read', refresh);
      window.removeEventListener('notification-read-all', refresh);
    };
  }, []);

  return count;
}

export function CompanyShell({
  title,
  children,
  rail = CRM_RAIL,
  create = CRM_CREATE,
  settingsHref = moduleSettingsHref('crm'),
}: {
  title: string;
  children: React.ReactNode;
  /** The six destinations on the floating rail. Module-specific; empty draws no rail. */
  rail?: ShellRailTool[];
  /** What the create button offers, filtered by permission. */
  create?: ShellCreateItem[];
  /** Where the rail’s Settings entry goes. */
  settingsHref?: string;
}) {
  const { props, url } = usePage<ShellPageProps>();
  const [commandOpen, setCommandOpen] = React.useState(false);
  const [createOpen, setCreateOpen] = React.useState(false);
  const [accountOpen, setAccountOpen] = React.useState(false);
  const [mobileNavOpen, setMobileNavOpen] = React.useState(false);

  const isManager = props.crm?.is_manager ?? false;
  const mayCreate = useNavAuthorization();
  const mayOpen = mayCreate;
  const unread = useUnreadCount();
  const currentPath = url.split('?')[0];
  const userName = props.auth?.user?.name ?? '';
  const userEmail = props.auth?.user?.email ?? '';
  const [bellOpen, setBellOpen] = React.useState(false);
  const [messagesOpen, setMessagesOpen] = React.useState(false);
  const [scrolled, setScrolled] = React.useState(false);

  React.useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 4);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });

    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  /* Asked only when the menu opens, so no other page pays for it. */
  React.useEffect(() => {
    if (accountOpen) router.reload({ only: ['myDay'] });
  }, [accountOpen]);

  const checkOut = () => {
    setAccountOpen(false);
    router.post('/company/people/attendance/clock', { action: 'out' }, { preserveScroll: true });
  };

  const signOut = () => {
    setAccountOpen(false);
    router.post('/company/logout');
  };

  /*
   * A raw `includes` here meant a master admin — who holds no permission rows
   * at all — was offered no create actions unless they happened to be flagged a
   * manager. `mayCreate` carries the same bypass the routes do.
   */
  const createItems = create.filter((i) => isManager || mayCreate(i.permission));
  const modules = useCompanyModules();

  React.useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setCommandOpen(true);
      }
    };
    window.addEventListener('keydown', onKey);

    return () => window.removeEventListener('keydown', onKey);
  }, []);

  React.useEffect(() => {
    if (! createOpen && ! accountOpen && ! bellOpen && ! messagesOpen) return;
    const close = () => { setCreateOpen(false); setAccountOpen(false); setBellOpen(false); setMessagesOpen(false); };
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && close();
    window.addEventListener('click', close);
    window.addEventListener('keydown', onKey);

    return () => {
      window.removeEventListener('click', close);
      window.removeEventListener('keydown', onKey);
    };
  }, [createOpen, accountOpen, bellOpen, messagesOpen]);

  return (
    <CrmCanvas>
      {/*
       * The only place a CRM page's browser-tab title is set. Pages pass the
       * bare name — "Leads", "Quotations" — and the suffix is added here, so
       * the product name cannot end up written four different ways. It names the
       * product, not the module, so Marketing pages do not read "OralCares CRM".
       */}
      <Head title={`${title} — OralCares`} />

      {/* First stop for a keyboard reader: skips the header controls straight to the page. */}
      <a
        href="#company-main"
        className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-3 focus:z-[60] focus:rounded-full focus:bg-ovs-crm-ink focus:px-4 focus:py-2 focus:text-[13px] focus:text-white focus:outline-none focus:ring-2 focus:ring-white"
      >
        Skip to content
      </a>

      {/*
        * z-40, above the z-30 that page-level sticky headers use.
        *
        * A z-index tie is broken by DOM order, and a page's own sticky header
        * comes later, so it would win and the navigation's dropdown would slide
        * behind it. The application's chrome belongs above page content by
        * definition.
        */}
      <header
        className={cn(
          'sticky top-0 z-40 px-4 py-3 transition-[background-color,box-shadow,backdrop-filter] duration-200 sm:px-6',
          /* Transparent on the canvas at the top; solid once content scrolls beneath it, so the two never overprint. */
          scrolled && 'bg-white/85 shadow-[0_1px_0_rgba(15,23,42,0.06),0_8px_24px_-12px_rgba(15,23,42,0.18)] backdrop-blur-xl'
        )}
      >
        <div className="flex items-center gap-2 sm:gap-3">
          {/*
           * The wordmark — type alone, no symbol — set the way the Clinic portal
           * sets it, so the two portals read as one product. Home is the first
           * destination, whatever that is.
           */}
          <Link href="/company/dashboard" prefetch aria-label="OralCares home" className="flex shrink-0 items-center">
            <span className="whitespace-nowrap text-[22px] font-bold leading-none tracking-[-0.03em] text-ovs-crm-text-primary sm:text-[26px] lg:text-[22px] 2xl:text-[26px]">
              OralCares
            </span>
          </Link>

          {/* Company module nav — every module, contents on hover */}
          <div className="mx-auto hidden rounded-full border border-ovs-crm-border-soft bg-white/70 p-1 lg:block 2xl:p-1.5">
            <CrmModuleNav currentPath={currentPath} />
          </div>

          <div className="ml-auto flex shrink-0 items-center gap-1.5 sm:gap-2 lg:ml-0">
            {/*
              * A real search field only where the header has room for it (xl and up).
              * Between lg and xl the seven-module pill and the field together are wider
              * than the window, which pushed Search, New, the bell and the avatar off the
              * right edge — so below xl it is the icon button.
              */}
            <button
              type="button"
              onClick={() => setCommandOpen(true)}
              aria-label="Search OralCares"
              className="hidden h-11 w-[260px] items-center gap-2.5 rounded-full border border-ovs-crm-border-soft bg-ovs-crm-surface-veil-strong px-4 text-left text-[13px] text-ovs-crm-text-muted backdrop-blur transition-colors hover:bg-ovs-crm-surface hover:text-ovs-crm-text-secondary 2xl:flex"
            >
              <Search className="h-4 w-4 shrink-0" aria-hidden="true" />
              <span className="min-w-0 flex-1 truncate">Search…</span>
              <kbd className="rounded-md border border-ovs-crm-border-soft bg-white px-1.5 py-0.5 text-[10.5px] font-semibold text-ovs-crm-text-muted">Ctrl K</kbd>
            </button>
            <CrmIconButton icon={Search} label="Search OralCares" onClick={() => setCommandOpen(true)} size="lg" className="max-sm:h-10 max-sm:w-10 2xl:hidden" />

            {/* WhatsApp messages as a popup; only for people the inbox would not refuse. */}
            {mayOpen('view-marketing') && (
              <CrmMessagesPopup
                open={messagesOpen}
                onToggle={() => { setCreateOpen(false); setAccountOpen(false); setBellOpen(false); setMessagesOpen((o) => ! o); }}
                onClose={() => setMessagesOpen(false)}
              />
            )}

            <CrmNotificationBell
              unread={unread}
              open={bellOpen}
              onToggle={() => { setCreateOpen(false); setAccountOpen(false); setMessagesOpen(false); setBellOpen((o) => ! o); }}
              onClose={() => setBellOpen(false)}
            />

            {createItems.length > 0 && (
              <div className="relative">
                <button
                  type="button"
                  onClick={(e) => { e.stopPropagation(); setAccountOpen(false); setBellOpen(false); setMessagesOpen(false); setCreateOpen((o) => !o); }}
                  aria-expanded={createOpen}
                  aria-haspopup="menu"
                  aria-label="Create new"
                  className="inline-flex h-11 w-11 items-center justify-center gap-1.5 rounded-full bg-ovs-crm-ink text-[13px] max-sm:h-10 max-sm:w-10 font-semibold text-white shadow-ovs-crmInk transition-colors hover:bg-ovs-crm-ink-soft 2xl:w-auto 2xl:px-4"
                >
                  <Plus className="h-4 w-4" aria-hidden="true" />
                  <span className="hidden 2xl:inline">New</span>
                </button>

                {createOpen && (
                  <div
                    role="menu"
                    onClick={(e) => e.stopPropagation()}
                    className="absolute right-0 top-full z-40 mt-2 max-h-[70vh] w-60 overflow-y-auto rounded-[24px] bg-ovs-crm-surface p-2 shadow-ovs-crmLift"
                  >
                    {createItems.map((item, index) => (
                      <React.Fragment key={item.href}>
                        {item.group && item.group !== createItems[index - 1]?.group && (
                          <p className="px-3 pb-1 pt-2 text-[10.5px] font-semibold uppercase tracking-[0.1em] text-ovs-crm-text-muted">
                            {item.group}
                          </p>
                        )}
                        <Link
                          href={item.href}
                          role="menuitem"
                          onClick={() => setCreateOpen(false)}
                          className="flex items-center gap-3 rounded-2xl px-3 py-2 text-[13px] font-medium text-ovs-crm-text-primary transition-colors hover:bg-ovs-crm-surface-inset"
                        >
                          <span className="flex h-7 w-7 items-center justify-center rounded-full bg-ovs-crm-surface-inset">
                            <item.icon className="h-3.5 w-3.5 text-ovs-crm-text-secondary" aria-hidden="true" />
                          </span>
                          New {item.label}
                        </Link>
                      </React.Fragment>
                    ))}
                  </div>
                )}
              </div>
            )}

            {/* The global utilities, on the avatar: they belong to the reader, not to a module. */}
            <div className="relative">
              <button
                type="button"
                onClick={(e) => { e.stopPropagation(); setCreateOpen(false); setBellOpen(false); setMessagesOpen(false); setAccountOpen((open) => ! open); }}
                aria-expanded={accountOpen}
                aria-haspopup="menu"
                aria-label={userName ? `Account: ${userName}` : 'Account'}
                title={userName}
                className="flex h-11 w-11 items-center justify-center rounded-full bg-ovs-crm-accent-teal max-sm:h-10 max-sm:w-10 text-[13px] font-bold text-white ring-2 ring-white transition-opacity hover:opacity-90"
              >
                {userName.charAt(0).toUpperCase() || '?'}
              </button>

              {accountOpen && (
                <div
                  role="menu"
                  onClick={(e) => e.stopPropagation()}
                  className="absolute right-0 top-full z-40 mt-2 w-64 overflow-hidden rounded-[24px] bg-ovs-crm-surface p-2 shadow-ovs-crmLift"
                >
                  {userName && (
                    <div className="mb-1 border-b border-ovs-crm-border-soft px-3 pb-2.5 pt-1.5">
                      <p className="truncate text-[14px] font-semibold text-ovs-crm-text-primary">{userName}</p>
                      {userEmail && <p className="truncate text-[12px] text-ovs-crm-text-secondary">{userEmail}</p>}
                      {(props.auth?.user?.roles?.[0] ?? props.auth?.user?.role) && (
                        <p className="mt-1 inline-block rounded-full bg-ovs-crm-surface-inset px-2 py-0.5 text-[10.5px] font-semibold text-ovs-crm-text-secondary">
                          {props.auth?.user?.roles?.[0] ?? props.auth?.user?.role}
                        </p>
                      )}
                    </div>
                  )}
                  {/* The messages popup is too wide for a phone, so there the inbox is one tap away here instead. */}
                  {mayOpen('view-marketing') && (
                    <Link
                      href="/company/marketing/messages"
                      role="menuitem"
                      onClick={() => setAccountOpen(false)}
                      className="flex items-center gap-3 rounded-[24px] px-3 py-2.5 text-[13px] font-medium text-ovs-crm-text-primary transition-colors hover:bg-ovs-crm-surface-inset sm:hidden"
                    >
                      <span className="flex h-7 w-7 items-center justify-center rounded-full bg-ovs-crm-surface-inset">
                        <MessageCircle className="h-3.5 w-3.5 text-ovs-crm-text-secondary" aria-hidden="true" />
                      </span>
                      WhatsApp messages
                    </Link>
                  )}
                  {ACCOUNT_LINKS.map((item) => (
                    <Link
                      key={item.href}
                      href={item.href}
                      role="menuitem"
                      onClick={() => setAccountOpen(false)}
                      className="flex items-center gap-3 rounded-[24px] px-3 py-2.5 text-[13px] font-medium text-ovs-crm-text-primary transition-colors hover:bg-ovs-crm-surface-inset"
                    >
                      <span className="flex h-7 w-7 items-center justify-center rounded-full bg-ovs-crm-surface-inset">
                        <item.icon className="h-3.5 w-3.5 text-ovs-crm-text-secondary" aria-hidden="true" />
                      </span>
                      {item.label}
                    </Link>
                  ))}
                  <div className="my-1 h-px bg-ovs-crm-border-soft" aria-hidden="true" />
                  {props.myDay?.open && (
                    <button
                      type="button"
                      role="menuitem"
                      onClick={checkOut}
                      className="flex w-full items-center gap-3 rounded-2xl px-3 py-2.5 text-left text-[13px] font-semibold text-ovs-crm-text-primary transition-colors hover:bg-ovs-crm-surface-inset"
                    >
                      <span className="flex h-7 w-7 items-center justify-center rounded-full bg-ovs-crm-surface-inset">
                        <Clock className="h-3.5 w-3.5 text-ovs-crm-text-secondary" aria-hidden="true" />
                      </span>
                      Check out for today
                    </button>
                  )}
                  <button
                    type="button"
                    role="menuitem"
                    onClick={signOut}
                    className="flex w-full items-center gap-3 rounded-2xl px-3 py-2.5 text-left text-[13px] font-semibold text-red-600 transition-colors hover:bg-red-50"
                  >
                    <span className="flex h-7 w-7 items-center justify-center rounded-full bg-red-50">
                      <LogOut className="h-3.5 w-3.5" aria-hidden="true" />
                    </span>
                    Sign out
                  </button>
                </div>
              )}
            </div>

            <CrmIconButton
              icon={mobileNavOpen ? X : Menu}
              label={mobileNavOpen ? 'Close menu' : 'Open menu'}
              onClick={() => setMobileNavOpen((o) => !o)}
              size="lg"
              className="max-sm:h-10 max-sm:w-10 lg:hidden"
            />
          </div>
        </div>

        {/* An overlay, not part of the page flow: opening the menu must not push the page down. Tapping the dimmed page closes it. */}
        {mobileNavOpen && (
          <>
            <button
              type="button"
              aria-hidden="true"
              tabIndex={-1}
              onClick={() => setMobileNavOpen(false)}
              className="fixed inset-0 -z-10 cursor-default bg-slate-900/25 lg:hidden"
            />
            <MobileNav modules={modules} currentPath={currentPath} onNavigate={() => setMobileNavOpen(false)} />
          </>
        )}
      </header>

      <div className="flex">
        {rail.length > 0 && (
          <CrmToolRail currentPath={currentPath} onSearch={() => setCommandOpen(true)} rail={rail} settingsHref={settingsHref} />
        )}

        <main id="company-main" tabIndex={-1} className={cn('min-w-0 flex-1 px-4 pb-12 pt-7 focus:outline-none sm:px-6', rail.length > 0 ? 'xl:pr-10' : 'xl:px-10')}>{children}</main>
      </div>

      <CrmCommandPalette open={commandOpen} onClose={() => setCommandOpen(false)} />
      <CrmFlash />
    </CrmCanvas>
  );
}

type NavModule = ReturnType<typeof useCompanyModules>[number];

/**
 * The phone and tablet menu: every module is one row, and tapping it opens that
 * module's pages underneath.
 *
 * It was a flat wall — each module's pages in a two-column grid under a small
 * grey heading — so Dashboard, CRM, Marketing and Finance all read as the same
 * block of text and nothing said where one module ended. Now a module is a row
 * with its own icon, the one you are in is open, and the rest are a tap away.
 * A module with one destination (Dashboard) is a plain link.
 */
function MobileNav({
  modules,
  currentPath,
  onNavigate,
}: {
  modules: NavModule[];
  currentPath: string;
  onNavigate: () => void;
}) {
  const claim = (item: NavModule['items'][number]) => navMatchLength(item as ModuleNavItem, currentPath);
  const currentModule = modules.find((section) => section.items.some((item) => claim(item) > 0))?.id ?? null;
  const [open, setOpen] = React.useState<string | null>(currentModule);

  return (
    <nav
      aria-label="Company navigation"
      className="absolute inset-x-4 top-full z-10 sm:inset-x-6 mx-auto mt-1 max-h-[75vh] max-w-[640px] space-y-1 overflow-y-auto rounded-[24px] border border-ovs-crm-border-soft bg-white p-2 shadow-ovs-crmCard lg:hidden"
    >
      {modules.map((section) => {
        const Icon = section.icon as LucideIcon | undefined;
        const here = section.id === currentModule;
        const expanded = open === section.id;
        const single = section.items.length === 1 ? section.items[0] : null;

        const row = (
          <>
            <span
              className={cn(
                'grid h-9 w-9 shrink-0 place-items-center rounded-xl',
                here ? 'bg-ovs-crm-ink text-white' : 'bg-ovs-crm-surface-inset text-ovs-crm-text-secondary'
              )}
            >
              {Icon ? <Icon className="h-4 w-4" aria-hidden="true" /> : null}
            </span>
            <span className="min-w-0 flex-1 truncate text-[14px] font-semibold text-ovs-crm-text-primary">
              {single && section.id !== 'home' ? single.label : moduleLabel(section)}
            </span>
          </>
        );

        if (single) {
          return (
            <Link
              key={section.id}
              href={single.href}
              prefetch={mayPrefetch(single.href)}
              onClick={onNavigate}
              aria-current={here ? 'page' : undefined}
              className={cn(
                'flex items-center gap-3 rounded-2xl px-2.5 py-2 transition-colors',
                here ? 'bg-ovs-crm-surface-inset' : 'hover:bg-ovs-crm-surface-inset'
              )}
            >
              {row}
            </Link>
          );
        }

        return (
          <div key={section.id}>
            <button
              type="button"
              onClick={() => setOpen(expanded ? null : section.id)}
              aria-expanded={expanded}
              className={cn(
                'flex w-full items-center gap-3 rounded-2xl px-2.5 py-2 text-left transition-colors',
                expanded || here ? 'bg-ovs-crm-surface-inset' : 'hover:bg-ovs-crm-surface-inset'
              )}
            >
              {row}
              <span className="rounded-full bg-white px-2 py-0.5 text-[11px] font-medium tabular-nums text-ovs-crm-text-muted">
                {section.items.length}
              </span>
              <ChevronDown
                className={cn('h-4 w-4 shrink-0 text-ovs-crm-text-muted transition-transform duration-200', expanded && 'rotate-180')}
                aria-hidden="true"
              />
            </button>

            {expanded && (
              <ul className="mb-1 ml-[18px] mt-1 space-y-0.5 border-l border-ovs-crm-border-soft pl-3">
                {section.items.map((item) => {
                  const ItemIcon = item.icon as LucideIcon | undefined;
                  const current = here && claim(item) > 0 && ! section.items.some((other) => claim(other) > claim(item));

                  return (
                    <li key={item.id}>
                      <Link
                        href={item.href}
                        prefetch={mayPrefetch(item.href)}
                        onClick={onNavigate}
                        aria-current={current ? 'page' : undefined}
                        className={cn(
                          'flex items-center gap-3 rounded-xl px-2.5 py-2 text-[13.5px] transition-colors',
                          current ? 'bg-ovs-crm-ink font-semibold text-white' : 'font-medium text-ovs-crm-text-primary hover:bg-ovs-crm-surface-inset'
                        )}
                      >
                        {ItemIcon ? (
                          <ItemIcon
                            className="h-4 w-4 shrink-0"
                            aria-hidden="true"
                            style={current ? undefined : { color: (item as ModuleNavItem).hue }}
                          />
                        ) : null}
                        <span className="min-w-0 flex-1 truncate">{item.label}</span>
                      </Link>
                    </li>
                  );
                })}
              </ul>
            )}
          </div>
        );
      })}
    </nav>
  );
}

/**
 * The slim left tool rail.
 *
 * Icon-only and narrow: verbs and board-level jumps that apply anywhere,
 * sitting beside the page rather than floating over it. It is a real column, so
 * the content next to it is never covered.
 */
export function CrmToolRail({
  currentPath,
  onSearch,
  rail,
  settingsHref,
}: {
  currentPath: string;
  onSearch: () => void;
  rail: ShellRailTool[];
  settingsHref: string;
}) {
  const railItems: {
    icon: LucideIcon;
    label: string;
    href?: string;
    onClick?: () => void;
    hue?: string;
    divider?: boolean;
    also?: string[];
  }[] = [
    ...rail,
    { icon: Settings, label: 'Settings', href: settingsHref, divider: true },
  ];

  /*
   * One tool is current: the one with the longest claim on the page — its own
   * href or any path it owns (`also`), so a deal's page lights Deals. A bare
   * prefix test lit a module's overview on every page beneath it, beside the
   * entry that was the real match.
   */
  const activeHref =
    railItems
      .filter((item): item is typeof item & { href: string } => !! item.href && navMatchLength({ href: item.href, also: item.also }, currentPath) > 0)
      .sort((a, b) => navMatchLength({ href: b.href, also: b.also }, currentPath) - navMatchLength({ href: a.href, also: a.also }, currentPath))[0]?.href ?? null;

  return (
    /*
     * A reserved column, with the pill centred on the band below the header
     * inside it. `--crm-header` is the header's own height, so the two stay in
     * step if the header's padding ever changes. The 84px column keeps the pill
     * clear of the window edge and of the content.
     */
    <aside
      aria-label="Module tools"
      style={{ '--crm-header': '75px' } as React.CSSProperties}
      className="sticky top-[var(--crm-header)] z-20 hidden h-[calc(100vh-var(--crm-header))] w-[84px] shrink-0 items-center justify-center xl:flex"
    >
      {/*
       * The rail stays narrow. Only the tool under the cursor opens: that icon
       * swells and slides out of the pill's left edge, a label capsule springs
       * out beside it, and its neighbours swell a little less. Nothing here is
       * clipped, and none of it costs the page any layout.
       */}
      <div className="crm-pop flex w-[58px] flex-col gap-1 rounded-[29px] border border-white/90 bg-white/92 p-2 shadow-ovs-crmLift backdrop-blur-xl">
        {railItems.map((item, index) => (
          <React.Fragment key={item.label}>
            {item.divider && <span className="my-1 ml-2.5 h-px w-5 shrink-0 bg-ovs-crm-border" aria-hidden="true" />}
            <RailItem
              icon={item.icon}
              label={item.label}
              href={item.href}
              onClick={item.onClick}
              hue={item.hue}
              active={item.href ? item.href === activeHref : false}
              delay={40 + index * 35}
            />
          </React.Fragment>
        ))}
      </div>
    </aside>
  );
}

/**
 * One tool in the rail: a circular well that swells under the cursor, plus a
 * rounded label capsule that springs out beside it.
 *
 * The magnification and the capsule are driven entirely by CSS — see the
 * `.crm-rail-*` rules — so moving the cursor down the rail costs no React
 * renders. The capsule is `pointer-events-none`, so it can leave the rail
 * without stealing the hover that produced it.
 */
export function RailItem({
  icon: Icon,
  label,
  href,
  onClick,
  hue,
  active = false,
  delay,
}: {
  icon: LucideIcon;
  label: string;
  href?: string;
  onClick?: () => void;
  hue?: string;
  active?: boolean;
  delay?: number;
}) {
  const inner = (
    <>
      <span
        className={cn(
          'crm-rail-well flex h-10 w-10 items-center justify-center rounded-full',
          active && 'bg-ovs-crm-ink text-white'
        )}
        style={{ color: active ? undefined : hue }}
      >
        <Icon className="h-[18px] w-[18px]" aria-hidden="true" />
      </span>

      <span
        aria-hidden="true"
        className="crm-rail-capsule pointer-events-none absolute left-full top-1/2 z-10 ml-3 whitespace-nowrap rounded-full bg-ovs-crm-ink px-3.5 py-1.5 text-[11.5px] font-medium text-white shadow-ovs-crmInk"
      >
        {label}
      </span>
    </>
  );

  const classes = cn(
    'crm-rail-item relative flex h-10 w-10 shrink-0 items-center justify-center',
    delay !== undefined && 'crm-rise'
  );
  const style = { animationDelay: delay !== undefined ? `${delay}ms` : undefined };

  return href ? (
    <Link href={href} prefetch={mayPrefetch(href)} aria-label={label} aria-current={active ? 'page' : undefined} className={classes} style={style}>
      {inner}
    </Link>
  ) : (
    <button type="button" onClick={onClick} aria-label={label} className={classes} style={style}>
      {inner}
    </button>
  );
}

/**
 * The CRM's shell: the company chrome with the CRM's rail and create menu.
 *
 * Kept as a named export so the CRM's thirty-odd pages did not have to change
 * when the shell became module-aware.
 */
export function CrmShell(props: { title: string; children: React.ReactNode }) {
  return <CompanyShell {...props} />;
}
