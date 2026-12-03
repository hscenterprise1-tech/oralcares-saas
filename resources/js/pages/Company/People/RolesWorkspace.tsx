import React from 'react';
import { Link } from '@inertiajs/react';
import { Home, ShieldCheck, UserRoundPlus, Users } from 'lucide-react';
import {
  AdministrationShell,
  CrmChip,
  CrmDataState,
  CrmPageHead,
  CrmPageStat,
  CrmStatusPill,
} from '@/pages/Company/design';

/**
 * Every job a member of staff can be given: what it is for, the page it opens
 * on, the areas it opens and who holds it. One card each, senior first.
 *
 * Roles are read-only here: `spatie_roles` carries no column marking a system
 * role, so there is no safe rule for who may edit one.
 */

interface RoleRow {
  id: number;
  name: string;
  permissions_count: number;
  users_count: number;
  description: string | null;
  home: string;
  areas: string[];
}

interface Props {
  roles: RoleRow[];
  permissionCount: number;
}

export default function RolesWorkspace({ roles }: Props) {
  const held = roles.reduce((sum, role) => sum + role.users_count, 0);

  return (
    <AdministrationShell title="Roles">
      <CrmPageHead
        eyebrow="Admin"
        title="Roles"
        description="Give somebody a role from their employee page. It decides where they start and what they can open."
        stats={
          <>
            <CrmPageStat icon={ShieldCheck} value={roles.length} caption="Roles" />
            <CrmPageStat icon={Users} value={held} caption="Given to people" />
            <CrmPageStat icon={UserRoundPlus} value={roles.filter((role) => role.users_count === 0).length} caption="Not used yet" />
          </>
        }
      />

      {roles.length === 0 ? (
        <CrmDataState kind="empty" icon={ShieldCheck} title="No roles defined" description="Roles are created by the application's seeders." />
      ) : (
        <ul className="grid auto-rows-fr grid-cols-1 gap-3 pb-16 sm:grid-cols-2 xl:grid-cols-3">
          {roles.map((role) => (
            <li key={role.id} className="min-w-0">
              <Link href={`/company/people/roles/${role.id}`} className="crm-lift flex h-full min-w-0 flex-col rounded-[26px] bg-white p-4 shadow-ovs-crmPanel">
                <span className="flex min-w-0 items-start justify-between gap-2">
                  <span className="min-w-0 truncate text-[15px] font-semibold text-ovs-crm-text-primary" title={role.name}>
                    {role.name}
                  </span>
                  <CrmStatusPill tone={role.users_count > 0 ? 'good' : 'neutral'}>
                    {role.users_count} {role.users_count === 1 ? 'person' : 'people'}
                  </CrmStatusPill>
                </span>
                <span className="mt-1.5 line-clamp-2 min-h-[34px] text-[12.5px] leading-[17px] text-ovs-crm-text-secondary">
                  {role.description ?? `A custom role with ${role.permissions_count} ${role.permissions_count === 1 ? 'permission' : 'permissions'}.`}
                </span>
                <span className="mt-2.5 flex items-center gap-1.5 text-[12px] font-semibold text-ovs-crm-text-primary">
                  <Home className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                  <span className="truncate">Opens on {role.areas.length === 0 ? 'Calendar' : role.home}</span>
                </span>
                <span className="mt-auto flex flex-wrap gap-1.5 pt-3">
                  {role.areas.length === 0 ? <CrmChip>Calendar only</CrmChip> : role.areas.map((area) => <CrmChip key={area}>{area}</CrmChip>)}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </AdministrationShell>
  );
}
