import { FilterSelect } from '@/pages/ClinicPortal/Patients/components/patient360/v2/ui';
import { useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Armchair, ArrowRight, Building2, MapPin, Plus, Stethoscope, Trash2, UserRound, Users } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { CARD_COLOURS, FigureCard, SearchPill } from '@/clinic/ui/colourful';
import { Modal } from '@/clinic/ui/Modal';
import { Notice } from '@/clinic/ui/Notice';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { Pagination } from '@/clinic/ui/Pagination';
import { EmptyState } from '@/clinic/ui/states';
import { humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { BranchDialog, type Branch } from './components/BranchDialog';
import type { InfraLinks } from './components/InfraTabs';
import { Pill, SURFACE, TINTS, Tile } from './components/workspace/kit';

/** `BranchController::index`: the server is the contract. */
interface Props {
  branches: Branch[];
  pagination: { total: number; from: number | null; to: number | null; prev: string | null; next: string | null };
  filters: { search: string; status: string };
  branchStatuses: string[];
  branchLimit: { current: number; allowed: number | null };
  totals: { active: number; doctors: number; staff: number; chairs: number };
  canManageAll: boolean;
  staffOptions: { id: number; name: string }[];
  links: InfraLinks;
}

const TODAY = { open: ['green', 'Open today'], closed: ['slate', 'Closed today'], holiday: ['amber', 'Holiday'], unset: ['slate', 'Hours not set'] } as const;

export default function Branches(props: Props) {
  return (
    <ClinicPortalShell title="Branches">
      <BranchesPage {...props} />
    </ClinicPortalShell>
  );
}

/** The clinic's locations, with who and what is at each. */
function BranchesPage({ branches, pagination, filters, branchStatuses, branchLimit, totals, canManageAll, staffOptions, links }: Props) {
  const [adding, setAdding] = useState(false);
  const [removing, setRemoving] = useState<Branch | null>(null);
  const [busy, setBusy] = useState(false);
  const [search, setSearch] = useState(filters.search);
  const atLimit = branchLimit.allowed !== null && branchLimit.current >= branchLimit.allowed;
  const filtered = filters.search !== '' || filters.status !== '';

  const apply = (next: { search: string; status: string }) =>
    router.get(links.branches, Object.fromEntries(Object.entries(next).filter(([, v]) => v !== '')), { preserveState: true, preserveScroll: true, replace: true });

  useEffect(() => {
    if (search === filters.search) {
      return;
    }
    const timer = setTimeout(() => apply({ search, status: filters.status }), 300);

    return () => clearTimeout(timer);
  }, [search]);

  return (
    <div className="w-full pb-12">
      <PageHeader
        icon={Building2}
        title="Branches"
        description={branchLimit.allowed !== null ? `${branchLimit.current} of ${branchLimit.allowed} branches in your plan` : `${branchLimit.current} ${branchLimit.current === 1 ? 'branch' : 'branches'}`}
        actions={canManageAll ? <Button tone="primary" onClick={() => setAdding(true)} disabled={atLimit}><Plus className="h-4 w-4" aria-hidden="true" /> New branch</Button> : undefined}
      />
      {atLimit && canManageAll && <Notice tone="warning" className="mb-4">Your plan has no room for another branch. Ask OralCares to upgrade it.</Notice>}

      <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <FigureCard icon={Building2} title="Active branches" value={String(totals.active)} colour={CARD_COLOURS[0]} />
        <FigureCard icon={Stethoscope} title="Doctors" value={String(totals.doctors)} colour={CARD_COLOURS[3]} />
        <FigureCard icon={Users} title="Staff" value={String(totals.staff)} colour={CARD_COLOURS[2]} />
        <FigureCard icon={Armchair} title="Dental chairs" value={String(totals.chairs)} colour={CARD_COLOURS[5]} />
      </div>

      <div className="mb-4 flex flex-wrap items-center gap-3">
        <SearchPill className="min-w-0" label="Search branches" placeholder="Search name, code or city" value={search} onChange={setSearch} />
        <FilterSelect className="h-11 shrink-0" label="Status" value={filters.status} onChange={(status) => apply({ search, status })} options={[{ value: '', label: 'All statuses' }, ...branchStatuses.map((s) => ({ value: s, label: humanize(s) }))]} />
      </div>

      {branches.length === 0 ? (
        filtered ? (
          <EmptyState title="No branch matches" description="Change the search or the status." action={<Button onClick={() => { setSearch(''); apply({ search: '', status: '' }); }}>Show all</Button>} />
        ) : (
          <EmptyState title="No branches yet" description="Add your first branch." action={canManageAll ? <Button tone="primary" onClick={() => setAdding(true)}>New branch</Button> : undefined} />
        )
      ) : (
        <div className="grid gap-4 xl:grid-cols-2">
          {branches.map((branch) => {
            const [tone, state] = TODAY[branch.today_state];

            return (
              <article key={branch.id} className={cn(SURFACE, 'flex min-w-0 flex-col p-4 sm:p-5')}>
                <header className="flex items-start gap-3">
                  <Tile icon={Building2} colour={branch.is_main ? 'teal' : 'blue'} />
                  <div className="min-w-0 flex-1">
                    <h2 className="truncate text-[18px] font-bold tracking-[-0.02em] text-[#1D1D1F]">{branch.name}</h2>
                    <p className="flex items-center gap-1 text-[13px] text-[#55555C]">
                      <MapPin className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                      <span className="truncate">{[branch.city, branch.is_main ? 'Main branch' : null].filter(Boolean).join(' · ') || 'No address yet'}</span>
                    </p>
                  </div>
                  <div className="flex shrink-0 flex-col items-end gap-1">
                    <Pill tone={tone}>{state}</Pill>
                    {branch.status !== 'active' && <Pill tone="rose">{humanize(branch.status)}</Pill>}
                  </div>
                </header>
                <dl className="mt-4 grid grid-cols-3 gap-2">
                  {([
                    ['Doctors', branch.doctors_count, 'pink'],
                    ['Staff', branch.staff_count, 'blue'],
                    ['Chairs', branch.chairs_count, 'amber'],
                  ] as const).map(([label, count, colour]) => (
                    <div key={label} className={cn('rounded-2xl px-3 py-2.5', TINTS[colour])}>
                      <dt className="text-[12px] font-semibold text-[#55555C]">{label}</dt>
                      <dd className="text-[22px] font-bold leading-7 tabular-nums text-[#1D1D1F]">{count}</dd>
                    </div>
                  ))}
                </dl>
                <p className="mt-3 text-[13px] text-[#55555C]">{branch.today_state === 'holiday' ? 'Closed for a holiday today' : `Today: ${branch.today_hours_label}`}</p>
                <footer className="mt-auto flex flex-wrap items-center gap-2.5 pt-3">
                  <span aria-hidden="true" className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-gradient-to-b from-[#2F7BEF] to-[#1E4FA8] text-white"><UserRound className="h-4 w-4" /></span>
                  <p className="min-w-0 flex-1 basis-28 truncate text-[13px] font-semibold text-[#1D1D1F]">{branch.manager_name ?? 'No manager assigned'}</p>
                  {canManageAll && !branch.is_main && (
                    <button type="button" aria-label={`Delete ${branch.name}`} onClick={() => setRemoving(branch)} className="grid h-11 w-11 shrink-0 place-items-center rounded-full text-[#55555C] hover:bg-[#FFF0EE] hover:text-[#C01048]">
                      <Trash2 className="h-4 w-4" aria-hidden="true" />
                    </button>
                  )}
                  <Link href={branch.show_url} className="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-[#0F766E] px-5 text-[14px] font-bold text-white hover:bg-[#115E59] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4]">
                    Manage <ArrowRight className="h-4 w-4" aria-hidden="true" />
                  </Link>
                </footer>
              </article>
            );
          })}
        </div>
      )}
      <Pagination prevHref={pagination.prev} nextHref={pagination.next} summary={pagination.total > branches.length ? `Showing ${pagination.from}–${pagination.to} of ${pagination.total}` : null} />

      {adding && <BranchDialog branch={null} statuses={branchStatuses} staff={staffOptions} base={links.branches} canManageAll={canManageAll} onClose={() => setAdding(false)} />}
      {removing && (
        <Modal
          open
          onOpenChange={(open) => !open && setRemoving(null)}
          size="sm"
          title={`Delete ${removing.name}?`}
          description="Only a branch with no patient, money or stock records, and no staff placed only there, can be deleted. Otherwise set it to inactive."
          footer={
            <>
              <Button onClick={() => setRemoving(null)} disabled={busy}>Cancel</Button>
              <Button tone="danger" loading={busy} onClick={() => router.delete(`${links.branches}/${removing.id}`, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setRemoving(null); } })}>Delete</Button>
            </>
          }
        >
          <p className="text-[13px] text-cx-text-2">Its floors, rooms, chairs, hours and holidays are removed with it. This cannot be undone.</p>
        </Modal>
      )}
    </div>
  );
}
