import React from 'react';
import { useNavAuthorization } from '@/hooks/useNavAuthorization';
import { EXECUTIVE_NAV_GROUPS, moduleRail } from '@/ovs/layouts/sidebar-configs';

/**
 * A workspace's rail, minus the destinations this reader would be refused.
 *
 * `moduleRail` returns every tool a workspace declares and carries no permission,
 * so the floating rail drew a "Revenue" tool for a Finance Executive and a
 * "Renewals" tool for Support, and each opened the standard 403 page. The header
 * menu never had this problem because it asks the shared guard for every entry.
 * This asks the same guard, with the same permission the destination was declared
 * with in COMPANY_MODULES, so the rail and the menu cannot give two answers.
 *
 * It narrows what is drawn and nothing else: the rail's look, its position and
 * the registry are untouched, and every route keeps its own `can:` middleware.
 */
export function useModuleRail(id: string) {
  const isAuthorized = useNavAuthorization();

  return React.useMemo(() => {
    const permissionOf = new Map<string, string | undefined>();

    EXECUTIVE_NAV_GROUPS.forEach((section) => section.items.forEach((item) => permissionOf.set(item.href, item.permission)));

    return moduleRail(id).filter((tool) => isAuthorized(permissionOf.get(tool.href)));
  }, [id, isAuthorized]);
}
