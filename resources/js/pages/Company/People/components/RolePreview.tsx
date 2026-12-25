import React from 'react';
import { Home } from 'lucide-react';
import { CrmChip, washStyle } from '@/pages/Company/design';

/*
 * What somebody will find when they sign in with a role, shown before it is
 * given: the page they start on and the areas in their menu.
 */

export interface RoleChoice {
  permissions_count: number;
  description: string | null;
  home: string;
  areas: string[];
}

export function RolePreview({ role }: { role: RoleChoice }) {
  return (
    <div className="rounded-[18px] p-3.5" style={washStyle('#235496', 10)}>
      {role.description && <p className="text-[13px] font-semibold leading-[18px] text-ovs-crm-text-primary">{role.description}</p>}
      <p className="mt-2 flex items-center gap-1.5 text-[12px] text-ovs-crm-text-secondary">
        <Home className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
        Opens on {role.areas.length === 0 ? 'Calendar' : role.home}
      </p>
      <div className="mt-2 flex flex-wrap gap-1.5">
        {[...role.areas, 'Calendar', 'Attendance', 'Leave'].map((area) => (
          <CrmChip key={area}>{area}</CrmChip>
        ))}
      </div>
    </div>
  );
}
