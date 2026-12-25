import { useState } from 'react';
import { Deferred, Link } from '@inertiajs/react';
import { BellRing, CalendarPlus, ChevronLeft, ChevronRight, IndianRupee, Loader2, Search, SearchX, SlidersHorizontal, Trash2, UserCheck, UserPlus, UserRoundCheck, Users, X } from 'lucide-react';
import { useClinic } from '@/clinic/context';
import { BTN, BTN_GHOST, BTN_PRIMARY, BTN_SM, EmptyBlock, ErrorBlock, FOCUS, GroupLabel, Hero, PatientDialog, PButton, PillTabs, SkeletonRows } from '@/clinic/patients/kit';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { useIntake } from '@/clinic/shell/IntakeContext';
import { AppleStat, type AppleTone } from '@/clinic/ui/AppleStat';
import { Field, Input, Select, Switch } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { BALANCED_GRID, balancedCells } from '@/clinic/ui/balanced';
import { deskMode } from '@/pages/ClinicPortal/FrontDesk/components/desk';
import { PatientTable, type RowActions } from './components/directory/PatientTable';
import { NO_FILTERS, useDirectoryQuery } from './components/directory/useDirectoryQuery';
import type { DirectoryFilters, DirectoryPatient, DirectoryProps, DirectoryView } from './components/types';

/**
 * Patients: the clinic's directory. Figures the member may see, the views the
 * server offers them (`PatientDirectoryAudience`), search, filters and sort
 * run on the server, and the patients as a table or cards, a cursor page at a
 * time. What each row may do is decided again by the server.
 */

const VIEW_LABEL: Record<DirectoryView, string> = { today: 'Today', all: 'All patients', mine: 'My patients', followups: 'Follow-ups', covering: 'Covering' };

const VIEW_HEADING: Record<DirectoryView, string> = {
  today: 'Everyone who came in today',
  all: 'Every patient you can open',
  mine: 'Assigned to you, or seen by you',
  followups: 'Patients with a follow-up open for you',
  covering: 'Another doctor’s patients you are covering',
};

type Figures = { total: number; new_this_month: number; today: number; follow_ups_due: number; owing: number | null };

type Props = DirectoryProps & { figures?: Figures; links: DirectoryProps['links'] & { deleted?: string | null } };

export default function PatientsIndex(props: Props) {
  return (
    <ClinicPortalShell title="Patients">
      <Directory {...props} />
    </ClinicPortalShell>
  );
}

function FigureRow({ figures, billing, today, onPick }: { figures?: Figures; billing: boolean; today: string; onPick: (patch: Partial<DirectoryFilters>) => void }) {
  const month = `${today.slice(0, 8)}01`;
  const cards: { label: string; value: number | null | undefined; tone: AppleTone; icon: typeof Users; note: string; patch: Partial<DirectoryFilters> }[] = [
    { label: 'Patients', value: figures?.total, tone: 'teal', icon: Users, note: 'In your care', patch: { ...NO_FILTERS, view: 'all' } },
    { label: 'Here today', value: figures?.today, tone: 'blue', icon: UserCheck, note: 'Checked in today', patch: { view: 'today' } },
    { label: 'New this month', value: figures?.new_this_month, tone: 'violet', icon: CalendarPlus, note: 'Registered', patch: { view: 'all', registered_from: month, registered_to: '' } },
    { label: 'Follow-ups due', value: figures?.follow_ups_due, tone: 'amber', icon: BellRing, note: 'Today or overdue', patch: { follow_up_due: '1' } },
    ...(billing ? [{ label: 'Money due', value: figures?.owing, tone: 'rose' as AppleTone, icon: IndianRupee, note: 'Patients with a balance', patch: { has_due: '1' } }] : []),
  ];

  return (
    <ul className={BALANCED_GRID} aria-label="Patient figures">
      {cards.map((card, index) => (
        <li key={card.label} className={cn('min-w-0', balancedCells(cards.length)[index])}>
          {card.value === undefined || card.value === null ? (
            <div aria-label={`Loading ${card.label}`} className="h-[96px] animate-pulse rounded-[22px] bg-white motion-reduce:animate-none sm:h-[116px]" />
          ) : (
            <AppleStat className="h-full w-full" tone={card.tone} icon={card.icon} label={card.label} value={card.value.toLocaleString('en-IN')} note={card.note} onClick={() => onPick(card.patch)} description={card.label} />
          )}
        </li>
      ))}
    </ul>
  );
}

