import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Armchair, ArrowLeft, Building2, CalendarOff, ChevronRight, Clock, DoorOpen, IdCard, Layers, LayoutGrid, ListOrdered, Pencil, SlidersHorizontal, Stethoscope, type LucideIcon } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { Select } from '@/clinic/ui/controls';
import { useDentalLook } from '@/clinic/ui/dental';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { cn } from '@/lib/utils';
import { BranchDialog } from './components/BranchDialog';
import { Departments, Overview, Preferences, Profile, Queue, Team } from './components/workspace/General';
import { SURFACE, TINTS, Tile, type Colour, type Workspace } from './components/workspace/kit';
import { Holidays, Hours } from './components/workspace/Schedule';
import { Chairs, Rooms } from './components/workspace/Space';

interface Section {
  key: string;
  label: string;
  icon: LucideIcon;
  colour: Colour;
  group: string;
}

const SECTIONS: Section[] = [
  { key: 'overview', label: 'Overview', icon: LayoutGrid, colour: 'blue', group: 'Branch' },
  { key: 'profile', label: 'Branch profile', icon: IdCard, colour: 'teal', group: 'Branch' },
  { key: 'departments', label: 'Departments', icon: Layers, colour: 'violet', group: 'Team' },
  { key: 'team', label: 'Doctors & staff', icon: Stethoscope, colour: 'pink', group: 'Team' },
  { key: 'rooms', label: 'Floors & rooms', icon: DoorOpen, colour: 'amber', group: 'Space' },
  { key: 'chairs', label: 'Dental chairs', icon: Armchair, colour: 'teal', group: 'Space' },
  { key: 'hours', label: 'Working hours', icon: Clock, colour: 'green', group: 'Schedule' },
  { key: 'holidays', label: 'Holidays', icon: CalendarOff, colour: 'rose', group: 'Schedule' },
  { key: 'queue', label: 'Queue', icon: ListOrdered, colour: 'violet', group: 'Operations' },
  { key: 'preferences', label: 'Preferences', icon: SlidersHorizontal, colour: 'slate', group: 'Operations' },
];

const STATUSES = ['active', 'inactive', 'suspended'];

export default function BranchShow(props: Workspace) {
  return (
    <ClinicPortalShell title={props.branch.name}>
      <BranchPage key={props.branch.id} {...props} />
    </ClinicPortalShell>
  );
}

function BranchPage(props: Workspace) {
  const { branch, links, canManageAll, branchOptions } = props;
  const dental = useDentalLook();
  const sections = SECTIONS.filter((s) => dental || s.key !== 'chairs');
  const [section, setSection] = useState(() => {
    const asked = new URLSearchParams(window.location.search).get('section');

    return sections.some((s) => s.key === asked) ? (asked as string) : 'overview';
  });
  const [editing, setEditing] = useState(false);
  const current = sections.find((s) => s.key === section)!;

  const open = (key: string) => {
    setSection(key);
    // The section is part of the address, so a reload or a saved form comes back to it.
    router.replace({ url: `${links.self}?section=${key}`, preserveState: true, preserveScroll: true });
  };
  const edit = () => setEditing(true);

  return (
    <div className="w-full pb-12">
      <Link href={links.branches} className="mb-3 inline-flex min-h-9 items-center gap-1.5 text-[13px] font-semibold text-[#0F766E] hover:underline">
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> All branches
      </Link>
      <PageHeader
        icon={dental ? current.icon : Building2}
        title={branch.name}
        description={[current.label, branch.city, `Today: ${branch.today_hours_label}`].filter(Boolean).join(' · ')}
        actions={
          <>
            {branchOptions.length > 1 && (
              <Select aria-label="Switch branch" value={String(branch.id)} onChange={(e) => router.visit(`${branchOptions.find((b) => String(b.id) === e.target.value)!.url}?section=${section}`)} options={branchOptions.map((b) => ({ value: String(b.id), label: b.name }))} />
            )}
            <Button tone="primary" onClick={edit}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit branch</Button>
          </>
        }
      />

      <div className="flex flex-col gap-3.5 lg:flex-row lg:items-start">
        {/* On a phone the sections are a menu under the overview; inside one, a way back. */}
        {section !== 'overview' && (
          <button type="button" onClick={() => open('overview')} className={cn(SURFACE, 'flex min-h-11 items-center gap-2 px-4 text-[14px] font-bold text-[#0F766E] lg:hidden')}>
            <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Branch menu
          </button>
        )}
        <nav aria-label="Branch sections" className={cn(SURFACE, 'order-last shrink-0 flex-col gap-1 p-2 lg:order-none lg:flex lg:w-[232px]', section === 'overview' ? 'flex' : 'hidden')}>
          {sections.map((s, i) => (
            <div key={s.key} className={s.key === 'overview' ? 'hidden lg:block' : undefined}>
              {s.group !== sections[i - 1]?.group && <p className="px-2.5 pb-0.5 pt-2 text-[12px] font-bold text-[#55555C]">{s.group}</p>}
              <button
                type="button"
                aria-current={s.key === section ? 'page' : undefined}
                onClick={() => open(s.key)}
                className={cn(
                  'flex min-h-11 w-full items-center gap-2.5 whitespace-nowrap rounded-[13px] border-[1.5px] border-transparent px-2 text-left text-[14px] font-medium text-[#1D1D1F] focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4]',
                  s.key === section ? cn(TINTS[s.colour], 'border-[#0F766E] font-bold') : 'hover:bg-[#F5F9F9]',
                )}
              >
                <Tile icon={s.icon} colour={s.colour} size="sm" />
                <span className="min-w-0 flex-1 truncate">{s.label}</span>
                <ChevronRight className="h-4 w-4 shrink-0 text-[#9AA5B1] lg:hidden" aria-hidden="true" />
              </button>
            </div>
          ))}
        </nav>

        <div className="min-w-0 flex-1 space-y-3.5">
          {section === 'overview' && <Overview {...props} open={open} />}
          {section === 'profile' && <Profile {...props} edit={edit} />}
          {section === 'departments' && <Departments {...props} />}
          {section === 'team' && <Team {...props} />}
          {section === 'rooms' && <Rooms {...props} />}
          {section === 'chairs' && <Chairs {...props} />}
          {section === 'hours' && <Hours {...props} />}
          {section === 'holidays' && <Holidays {...props} />}
          {section === 'queue' && <Queue {...props} />}
          {section === 'preferences' && <Preferences {...props} edit={edit} />}
        </div>
      </div>

      {editing && <BranchDialog branch={branch} statuses={STATUSES} staff={props.staffOptions} base={links.branches} canManageAll={canManageAll} onClose={() => setEditing(false)} />}
    </div>
  );
}
