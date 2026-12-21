import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { mayPrefetch } from './mayPrefetch';
import { EXECUTIVE_NAV_GROUPS, navMatchLength } from '@/ovs/layouts/sidebar-configs';
import { useNavAuthorization } from '@/hooks/useNavAuthorization';
import type { ModuleNavItem, SidebarNavSection } from '@/ovs/layouts/sidebar-configs';

/**
 * Company-wide module navigation for the header.
 *
 * The CRM is one module among several, and a header that only listed CRM
 * destinations made the rest of the product unreachable without going back to
 * the legacy sidebar. This reads the same `EXECUTIVE_NAV_GROUPS` config the
 * sidebar does — one source of truth, so a module added there appears here
 * without a second edit — and renders each section as a hover-revealed panel.
 *
 * Hover opens; focus opens too, so the menu is reachable from the keyboard.
 * A short close delay keeps the panel alive while the pointer travels the gap
 * between the trigger and the panel, which is the usual failure of hover menus.
 */

/**
 * Pillar id → the label the header shows. Titles are shouty for a sidebar.
 *
 * Seven entries, matching COMPANY_MODULES. The header has room for seven words
 * and not for seven phrases, so "People & HR" is "People" here and keeps its
 * full name as the dropdown's own heading.
 */
const MODULE_LABELS: Record<string, string> = {
  home: 'Dashboard',
  crm: 'CRM',
  marketing: 'Marketing',
  customers: 'Customers',
  finance: 'Finance',
  people: 'People',
  admin: 'Admin',
};

interface NavPageProps {
  auth?: { user?: { permissions?: string[]; roles?: string[]; user_type?: string } };
  [key: string]: unknown;
}

export function moduleLabel(section: SidebarNavSection): string {
  return MODULE_LABELS[section.id] ?? section.title.replace(/\s*\(.*\)\s*/, '').toLowerCase()
    .replace(/(^|\s)\S/g, (c) => c.toUpperCase());
}