function Directory({ patients, filters, options, links, can, audience, today, figures }: Props) {
  const clinic = useClinic();
  const intake = useIntake();
  const mode = deskMode(clinic);
  const directory = useDirectoryQuery(filters, links.index);
  const [filtering, setFiltering] = useState(false);
  const isDoctor = audience === 'doctor';
  const multiBranch = (clinic?.accessible_branch_count ?? 0) > 1;
  // Branches the member may open; a list cut short by the shared limit is not offered as a filter.
  const branches = clinic && multiBranch && clinic.accessible_branches.length >= clinic.accessible_branch_count ? clinic.accessible_branches : [];
  // In a doctor's own list the doctor is the filter.
  const doctors = filters.view === 'mine' ? [] : options.doctors;
  const specialtyLabel = (key: string) => options.specialties.find((item) => item.key === key)?.label ?? key;
  const canEdit = (clinic?.permissions ?? []).includes('patient.edit');

  const chips = appliedChips(filters, {
    doctor: (id) => (id === 'none' ? 'Not assigned' : (doctors.find((item) => String(item.id) === id)?.name ?? 'Chosen doctor')),
    branch: (id) => branches.find((item) => String(item.id) === id)?.name ?? 'Chosen branch',
    specialty: specialtyLabel,
  });
  const clearFilters = () => directory.change({ ...NO_FILTERS, q: directory.query });

  const actions: RowActions = {
    profileHref: (patient) => (links.profile ? links.profile.replace('__ID__', String(patient.id)) : null),
    editHref: (patient: DirectoryPatient) => (canEdit && patient.status !== 'merged' ? route('clinic.patients.edit', patient.id) : null),
    checkIn: intake.available ? (patient) => intake.open('repeat', { id: patient.id, uhid: patient.uhid, name: patient.name }) : null,
  };

  // At the front desk, New patient registers and checks in in one step; elsewhere it is the full form.
  const newPatient =
    intake.available && intake.canRegister ? (
      <PButton variant="primary" icon={UserPlus} onClick={() => intake.open('new')}>
        New patient
      </PButton>
    ) : links.create ? (
      <Link href={links.create} className={BTN_PRIMARY}>
        <UserPlus className="h-4 w-4" aria-hidden="true" /> New patient
      </Link>
    ) : null;

  const empty = patients.data.length === 0;
  const narrowed = directory.query !== '' || chips.length > 0;

  return (
    <div className="patient-directory space-y-3.5 pb-6 sm:space-y-4">
      <Hero
        eyebrow="Patient management"
        title={isDoctor ? 'My patients' : 'Patients'}
        description={VIEW_HEADING[filters.view]}
        actions={
          <>
            {links.coverage && (
              <Link href={links.coverage} className={BTN}>
                <UserRoundCheck className="h-4 w-4" aria-hidden="true" /> Doctor cover
              </Link>
            )}
            {links.deleted && (
              <Link href={links.deleted} className={BTN}>
                <Trash2 className="h-4 w-4" aria-hidden="true" /> Deleted
              </Link>
            )}
            {newPatient}
          </>
        }
      />

      <Deferred data="figures" fallback={<FigureRow billing={Boolean(can.billing)} today={today} onPick={directory.change} />}>
        <FigureRow figures={figures} billing={Boolean(can.billing)} today={today} onPick={directory.change} />
      </Deferred>

      {options.views.length > 1 && (
        <PillTabs
          label="Which patients"
          value={filters.view}
          onChange={(view) => view !== filters.view && directory.change({ view })}
          options={options.views.map((key) => ({ key, label: VIEW_LABEL[key] }))}
        />
      )}

      <section aria-label="Patient list" className="apple-card overflow-hidden rounded-[22px]">
        <div className="flex flex-wrap items-center gap-2.5 p-3 sm:p-4">
          <label className="relative block min-w-0 flex-1 basis-[240px]">
            <span className="sr-only">Search by name, patient ID or mobile</span>
            <Search className="pointer-events-none absolute left-4 top-1/2 h-[18px] w-[18px] -translate-y-1/2 text-[#0F766E]" aria-hidden="true" />
            <input
              type="search"
              value={directory.query}
              onChange={(event) => directory.search(event.target.value)}
              onKeyDown={(event) => {
                if (event.key === 'Escape' && directory.query !== '') {
                  event.preventDefault();
                  directory.search('');
                }
              }}
              autoComplete="off"
              placeholder="Search name, patient ID or mobile"
              className="h-12 w-full rounded-full border border-[#D6E7E4] bg-[#F8FCFB] pl-11 pr-11 text-[14.5px] font-semibold text-[#1D1D1F] outline-none placeholder:font-normal placeholder:text-[#6E6E73] focus:border-[#0F766E] focus:bg-white focus:ring-4 focus:ring-[#0F766E]/15"
            />
            {directory.loading ? (
              <Loader2 className="pointer-events-none absolute right-4 top-1/2 h-4 w-4 -translate-y-1/2 animate-spin text-[#0F766E]" aria-hidden="true" />
            ) : (
              directory.query !== '' && (
                <button type="button" onClick={() => directory.search('')} aria-label="Clear search" className={cn('absolute right-1.5 top-1/2 grid h-9 w-9 -translate-y-1/2 place-items-center rounded-full text-[#6E6E73] hover:bg-[#F1F5F9]', FOCUS)}>
                  <X className="h-4 w-4" aria-hidden="true" />
                </button>
              )
            )}
          </label>
          <PButton icon={SlidersHorizontal} onClick={() => setFiltering(true)} aria-haspopup="dialog">
            Filters
            {chips.length > 0 && <span className="grid h-5 min-w-5 place-items-center rounded-full bg-[#0F766E] px-1 text-[12px] text-white">{chips.length}</span>}
          </PButton>
          <label className="flex items-center gap-2">
            <span className="sr-only">Sort patients</span>
            <select
              value={filters.sort ?? ''}
              onChange={(event) => directory.change({ sort: event.target.value })}
              className={cn('min-h-10 rounded-full border border-[#D6E7E4] bg-white px-3.5 text-[13px] font-bold text-[#1D1D1F] [@media(pointer:coarse)]:min-h-11', FOCUS)}
            >
              <option value="">Newest first</option>
              <option value="oldest">Oldest first</option>
              <option value="name">Name A–Z</option>
            </select>
          </label>
        </div>

        {chips.length > 0 && (
          <div className="flex flex-wrap items-center gap-1.5 px-3 pb-3 sm:px-4">
            {chips.map((chip) => (
              <button key={chip.label} type="button" onClick={() => directory.change(chip.clear)} aria-label={`Remove filter: ${chip.label}`} className={cn('inline-flex min-h-8 items-center gap-1.5 rounded-full bg-[#F0FDFA] px-3 text-[12.5px] font-bold text-[#0F766E] hover:bg-[#CCFBF1]', FOCUS)}>
                {chip.label}
                <X className="h-3.5 w-3.5" aria-hidden="true" />
              </button>
            ))}
            <button type="button" onClick={clearFilters} className={BTN_SM}>
              Clear all
            </button>
          </div>
        )}

        <div aria-live="polite" aria-busy={directory.loading || undefined}>
          {directory.failed ? (
            <div className="p-4">
              <ErrorBlock onRetry={directory.retry}>Patients could not be loaded. Nothing was changed.</ErrorBlock>
            </div>
          ) : directory.loading && empty ? (
            <SkeletonRows className="p-4" />
          ) : empty ? (
            <EmptyBlock
              icon={narrowed ? SearchX : Users}
              tone={narrowed ? 'amber' : 'teal'}
              title={narrowed ? 'No patients match' : filters.view === 'today' ? 'Nobody has checked in today' : 'No patients here yet'}
              action={
                narrowed ? (
                  <PButton onClick={directory.clearAll}>Clear search and filters</PButton>
                ) : options.views.includes('all') && filters.view !== 'all' ? (
                  <PButton onClick={() => directory.change({ view: 'all' })}>See all patients</PButton>
                ) : (
                  newPatient
                )
              }
            >
              {narrowed ? 'Check the spelling, or search by the mobile number.' : 'Patients appear here as they are registered or checked in.'}
            </EmptyBlock>
          ) : (
            <div className={cn(directory.loading && 'opacity-60 motion-safe:transition-opacity')}>
              <PatientTable patients={patients.data} actions={actions} options={{ doctorColumns: isDoctor, billing: Boolean(can.billing), today, specialtyLabel }} />
            </div>
          )}
        </div>

        {!directory.failed && !empty && (
          <nav aria-label="Pages" className="flex flex-wrap items-center justify-between gap-3 border-t border-[#E6EFED] px-4 py-3">
            <p className="text-[13px] font-semibold text-[#6E6E73]">
              {patients.data.length} {patients.data.length === 1 ? 'patient' : 'patients'}
              {patients.next_cursor || patients.prev_cursor ? ' on this page' : ''}
            </p>
            {(patients.next_cursor || patients.prev_cursor) && (
              <div className="flex gap-2">
                <PButton variant="small" icon={ChevronLeft} disabled={!patients.prev_cursor || directory.loading} onClick={() => directory.page(patients.prev_cursor)}>
                  Previous
                </PButton>
                <button type="button" className={BTN_SM} disabled={!patients.next_cursor || directory.loading} onClick={() => directory.page(patients.next_cursor)}>
                  Next <ChevronRight className="h-4 w-4" aria-hidden="true" />
                </button>
              </div>
            )}
          </nav>
        )}
      </section>

      {filtering && (
        <FilterDialog
          filters={filters}
          onChange={directory.change}
          onClear={clearFilters}
          onClose={() => setFiltering(false)}
          specialties={options.specialties}
          doctors={doctors}
          branches={branches.map((branch) => ({ id: branch.id, name: branch.name }))}
          doctorWord={mode.doctor}
          billing={Boolean(can.billing)}
          active={chips.length}
        />
      )}
    </div>
  );
}

