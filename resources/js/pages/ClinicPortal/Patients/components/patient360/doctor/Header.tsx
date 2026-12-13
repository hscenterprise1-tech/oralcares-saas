import { useEffect, useRef, useState, type RefObject } from 'react';
import { Link, router } from '@inertiajs/react';
import * as Menu from '@radix-ui/react-dropdown-menu';
import {
  ArrowLeft, Building2, CalendarPlus, ChevronDown, ClipboardList, ClipboardPlus, FlaskConical, FolderHeart, FolderOpen, History, LayoutDashboard,
  ListChecks, MoreHorizontal, Pencil, Phone, Pill as PillIcon, Play, Printer, Receipt, Smile, Trash2, UserRound, UserRoundCog, type LucideIcon,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { useIntake } from '@/clinic/shell/IntakeContext';
import { ageSex, lastSeen } from '../../format';
import { MaskedMobile } from '../../patientVisuals';
import type { Patient360DoctorTab, Patient360Props } from '../types';
import { PrintSendDialog } from '../shared/PrintSend';
import { AssignDoctorDialog } from '../v2/AssignDoctorDialog';
import { DeletePatientDialog } from '../v2/DeletePatientDialog';
import { FOCUS, day } from '../v2/ui';
import { StartVisitDialog, type VisitActions } from './visit';

export type SectionKey = Patient360DoctorTab['key'];
export type Counts = Partial<Record<SectionKey, number>>;

export const SECTION_ICON: Record<SectionKey, LucideIcon> = {
  overview: LayoutDashboard,
  records: ClipboardList,
  chart: Smile,
  plans: FolderHeart,
  prescriptions: PillIcon,
  files: FolderOpen,
};

export const ACTION = cn('inline-flex h-11 min-w-0 items-center justify-center gap-2 whitespace-nowrap rounded-2xl px-4 text-[13px] font-bold transition disabled:opacity-60', FOCUS);
export const MAIN = 'bg-gradient-to-r from-[#0F766E] to-[#0891B2] text-white shadow-[0_12px_22px_-12px_rgba(8,145,178,0.9)] hover:brightness-105';
export const GHOST = 'bg-white text-[#0B2545] ring-1 ring-[#D8E8F1] hover:bg-[#F1F9FB]';
export const CHIP = 'rounded-lg bg-white px-2 py-0.5 text-[12px] font-semibold text-[#0B2545] ring-1 ring-[#D8E8F1]';
export const MENU_ITEM = 'flex min-h-10 cursor-pointer items-center gap-2.5 rounded-xl px-3 py-2 text-[13.5px] font-medium text-[#0B2545] outline-none data-[disabled]:cursor-not-allowed data-[disabled]:opacity-60 data-[highlighted]:bg-[#EEF6FA]';
/** The light header: soft washes of colour on white. */
export const HERO =
  'radial-gradient(55% 130% at 100% 0%, rgba(34,211,238,0.24), rgba(34,211,238,0) 70%), radial-gradient(45% 120% at 0% 100%, rgba(52,211,153,0.20), rgba(52,211,153,0) 70%), radial-gradient(40% 90% at 55% -10%, rgba(129,140,248,0.18), rgba(129,140,248,0) 70%), linear-gradient(120deg, #FFFFFF 0%, #F6FCFD 100%)';

export const initials = (name: string): string => name.split(' ').filter(Boolean).slice(0, 2).map((part) => part[0].toUpperCase()).join('');
export const doctorName = (name: string): string => (/^dr\.?\s/i.test(name) ? name : `Dr. ${name}`);

/** "Token 3 · waiting 12 min", from today's queue entry. */
export function tokenLine(today: NonNullable<NonNullable<Patient360Props['doctor_visit']>['today']>): string {
  const state = {
    waiting: today.wait_minutes === null ? 'waiting' : `waiting ${today.wait_minutes} min`,
    called: 'called in',
    in_consultation: 'with the doctor',
    completed: 'visit done',
  }[today.status];

  return `Token ${today.token} · ${state}`;
}

export function PatientHeader({ props, visit, headerRef }: { props: Patient360Props; visit: VisitActions; headerRef: RefObject<HTMLDivElement | null> }) {
  const { patient, state, actions, endpoints, links, lens, practitioners, doctor_visit: record } = props;
  const intake = useIntake();
  const [allFacts, setAllFacts] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [assigning, setAssigning] = useState(false);
  const [planning, setPlanning] = useState(false);
  const [sharing, setSharing] = useState(false);

  const find = (key: string) => actions.find((action) => action.key === key && action.available);
  const merged = patient.status === 'merged';
  const today = record?.today ?? null;
  // A second visit is not offered while today's is still under way.
  const newVisit = Boolean(find('check_in')) && intake.available && !merged && (today === null || today.status === 'completed');
  const planUrl = find('treatment_plan')?.url ?? null;
  const transfer = actions.find((action) => action.key === 'transfer' && action.url);
  const governance = endpoints.governance_request && endpoints.governance_direct ? { request: endpoints.governance_request, direct: endpoints.governance_direct } : null;
  const deleteMode = merged || !governance ? null : (lens.governance['patient.delete'] ?? null);
  const deletePending = lens.open_requests.includes(`patient.delete:${patient.id}`);
  const links_ = [
    { key: 'checkout', label: 'Bill consultation', icon: Receipt },
    { key: 'prescribe', label: 'Write prescription', icon: PillIcon },
    { key: 'order_investigation', label: 'Order investigation', icon: FlaskConical },
    { key: 'edit', label: 'Edit profile', icon: Pencil },
  ].flatMap((item) => {
    const url = find(item.key)?.url;

    return url ? [{ ...item, url }] : [];
  });
  const more = links_.length > 0 || deleteMode || (transfer && !merged);
  const about = ageSex(patient.age, patient.gender);

  const facts: [LucideIcon, string, React.ReactNode][] = [
    [History, 'Last visit', lastSeen(patient.last_visit_on) ?? 'No visit yet'],
    [ListChecks, 'Total visits', record ? String(record.visits) : '—'],
    [UserRound, 'Doctor', patient.practitioner ? doctorName(patient.practitioner) : today?.doctor ? doctorName(today.doctor) : 'Not assigned'],
    [Phone, 'Mobile', <MaskedMobile key="mobile" name={patient.name} phone={patient.phone} lastDigits={patient.phone_last_digits} />],
    [CalendarPlus, 'Registered', day(patient.registered_on) ?? '—'],
    [Building2, 'Branch', patient.registered_branch ?? patient.branch ?? '—'],
  ];

  return (
    <header ref={headerRef}>
      <Link href={links.index} className={cn('mb-2 inline-flex h-9 items-center gap-1.5 rounded-full px-2.5 text-[13px] font-semibold text-cx-text-2 transition-colors hover:bg-white/70 hover:text-cx-nav-ink', FOCUS)}>
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Patients
      </Link>

      <section aria-label="Patient" className="relative overflow-hidden rounded-[26px] border border-[#DDEBF3] shadow-[0_24px_44px_-32px_rgba(11,37,69,0.45)]" style={{ background: HERO }}>
        <svg viewBox="0 0 64 64" aria-hidden="true" className="pointer-events-none absolute -right-6 -top-8 h-56 w-56 rotate-12 text-[#0891B2]/[0.09]">
          <path fill="currentColor" d="M14 9C20 3 26 10 32 10S44 3 50 9c6 6 6 15 3 22-3 7-4 8-5 16-1 9-3 14-7 13s-4-9-5-14c-1-5-2-7-4-7s-3 2-4 7c-1 5-1 13-5 14s-6-4-7-13c-1-8-2-9-5-16-3-7-3-16 3-22Z" />
        </svg>

        <div className="relative space-y-3.5 p-4 sm:p-5">
          <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
            <div className="grid min-w-0 grid-cols-[auto_minmax(0,1fr)] items-center gap-x-4 gap-y-2 sm:gap-y-1">
              <div className="relative shrink-0 sm:row-span-2">
                <span aria-hidden="true" className="grid h-[68px] w-[68px] place-items-center rounded-[24px] bg-[conic-gradient(from_200deg,#34D399,#22D3EE,#818CF8,#34D399)] p-[3px] sm:h-[76px] sm:w-[76px]">
                  <span className="grid h-full w-full place-items-center rounded-[21px] bg-gradient-to-br from-[#0F766E] to-[#0B4F7A] text-[21px] font-extrabold text-white">{initials(patient.name)}</span>
                </span>
                {today && today.status !== 'completed' && (
                  <span className="absolute -bottom-0.5 -right-0.5 h-4 w-4 rounded-full border-[3px] border-white bg-[#22C55E]" title="In the clinic now" />
                )}
              </div>
              <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 sm:self-end">
                <h1 className="text-[24px] font-extrabold leading-8 tracking-[-0.025em] text-[#0B2545] [overflow-wrap:anywhere] sm:text-[29px] sm:leading-9">{patient.name}</h1>
                {record?.registration_type && <span className={cn(CHIP, 'rounded-full text-[11.5px] font-bold')}>{record.registration_type === 'new' && record.visits <= 1 ? 'New patient' : 'Repeat patient'}</span>}
                {patient.status !== 'active' && <span className="rounded-full bg-[#FFE4AE] px-2.5 py-0.5 text-[11.5px] font-bold text-[#7A4305]">{merged ? 'Merged record' : 'Inactive'}</span>}
              </div>
              <p className="col-span-2 flex flex-wrap items-center gap-1.5 text-[13px] font-medium text-[#5B6B82] sm:col-span-1 sm:col-start-2 sm:self-start">
                {patient.uhid && <span className={cn(CHIP, 'font-mono')}>{patient.uhid}</span>}
                {about && <span className="px-1">{about}</span>}
                {patient.blood_group && <span className="rounded-lg bg-[#FFE7EB] px-2 py-0.5 text-[12px] font-bold text-[#AE1E3A]">Blood {patient.blood_group}</span>}
                {today && (
                  <span className="inline-flex items-center gap-1.5 rounded-lg bg-[#FFE4AE] px-2 py-0.5 text-[12px] font-bold text-[#7A4305]">
                    <span aria-hidden="true" className="h-1.5 w-1.5 rounded-full bg-[#D97706] motion-safe:animate-pulse" />
                    {tokenLine(today)}
                  </span>
                )}
              </p>
            </div>

            <div className="flex flex-wrap gap-2 xl:flex-nowrap">
              {visit.openUrl ? (
                <Link href={visit.openUrl} className={cn(ACTION, MAIN, 'basis-full px-5 sm:basis-auto')}>
                  <Play className="h-4 w-4 fill-current" aria-hidden="true" /> Continue consultation
                </Link>
              ) : (
                visit.canStart && (
                  <button type="button" disabled={visit.busy} onClick={() => visit.start()} className={cn(ACTION, MAIN, 'basis-full px-5 sm:basis-auto')}>
                    <Play className="h-4 w-4 fill-current" aria-hidden="true" /> Start consultation
                  </button>
                )
              )}
              {newVisit && (
                <button type="button" onClick={() => intake.open('repeat', { id: patient.id, uhid: patient.uhid, name: patient.name })} className={cn(ACTION, GHOST, 'flex-1 px-3 sm:flex-none')}>
                  <ClipboardPlus className="h-4 w-4 shrink-0" aria-hidden="true" /> <span className="truncate">New visit</span>
                </button>
              )}
              {planUrl ? (
                <Link href={planUrl} className={cn(ACTION, GHOST, 'flex-1 px-3 sm:flex-none')}>
                  <FolderHeart className="h-4 w-4 shrink-0" aria-hidden="true" /> <span className="truncate sm:hidden">Plan</span><span className="hidden truncate sm:inline">Treatment plan</span>
                </Link>
              ) : (
                visit.canStart && (
                  <button type="button" onClick={() => setPlanning(true)} className={cn(ACTION, GHOST, 'flex-1 px-3 sm:flex-none')}>
                    <FolderHeart className="h-4 w-4 shrink-0" aria-hidden="true" /> <span className="truncate sm:hidden">Plan</span><span className="hidden truncate sm:inline">Treatment plan</span>
                  </button>
                )
              )}
              <button type="button" onClick={() => setSharing(true)} className={cn(ACTION, GHOST, 'flex-1 px-3 sm:flex-none')}>
                <Printer className="h-4 w-4 shrink-0" aria-hidden="true" /> <span className="truncate">Print & Send</span>
              </button>
              {more && (
                <Menu.Root modal={false}>
                  <Menu.Trigger className={cn(ACTION, GHOST, 'w-11 px-0')} aria-label="More actions">
                    <MoreHorizontal className="h-5 w-5" aria-hidden="true" />
                  </Menu.Trigger>
                  <Menu.Portal>
                    <Menu.Content align="end" sideOffset={8} className="z-50 min-w-[240px] rounded-2xl border border-[#E3EBF2] bg-white p-2 shadow-2xl">
                      {links_.map(({ key, label, icon: Glyph, url }) => (
                        <Menu.Item key={key} className={MENU_ITEM} onSelect={() => router.visit(url)}>
                          <Glyph className="h-4 w-4 text-[#5B6B82]" aria-hidden="true" /> {label}
                        </Menu.Item>
                      ))}
                      {transfer && !merged && (
                        <Menu.Item className={MENU_ITEM} onSelect={() => setAssigning(true)}>
                          <UserRoundCog className="h-4 w-4 text-[#5B6B82]" aria-hidden="true" /> Assign doctor
                        </Menu.Item>
                      )}
                      {deleteMode && (
                        <Menu.Item disabled={deletePending} className={cn(MENU_ITEM, 'text-[#BE123C]')} onSelect={() => setDeleting(true)}>
                          <Trash2 className="h-4 w-4" aria-hidden="true" />
                          <span className="min-w-0">
                            Delete patient
                            {deletePending && <span className="block text-[12px] font-normal text-[#7B8CA3]">Waiting for the owner’s decision</span>}
                            {!deletePending && deleteMode === 'request' && <span className="block text-[12px] font-normal text-[#7B8CA3]">Asks the owner</span>}
                          </span>
                        </Menu.Item>
                      )}
                    </Menu.Content>
                  </Menu.Portal>
                </Menu.Root>
              )}
            </div>
          </div>

          {visit.problem && <p role="alert" className="rounded-2xl bg-[#FFE7EB] px-4 py-2.5 text-[13px] font-semibold text-[#AE1E3A]">{visit.problem}</p>}

          {/* A phone shows the first three facts; the rest are one tap away. */}
          <dl className="grid grid-cols-3 gap-2 xl:grid-cols-[repeat(3,minmax(0,1fr))_minmax(0,1.45fr)_repeat(2,minmax(0,1fr))]">
            {facts.map(([Glyph, label, value], index) => (
              <div key={label} className={cn('min-w-0 items-center gap-2.5 rounded-2xl bg-white/80 px-2.5 py-2 ring-1 ring-[#E1ECF4] md:px-3', index > 2 && !allFacts ? 'hidden md:flex' : 'flex', label === 'Mobile' && 'col-span-2 md:col-span-1')}>
                <span aria-hidden="true" className="hidden h-8 w-8 shrink-0 place-items-center rounded-xl bg-[#DDF4F9] text-[#0E7490] md:grid">
                  <Glyph className="h-4 w-4" />
                </span>
                <div className="min-w-0">
                  <dt className="truncate text-[10.5px] font-semibold uppercase tracking-wide text-[#7B8CA3]">{label}</dt>
                  <dd className="text-[12.5px] font-bold leading-4 text-[#0B2545] [overflow-wrap:anywhere] md:text-[13px] md:leading-5">{value}</dd>
                </div>
              </div>
            ))}
          </dl>
          <button type="button" aria-expanded={allFacts} onClick={() => setAllFacts(!allFacts)} className={cn('-mt-1 flex h-8 w-full items-center justify-center gap-1 text-[12px] font-bold text-[#5B6B82] md:hidden', FOCUS)}>
            {allFacts ? 'Fewer details' : 'Mobile, registration, branch'} <ChevronDown className={cn('h-3.5 w-3.5', allFacts && 'rotate-180')} aria-hidden="true" />
          </button>
        </div>
      </section>

      {planning && (
        <StartVisitDialog
          title="Make a treatment plan"
          note="A treatment plan is made inside a consultation: you choose the teeth and add the procedures there. Today’s visit opens now."
          confirm="Start consultation"
          visit={visit}
          hash="dental"
          onClose={() => setPlanning(false)}
        />
      )}
      {sharing && <PrintSendDialog url={props.print_send_url} patientName={patient.name} onClose={() => setSharing(false)} />}
      {assigning && transfer?.url && <AssignDoctorDialog url={transfer.url} practitioners={practitioners} current={patient.practitioner} onClose={() => setAssigning(false)} />}
      {deleting && deleteMode && governance && <DeletePatientDialog onClose={() => setDeleting(false)} mode={deleteMode} patient={{ id: patient.id, name: patient.name }} endpoints={governance} />}
    </header>
  );
}

export function TabBar({ tabs, active, counts, onSelect }: { tabs: Patient360DoctorTab[]; active: SectionKey; counts: Counts; onSelect: (key: SectionKey) => void }) {
  return (
    <nav aria-label="Patient record" className="rounded-[22px] border border-[#E7EEF6] bg-white p-1.5 shadow-[0_16px_30px_-26px_rgba(11,37,69,0.55)]">
      <ul className="grid grid-cols-3 gap-1 md:grid-cols-6">
        {tabs.map(({ key, label }) => {
          const Glyph = SECTION_ICON[key];
          const count = counts[key];

          return (
            <li key={key} className="min-w-0">
              <button
                type="button"
                aria-current={key === active ? 'page' : undefined}
                onClick={() => onSelect(key)}
                className={cn(
                  'relative flex h-[50px] w-full flex-col items-center justify-center gap-0.5 rounded-2xl px-1 text-[11.5px] font-bold leading-tight transition md:h-[54px] 2xl:h-11 2xl:flex-row 2xl:gap-2 2xl:text-[13px]',
                  FOCUS,
                  key === active ? 'bg-gradient-to-r from-[#0F766E] to-[#0891B2] text-white shadow-[0_10px_18px_-10px_rgba(8,145,178,0.9)]' : 'text-[#4A5B73] hover:bg-[#EEF7FA] hover:text-[#0B2545]',
                )}
              >
                <Glyph className={cn('h-4 w-4 shrink-0', key === active ? 'text-white' : 'text-[#0891B2]')} strokeWidth={2} aria-hidden="true" />
                <span className="max-w-full truncate">{label}</span>
                {Boolean(count) && (
                  <span className={cn('absolute right-1.5 top-1 rounded-full px-1.5 text-[10px] font-bold leading-4 2xl:static', key === active ? 'bg-white/25 text-white' : 'bg-[#E6F1F7] text-[#0E7490]')}>{count}</span>
                )}
              </button>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}

/** A slim patient bar that stays under the top bar once the header has scrolled away. */
export function StickyBar({ props, tabs, active, visit, headerRef, onSelect }: { props: Patient360Props; tabs: Patient360DoctorTab[]; active: SectionKey; visit: VisitActions; headerRef: RefObject<HTMLDivElement | null>; onSelect: (key: SectionKey) => void }) {
  const [show, setShow] = useState(false);
  const bar = useRef<HTMLDivElement | null>(null);
  useEffect(() => {
    const header = headerRef.current;
    if (!header || typeof IntersectionObserver === 'undefined') {
      return;
    }
    const observer = new IntersectionObserver(([entry]) => setShow(!entry.isIntersecting && entry.boundingClientRect.top < 0), { rootMargin: '-80px 0px 0px 0px' });
    observer.observe(header);

    return () => observer.disconnect();
  }, [headerRef]);
  const today = props.doctor_visit?.today ?? null;

  return (
    <div ref={bar} className="sticky top-[76px] z-20 h-0 md:top-[80px]">
      {show && (
        <div className="absolute inset-x-0 flex items-center gap-2 rounded-[20px] border border-[#DDEAF3] bg-white/95 p-1.5 shadow-[0_18px_34px_-18px_rgba(11,37,69,0.5)] backdrop-blur-md">
          <span aria-hidden="true" className="grid h-9 w-9 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-[#0F766E] to-[#0B4F7A] text-[12px] font-extrabold text-white">{initials(props.patient.name)}</span>
          <div className="hidden min-w-0 max-w-[180px] leading-tight md:block">
            <p className="truncate text-[13px] font-extrabold text-[#0B2545]">{props.patient.name}</p>
            <p className="truncate text-[11px] font-semibold text-[#B45309]">{today ? tokenLine(today) : props.patient.uhid}</p>
          </div>
          <div className="flex min-w-0 flex-1 justify-center gap-0.5 overflow-x-auto [scrollbar-width:none] sm:gap-1">
            {tabs.map(({ key, label }) => {
              const Glyph = SECTION_ICON[key];

              return (
                <button
                  key={key}
                  type="button"
                  aria-label={label}
                  title={label}
                  aria-current={key === active ? 'page' : undefined}
                  onClick={() => onSelect(key)}
                  className={cn('flex h-9 shrink-0 items-center gap-1.5 rounded-xl px-2 text-[12.5px] font-bold sm:px-2.5', FOCUS, key === active ? 'bg-gradient-to-r from-[#0F766E] to-[#0891B2] text-white' : 'text-[#4A5B73] hover:bg-[#EEF7FA]')}
                >
                  <Glyph className="h-4 w-4" strokeWidth={2} aria-hidden="true" />
                  {key === active && <span className="hidden xl:inline">{label}</span>}
                </button>
              );
            })}
          </div>
          {visit.openUrl ? (
            <Link href={visit.openUrl} aria-label="Continue consultation" className={cn('inline-flex h-9 shrink-0 items-center gap-1.5 rounded-xl bg-[#0B2545] px-3 text-[12.5px] font-bold text-white', FOCUS)}>
              <Play className="h-3.5 w-3.5 fill-current" aria-hidden="true" /> <span className="hidden lg:inline">Continue</span>
            </Link>
          ) : (
            visit.canStart && (
              <button type="button" aria-label="Start consultation" disabled={visit.busy} onClick={() => visit.start()} className={cn('inline-flex h-9 shrink-0 items-center gap-1.5 rounded-xl bg-[#0B2545] px-3 text-[12.5px] font-bold text-white', FOCUS)}>
                <Play className="h-3.5 w-3.5 fill-current" aria-hidden="true" /> <span className="hidden lg:inline">Start consultation</span>
              </button>
            )
          )}
        </div>
      )}
    </div>
  );
}
