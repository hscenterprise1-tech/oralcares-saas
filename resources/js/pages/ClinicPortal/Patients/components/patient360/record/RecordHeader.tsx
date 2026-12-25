import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import * as Menu from '@radix-ui/react-dropdown-menu';
import { ArrowLeft, Building2, GitMerge, MoreHorizontal, Play, Printer, ShieldAlert, Trash2, TriangleAlert, type LucideIcon } from 'lucide-react';
import { BTN, BTN_PRIMARY, Chip, FOCUS } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { ageSex, lastSeen, shortDate } from '../../format';
import { MaskedMobile, PatientAvatar } from '../../patientVisuals';
import type { VisitActions } from '../doctor/visit';
import type { Patient360Props } from '../types';
import { AssignDoctorDialog } from '../v2/AssignDoctorDialog';
import { DeletePatientDialog } from '../v2/DeletePatientDialog';
import { MergePatientDialog } from '../v2/MergePatientDialog';
import type { RecordButton } from './actions';
import { BranchAccessDialog } from './BranchAccessDialog';

/*
 * Who the patient is, what must not be missed, the facts asked first, and
 * the actions the server offered this member.
 */

const MENU_ITEM = 'flex min-h-11 cursor-pointer select-none items-center gap-2.5 rounded-2xl px-3 text-[13.5px] font-bold text-[#1D1D1F] outline-none data-[disabled]:opacity-50 data-[highlighted]:bg-[#F0FDFA]';

type Dialog = 'merge' | 'delete' | 'branches' | null;

