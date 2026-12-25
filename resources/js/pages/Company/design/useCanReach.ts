import React from 'react';
import { useNavAuthorization } from '@/hooks/useNavAuthorization';
import { EXECUTIVE_NAV_GROUPS } from '@/ovs/layouts/sidebar-configs';
import type { ModuleNavItem } from '@/ovs/layouts/sidebar-configs';

/**
 * Whether the signed-in reader can open a Company address — for the links inside
 * a page, as `useModuleRail` is for the rail.
 *
 * A card that says "Renewals" and opens the standard 403 page teaches the reader
 * that the product is broken rather than that their role stops short of it. The
 * header menu already asks the shared guard for every entry; page content did not,
 * so a Finance Executive was offered the Revenue page and the deal behind a
 * payment, and Support was offered Renewals.
 *
 * The answer comes from the same registry and the same permission the menu uses:
 * the destination whose address is the longest prefix of the link decides, so
 * `/company/crm/leads/12` follows `/company/crm/leads`. A link the registry does
 * not know is treated as open, which is what it was before; this only ever removes
 * a link the menu itself would not show.
 *
 * It decides what is drawn. Every route keeps its own `can:` middleware.
 */
export function useCanReach() {
  const isAuthorized = useNavAuthorization();

  const destinations = React.useMemo(() => {
    const list: Array<{ path: string; permission?: string }> = [];

    EXECUTIVE_NAV_GROUPS.forEach((section) =>
      section.items.forEach((item) => {
        [item.href, ...((item as ModuleNavItem).also ?? [])].forEach((path) => list.push({ path: path.split('?')[0], permission: item.permission }));
      })
    );

    return list.sort((a, b) => b.path.length - a.path.length);
  }, []);

  return React.useCallback(
    (href?: string | null): boolean => {
      if (!href) {
        return true;
      }

      /* The server sends some addresses absolute (`route()`), so compare the path, not the string. */
      let path: string;

      try {
        const base = typeof window === 'undefined' ? 'http://localhost' : window.location.origin;
        const url = new URL(href, base);

        if (url.origin !== base) {
          return true;
        }

        path = url.pathname;
      } catch {
        return true;
      }

      if (!path.startsWith('/company')) {
        return true;
      }

      const match = destinations.find((destination) => path === destination.path || path.startsWith(destination.path + '/'));

      return match ? isAuthorized(match.permission) : true;
    },
    [destinations, isAuthorized]
  );
}
