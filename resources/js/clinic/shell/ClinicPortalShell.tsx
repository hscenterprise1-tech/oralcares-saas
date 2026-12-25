import { useEffect, useState, type ReactNode } from 'react';
import { Head, usePage } from '@inertiajs/react';
import * as Dialog from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { cn } from '@/lib/utils';
import { clinicDisplayName, useClinicShared } from '../context';
import { ToastViewport } from '../ui/Toast';
import { PortalErrorBoundary } from './PortalErrorBoundary';
import { Sidebar } from './Sidebar';
import { TabDock } from './TabDock';
import { IntakeProvider } from './IntakeContext';
import { FlashNotices, OfflineBanner, PlanBanner } from './StatusBanners';
import { TopBar } from './TopBar';
import { GroupTabs } from './GroupTabs';
import { useDentalGreeting } from '../ui/RoleGreeting';
import { DentalDock, DentalSidebar, DentalTopBar } from './DentalFrame';

/**
 * The Clinic Portal's application frame: a fixed text-only sidebar on
 * desktop, a drawer on smaller screens, a context bar on top, and the page. Every signed-in Clinic page
 * renders inside it.
 *
 * Everything in it comes from the server's shared props — the clinic, the
 * branch, the resolved navigation — so the frame never decides access on its
 * own and never reads a tenant or branch from the browser.
 *
 * The `setup` variant is the same frame without navigation, for clinic setup:
 * until setup is finished every other page sends the member back to it, so a
 * sidebar would only offer dead ends. The caller supplies its own `bar`.
 */
