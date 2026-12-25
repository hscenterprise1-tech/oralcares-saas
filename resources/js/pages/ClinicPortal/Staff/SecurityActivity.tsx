import { useState } from 'react';
import { router } from '@inertiajs/react';
import { ScrollText } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { SearchPill } from '@/clinic/ui/colourful';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { cn } from '@/lib/utils';
import { FilterSelect } from '@/pages/ClinicPortal/Patients/components/patient360/v2/ui';
import { SURFACE } from '@/pages/ClinicPortal/Admin/components/workspace/kit';
import { TeamTabs, type TeamLinks } from './components/TeamTabs';

interface Row {
  id: number;
  event: string;
  label: string;
  actor: string;
  target: string | null;
  branch: string | null;
  detail: string | null;
  at: string | null;
}

/** `SecurityActivityController::index`: the server is the contract. */
interface Props {
  rows: Row[];
  groups: Record<string, string>;
  filters: { type: string; q: string };
  links: TeamLinks;
}

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '—');

export default function SecurityActivity(props: Props) {
  return (
    <ClinicPortalShell title="Security activity">
      <SecurityActivityPage {...props} />
    </ClinicPortalShell>
  );
}

/** Who changed access, signed someone out, or was locked out, and when. Never shows passwords or links. */
function SecurityActivityPage({ rows, groups, filters, links }: Props) {
  const [search, setSearch] = useState(filters.q);
  const go = (next: Partial<{ type: string; q: string }>) => {
    const query = { type: filters.type, q: search, ...next };
    router.get(links.activity, { ...(query.type ? { type: query.type } : {}), ...(query.q ? { q: query.q } : {}) }, { preserveScroll: true, preserveState: true, replace: true });
  };

  return (
    <div className="w-full pb-12">
      <PageHeader icon={ScrollText} title="Security activity" description="Who changed someone’s access, signed them out, or was locked out. The latest 100 events you can see." />
      <TeamTabs active="activity" links={links} />

      <form className="mb-4 flex flex-wrap items-center gap-3" onSubmit={(event) => { event.preventDefault(); go({}); }}>
        <FilterSelect label="Type" value={filters.type} onChange={(type) => go({ type })} options={Object.entries(groups).map(([value, label]) => ({ value, label }))} />
        <SearchPill className="min-w-0" label="Search activity" placeholder="Search a name or action, then press Enter" value={search} onChange={setSearch} />
      </form>

      {rows.length === 0 ? (
        <EmptyState
          title={filters.type || filters.q ? 'Nothing matches' : 'Nothing recorded yet'}
          description={filters.type || filters.q ? 'No activity matches this type and search.' : 'Access changes, sign-outs and lockouts will appear here.'}
          action={filters.type || filters.q ? <Button onClick={() => { setSearch(''); router.get(links.activity, {}, { replace: true }); }}>Show all</Button> : undefined}
        />
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-[#EEF2F6]')}>
          {rows.map((row) => (
            <li key={row.id} className="flex flex-wrap items-start gap-x-4 gap-y-1 px-4 py-3.5 sm:px-5">
              <div className="min-w-0 flex-1 basis-60">
                <p className="text-[14px] font-bold text-[#1D1D1F]">
                  {row.label}
                  {row.target && <span className="font-semibold text-[#55555C]"> · {row.target}</span>}
                </p>
                <p className="text-[12.5px] text-[#55555C]">
                  By {row.actor}
                  {row.branch ? ` · ${row.branch}` : ''}
                  {row.detail ? ` · ${row.detail}` : ''}
                </p>
              </div>
              <time className="shrink-0 text-[12.5px] text-[#6E6E73]" dateTime={row.at ?? undefined}>{when(row.at)}</time>
            </li>
          ))}
        </ul>
      )}

      <Notice tone="info" className="mt-4">
        Passwords, one-time links and codes are never recorded here. A manager limited to some branches sees only the people at those branches.
      </Notice>
    </div>
  );
}