export function RecordHeader({
  props,
  visit,
  buttons,
  assigning,
  onAssign,
  onPrint,
}: {
  props: Patient360Props;
  visit: VisitActions;
  buttons: (RecordButton & { kind: 'primary' | 'desk' | 'more' })[];
  assigning: boolean;
  onAssign: (open: boolean) => void;
  onPrint: () => void;
}) {
  const { patient, context, links, lens, endpoints, practitioners, state, overview } = props;
  const [dialog, setDialog] = useState<Dialog>(null);
  const merged = patient.status === 'merged';
  const today = (props.doctor_visit ?? props.role_today)?.today ?? null;
  const next = state.next_appointment;
  const finance = overview?.summary.finance ?? null;
  const governance = endpoints.governance_request && endpoints.governance_direct ? { request: endpoints.governance_request, direct: endpoints.governance_direct } : null;
  const deleteMode = merged || !governance ? null : (lens.governance['patient.delete'] ?? null);
  const deletePending = lens.open_requests.includes(`patient.delete:${patient.id}`);
  const mergeMode = merged || !governance || !endpoints.duplicates || !endpoints.patient_directory || !endpoints.compare ? null : (lens.governance['patient.merge'] ?? null);
  const branchShare = merged ? null : (props.branch_share ?? null);
  const transfer = props.actions.find((action) => action.key === 'transfer' && action.url);

  // The consultation has its own button; a visit already under way is not checked in again.
  const usable = buttons.filter((button) => !['continue_consultation', 'start_consultation'].includes(button.key) && (button.key !== 'check_in' || !today || today.status === 'completed'));
  const consult = visit.openUrl !== null || visit.canStart;
  const front = [...usable.filter((button) => button.kind === 'primary'), ...usable.filter((button) => button.kind === 'desk')].slice(0, consult ? 1 : 2);
  const rest = usable.filter((button) => !front.includes(button));
  const menu = rest.length > 0 || deleteMode || mergeMode || branchShare;

  const facts: [string, React.ReactNode][] = [
    ['Last visit', lastSeen(patient.last_visit_on) ?? 'No visit yet'],
    ...(lens.fields.appointments ? [['Next appointment', next ? `${next.is_today ? 'Today' : next.date_label}, ${next.time_label}` : 'None booked'] as [string, React.ReactNode]] : []),
    ...(finance ? [['Balance due', <span key="due" className={finance.outstanding > 0 ? 'text-[#BE123C]' : undefined}>₹{finance.outstanding.toLocaleString('en-IN', { maximumFractionDigits: 2 })}</span>] as [string, React.ReactNode]] : []),
    ['Mobile', <MaskedMobile key="mobile" name={patient.name} phone={patient.phone} lastDigits={patient.phone_last_digits} />],
    ['Doctor', patient.practitioner ?? today?.doctor ?? 'Not assigned'],
    ['Registered', [shortDate(patient.registered_on), patient.registered_branch ?? patient.branch].filter(Boolean).join(' · ') || '—'],
  ];

  const run = (button: RecordButton) => (button.href ? router.visit(button.href) : button.run?.());
  const action = (button: RecordButton, primary: boolean) => {
    const Icon = button.icon;
    const look = cn(primary ? BTN_PRIMARY : BTN, 'grow sm:grow-0');

    return button.href ? (
      <Link key={button.key} href={button.href} className={look}>
        <Icon className="h-4 w-4" aria-hidden="true" /> {button.label}
      </Link>
    ) : (
      <button key={button.key} type="button" onClick={button.run} className={look}>
        <Icon className="h-4 w-4" aria-hidden="true" /> {button.label}
      </button>
    );
  };
  const item = (label: string, Icon: LucideIcon, onSelect: () => void, danger = false, note?: string, disabled = false) => (
    <Menu.Item key={label} disabled={disabled} className={cn(MENU_ITEM, danger && 'text-[#BE123C]')} onSelect={onSelect}>
      <Icon className={cn('h-4 w-4', danger ? 'text-[#BE123C]' : 'text-[#0F766E]')} aria-hidden="true" />
      <span className="min-w-0">
        {label}
        {note && <span className="block text-[12px] font-semibold text-[#6E6E73]">{note}</span>}
      </span>
    </Menu.Item>
  );

  return (
    <header>
      <Link href={links.index} className={cn('mb-2 inline-flex min-h-9 items-center gap-1.5 rounded-full px-2 text-[13px] font-bold text-[#475569] hover:bg-white hover:text-[#063F3B]', FOCUS)}>
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Patients
      </Link>

      <section aria-label="Patient" className="apple-hero overflow-hidden rounded-[24px] p-4 sm:p-5">
        <div className="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
          <div className="flex min-w-0 items-center gap-3.5">
            <PatientAvatar name={patient.name} size="lg" quiet={merged} />
            <div className="min-w-0">
              <h1 className="break-words text-[22px] font-bold leading-7 tracking-[-0.02em] text-[#063F3B] sm:text-[28px] sm:leading-9">{patient.name}</h1>
              <div className="mt-1 flex flex-wrap items-center gap-1.5">
                {patient.uhid && <Chip tone="teal">{patient.uhid}</Chip>}
                {ageSex(patient.age, patient.gender) && <Chip tone="slate">{ageSex(patient.age, patient.gender)}</Chip>}
                {patient.blood_group && <Chip tone="rose">Blood {patient.blood_group}</Chip>}
                {merged && <Chip tone="amber">Merged record</Chip>}
                {today && today.status !== 'completed' && <Chip tone="amber">Here now · token {today.token}</Chip>}
              </div>
            </div>
          </div>

          <div className="flex flex-wrap gap-2">
            {visit.openUrl ? (
              <Link href={visit.openUrl} className={cn(BTN_PRIMARY, 'basis-full sm:basis-auto')}>
                <Play className="h-4 w-4" aria-hidden="true" /> Continue consultation
              </Link>
            ) : (
              visit.canStart && (
                <button type="button" disabled={visit.busy} onClick={() => visit.start()} className={cn(BTN_PRIMARY, 'basis-full sm:basis-auto')}>
                  <Play className="h-4 w-4" aria-hidden="true" /> Start consultation
                </button>
              )
            )}
            {front.map((button, index) => action(button, !consult && index === 0))}
            <button type="button" onClick={onPrint} className={cn(BTN, 'grow sm:grow-0')}>
              <Printer className="h-4 w-4" aria-hidden="true" /> Print & Send
            </button>
            {menu && (
              <Menu.Root modal={false}>
                <Menu.Trigger className={cn(BTN, 'w-11 px-0')} aria-label="More actions">
                  <MoreHorizontal className="h-5 w-5" aria-hidden="true" />
                </Menu.Trigger>
                <Menu.Portal>
                  <Menu.Content align="end" sideOffset={8} className="apple-card z-50 max-h-[70vh] min-w-[250px] overflow-y-auto rounded-[20px] p-2 shadow-2xl">
                    {rest.map((button) => item(button.label, button.icon, () => run(button)))}
                    {branchShare && item('Branch access', Building2, () => setDialog('branches'))}
                    {mergeMode && item('Merge duplicate', GitMerge, () => setDialog('merge'), false, mergeMode === 'request' ? 'Asks the owner' : undefined)}
                    {deleteMode && item('Delete patient', Trash2, () => setDialog('delete'), true, deletePending ? 'Waiting for the owner' : deleteMode === 'request' ? 'Asks the owner' : undefined, deletePending)}
                  </Menu.Content>
                </Menu.Portal>
              </Menu.Root>
            )}
          </div>
        </div>

        {context.safety && (context.allergies.length > 0 || context.alerts.length > 0) && (
          <div role="status" className="mt-4 flex flex-wrap items-center gap-2 rounded-[18px] bg-[#FFF1F2] px-3.5 py-2.5">
            <ShieldAlert className="h-5 w-5 shrink-0 text-[#BE123C]" aria-hidden="true" />
            {context.allergies.length > 0 && <p className="text-[13.5px] font-bold text-[#9F1239]">Allergic to {context.allergies.join(', ')}</p>}
            {context.alerts.map((alert) => (
              <Chip key={alert.id} tone="rose">
                <TriangleAlert className="h-3 w-3" aria-hidden="true" /> {alert.text}
              </Chip>
            ))}
          </div>
        )}
        {context.safety && context.allergies.length === 0 && context.no_known_allergy && <p className="mt-3 text-[13px] font-semibold text-[#047857]">No known allergies.</p>}

        <dl className="mt-4 grid grid-cols-2 gap-2 md:grid-cols-3 2xl:grid-cols-6 [&>:last-child:nth-child(odd)]:col-span-2 md:[&>:last-child:nth-child(odd)]:col-span-1">
          {facts.map(([label, value]) => (
            <div key={label} className="min-w-0 rounded-2xl bg-white/85 px-3 py-2">
              <dt className="text-[12px] font-semibold text-[#6E6E73]">{label}</dt>
              <dd className="break-words text-[13.5px] font-bold leading-5 text-[#1D1D1F]">{value}</dd>
            </div>
          ))}
        </dl>
        {visit.problem && (
          <p role="alert" className="mt-3 rounded-2xl bg-[#FFF1F2] px-4 py-2.5 text-[13px] font-semibold text-[#BE123C]">
            {visit.problem}
          </p>
        )}
      </section>

      {assigning && transfer?.url && <AssignDoctorDialog url={transfer.url} practitioners={practitioners} current={patient.practitioner} onClose={() => onAssign(false)} />}
      {dialog === 'delete' && deleteMode && governance && <DeletePatientDialog onClose={() => setDialog(null)} mode={deleteMode} patient={{ id: patient.id, name: patient.name }} endpoints={governance} />}
      {dialog === 'merge' && mergeMode && governance && (
        <MergePatientDialog
          onClose={() => setDialog(null)}
          mode={mergeMode}
          patient={{ id: patient.id, name: patient.name, uhid: patient.uhid }}
          urls={{ ...governance, duplicates: endpoints.duplicates as string, directory: endpoints.patient_directory as string, compare: endpoints.compare as string }}
        />
      )}
      {dialog === 'branches' && branchShare && <BranchAccessDialog urls={branchShare} patientName={patient.name} onClose={() => setDialog(null)} />}
    </header>
  );
}
