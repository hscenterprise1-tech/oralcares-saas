import { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import { CalendarOff, Clock, IndianRupee, KeyRound, Plus, ShieldAlert, Stethoscope } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { ButtonLink } from '@/clinic/ui/Button';
import { CARD_COLOURS, FigureCard, SearchPill } from '@/clinic/ui/colourful';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { EmptyState } from '@/clinic/ui/states';
import { cn } from '@/lib/utils';
import { Pill, SURFACE } from '@/pages/ClinicPortal/Admin/components/workspace/kit';
import { FilterSelect } from '@/pages/ClinicPortal/Patients/components/patient360/v2/ui';
import { shortDate } from './components/format';
import { TeamTabs, type TeamLinks } from './components/TeamTabs';

interface DoctorRow {
  id: number;
  name: string;
  employee_code: string | null;
  status: string | null;
  staff_type_label: string | null;
  specialty: string | null;
  headline: string | null;
  registration_number: string | null;
  registration_state: 'none' | 'valid' | 'expiring_soon' | 'expired';
  registration_expires_at: string | null;
  consultation_fee: number | null;
  has_fee: boolean;
  has_schedule: boolean;
  services_count: number;
  primary_branch: string | null;
  branches: string[];
  has_login: boolean;
  invitation_pending: boolean;
  is_active: boolean;
}

/** `TeamOverviewController::doctors`: the server is the contract. */
interface Props {
  rows: DoctorRow[];
  summary: { total: number; with_login: number; registration_attention: number; no_schedule: number; no_fee: number };
  links: TeamLinks & { show: string; create: string };
}

const REGISTRATION: Record<DoctorRow['registration_state'], ['green' | 'amber' | 'slate' | 'rose', string]> = {
  valid: ['green', 'Registration valid'],
  expiring_soon: ['amber', 'Registration expires soon'],
  expired: ['rose', 'Registration expired'],
  none: ['slate', 'No registration date'],
};

export default function Doctors(props: Props) {
  return (
    <ClinicPortalShell title="Doctors">
      <DoctorsPage {...props} />
    </ClinicPortalShell>
  );
}

/** Every doctor and practitioner: what they are registered for, where they work and what is still missing. */
function DoctorsPage({ rows, summary, links }: Props) {
  const [search, setSearch] = useState('');
  const [registration, setRegistration] = useState('');
  const [login, setLogin] = useState('');
  const [branch, setBranch] = useState('');
  const href = (id: number) => links.show.replace('__ID__', String(id));

  const branches = useMemo(() => [...new Set(rows.flatMap((row) => row.branches))].sort(), [rows]);
  const shown = useMemo(
    () =>
      rows.filter(
        (row) =>
          (search.trim() === '' || `${row.name} ${row.specialty ?? ''} ${row.headline ?? ''} ${row.registration_number ?? ''} ${row.employee_code ?? ''}`.toLowerCase().includes(search.trim().toLowerCase())) &&
          (registration === '' || row.registration_state === registration) &&
          (login === '' || (login === 'yes' ? row.has_login : !row.has_login)) &&
          (branch === '' || row.branches.includes(branch)),
      ),
    [rows, search, registration, login, branch],
  );
  const filtered = search !== '' || registration !== '' || login !== '' || branch !== '';

  return (
    <div className="w-full pb-12">
      <PageHeader
        icon={Stethoscope}
        title="Doctors"
        description="Registration, hours, fees and sign-in for every doctor."
        actions={
          <ButtonLink href={links.create} tone="primary">
            <Plus className="h-4 w-4" aria-hidden="true" /> Add doctor
          </ButtonLink>
        }
      />
      <TeamTabs active="doctors" links={links} />

      <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <FigureCard icon={Stethoscope} title="Active doctors" value={String(summary.total)} colour={CARD_COLOURS[0]} />
        <FigureCard icon={KeyRound} title="Can sign in" value={String(summary.with_login)} colour={CARD_COLOURS[3]} />
        <FigureCard icon={ShieldAlert} title="Registration to renew" value={String(summary.registration_attention)} colour={CARD_COLOURS[1]} />
        <FigureCard icon={CalendarOff} title="No hours set" value={String(summary.no_schedule)} colour={CARD_COLOURS[2]} />
        <FigureCard icon={IndianRupee} title="No fee set" value={String(summary.no_fee)} colour={CARD_COLOURS[4]} />
      </div>

      <div className="mb-4 flex flex-wrap items-center gap-3">
        <SearchPill className="min-w-0" label="Search doctors" placeholder="Search name, specialty or registration" value={search} onChange={setSearch} />
        <FilterSelect
          className="h-11 shrink-0"
          label="Registration"
          value={registration}
          onChange={setRegistration}
          options={[{ value: '', label: 'Any registration' }, { value: 'valid', label: 'Valid' }, { value: 'expiring_soon', label: 'Expires soon' }, { value: 'expired', label: 'Expired' }, { value: 'none', label: 'No date' }]}
        />
        <FilterSelect className="h-11 shrink-0" label="Sign-in" value={login} onChange={setLogin} options={[{ value: '', label: 'Any sign-in' }, { value: 'yes', label: 'Can sign in' }, { value: 'no', label: 'Profile only' }]} />
        {branches.length > 1 && <FilterSelect className="h-11 shrink-0" label="Branch" value={branch} onChange={setBranch} options={[{ value: '', label: 'All branches' }, ...branches.map((name) => ({ value: name, label: name }))]} />}
      </div>

      {shown.length === 0 ? (
        <EmptyState
          title={rows.length === 0 ? 'No doctors yet' : 'No doctor matches'}
          description={rows.length === 0 ? 'Add a doctor, with or without a sign-in.' : 'Change the search or the filters.'}
          action={rows.length === 0 ? <ButtonLink href={links.create} tone="primary">Add doctor</ButtonLink> : <button type="button" onClick={() => { setSearch(''); setRegistration(''); setLogin(''); setBranch(''); }} className="text-[13.5px] font-bold text-[#0F766E] underline">Show all</button>}
        />
      ) : (
        <ul className="grid gap-3 xl:grid-cols-2">
          {shown.map((row) => {
            const [tone, label] = REGISTRATION[row.registration_state];

            return (
              <li key={row.id}>
                <Link href={href(row.id)} className={cn(SURFACE, 'flex h-full min-w-0 flex-col gap-3 p-4 hover:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#99F6E4] sm:p-5', !row.is_active && 'opacity-70')}>
                  <div className="flex items-start gap-3">
                    <PersonAvatar name={row.name} />
                    <div className="min-w-0 flex-1">
                      <p className="truncate text-[16px] font-bold tracking-[-0.01em] text-[#1D1D1F]">{row.name}</p>
                      <p className="truncate text-[13px] text-[#55555C]">{[row.headline, row.specialty ?? row.staff_type_label].filter(Boolean).join(' · ') || 'No specialty set'}</p>
                      {row.employee_code && <p className="text-[12px] text-[#6E6E73]">ID {row.employee_code}</p>}
                    </div>
                    <Pill tone={row.has_login ? 'green' : row.invitation_pending ? 'amber' : 'slate'}>{row.has_login ? 'Can sign in' : row.invitation_pending ? 'Invited' : 'Profile only'}</Pill>
                  </div>
                  <div className="flex flex-wrap gap-1.5">
                    <Pill tone={tone}>{label}</Pill>
                    {row.registration_expires_at && <Pill tone="slate">Until {shortDate(row.registration_expires_at)}</Pill>}
                    {!row.has_schedule && (
                      <Pill tone="amber">
                        <Clock className="mr-1 h-3 w-3" aria-hidden="true" /> No hours set
                      </Pill>
                    )}
                    {!row.has_fee && <Pill tone="amber">No fee set</Pill>}
                    {!row.is_active && <Pill tone="rose">Not taking patients</Pill>}
                  </div>
                  <dl className="mt-auto grid grid-cols-2 gap-x-4 gap-y-1 text-[13px] text-[#55555C]">
                    <div className="min-w-0">
                      <dt className="sr-only">Branches</dt>
                      <dd className="truncate">{row.branches.length === 0 ? 'No branch' : `${row.primary_branch ?? row.branches[0]}${row.branches.length > 1 ? ` +${row.branches.length - 1}` : ''}`}</dd>
                    </div>
                    <div className="text-right">
                      <dt className="sr-only">Fee and services</dt>
                      <dd>
                        {row.consultation_fee !== null ? `₹${row.consultation_fee.toLocaleString('en-IN')} · ` : ''}
                        {row.services_count} {row.services_count === 1 ? 'service' : 'services'}
                      </dd>
                    </div>
                  </dl>
                </Link>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
