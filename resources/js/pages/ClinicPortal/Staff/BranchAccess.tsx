import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Building2, ShieldCheck } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { EmptyState } from '@/clinic/ui/states';
import { humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { Pill, SURFACE } from '@/pages/ClinicPortal/Admin/components/workspace/kit';
import { TeamTabs, type TeamLinks } from './components/TeamTabs';

interface Person {
  id: number;
  name: string;
  staff_type_label: string | null;
  status: string | null;
  has_login: boolean;
  is_owner: boolean;
  roles: string[];
}

/** `BranchAccessController::index`: the server is the contract. */
interface Props {
  branches: { id: number; name: string; people: Person[] }[];
  clinic_wide: Person[];
  unplaced: Person[];
  canChangeRoles: boolean;
  links: TeamLinks & { profile: string; branchRoles: string };
}

export default function BranchAccess(props: Props) {
  return (
    <ClinicPortalShell title="Access by branch">
      <BranchAccessPage {...props} />
    </ClinicPortalShell>
  );
}

/** Who works at each branch and what they can do there. A person can hold different roles at different branches. */
function BranchAccessPage({ branches, clinic_wide, unplaced, canChangeRoles, links }: Props) {
  const [open, setOpen] = useState<number | null>(null);
  const profile = (id: number) => links.profile.replace('__ID__', String(id));
  const everyone = branches.length + clinic_wide.length + unplaced.length;

  const row = (person: Person) => (
    <li key={person.id} className="flex flex-wrap items-center gap-x-4 gap-y-1.5 px-4 py-3 sm:px-5">
      <PersonAvatar name={person.name} />
      <div className="min-w-0 flex-1 basis-40">
        <Link href={profile(person.id)} className="block truncate text-[14px] font-bold text-[#1D1D1F] hover:underline">{person.name}</Link>
        <p className="truncate text-[12.5px] text-[#55555C]">{person.staff_type_label ?? 'Staff'}{!person.has_login ? ' · no login' : ''}</p>
      </div>
      <div className="flex min-w-0 flex-wrap gap-1.5 sm:w-72 sm:justify-end">
        {person.roles.length === 0 ? (
          <span className="text-[12.5px] text-[#6E6E73]">{person.has_login ? 'No role at this branch' : '—'}</span>
        ) : (
          person.roles.map((role) => <Pill key={role} tone="violet">{humanize(role)}</Pill>)
        )}
      </div>
      {canChangeRoles && person.has_login && !person.is_owner && (
        <Link href={profile(person.id)} className="text-[12.5px] font-semibold text-[#0B7A75] underline-offset-2 hover:underline">Change roles</Link>
      )}
    </li>
  );

  return (
    <div className="w-full pb-12">
      <PageHeader icon={ShieldCheck} title="Access by branch" description="What each person can do at each branch. Roles are held branch by branch, so someone can be Reception at one and Billing at another." />
      <TeamTabs active="access" links={links} />

      {everyone === 0 ? (
        <EmptyState title="No branches to show" description="Add a branch and place your team at it first." />
      ) : (
        <div className="space-y-5">
          {branches.map((branch) => (
            <section key={branch.id} aria-label={branch.name}>
              <h2 className="mb-2 flex items-center gap-2 text-[14px] font-bold text-[#1D1D1F]"><Building2 className="h-4 w-4 text-[#0F766E]" aria-hidden="true" />{branch.name}<span className="text-[12.5px] font-medium text-[#6E6E73]">{branch.people.length} {branch.people.length === 1 ? 'person' : 'people'}</span></h2>
              {branch.people.length === 0 ? <p className={cn(SURFACE, 'px-5 py-4 text-[13px] text-[#55555C]')}>Nobody is placed here yet.</p> : <ul className={cn(SURFACE, 'divide-y divide-[#EEF2F6]')}>{branch.people.map(row)}</ul>}
            </section>
          ))}

          {clinic_wide.length > 0 && (
            <section aria-label="The whole clinic">
              <h2 className="mb-2 text-[14px] font-bold text-[#1D1D1F]">Whole clinic</h2>
              <ul className={cn(SURFACE, 'divide-y divide-[#EEF2F6]')}>
                {clinic_wide.map((person) => (
                  <li key={person.id} className="flex flex-wrap items-center gap-x-4 gap-y-1.5 px-4 py-3 sm:px-5">
                    <PersonAvatar name={person.name} />
                    <p className="min-w-0 flex-1 basis-40 truncate text-[14px] font-bold text-[#1D1D1F]">{person.name}<span className="ml-2 text-[12px] font-semibold text-[#0F766E]">Owner</span></p>
                    <p className="text-[12.5px] text-[#55555C]">Holds every role at every branch</p>
                  </li>
                ))}
              </ul>
            </section>
          )}

          {unplaced.length > 0 && (
            <section aria-label="Not placed at a branch">
              <h2 className="mb-2 text-[14px] font-bold text-[#1D1D1F]">Not placed at a branch</h2>
              <ul className={cn(SURFACE, 'divide-y divide-[#EEF2F6]')}>{unplaced.map(row)}</ul>
            </section>
          )}
        </div>
      )}

      <Notice tone="info" className="mt-4">
        {canChangeRoles
          ? 'To change someone’s roles, open their profile and choose Change roles beside their branches. You may be asked to confirm your password first.'
          : 'You can see who holds which role. Changing roles is for the clinic owner and administrators.'}
      </Notice>
    </div>
  );
}
