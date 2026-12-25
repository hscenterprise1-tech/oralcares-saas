import { useState } from 'react';
import { InfiniteScroll, Link, router } from '@inertiajs/react';
import { AlarmClock, BellRing, CalendarCheck2,CalendarClock, CalendarPlus, CheckCircle2, CircleSlash, History, PhoneCall, UserRound, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { BTN_PRIMARY, BTN_SM, Chip, EmptyBlock, FOCUS, Hero, PatientDialog, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { Segments, day } from '@/clinic/patients/records';
import { Field, Input } from '@/clinic/ui/controls';
import { lastSeen } from '../Patients/components/format';
import { ContactMobile } from '../Patients/components/patientVisuals';

type Tab = 'overdue' | 'today' | 'upcoming' | 'done';

type FollowUp = {
  id: number;
  due_on: string | null;
  days_overdue: number;
  status: string;
  priority: string | null;
  reason: string | null;
  notes: string | null;
  patient: { id: number; name: string; uhid: string | null; phone: string | null } | null;
  practitioner: string | null;
  treatment: { title: string; specialty: string | null } | null;
  last_call: { label: string; note: string | null; on: string; by: string | null } | null;
  /** Calls in a row, newest first, that nobody picked up. */
  unanswered_calls: number;
  /** Where the patient's reminder for this date stands; null once the follow-up is closed. */
  reminder?: { state: 'scheduled' | 'blocked' | 'sent' | 'failed' | 'none'; on: string | null } | null;
  links: { patient: string; complete: string; cancel: string; reschedule: string; annotate: string; book: string; call: string };
};

const REMINDER: Record<'scheduled' | 'blocked' | 'sent' | 'failed' | 'none', string> = {
  scheduled: 'Reminder goes out',
  blocked: 'Reminder cannot go on WhatsApp now, due',
  sent: 'Reminder sent',
  failed: 'Reminder could not be sent',
  none: 'No reminder queued',
};

/** `FollowUpBoardController::index`: the server is the contract. */
type Props = {
  tab: Tab;
  mine: boolean;
  can_filter_mine: boolean;
  counts: { overdue: number; today: number };
  call_outcomes: Record<string, string>;
  followUps: { data: FollowUp[] };
};

const TABS: { key: Tab; label: string; icon: LucideIcon; tone: Tone; empty: string }[] = [
  { key: 'overdue', label: 'Overdue', icon: AlarmClock, tone: 'rose', empty: 'Nothing overdue. Every follow-up is booked or on time.' },
  { key: 'today', label: 'Due today', icon: CalendarCheck2, tone: 'amber', empty: 'No follow-ups due today.' },
  { key: 'upcoming', label: 'Next 30 days', icon: CalendarClock, tone: 'blue', empty: 'Nothing due in the next 30 days.' },
  { key: 'done', label: 'Done', icon: History, tone: 'green', empty: 'No follow-ups completed in the last 30 days.' },
];

export default function FollowUpsIndex(props: Props) {
  return (
    <ClinicPortalShell title="Follow-ups">
      <FollowUpBoard {...props} />
    </ClinicPortalShell>
  );
}

/**
 * The clinic's follow-ups across patients: who should come back and has not
 * been booked yet. Each one is booked, moved, completed or cancelled from
 * here; the server keeps the history (`FollowUps`).
 */
function FollowUpBoard({ tab, mine, can_filter_mine: canFilterMine, counts, call_outcomes: callOutcomes, followUps }: Props) {
  const [moving, setMoving] = useState<FollowUp | null>(null);
  const [cancelling, setCancelling] = useState<FollowUp | null>(null);
  const [calling, setCalling] = useState<FollowUp | null>(null);
  const visit = (next: Partial<{ tab: Tab; mine: boolean }>) =>
    router.get(window.location.pathname, { tab: next.tab ?? tab, mine: (next.mine ?? mine) ? '1' : '0' }, { preserveScroll: false, reset: ['followUps'] });
  const current = TABS.find((item) => item.key === tab) ?? TABS[0];

  const count = (key: Tab) => (key === 'overdue' ? counts.overdue : key === 'today' ? counts.today : null);

  return (
    <div className="space-y-4 pb-10">
      <Hero
        eyebrow="Patients"
        title="Follow-ups"
        description="Patients who should come back: book them, move the date, or close the follow-up."
        actions={canFilterMine ? <Segments label="Whose follow-ups" value={mine ? 'mine' : 'all'} onChange={(key) => visit({ mine: key === 'mine' })} options={[{ key: 'mine', label: 'Mine' }, { key: 'all', label: 'Everyone' }]} /> : undefined}
      />

      <Segments label="Follow-up lists" value={tab} onChange={(key) => visit({ tab: key })} options={TABS.map((item) => ({ key: item.key, label: item.label, count: count(item.key) }))} />

      <SectionCard title={current.label} icon={current.icon} tone={current.tone} count={count(current.key) || null} flush>
        {followUps.data.length === 0 ? (
          <EmptyBlock icon={current.icon} tone={current.tone} title={current.empty} />
        ) : (
          <div className="border-t border-[#EEF4F3]">
            <InfiniteScroll data="followUps" as="ol" className="divide-y divide-[#EEF4F3]" loading={<p className="px-5 py-4 text-center text-[13px] text-[#6E6E73]">Loading more…</p>}>
              {followUps.data.map((followUp) => (
                <FollowUpRow key={followUp.id} followUp={followUp} tab={tab} onCall={() => setCalling(followUp)} onMove={() => setMoving(followUp)} onCancel={() => setCancelling(followUp)} />
              ))}
            </InfiniteScroll>
          </div>
        )}
      </SectionCard>

      {calling && <CallDialog followUp={calling} outcomes={callOutcomes} onClose={() => setCalling(null)} />}
      {moving && <MoveDialog followUp={moving} onClose={() => setMoving(null)} />}
      {cancelling && <CancelDialog followUp={cancelling} onClose={() => setCancelling(null)} />}
    </div>
  );
}

function FollowUpRow({ followUp, tab, onCall, onMove, onCancel }: { followUp: FollowUp; tab: Tab; onCall: () => void; onMove: () => void; onCancel: () => void }) {
  const [busy, setBusy] = useState(false);
  const open = tab !== 'done';
  const complete = () => router.post(followUp.links.complete, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

  return (
    <li className="flex flex-col gap-3 px-4 py-3.5 sm:px-5 lg:flex-row lg:items-center">
      <div className="flex min-w-0 flex-1 items-start gap-3">
        <span className={cn('mt-0.5 flex h-10 w-12 shrink-0 flex-col items-center justify-center rounded-xl text-center', followUp.days_overdue > 0 ? 'bg-[#FFF1F2] text-[#BE123C]' : 'bg-[#EFF6FF] text-[#1D4ED8]')}>
          <span className="text-[15px] font-bold leading-4 tabular-nums">{followUp.due_on?.slice(8, 10) ?? '—'}</span>
          <span className="text-[12px] font-semibold">{followUp.due_on ? new Date(`${followUp.due_on}T00:00:00`).toLocaleString('en-IN', { month: 'short' }) : ''}</span>
        </span>
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
            {followUp.patient ? (
              <Link href={followUp.links.patient} className={cn('rounded text-[14.5px] font-semibold text-cx-nav-ink hover:text-[#0B7A75] hover:underline', FOCUS)}>
                {followUp.patient.name}
              </Link>
            ) : (
              <span className="text-[14.5px] font-semibold text-cx-nav-ink">Patient</span>
            )}
            {followUp.days_overdue > 0 && <Chip tone="rose">{followUp.days_overdue} {followUp.days_overdue === 1 ? 'day' : 'days'} overdue</Chip>}
            {followUp.status === 'booked' && <Chip tone="blue">Booked</Chip>}
            {open && followUp.unanswered_calls >= 2 && <Chip tone="rose">Not answering</Chip>}
            {followUp.priority === 'urgent' && <Chip tone="rose">Urgent</Chip>}
            {followUp.priority === 'high' && <Chip tone="amber">High priority</Chip>}
          </div>
          <p className="mt-0.5 text-[12.5px] text-cx-text-2 [overflow-wrap:anywhere]">{[followUp.reason, followUp.treatment?.title].filter(Boolean).join(' · ') || 'Follow-up visit'}</p>
          <p className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[12px] text-cx-text-3">
            {followUp.patient?.uhid && <span>{followUp.patient.uhid}</span>}
            {followUp.practitioner && (
              <span className="inline-flex items-center gap-1">
                <UserRound className="h-3 w-3" aria-hidden="true" /> {followUp.practitioner}
              </span>
            )}
            {followUp.patient?.phone && <ContactMobile name={followUp.patient.name} phone={followUp.patient.phone} />}
            {!open && followUp.due_on && <span>Due {day(followUp.due_on)}</span>}
          </p>
          {followUp.reminder && (
            <p className={cn('mt-1 text-[12px]', ['failed', 'blocked'].includes(followUp.reminder.state) ? 'font-semibold text-cx-rose-ink' : 'text-cx-text-2')}>
              <BellRing className="mr-1 inline h-3 w-3 align-[-1px]" aria-hidden="true" />
              {REMINDER[followUp.reminder.state]}
              {followUp.reminder.on ? ` ${day(followUp.reminder.on)}` : ''}
            </p>
          )}
          {followUp.last_call && (
            <p className="mt-1 text-[12px] text-cx-text-2 [overflow-wrap:anywhere]">
              <PhoneCall className="mr-1 inline h-3 w-3 align-[-1px]" aria-hidden="true" />
              <span className="font-semibold text-cx-nav-ink">{followUp.last_call.label}</span>
              {` · ${lastSeen(`${followUp.last_call.on}T00:00:00`)}`}
              {followUp.last_call.by ? ` by ${followUp.last_call.by}` : ''}
              {followUp.last_call.note ? ` · ${followUp.last_call.note}` : ''}
            </p>
          )}
        </div>
      </div>
      {open && (
        <div className="flex flex-wrap items-center gap-1.5 lg:justify-end">
          {followUp.status !== 'booked' && (
            <Link href={followUp.links.book} className={BTN_PRIMARY}>
              <CalendarPlus className="h-3.5 w-3.5" aria-hidden="true" /> Book
            </Link>
          )}
          <button type="button" className={BTN_SM} onClick={onCall} disabled={busy}>
            <PhoneCall className="h-3.5 w-3.5 text-[#0B7A75]" aria-hidden="true" /> Log call
          </button>
          <button type="button" className={BTN_SM} onClick={onMove} disabled={busy}>
            <CalendarClock className="h-3.5 w-3.5" aria-hidden="true" /> Move
          </button>
          <button type="button" className={BTN_SM} onClick={complete} disabled={busy}>
            <CheckCircle2 className="h-3.5 w-3.5 text-[#12A877]" aria-hidden="true" /> Done
          </button>
          <button type="button" className={cn(BTN_SM, 'text-[#B42318]')} onClick={onCancel} disabled={busy} aria-label={`Cancel the follow-up for ${followUp.patient?.name ?? 'this patient'}`}>
            <CircleSlash className="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        </div>
      )}
    </li>
  );
}

function CallDialog({ followUp, outcomes, onClose }: { followUp: FollowUp; outcomes: Record<string, string>; onClose: () => void }) {
  const [outcome, setOutcome] = useState('');
  const [note, setNote] = useState('');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const save = () =>
    router.post(followUp.links.call, { outcome, note }, {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not saved.'),
      onSuccess: onClose,
    });

  return (
    <PatientDialog
      title="How did the call go?"
      description={followUp.patient?.name}
      icon={PhoneCall}
      size="sm"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} disabled={!outcome} onClick={save}>
            Save
          </PButton>
        </>
      }
    >
      <div className="space-y-4">
        {followUp.patient?.phone && (
          <p className="text-[13px] text-cx-text-2">
            <ContactMobile name={followUp.patient.name} phone={followUp.patient.phone} />
          </p>
        )}
        <div role="radiogroup" aria-label="How did the call go" className="grid grid-cols-2 gap-2">
          {Object.entries(outcomes).map(([key, label]) => (
            <button
              key={key}
              type="button"
              role="radio"
              aria-checked={outcome === key}
              onClick={() => setOutcome(key)}
              className={cn(
                'min-h-11 rounded-xl border px-3 py-2 text-[13px] font-semibold transition-colors',
                FOCUS,
                outcome === key ? 'border-transparent bg-[#0B7A75] text-white' : 'border-[#D6E7EC] bg-white text-cx-nav-ink hover:border-[#0B7A75]/60',
              )}
            >
              {label}
            </button>
          ))}
        </div>
        <Field label="Note (optional)" htmlFor="call-note" error={problem ?? undefined}>
          <Input id="call-note" value={note} maxLength={300} onChange={(event) => setNote(event.target.value)} placeholder="For example: will come on Monday" />
        </Field>
      </div>
    </PatientDialog>
  );
}

function MoveDialog({ followUp, onClose }: { followUp: FollowUp; onClose: () => void }) {
  const [date, setDate] = useState(followUp.due_on ?? '');
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const save = () =>
    router.patch(followUp.links.reschedule, { due_on: date }, {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not moved.'),
      onSuccess: onClose,
    });

  return (
    <PatientDialog
      title="Move the follow-up"
      description={followUp.patient?.name}
      icon={CalendarClock}
      tone="blue"
      size="sm"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} disabled={!date} onClick={save}>
            Move
          </PButton>
        </>
      }
    >
      <Field label="New date" htmlFor="follow-up-date" required error={problem ?? undefined}>
        <Input id="follow-up-date" type="date" value={date} onChange={(event) => setDate(event.target.value)} />
      </Field>
    </PatientDialog>
  );
}

function CancelDialog({ followUp, onClose }: { followUp: FollowUp; onClose: () => void }) {
  const [busy, setBusy] = useState(false);
  const cancel = () => router.post(followUp.links.cancel, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose });

  return (
    <PatientDialog
      icon={CircleSlash}
      tone="rose"
      busy={busy}
      onClose={onClose}
      title="Cancel this follow-up?"
      description={`${followUp.patient?.name ?? 'The patient'} will not be reminded. It stays in their history as cancelled.`}
      size="sm"
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Keep it
          </PButton>
          <PButton variant="danger" loading={busy} onClick={cancel}>
            Cancel follow-up
          </PButton>
        </>
      }
    >
      <p className="text-[13px] text-cx-text-2">{followUp.reason ?? 'Follow-up visit'}</p>
    </PatientDialog>
  );
}