type AppliedChip = { label: string; clear: Partial<DirectoryFilters> };

/** The filters in force, each with how to take it off. Search and the view are not filters. */
function appliedChips(filters: DirectoryFilters, names: { doctor: (id: string) => string; branch: (id: string) => string; specialty: (key: string) => string }): AppliedChip[] {
  const range = (label: string, from: string, to: string) => (from && to ? `${label} ${from} to ${to}` : from ? `${label} from ${from}` : `${label} up to ${to}`);
  const list: (AppliedChip | false)[] = [
    Boolean(filters.practitioner_id) && { label: `Doctor: ${names.doctor(filters.practitioner_id)}`, clear: { practitioner_id: '' } },
    Boolean(filters.branch_id) && { label: `Branch: ${names.branch(filters.branch_id)}`, clear: { branch_id: '' } },
    Boolean(filters.specialty) && { label: `Specialty: ${names.specialty(filters.specialty)}`, clear: { specialty: '' } },
    Boolean(filters.treatment_status || filters.active_care) && {
      label: `Treatment: ${filters.treatment_status === 'completed' ? 'completed' : filters.treatment_status === 'not_started' ? 'not started' : 'ongoing'}`,
      clear: { treatment_status: '', active_care: '' },
    },
    Boolean(filters.patient_type) && { label: filters.patient_type === 'new' ? 'New patients' : 'Repeat patients', clear: { patient_type: '' } },
    Boolean(filters.gender) && { label: `Gender: ${filters.gender}`, clear: { gender: '' } },
    Boolean(filters.age_min || filters.age_max) && { label: range('Age', filters.age_min, filters.age_max), clear: { age_min: '', age_max: '' } },
    Boolean(filters.registered_from || filters.registered_to) && { label: range('Registered', filters.registered_from, filters.registered_to), clear: { registered_from: '', registered_to: '' } },
    Boolean(filters.last_visit_from || filters.last_visit_to) && { label: range('Last visit', filters.last_visit_from, filters.last_visit_to), clear: { last_visit_from: '', last_visit_to: '' } },
    Boolean(filters.follow_up_due) && { label: 'Follow-up due', clear: { follow_up_due: '' } },
    Boolean(filters.has_due) && { label: 'Money due', clear: { has_due: '' } },
  ];

  return list.filter(Boolean) as AppliedChip[];
}