export function ClinicPortalShell({
  title,
  children,
  variant = 'portal',
  bar,
  groupTabs = true,
}: {
  title: string;
  children: ReactNode;
  variant?: 'portal' | 'setup';
  bar?: ReactNode;
  /** A role's home page (the Front desk) is a dashboard, not one list of a group: it shows no strip of sibling pages. */
  groupTabs?: boolean;
}) {
  const { clinic, auth, portalLinks, flash, subscriptionWindow } = useClinicShared();
  const { url } = usePage();
  const apple = useDentalGreeting();
  const Panel = apple ? DentalSidebar : Sidebar;
  const [drawerOpen, setDrawerOpen] = useState(false);
  // A laptop can fold the sidebar to its icon rail; kept in this browser only.
  const [railOnly, setRailOnly] = useState(false);
  useEffect(() => {
    try {
      setRailOnly(window.localStorage.getItem('clinic.sidebar.rail') === '1');
    } catch {
      // Not readable: the full sidebar.
    }
  }, []);
  const toggleRail = () =>
    setRailOnly((current) => {
      try {
        window.localStorage.setItem('clinic.sidebar.rail', current ? '0' : '1');
      } catch {
        // Not saved; it still folds for this visit.
      }

      return !current;
    });

  // A visit closes the drawer.
  useEffect(() => setDrawerOpen(false), [url]);

  // Every role has Main / Manage; only the owner's list has more groups than that, and is long enough to need the drawer on a tablet.
  const groupedNav = Boolean(clinic?.navigation.some((item) => item.sidebar_group === 'overview'));

  if (variant === 'setup') {
    return (
      <>
        <Head title={clinic ? `${title} · ${clinicDisplayName(clinic)}` : title} />
        <a
          href="#main"
          className="sr-only z-[60] rounded-full bg-cx-navy px-4 py-2 text-[13px] font-semibold text-white focus:not-sr-only focus:fixed focus:left-4 focus:top-4"
        >
          Skip to content
        </a>
        <div className="min-h-screen bg-cx-nav-canvas text-cx-nav-ink">
          <OfflineBanner />
          {bar}
          <main id="main" tabIndex={-1} className="mx-auto w-full min-w-0 max-w-6xl px-4 py-6 focus:outline-none sm:px-6 sm:py-8">
            <FlashNotices flash={flash} />
            <PortalErrorBoundary resetKey={url}>{children}</PortalErrorBoundary>
          </main>
        </div>
        <ToastViewport />
      </>
    );
  }

  if (!clinic || !auth.user || !portalLinks) {
    // Only reachable if a portal page is rendered outside a clinic session;
    // the server's middleware normally prevents it.
    return (
      <>
        <Head title={title} />
        <main id="main" className="min-h-screen bg-cx-nav-canvas px-4 py-16">
          {children}
        </main>
      </>
    );
  }

  return (
    <>
      <Head title={`${title} · ${clinicDisplayName(clinic)}`} />
      <a
        href="#main"
        className="sr-only z-[60] rounded-full bg-cx-navy px-4 py-2 text-[13px] font-semibold text-white focus:not-sr-only focus:fixed focus:left-4 focus:top-4"
      >
        Skip to content
      </a>
      <IntakeProvider clinic={clinic}>
      <div className={cn(apple && 'clinic-apple pt-[88px]', "clinic-portal flex min-h-screen bg-[#F4F8FB] bg-[radial-gradient(60rem_30rem_at_100%_0%,#E0F7F6,transparent),radial-gradient(50rem_30rem_at_0%_40%,#EAF1FF,transparent)] bg-fixed text-cx-text")}>
        {/* A rail of icons on a tablet, the full panel from a laptop up; a phone has the dock at its foot. The owner's long grouped list is too many bare icons for a tablet, so there it opens as the labelled drawer. */}
        <aside className={cn('sticky top-0 hidden h-screen w-[72px] shrink-0', apple ? 'hidden' : groupedNav ? railOnly && 'lg:block' : ['md:block', !railOnly && 'lg:hidden'])}>
          <Panel clinic={clinic} links={portalLinks} currentUrl={url} compact onToggleRail={toggleRail} />
        </aside>
        <aside className={cn('sticky top-0 hidden h-screen w-[216px] shrink-0', apple ? ['top-[88px] h-[calc(100vh-88px)] w-[252px]', !railOnly && 'lg:block'] : !railOnly && 'lg:block')}>
          <Panel clinic={clinic} links={portalLinks} currentUrl={url} onToggleRail={toggleRail} />
        </aside>

        <Dialog.Root open={drawerOpen} onOpenChange={setDrawerOpen}>
          <Dialog.Portal>
            <Dialog.Overlay className={cn('fixed inset-0 z-50 bg-cx-nav-ink/30 lg:hidden', apple && 'duration-300 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0')} />
            <Dialog.Content
              className={cn('fixed inset-y-0 left-0 z-50 w-[min(280px,86vw)] shadow-cx-raised focus:outline-none lg:hidden', apple && 'duration-300 ease-out data-[state=closed]:animate-out data-[state=closed]:slide-out-to-left data-[state=open]:animate-in data-[state=open]:slide-in-from-left')}
              // The menu button lives in the top bar, not as this dialog's own trigger, so focus is handed back to it here.
              onCloseAutoFocus={(event) => {
                event.preventDefault();
                document.querySelector<HTMLButtonElement>('button[aria-haspopup="dialog"][aria-label="Open navigation"]')?.focus();
              }}
            >
              <Dialog.Title className="sr-only">Navigation</Dialog.Title>
              <Dialog.Description className="sr-only">The places in the Clinic Portal you can open.</Dialog.Description>
              <Panel clinic={clinic} links={portalLinks} currentUrl={url} onNavigate={() => setDrawerOpen(false)} inDrawer />
              {/* A 44px target, centred in the drawer's 73px header beside the wordmark (which leaves it room). */}
              <Dialog.Close
                aria-label="Close navigation"
                className="absolute right-3 top-[14px] flex h-11 w-11 items-center justify-center rounded-md text-cx-nav-muted transition-colors hover:bg-[#F0F9FA] hover:text-cx-nav-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cx-nav-teal"
              >
                <X className="h-[18px] w-[18px]" strokeWidth={1.75} aria-hidden="true" />
              </Dialog.Close>
            </Dialog.Content>
          </Dialog.Portal>
        </Dialog.Root>

        <div className="flex min-w-0 flex-1 flex-col">
          <OfflineBanner />
          <PlanBanner window={subscriptionWindow} />
          {apple ? (
            <DentalTopBar clinic={clinic} user={auth.user} links={portalLinks} onOpenMenu={() => setDrawerOpen(true)} onToggleRail={toggleRail} railOnly={railOnly} />
          ) : (
            <TopBar clinic={clinic} user={auth.user} links={portalLinks} currentUrl={url} onOpenMenu={() => setDrawerOpen(true)} menuOnTablet={groupedNav} />
          )}
          <main id="main" tabIndex={-1} className={cn('mx-auto w-full min-w-0 max-w-[1600px] flex-1 px-3 pb-24 pt-4 focus:outline-none sm:px-4 lg:px-5', apple ? 'lg:pb-6' : 'md:pb-6')}>
            <FlashNotices flash={flash} />
            {groupTabs && <GroupTabs navigation={clinic.navigation} currentUrl={url} />}
            <PortalErrorBoundary resetKey={url}>{children}</PortalErrorBoundary>
          </main>
        </div>
        {apple ? <DentalDock clinic={clinic} currentUrl={url} /> : <TabDock navigation={clinic.navigation} currentUrl={url} onMore={() => setDrawerOpen(true)} />}
      </div>
      </IntakeProvider>
      <ToastViewport />
    </>
  );
}

/** The canonical name new pages use. */
export const PortalShell = ClinicPortalShell;
