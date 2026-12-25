import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Link } from '@inertiajs/react';
import { Activity, BellRing, CircleCheck, CircleSlash, Flag, FolderOpen, LogIn, Megaphone, Play, ReceiptText, RotateCcw, ShieldAlert, Smile, Stethoscope, UserPlus, UserRoundX, Wallet, X, type LucideIcon } from 'lucide-react';
import { ActionMenu, Avatar, isDental, isPhysio, type ActionMenuItem } from '@/clinic/ds';
import { Chip, FOCUS, PatientDialog, PButton, type Tone } from '@/clinic/patients/kit';
import { PhysioDeskDialog } from '@/clinic/patients/PhysioDeskDialog';
import { floorLabel, formatMoney, humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { patientSection, type DeskMode } from './desk';
import { DoctorDialog, PriorityDialog } from './QueueDialogs';
import { CollectDialog } from './SidePanels';
import type { BookingRow, DeskBilling, DoctorRow, QueueRow } from './types';
import { useQueueAction } from './useQueueAction';

/** "14:05" from the server's clinic wall-clock string, with no time-zone arithmetic. */
export function clockTime(value: string | null | undefined): string | null {
  return value ? value.slice(11, 16) : null;
}

export function waitLabel(minutes: number | null): string | null {
  if (minutes === null) {
    return null;
  }

  return minutes < 60 ? `${minutes} min` : `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
}

/** Every row's columns, so time, status and the action line up down a list. */
export const ROW_GRID = 'flex flex-wrap items-center gap-x-3 gap-y-2 md:grid md:grid-cols-[minmax(0,1fr)_72px_132px_minmax(0,184px)_44px] md:gap-x-4';

function statusOf(row: QueueRow, mode: DeskMode): { label: string; tone: Tone } {
  switch (row.status) {
    case 'waiting':
      return mode.physioOnly ? { label: mode.arrived, tone: 'blue' } : { label: 'Waiting', tone: 'amber' };
    case 'called':
      return { label: 'Called', tone: 'blue' };
    case 'skipped':
      return { label: 'Not present', tone: 'slate' };
    case 'in_consultation':
      return { label: mode.active, tone: 'violet' };
    case 'completed':
      return { label: 'Completed', tone: 'green' };
    default:
      return { label: humanize(row.status), tone: 'slate' };
  }
}

const PAYMENT: Record<string, { label: string; className: string }> = {
  paid: { label: 'Paid', className: 'text-[#047857]' },
  due: { label: 'Balance due', className: 'text-[#B45309]' },
  not_billed: { label: 'To collect', className: 'text-[#B45309]' },
  none: { label: 'No charge', className: 'text-[#475569]' },
};

type DialogKind = 'priority' | 'doctor' | 'cancel' | 'physio' | 'collect';

export interface QueueRowsProps {
  rows: QueueRow[];
  mode: DeskMode;
  /** Numbers each row by its place in the list (the waiting list of a clinic that calls patients). */
  numbered?: boolean;
  canQueue: boolean;
  longWaitMinutes: number;
  doctors: DoctorRow[];
  /** The desk's billing (its payment methods): a finished visit's payment is collected from its row. */
  billing?: DeskBilling | null;
}

/**
 * Today's patients as rows with the moves the desk may make. The server's queue state machine decides again on every
 * click; calling and its corrections also need the Queue module (`canQueue`), cancelling does not.
 */
export function QueueRows({ rows, mode, numbered = false, canQueue, longWaitMinutes, doctors, billing = null }: QueueRowsProps) {
  const action = useQueueAction();
  const [dialog, setDialog] = useState<{ kind: DialogKind; row: QueueRow } | null>(null);
  const close = () => {
    setDialog(null);
    action.dismiss();
  };

  return (
    <>
      <ol className="divide-y divide-[#EEF4F3]">
        {rows.map((row, index) => (
          <li key={row.id}>
            <Row
              row={row}
              mode={mode}
              position={numbered && canQueue && !mode.physioOnly ? index + 1 : null}
              longWaitMinutes={longWaitMinutes}
              currency={billing?.currency ?? 'INR'}
              canCollect={billing !== null && billing.can.collect}
              canQueue={canQueue}
              busyKey={action.busy?.startsWith(`${row.id}:`) ? action.busy.slice(String(row.id).length + 1) : null}
              error={action.error?.rowId === row.id && dialog === null ? action.error.message : null}
              onDismissError={action.dismiss}
              onAction={(key, payload) => action.run(row.id, key, row.links.status, payload)}
              onOpen={(kind) => {
                action.dismiss();
                setDialog({ kind, row });
              }}
            />
          </li>
        ))}
      </ol>

      {dialog?.kind === 'cancel' && (
        <PatientDialog
          title={`Cancel ${dialog.row.patient?.name ?? 'this patient'}’s visit?`}
          description="They leave today’s queue. If they come back later, check them in again with Repeat Case."
          icon={CircleSlash}
          tone="rose"
          size="sm"
          busy={action.busy === `${dialog.row.id}:cancel`}
          onClose={close}
          footer={
            <>
              <PButton variant="ghost" onClick={close} disabled={action.busy !== null}>
                Keep it
              </PButton>
              <PButton variant="danger" loading={action.busy === `${dialog.row.id}:cancel`} onClick={() => action.run(dialog.row.id, 'cancel', dialog.row.links.status, { action: 'cancel' }, (ok) => ok && setDialog(null))}>
                Cancel visit
              </PButton>
            </>
          }
        >
          {action.error?.rowId === dialog.row.id && (
            <p role="alert" className="text-[13px] font-semibold text-[#BE123C]">
              {action.error.message}
            </p>
          )}
        </PatientDialog>
      )}
      {dialog?.kind === 'priority' && <PriorityDialog row={dialog.row} action={action} onClose={close} />}
      {dialog?.kind === 'doctor' && <DoctorDialog row={dialog.row} doctors={doctors} action={action} onClose={close} />}
      {dialog?.kind === 'collect' && dialog.row.collect && billing && (
        <CollectDialog
          item={{
            key: `row-${dialog.row.id}`,
            name: dialog.row.patient?.name ?? 'this patient',
            detail: [dialog.row.visit?.reason, dialog.row.doctor?.name].filter(Boolean).join(' · '),
            amount: dialog.row.collect.amount,
            url: dialog.row.collect.url,
            bills: dialog.row.collect.bills,
          }}
          billing={billing}
          onClose={close}
        />
      )}
      {dialog?.kind === 'physio' && dialog.row.patient && (
        <PhysioDeskDialog patientId={dialog.row.patient.id} patientName={dialog.row.patient.name} onClose={close} onDone={() => router.reload()} />
      )}
    </>
  );
}

function Row({
  row,
  mode,
  position,
  longWaitMinutes,
  currency,
  canCollect,
  canQueue,
  busyKey,
  error,
  onDismissError,
  onAction,
  onOpen,
}: {
  row: QueueRow;
  mode: DeskMode;
  position: number | null;
  longWaitMinutes: number;
  currency: string;
  canCollect: boolean;
  canQueue: boolean;
  busyKey: string | null;
  error: string | null;
  onDismissError: () => void;
  onAction: (key: string, payload: Record<string, string>) => void;
  onOpen: (kind: DialogKind) => void;
}) {
  const [opening, setOpening] = useState(false);
  // The visit takes a moment to open; the button says so and is not pressed twice.
  const opens = { onStart: () => setOpening(true), onFinish: () => setOpening(false) };
  const name = row.patient?.name ?? 'Unknown patient';
  const status = statusOf(row, mode);
  const inQueue = ['waiting', 'called', 'skipped'].includes(row.status);
  const reason = [row.visit?.type, row.visit?.reason].filter(Boolean).join(' · ');
  const minutes = row.wait_minutes ?? 0;
  const waitClass = minutes >= longWaitMinutes ? 'text-[#BE123C]' : minutes >= longWaitMinutes / 2 ? 'text-[#B45309]' : 'text-[#1D1D1F]';
  // A physio-only desk keeps no wait: the time is when the patient was checked in.
  const waits = inQueue && !mode.physioOnly;
  const time = waits ? waitLabel(row.wait_minutes) : clockTime(inQueue ? row.checked_in_at : (row.completed_at ?? row.started_at));
  const payment = row.payment ? PAYMENT[row.payment] : null;
  const specialty = row.visit?.specialty_key ?? null;

  // The next move the queue allows from this status (`QueueStateMachine::MOVES`).
  const primary: { key: string; label: string; icon: LucideIcon } | null =
    !canQueue || mode.physioOnly
      ? null
      : row.status === 'waiting'
        ? { key: 'call', label: 'Call', icon: Megaphone }
        : row.status === 'called'
          ? { key: 'recall', label: 'Call again', icon: BellRing }
          : row.status === 'skipped'
            ? { key: 'requeue', label: 'Back to queue', icon: RotateCcw }
            : null;

  const more: ActionMenuItem[] = [];
  if (row.links.patient) {
    const patient = row.links.patient;
    more.push({ key: 'record', label: 'Open patient record', icon: FolderOpen, onSelect: () => router.visit(patient) });
    if (specialty && isDental(specialty) && mode.toothChart) {
      more.push({ key: 'dental', label: 'Dental chart & history', icon: Smile, onSelect: () => router.visit(patientSection(patient, 'dental')) });
    }
    if (specialty && isPhysio(specialty)) {
      more.push({ key: 'physio', label: 'Plan & sessions', icon: Activity, onSelect: () => router.visit(patientSection(patient, 'physio')) });
    }
    if (mode.canSeeBilling) {
      more.push({ key: 'billing', label: 'Patient billing', icon: ReceiptText, onSelect: () => router.visit(patientSection(patient, 'billing')) });
    }
  }
  // A practitioner without a login: the desk opens and works the whole visit.
  const deskOpen = row.links.desk_open;
  const deskWorkspace = row.links.desk_workspace;
  // A finished visit with money to take: collecting it is the row's button, and the visit moves to the menu.
  const collect = canCollect ? (row.collect ?? null) : null;
  const visit: { label: string; icon: LucideIcon; go: () => void } | null = deskWorkspace
    ? { label: row.status === 'completed' ? 'View visit' : 'Continue', icon: row.status === 'completed' ? FolderOpen : Play, go: () => router.visit(deskWorkspace, opens) }
    : deskOpen
      ? { label: row.links.desk_kind === 'dental' ? 'Start visit' : 'Start session', icon: Play, go: () => router.post(deskOpen, {}, opens) }
      : null;
  const deskVisit = collect ? null : visit;
  if (collect && visit) {
    more.unshift({ key: 'physio-workspace', label: visit.label, icon: visit.icon, onSelect: visit.go });
  }
  if (!visit && specialty && isPhysio(specialty) && row.patient && ['waiting', 'called', 'in_consultation'].includes(row.status)) {
    more.unshift({ key: 'physio-session', label: 'Record session', icon: CircleCheck, onSelect: () => onOpen('physio') });
  }
  if (inQueue) {
    if (canQueue && !mode.physioOnly && row.status !== 'skipped') {
      more.push({ key: 'skip', label: 'Mark not present', icon: UserRoundX, onSelect: () => onAction('skip', { action: 'skip' }) });
    }
    more.push({ key: 'priority', label: 'Change priority', icon: Flag, onSelect: () => onOpen('priority') });
    if (row.can_correct) {
      more.push({ key: 'doctor', label: `Move to another ${mode.doctor.toLowerCase()}`, icon: Stethoscope, onSelect: () => onOpen('doctor') });
    }
    more.push({ key: 'cancel', label: 'Cancel visit', icon: CircleSlash, danger: true, onSelect: () => onOpen('cancel') });
  }

  const about = [reason || (row.source === 'appointment' ? 'Booked visit' : 'Walk-in'), row.doctor?.name ?? `No ${mode.doctor.toLowerCase()} yet`, mode.dental && mode.physio ? row.visit?.specialty : null]
    .filter(Boolean)
    .join(' · ');

  return (
    <div className={cn('px-4 py-3 sm:px-5', busyKey && 'bg-[#F6F9F9]')}>
      <div className={ROW_GRID}>
        <div className="flex w-full min-w-0 items-center gap-3 md:w-auto">
          {position !== null && (
            <span className="grid h-7 min-w-7 shrink-0 place-items-center rounded-full bg-[#E6F0EE] px-1.5 text-[12px] font-bold tabular-nums text-[#063F3B]" aria-label={`Position ${position}`}>
              {position}
            </span>
          )}
          <Avatar name={name} />
          <div className="min-w-0">
            <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
              {row.links.patient ? (
                <Link href={row.links.patient} className={cn('inline-block rounded text-[14.5px] font-bold leading-5 hover:text-[#0F766E] hover:underline [@media(pointer:coarse)]:-my-3 [@media(pointer:coarse)]:py-3', FOCUS)}>
                  {name}
                </Link>
              ) : (
                <span className="text-[14.5px] font-bold leading-5">{name}</span>
              )}
              <Chip tone="blue">Token {row.token}</Chip>
              {row.case && <span className="text-[12px] font-semibold tabular-nums text-[#6E6E73]">{row.case}</span>}
              {floorLabel(row.floor) && <Chip>{floorLabel(row.floor)}</Chip>}
              {row.priority !== 'normal' && <Chip tone={row.priority === 'emergency' ? 'rose' : row.priority === 'urgent' ? 'amber' : 'slate'}>{humanize(row.priority)}</Chip>}
            </div>
            <p className={cn('break-words text-[12.5px] leading-5', row.doctor ? 'text-[#6E6E73]' : 'text-[#B45309]')}>{about}</p>
            {row.safety.length > 0 && (
              <p className="flex items-start gap-1 text-[12px] font-bold leading-5 text-[#BE123C]">
                <ShieldAlert className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                <span>
                  <span className="sr-only">Safety: </span>
                  {row.safety.map((flag) => flag.label).join(', ')}
                  {row.safety_more > 0 && ` +${row.safety_more} more`}
                </span>
              </p>
            )}
          </div>
        </div>

        <span className={cn('text-[13.5px] font-bold tabular-nums md:text-right', time ? (waits ? waitClass : '') : 'text-[#94A3B8]')}>{time ?? '—'}</span>
        <span className="flex flex-col items-start gap-0.5">
          <Chip tone={status.tone}>{status.label}</Chip>
          {payment && <span className={cn('pl-1 text-[12px] font-bold', payment.className)}>{payment.label}</span>}
        </span>
        <span className="ml-auto flex flex-wrap items-center justify-end gap-1.5 md:ml-0">
          {collect && (
            <PButton variant="primary" icon={Wallet} disabled={busyKey !== null} onClick={() => onOpen('collect')}>
              Collect {formatMoney(collect.amount, currency)}
            </PButton>
          )}
          {deskVisit && (
            <PButton variant={deskOpen && !deskWorkspace ? 'primary' : 'small'} icon={deskVisit.icon} loading={opening} disabled={busyKey !== null} onClick={deskVisit.go}>
              {deskVisit.label}
            </PButton>
          )}
          {primary && (
            <PButton variant={primary.key === 'call' ? 'primary' : 'small'} icon={primary.icon} loading={busyKey === primary.key} disabled={busyKey !== null} onClick={() => onAction(primary.key, { action: primary.key })}>
              {primary.label}
            </PButton>
          )}
        </span>
        <ActionMenu label={`More for ${name}`} items={busyKey !== null ? [] : more} />
      </div>
      {error && (
        <p role="alert" className="mt-2 flex items-center justify-between gap-2 rounded-2xl bg-[#FFF1F2] px-3 py-2 text-[13px] font-semibold text-[#BE123C]">
          {error}
          <button type="button" onClick={onDismissError} aria-label="Dismiss" className={cn('grid h-8 w-8 shrink-0 place-items-center rounded-full', FOCUS)}>
            <X className="h-4 w-4" aria-hidden="true" />
          </button>
        </p>
      )}
    </div>
  );
}

/** A booking still to arrive: check a registered patient in from here (by the booking), or register a new one first. */
export function BookingRowView({ row, onRegister, onCheckedIn }: { row: BookingRow; onRegister?: () => void; onCheckedIn: () => void }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const name = row.patient?.name ?? row.prospect?.name ?? 'Unnamed booking';
  const late = row.late_minutes !== null && row.late_minutes > 0;
  const about = [row.type, row.doctor, row.patient ? null : 'Not registered yet'].filter(Boolean).join(' · ') || 'Booked visit';
  const checkIn = row.links.check_in;

  return (
    <div className="px-4 py-3 sm:px-5">
      <div className={ROW_GRID}>
        <div className="flex w-full min-w-0 items-center gap-3 md:w-auto">
          <Avatar name={name} />
          <div className="min-w-0">
            <p className="flex flex-wrap items-center gap-x-2 text-[14.5px] font-bold leading-5">
              {name}
              {row.patient?.uhid && <span className="text-[12px] font-semibold tabular-nums text-[#6E6E73]">{row.patient.uhid}</span>}
            </p>
            <p className={cn('break-words text-[12.5px] leading-5', row.patient ? 'text-[#6E6E73]' : 'text-[#B45309]')}>{about}</p>
          </div>
        </div>
        <span className="text-[13.5px] font-bold tabular-nums md:text-right">{clockTime(row.scheduled_at) ?? '—'}</span>
        <span className="flex">
          <Chip tone={late ? 'amber' : 'blue'}>{late ? `${waitLabel(row.late_minutes ?? 0)} late` : 'Booked'}</Chip>
        </span>
        <span className="ml-auto flex justify-end md:ml-0">
          {checkIn ? (
            <PButton
              variant="primary"
              icon={LogIn}
              loading={busy}
              onClick={() =>
                router.post(checkIn, { appointment_id: row.id }, {
                  preserveScroll: true,
                  onStart: () => {
                    setBusy(true);
                    setError(null);
                  },
                  onError: (errors) => setError(Object.values(errors)[0] ?? 'The patient was not checked in.'),
                  onSuccess: (page) => Object.keys(page.props.errors ?? {}).length === 0 && onCheckedIn(),
                  onFinish: () => setBusy(false),
                })
              }
            >
              Check in
            </PButton>
          ) : (
            onRegister && (
              <PButton variant="small" icon={UserPlus} onClick={onRegister}>
                Register
              </PButton>
            )
          )}
        </span>
        <span className="hidden md:block" aria-hidden="true" />
      </div>
      {error && (
        <p role="alert" className="mt-2 text-[12.5px] font-bold text-[#BE123C]">
          {error}
        </p>
      )}
    </div>
  );
}