function FilterDialog({
  filters,
  onChange,
  onClear,
  onClose,
  specialties,
  doctors,
  branches,
  doctorWord,
  billing,
  active,
}: {
  filters: DirectoryFilters;
  onChange: (patch: Partial<DirectoryFilters>) => void;
  onClear: () => void;
  onClose: () => void;
  specialties: { key: string; label: string }[];
  doctors: { id: number; name: string }[];
  branches: { id: number; name: string }[];
  doctorWord: string;
  billing: boolean;
  active: number;
}) {
  const badRange = (from: string, to: string) => Boolean(from && to && from > to);

  return (
    <PatientDialog
      title="Filter patients"
      description="Each choice applies straight away."
      icon={SlidersHorizontal}
      size="lg"
      onClose={onClose}
      footer={
        <>
          {active > 0 && (
            <button type="button" onClick={onClear} className={cn(BTN_GHOST, 'mr-auto')}>
              Clear all
            </button>
          )}
          <PButton variant="primary" onClick={onClose}>
            Done
          </PButton>
        </>
      }
    >
      <GroupLabel>Care</GroupLabel>
      <div className="grid gap-3 sm:grid-cols-2">
        {doctors.length > 0 && (
          <Field label={doctorWord} htmlFor="filter-doctor">
            <Select id="filter-doctor" value={filters.practitioner_id} placeholder={`Any ${doctorWord.toLowerCase()}`} options={[{ value: 'none', label: 'Not assigned' }, ...doctors.map((item) => ({ value: String(item.id), label: item.name }))]} onChange={(event) => onChange({ practitioner_id: event.target.value })} />
          </Field>
        )}
        {branches.length > 0 && (
          <Field label="Branch" htmlFor="filter-branch">
            <Select id="filter-branch" value={filters.branch_id} placeholder="All branches" options={branches.map((item) => ({ value: String(item.id), label: item.name }))} onChange={(event) => onChange({ branch_id: event.target.value })} />
          </Field>
        )}
        {specialties.length > 1 && (
          <Field label="Specialty" htmlFor="filter-specialty">
            <Select id="filter-specialty" value={filters.specialty} placeholder="All specialties" options={specialties.map((item) => ({ value: item.key, label: item.label }))} onChange={(event) => onChange({ specialty: event.target.value })} />
          </Field>
        )}
        <Field label="Treatment" htmlFor="filter-treatment">
          <Select
            id="filter-treatment"
            value={filters.treatment_status || (filters.active_care ? 'ongoing' : '')}
            placeholder="Any"
            options={[
              { value: 'ongoing', label: 'Ongoing' },
              { value: 'completed', label: 'Completed' },
              { value: 'not_started', label: 'Not started' },
            ]}
            onChange={(event) => onChange({ treatment_status: event.target.value, active_care: '' })}
          />
        </Field>
      </div>

      <div className="flex flex-wrap gap-x-6 gap-y-3 rounded-2xl bg-[#F6F9F9] p-3">
        <Switch label="Follow-up due" checked={filters.follow_up_due === '1'} onCheckedChange={(on: boolean) => onChange({ follow_up_due: on ? '1' : '' })} />
        {billing && <Switch label="Money due" checked={filters.has_due === '1'} onCheckedChange={(on: boolean) => onChange({ has_due: on ? '1' : '' })} />}
      </div>

      <GroupLabel>Patient</GroupLabel>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Gender" htmlFor="filter-gender">
          <Select
            id="filter-gender"
            value={filters.gender}
            placeholder="Any"
            options={[
              { value: 'female', label: 'Female' },
              { value: 'male', label: 'Male' },
              { value: 'other', label: 'Other' },
            ]}
            onChange={(event) => onChange({ gender: event.target.value })}
          />
        </Field>
        <Field label="New or repeat" htmlFor="filter-type">
          <Select
            id="filter-type"
            value={filters.patient_type}
            placeholder="Any"
            options={[
              { value: 'new', label: 'New' },
              { value: 'repeat', label: 'Repeat' },
            ]}
            onChange={(event) => onChange({ patient_type: event.target.value })}
          />
        </Field>
        <Field label="Age from" htmlFor="filter-age-min">
          <Input id="filter-age-min" type="number" inputMode="numeric" min={0} max={130} defaultValue={filters.age_min} onBlur={(event) => event.target.value !== filters.age_min && onChange({ age_min: event.target.value })} />
        </Field>
        <Field label="Age to" htmlFor="filter-age-max" error={filters.age_min && filters.age_max && Number(filters.age_min) > Number(filters.age_max) ? 'Must not be below the age from.' : null}>
          <Input id="filter-age-max" type="number" inputMode="numeric" min={0} max={130} defaultValue={filters.age_max} onBlur={(event) => event.target.value !== filters.age_max && onChange({ age_max: event.target.value })} />
        </Field>
      </div>

      <GroupLabel>Dates</GroupLabel>
      <div className="grid gap-3 sm:grid-cols-2">
        {(
          [
            ['registered', 'Registered', filters.registered_from, filters.registered_to],
            ['last_visit', 'Last visit', filters.last_visit_from, filters.last_visit_to],
          ] as const
        ).map(([key, label, from, to]) => (
          <div key={key} className="space-y-2 rounded-2xl bg-[#F6F9F9] p-3">
            <p className="text-[13px] font-bold">{label}</p>
            <Field label="From" htmlFor={`filter-${key}-from`}>
              <Input id={`filter-${key}-from`} type="date" value={from} onChange={(event) => onChange({ [`${key}_from`]: event.target.value })} />
            </Field>
            <Field label="To" htmlFor={`filter-${key}-to`} error={badRange(from, to) ? 'Cannot be before the from date.' : null}>
              <Input id={`filter-${key}-to`} type="date" value={to} onChange={(event) => onChange({ [`${key}_to`]: event.target.value })} />
            </Field>
          </div>
        ))}
      </div>
    </PatientDialog>
  );
}
