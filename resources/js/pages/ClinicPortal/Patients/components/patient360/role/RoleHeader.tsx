import { useState, type ReactNode } from 'react';
import { Link, router } from '@inertiajs/react';
import * as Menu from '@radix-ui/react-dropdown-menu';
import {
  ArrowLeft, CalendarClock, CalendarPlus, ClipboardList, ClipboardPlus, FlaskConical, FolderHeart, History, ListChecks, MessageSquareText,
  MoreHorizontal, Pencil, Phone, Pill as PillIcon, Play, Printer, Receipt, ShieldCheck, Stethoscope, Trash2, Upload, UserRound, UserRoundCog, Wallet, type LucideIcon,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { useIntake } from '@/clinic/shell/IntakeContext';
import { ageSex, lastSeen } from '../../format';
import { MaskedMobile } from '../../patientVisuals';
import { ACTION, CHIP, doctorName, GHOST, HERO, initials, MAIN, MENU_ITEM, tokenLine } from '../doctor/Header';
import type { Patient360Action, Patient360Props, Patient360RoleTab } from '../types';
import { AssignDoctorDialog } from '../v2/AssignDoctorDialog';
import { DeletePatientDialog } from '../v2/DeletePatientDialog';
import { day, FOCUS, money } from '../v2/ui';

/*
 * Patient 360's header for everyone but a dentist: who the patient is, today's
 * place in the queue, the facts the desk asks first, and the actions the
 * server offered this member, the most useful of them as buttons.
 */

export type RoleButton = { key: string; label: string; icon: LucideIcon; href?: string; run?: () => void };

const LOOK: Record<string, [string, LucideIcon]> = {
  continue_consultation: ['Continue consultation', Play],
  start_consultation: ['Start consultation', Play],
  check_in: ['Check in', ClipboardPlus],
  book: ['Book appointment', CalendarClock],
  collect_payment: ['Collect payment', Wallet],
  checkout: ['Make bill', Receipt],
  follow_up: ['Follow-up', ListChecks],
  communication: ['Messages', MessageSquareText],
  upload_document: ['Upload document', Upload],
  prescribe: ['Write prescription', PillIcon],
  order_investigation: ['Order investigation', FlaskConical],
  treatment_plan: ['Treatment plan', FolderHeart],
  edit: ['Edit details', Pencil],
  transfer: ['Assign doctor', UserRoundCog],
  approvals: ['Approvals', ShieldCheck],
};

/** What a phone-width button says instead, where the full label would be cut off. */
const SHORT: Record<string, string> = { 'Book appointment': 'Book', 'Collect payment': 'Collect', 'Upload document': 'Upload' };

/** The server's actions as buttons: what each does on this page. */
export function useRoleButtons(props: Patient360Props, go: (tab: Patient360RoleTab['key']) => void, onAssign: () => void): { button: (key: string) => RoleButton | null; buttons: (RoleButton & { kind: Patient360Action['kind'] })[] } {
  const { patient, actions, links, overview } = props;
  const intake = useIntake();
  const merged = patient.status === 'merged';
  const has = (key: Patient360RoleTab['key']) => (props.role_tabs ?? []).some((tab) => tab.key === key);

  const build = (action: Patient360Action): RoleButton | null => {
    const look = LOOK[action.key];
    if (!look || !action.available) {
      return null;
    }
    const base = { key: action.key, label: action.key === 'start_consultation' ? action.label : look[0], icon: look[1] };
    switch (action.key) {
      case 'check_in':
        return intake.available && !merged ? { ...base, run: () => intake.open('repeat', { id: patient.id, uhid: patient.uhid, name: patient.name }) } : null;
      case 'start_consultation':
        return action.url ? { ...base, run: () => router.post(action.url as string) } : null;
      case 'book':
        return links.calendar && !merged
          ? {
              ...base,
              run: () => {
                window.sessionStorage.setItem('oralcares:book-patient', JSON.stringify({ id: patient.id, name: patient.name, uhid: patient.uhid, phone: patient.phone }));
                router.visit(`${links.calendar}?book=1`);
              },
            }
          : null;
      // Money is taken on the Billing page, opened on this patient; offered only while something is owed.
      case 'collect_payment':
        return (overview?.summary.finance?.outstanding ?? 0) > 0 && links.bills ? { ...base, href: links.bills } : null;
      case 'follow_up':
        return has('visits') ? { ...base, run: () => go('visits') } : null;
      case 'communication':
        return has('activity') ? { ...base, run: () => go('activity') } : null;
      case 'upload_document':
        return has('papers') ? { ...base, run: () => go('papers') } : null;
      case 'transfer':
        return action.url && !merged ? { ...base, run: onAssign } : null;
      default:
        return action.url ? { ...base, href: action.url } : null;
    }
  };

  const buttons = actions.flatMap((action) => {
    const built = build(action);

    return built ? [{ ...built, kind: action.kind }] : [];
  });

  return { button: (key: string) => buttons.find((item) => item.key === key) ?? null, buttons };
}

export function Act({ button, className }: { button: RoleButton; className: string }) {
  const Icon = button.icon;
  const content = (
    <>
      <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
      {SHORT[button.label] && <span className="truncate sm:hidden">{SHORT[button.label]}</span>}
      <span className={cn('truncate', SHORT[button.label] && 'hidden sm:inline')}>{button.label}</span>
    </>
  );

  return button.href ? (
    <Link href={button.href} className={className}>{content}</Link>
  ) : (
    <button type="button" onClick={button.run} className={className}>{content}</button>
  );
}

export function RoleHeader({ props, go, onPrintSend }: { props: Patient360Props; go: (tab: Patient360RoleTab['key']) => void; onPrintSend: () => void }) {
  const { patient, state, links, lens, endpoints, practitioners, overview } = props;
  const record = props.role_today;
  const [assigning, setAssigning] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const { buttons } = useRoleButtons(props, go, () => setAssigning(true));
  const transfer = props.actions.find((action) => action.key === 'transfer' && action.url);
  const merged = patient.status === 'merged';
  const today = record?.today ?? null;
  const next = state.next_appointment;
  const finance = overview?.summary.finance ?? null;
  const governance = endpoints.governance_request && endpoints.governance_direct ? { request: endpoints.governance_request, direct: endpoints.governance_direct } : null;
  const deleteMode = merged || !governance ? null : (lens.governance['patient.delete'] ?? null);
  const deletePending = lens.open_requests.includes(`patient.delete:${patient.id}`);
  const about = ageSex(patient.age, patient.gender);

  // A visit already under way today is not checked in a second time.
  const usable = buttons.filter((button) => button.key !== 'check_in' || !today || today.status === 'completed');
  const ranked = [...usable.filter((button) => button.kind === 'primary'), ...usable.filter((button) => button.kind === 'desk')];
  const front = ranked.slice(0, 2);
  const rest = usable.filter((button) => !front.includes(button));

  const facts: [LucideIcon, string, ReactNode][] = [
    [History, 'Last visit', lastSeen(patient.last_visit_on) ?? 'No visit yet'],
    // Said only to members who see the calendar: "none" would otherwise be a guess.
    ...(lens.fields.appointments ? [[CalendarClock, 'Next appointment', next ? `${next.is_today ? 'Today' : next.date_label}, ${next.time_label}` : 'None booked'] as [LucideIcon, string, ReactNode]] : []),
    finance ? [Wallet, 'Balance due', <span key="due" className={finance.outstanding > 0 ? 'text-[#AE1E3A]' : undefined}>{money(finance.outstanding)}</span>] : [ListChecks, 'Total visits', record ? String(record.visits) : '—'],
    [Phone, 'Mobile', <MaskedMobile key="mobile" name={patient.name} phone={patient.phone} lastDigits={patient.phone_last_digits} />],
    [UserRound, 'Doctor', patient.practitioner ? doctorName(patient.practitioner) : today?.doctor ? doctorName(today.doctor) : 'Not assigned'],
    [CalendarPlus, 'Registered', day(patient.registered_on) ?? '—'],
  ];

  return (
    <header>
      <Link href={links.index} className={cn('mb-2 inline-flex h-9 items-center gap-1.5 rounded-full px-2.5 text-[13px] font-semibold text-cx-text-2 transition-colors hover:bg-white/70 hover:text-cx-nav-ink', FOCUS)}>
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Patients
      </Link>

      <section aria-label="Patient" className="relative overflow-hidden rounded-[26px] border border-[#DDEBF3] shadow-[0_24px_44px_-32px_rgba(11,37,69,0.45)]" style={{ background: HERO }}>
        <div className="relative space-y-3.5 p-4 sm:p-5">
          <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
            <div className="flex min-w-0 items-center gap-4">
              <span aria-hidden="true" className="grid h-[68px] w-[68px] shrink-0 place-items-center rounded-[24px] bg-[conic-gradient(from_200deg,#34D399,#22D3EE,#818CF8,#34D399)] p-[3px]">
                <span className="grid h-full w-full place-items-center rounded-[21px] bg-gradient-to-br from-[#0F766E] to-[#0B4F7A] text-[21px] font-extrabold text-white">{initials(patient.name)}</span>
              </span>
              <div className="min-w-0">
                <h1 className="text-[24px] font-extrabold leading-8 tracking-[-0.025em] text-[#0B2545] [overflow-wrap:anywhere] sm:text-[28px] sm:leading-9">{patient.name}</h1>
                <p className="mt-1 flex flex-wrap items-center gap-1.5 text-[13px] font-medium text-[#5B6B82]">
                  {patient.uhid && <span className={cn(CHIP, 'font-mono')}>{patient.uhid}</span>}
                  {about && <span className="px-1">{about}</span>}
                  {patient.blood_group && <span className="rounded-lg bg-[#FFE7EB] px-2 py-0.5 text-[12px] font-bold text-[#AE1E3A]">Blood {patient.blood_group}</span>}
                  {patient.status !== 'active' && <span className="rounded-full bg-[#FFE4AE] px-2.5 py-0.5 text-[11.5px] font-bold text-[#7A4305]">{merged ? 'Merged record' : 'Inactive'}</span>}
                  {today && <span className="rounded-lg bg-[#FFE4AE] px-2 py-0.5 text-[12px] font-bold text-[#7A4305]">{tokenLine(today)}</span>}
                </p>
              </div>
            </div>

            <div className="flex flex-wrap gap-2 xl:flex-nowrap">
              {front.map((button, index) => (
                <Act key={button.key} button={button} className={cn(ACTION, index === 0 ? cn(MAIN, 'basis-full px-5 sm:basis-auto') : cn(GHOST, 'flex-1 px-3 sm:flex-none'))} />
              ))}
              <button type="button" onClick={onPrintSend} className={cn(ACTION, GHOST, 'flex-1 px-3 sm:flex-none')}>
                <Printer className="h-4 w-4 shrink-0" aria-hidden="true" /> <span className="truncate">Print & Send</span>
              </button>
              {(rest.length > 0 || deleteMode) && (
                <Menu.Root modal={false}>
                  <Menu.Trigger className={cn(ACTION, GHOST, 'w-11 px-0')} aria-label="More actions">
                    <MoreHorizontal className="h-5 w-5" aria-hidden="true" />
                  </Menu.Trigger>
                  <Menu.Portal>
                    <Menu.Content align="end" sideOffset={8} className="z-50 min-w-[240px] rounded-2xl border border-[#E3EBF2] bg-white p-2 shadow-2xl">
                      {rest.map(({ key, label, icon: Glyph, href, run }) => (
                        <Menu.Item key={key} className={MENU_ITEM} onSelect={() => (href ? router.visit(href) : run?.())}>
                          <Glyph className="h-4 w-4 text-[#5B6B82]" aria-hidden="true" /> {label}
                        </Menu.Item>
                      ))}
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

          <dl className={cn('grid grid-cols-2 gap-2 md:grid-cols-3', facts.length > 5 ? 'xl:grid-cols-6' : 'xl:grid-cols-5')}>
            {facts.map(([Glyph, label, value]) => (
              <div key={label} className="flex min-w-0 items-center gap-2.5 rounded-2xl bg-white/80 px-2.5 py-2 ring-1 ring-[#E1ECF4]">
                <span aria-hidden="true" className="hidden h-8 w-8 shrink-0 place-items-center rounded-xl bg-[#DDF4F9] text-[#0E7490] sm:grid xl:hidden 2xl:grid">
                  <Glyph className="h-4 w-4" />
                </span>
                <div className="min-w-0">
                  <dt className="truncate text-[10.5px] font-semibold uppercase tracking-wide text-[#7B8CA3]">{label}</dt>
                  <dd className="text-[12.5px] font-bold leading-4 text-[#0B2545] [overflow-wrap:anywhere] md:text-[13px] md:leading-5">{value}</dd>
                </div>
              </div>
            ))}
          </dl>
        </div>
      </section>

      {assigning && transfer?.url && <AssignDoctorDialog url={transfer.url} practitioners={practitioners} current={patient.practitioner} onClose={() => setAssigning(false)} />}
      {deleting && deleteMode && governance && <DeletePatientDialog onClose={() => setDeleting(false)} mode={deleteMode} patient={{ id: patient.id, name: patient.name }} endpoints={governance} />}
    </header>
  );
}

export const ROLE_ICON: Record<Patient360RoleTab['key'], LucideIcon> = {
  overview: Stethoscope,
  clinical: ClipboardList,
  treatment: FolderHeart,
  visits: CalendarClock,
  billing: Wallet,
  papers: Printer,
  activity: MessageSquareText,
};