export function CrmModuleNav({ currentPath }: { currentPath: string }) {
  const { props } = usePage<NavPageProps>();
  const isMasterAdmin = props.auth?.user?.user_type === 'master_admin';

  const [openId, setOpenId] = React.useState<string | null>(null);
  const closeTimer = React.useRef<number | null>(null);
  /* A menu the reader clicked open stays until they click it again, press Escape or go elsewhere: moving the mouse off it must not close it. */
  const pinnedId = React.useRef<string | null>(null);
  const navRef = React.useRef<HTMLElement | null>(null);

  /* The shared guard — the same one the sidebar and the palette ask. */
  const isAuthorized = useNavAuthorization();

  const modules = React.useMemo(
    () =>
      EXECUTIVE_NAV_GROUPS.filter((section) => isAuthorized(section.permission))
        .map((section) => ({
          ...section,
          items: section.items.filter(
            (item) => isAuthorized(item.permission) && !(item.hideForMasterAdmin && isMasterAdmin)
          ),
        }))
        .filter((section) => section.items.length > 0),
    [isAuthorized, isMasterAdmin]
  );

  const cancelClose = () => {
    if (closeTimer.current !== null) {
      window.clearTimeout(closeTimer.current);
      closeTimer.current = null;
    }
  };

  const scheduleClose = () => {
    cancelClose();

    if (pinnedId.current !== null) {
      return;
    }

    closeTimer.current = window.setTimeout(() => setOpenId(null), 140);
  };

  React.useEffect(() => cancelClose, []);

  const closeNow = () => {
    cancelClose();
    pinnedId.current = null;
    setOpenId(null);
  };

  React.useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && closeNow();
    const onOutside = (e: PointerEvent) => {
      if (navRef.current && !navRef.current.contains(e.target as Node)) {
        closeNow();
      }
    };
    window.addEventListener('keydown', onKey);
    window.addEventListener('pointerdown', onOutside);

    return () => {
      window.removeEventListener('keydown', onKey);
      window.removeEventListener('pointerdown', onOutside);
    };
  }, []);

  /* A new page closes whatever was open on the last one. */
  React.useEffect(closeNow, [currentPath]);

  const claim = (item: SidebarNavSection['items'][number]) => navMatchLength(item as ModuleNavItem, currentPath);

  const sectionIsActive = (section: SidebarNavSection) => section.items.some((item) => claim(item) > 0);

  /*
   * The one entry of a section the current page belongs to: the longest href
   * that matches. A bare prefix lit Customer Health on every page beneath
   * /customer-success, beside the Subscriptions entry that was the real match.
   */
  const activeHrefIn = (section: SidebarNavSection): string | null =>
    [...section.items]
      .filter((item) => claim(item) > 0)
      .sort((a, b) => claim(b) - claim(a))[0]?.href ?? null;

  return (
    <nav ref={navRef} aria-label="Company pillars" className="relative hidden items-center gap-0.5 lg:flex">
      {/*
       * Platform Overview no longer sits here as a standalone pill.
       *
       * It was the one destination with no stated home, which is why it read as
       * a separate thing from the product rather than the summary of one part
       * of it. It now opens Operations & Monitoring — the pillar it summarises
       * — as that pillar's first entry, so there is one Dashboard and it is
       * findable from the map rather than beside it.
       */}
      {modules.map((section) => {
        const open = openId === section.id;
        const active = sectionIsActive(section);
        const activeHref = activeHrefIn(section);

        /*
         * A module with a single destination — the Dashboard — is a plain link.
         * A dropdown that opens onto one entry makes you hover to learn there is
         * nothing to choose.
         */
        if (section.items.length === 1) {
          const only = section.items[0];

          return (
            <Link
              key={section.id}
              href={only.href}
              prefetch={mayPrefetch(only.href)}
              aria-current={active ? 'page' : undefined}
              className={cn(
                'inline-flex items-center rounded-full px-2 py-2 text-[13px] font-semibold transition-colors 2xl:px-3',
                active
                  ? 'bg-ovs-crm-ink text-white'
                  : 'text-ovs-crm-text-secondary hover:bg-white/70 hover:text-ovs-crm-text-primary'
              )}
            >
              {/* "Admin" opening a lone Settings entry would mislabel it; only Dashboard keeps the module name. */}
              {section.id === 'home' ? moduleLabel(section) : only.label}
            </Link>
          );
        }

        return (
          <div
            key={section.id}
            className="relative"
            onMouseEnter={() => {
              cancelClose();

              if (pinnedId.current !== null && pinnedId.current !== section.id) {
                pinnedId.current = null;
              }

              setOpenId(section.id);
            }}
            onMouseLeave={scheduleClose}
          >
            <button
              type="button"
              aria-expanded={open}
              aria-haspopup="true"
              onFocus={() => { cancelClose(); setOpenId(section.id); }}
              onClick={() => {
                /* Hover has already opened it, so a click pins it open instead of toggling it shut. */
                if (pinnedId.current === section.id) {
                  closeNow();

                  return;
                }

                cancelClose();
                pinnedId.current = section.id;
                setOpenId(section.id);
              }}
              className={cn(
                'inline-flex items-center gap-1 rounded-full px-2 py-2 text-[13px] font-semibold transition-colors 2xl:px-3',
                active || open
                  ? 'bg-ovs-crm-ink text-white'
                  : 'text-ovs-crm-text-secondary hover:bg-white/70 hover:text-ovs-crm-text-primary'
              )}
            >
              {moduleLabel(section)}

              <ChevronDown
                className={cn('h-3 w-3 transition-transform duration-200', open && 'rotate-180')}
                aria-hidden="true"
              />
            </button>

            {open && (
              <div
                role="menu"
                aria-label={moduleLabel(section)}
                onMouseEnter={cancelClose}
                onMouseLeave={scheduleClose}
                className={cn(
                  'absolute left-1/2 top-full z-50 mt-2 -translate-x-1/2 rounded-[26px] border border-ovs-crm-border-soft',
                  'bg-ovs-crm-surface-veil-strong p-3 shadow-ovs-crmLift backdrop-blur-2xl',
                  section.items.length > 6 ? 'w-[520px]' : 'w-[280px]'
                )}
              >
                <p className="px-2 pb-2 pt-1 text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">
                  {section.title}
                </p>

                <div className={cn('grid gap-0.5', section.items.length > 6 ? 'grid-cols-2' : 'grid-cols-1')}>
                  {section.items.map((item, index) => {
                    const Icon = item.icon as LucideIcon | undefined;
                    const itemActive = item.href === activeHref;
                    /*
                     * A sub-heading, drawn once where the group changes.
                     *
                     * Acquisition holds the CRM's five destinations and
                     * Marketing's ten. Fifteen in a flat list is a wall; the
                     * heading is what tells a rep which half they are reading.
                     * It spans both columns so the two halves never interleave
                     * mid-row.
                     */
                    const group = (item as ModuleNavItem).group;
                    const startsGroup =
                      !! group && group !== (section.items[index - 1] as ModuleNavItem | undefined)?.group;

                    return (
                      <React.Fragment key={`${item.id}-cell`}>
                        {startsGroup && (
                          <p className="col-span-full mt-2 border-t border-ovs-crm-border-soft px-2.5 pb-1 pt-2.5 text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">
                            {group}
                          </p>
                        )}
                        <Link
                          href={item.href}
                          prefetch={mayPrefetch(item.href)}
                          role="menuitem"
                          onClick={() => setOpenId(null)}
                          aria-current={itemActive ? 'page' : undefined}
                          className={cn(
                            'flex items-center gap-2.5 rounded-[24px] px-2.5 py-2 text-[13px] font-medium transition-colors',
                            itemActive
                              ? 'bg-ovs-crm-ink text-white'
                              : 'text-ovs-crm-text-primary hover:bg-white'
                          )}
                        >
                          {Icon && (
                            <span
                              className={cn(
                                'flex h-7 w-7 shrink-0 items-center justify-center rounded-full',
                                itemActive ? 'bg-white/15 text-white' : 'bg-ovs-crm-surface-inset text-ovs-crm-text-secondary'
                              )}
                            >
                              <Icon className="h-3.5 w-3.5" aria-hidden="true" />
                            </span>
                          )}
                          <span className="min-w-0 flex-1 truncate">{item.label}</span>
                        </Link>
                      </React.Fragment>
                    );
                  })}
                </div>
              </div>
            )}
          </div>
        );
      })}
    </nav>
  );
}

/** Flat module list for the mobile sheet — the same config, no hover affordance. */
export function useCompanyModules() {
  const { props } = usePage<NavPageProps>();
  const isMasterAdmin = props.auth?.user?.user_type === 'master_admin';
  const authorized = useNavAuthorization();

  return React.useMemo(
    () =>
      EXECUTIVE_NAV_GROUPS.filter((s) => authorized(s.permission))
        .map((s) => ({
          ...s,
          items: s.items.filter((i) => authorized(i.permission) && !(i.hideForMasterAdmin && isMasterAdmin)),
        }))
        .filter((s) => s.items.length > 0),
    [authorized, isMasterAdmin]
  );
}
