import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowRight, BellRing, CalendarClock, Check, ChevronRight, ContactRound, FileSignature, FlaskConical, HeartPulse, ListChecks, Printer, Receipt, Send, ShieldAlert, UserRoundCog, Wallet, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { CARD, EYEBROW, Icon, NAVY, Section, type Tint } from '../doctor/kit';
import { Journey } from '../doctor/Overview';
import { medicalRecordOf } from '../doctor/record';
import type { ConsentsPayload } from '../RecordSections';
import { MedicalProfile } from '../shared/MedicalProfile';
import type { PrintSendTab } from '../shared/PrintSend';
import type { Patient360Props, Patient360RoleTab } from '../types';
import { AdvanceCard } from '../v2/AdvanceCard';
import { BeforeAfterCard } from '../v2/BeforeAfterCard';
import { FamilyCard } from '../v2/FamilyCard';
import { PackageCard } from '../v2/PackageCard';
import { useEndpoint } from '../v2/store';
import { BTN, BTN_PRIMARY, BTN_SM, day, humanize, Meter, money } from '../v2/ui';
import { Act, useRoleButtons, type RoleButton } from './RoleHeader';

/*
 * The first screen for everyone but a dentist: where the patient stands today,
 * what this desk still has to do for them, what they owe, and what can be
 * printed or sent. Every line is read from the record; a card the member may
 * not see is not drawn.
 */

type Go = (tab: Patient360RoleTab['key']) => void;
type Todo = { icon: LucideIcon; tint: Tint; title: string; meta: string; run?: () => void; href?: string };
type DeskDental = { view?: string; lab?: { id: number; restoration: string | null; status: string; status_label: string; due: string | null; laboratory?: string | null }[] };

const FLOW = ['Checked in', 'Waiting', 'With doctor', 'Done'];

function TodayCard({ props, button }: { props: Patient360Props; button: (key: string) => RoleButton | null }) {
  const today = props.role_today?.today ?? null;
  const next = props.state.next_appointment;
  const step = today ? { waiting: 1, called: 1, in_consultation: 2, completed: 3 }[today.status] : -1;
  const checkIn = !today || today.status === 'completed' ? button('check_in') : null;
  const book = button('book');

  return (
    <section aria-label="Today" className={cn(CARD, 'flex h-full flex-col overflow-hidden')}>
      <div className="bg-[linear-gradient(120deg,#FFEFCF_0%,#FFE6DC_60%,#FDE7F1_100%)] px-4 py-3">
        <p className={cn(EYEBROW, 'text-[#9A4A06]')}>Today</p>
        {today ? (
          <>
            <p className={cn('mt-1 text-[30px] font-extrabold leading-9', NAVY)}>Token {today.token}</p>
            <p className={cn('text-[14px] font-bold [overflow-wrap:anywhere]', NAVY)}>{today.reason ?? 'No reason noted at the desk'}</p>
            <p className="text-[12px] font-medium text-[#7A5B3A]">
              {[today.checked_in_at ? `in at ${today.checked_in_at}` : null, today.wait_minutes !== null ? `waiting ${today.wait_minutes} min` : null, today.doctor ? `for ${today.doctor}` : null].filter(Boolean).join(' · ')}
            </p>
          </>
        ) : (
          <>
            <p className={cn('mt-1 text-[19px] font-extrabold leading-7', NAVY)}>Not checked in today</p>
            <p className="text-[12.5px] font-medium text-[#7A5B3A]">{next ? `Next: ${next.is_today ? 'today' : next.date_label}, ${next.time_label}${next.practitioner ? ` · ${next.practitioner}` : ''}` : 'No appointment booked'}</p>
          </>
        )}
      </div>
      <div className="flex flex-1 flex-col gap-3 px-4 py-3">
        {today && (
          <ol className="grid grid-cols-4 gap-1" aria-label="Visit progress">
            {FLOW.map((label, index) => (
              <li key={label} aria-current={index === step ? 'step' : undefined} className="min-w-0 text-center">
                <span aria-hidden="true" className={cn('block h-1.5 rounded-full', index < step || step === 3 ? 'bg-[#22C55E]' : index === step ? 'bg-[#F59E0B] motion-safe:animate-pulse' : 'bg-[#E5EBF3]')} />
                <span className={cn('mt-1 block truncate text-[10.5px] font-bold', index <= step ? NAVY : 'text-[#97A6BA]')}>{label}</span>
              </li>
            ))}
          </ol>
        )}
        {(checkIn || book) && (
          <div className="mt-auto flex flex-wrap gap-2">
            {checkIn && <Act button={checkIn} className={cn(BTN_PRIMARY, 'flex-1')} />}
            {book && <Act button={book} className={cn(checkIn ? BTN : BTN_PRIMARY, 'flex-1')} />}
          </div>
        )}
      </div>
    </section>
  );
}

function TodoCard({ todos, ready }: { todos: Todo[]; ready: boolean }) {
  return (
    <Section title="To do for this patient" icon={ListChecks} tint="amber" className="h-full" aside={todos.length > 0 ? <span className="grid h-6 min-w-6 place-items-center rounded-full bg-[#B45309] px-1.5 text-[12px] font-extrabold text-white">{todos.length}</span> : undefined}>
      {!ready ? (
        <span role="status" aria-label="Loading" className="block h-16 rounded-xl bg-[#E6EDF4] motion-safe:animate-pulse" />
      ) : todos.length === 0 ? (
        <p className="flex items-center gap-2 rounded-2xl bg-[#E3F7EA] px-3 py-3 text-[13px] font-semibold text-[#166534]">
          <Check className="h-4 w-4" aria-hidden="true" /> Nothing pending.
        </p>
      ) : (
        <ul className="space-y-1.5">
          {todos.slice(0, 5).map((todo) => {
            const content = (
              <>
                <Icon icon={todo.icon} tint={todo.tint} small />
                <span className="min-w-0 flex-1 [overflow-wrap:anywhere]">
                  <span className={cn('block text-[12.5px] font-bold leading-[17px]', NAVY)}>{todo.title}</span>
                  <span className="block text-[11.5px] leading-4 text-[#7B8CA3]">{todo.meta}</span>
                </span>
                <ChevronRight className="h-4 w-4 shrink-0 text-[#A8B7C9]" aria-hidden="true" />
              </>
            );
            const look = 'flex w-full items-center gap-2.5 rounded-2xl border border-[#EDF2F8] px-2 py-1.5 text-left transition hover:border-[#BFE3EC] hover:bg-[#F6FCFD]';

            return <li key={todo.title}>{todo.href ? <Link href={todo.href} className={look}>{content}</Link> : <button type="button" onClick={todo.run} className={look}>{content}</button>}</li>;
          })}
        </ul>
      )}
    </Section>
  );
}

function MoneyCard({ props, button, go }: { props: Patient360Props; button: (key: string) => RoleButton | null; go: Go }) {
  const finance = props.overview?.summary.finance;
  if (!finance) {
    return null;
  }
  // Unknown while looking at all branches: left out, never shown as zero.
  const advance = props.overview?.advance?.balance ?? null;
  const collect = finance.outstanding > 0 ? button('collect_payment') : null;
  const bill = button('checkout');

  return (
    <section aria-label="Money" className={cn(CARD, 'flex h-full flex-col overflow-hidden')}>
      <div className={cn('px-4 py-3', finance.outstanding > 0 ? 'bg-[linear-gradient(120deg,#FFE7EB_0%,#FFF2E2_100%)]' : 'bg-[linear-gradient(120deg,#E0F6E8_0%,#E6F8FB_100%)]')}>
        <p className={cn(EYEBROW, finance.outstanding > 0 ? 'text-[#AE1E3A]' : 'text-[#166534]')}>{finance.outstanding > 0 ? 'Balance due' : 'Money'}</p>
        <p className={cn('mt-1 text-[30px] font-extrabold leading-9 tabular-nums', NAVY)}>{money(finance.outstanding)}</p>
        <p className="text-[12px] font-medium text-[#5B6B82]">{finance.bills === 0 ? 'No bill raised yet' : finance.outstanding > 0 ? 'Still to be paid' : 'Everything is paid'}{finance.refunded ? ` · ${money(finance.refunded)} refunded` : ''}</p>
      </div>
      <div className="flex flex-1 flex-col gap-3 px-4 py-3">
        <dl className={cn('grid gap-2 text-center', advance === null ? 'grid-cols-2' : 'grid-cols-3')}>
          {[['Billed', finance.billed] as const, ['Paid', finance.paid] as const, ...(advance === null ? [] : [['Advance', advance] as const])].map(([label, value]) => (
            <div key={label} className="rounded-xl bg-[#F6F9FC] px-2 py-1.5">
              <dt className="text-[10.5px] font-semibold uppercase tracking-wide text-[#7B8CA3]">{label}</dt>
              <dd className={cn('text-[13.5px] font-bold tabular-nums [overflow-wrap:anywhere]', NAVY)}>{money(value)}</dd>
            </div>
          ))}
        </dl>
        <div className="mt-auto flex flex-wrap gap-2">
          {collect && <Act button={collect} className={cn(BTN_PRIMARY, 'flex-1')} />}
          {bill && <Act button={bill} className={cn(collect ? BTN : BTN_PRIMARY, 'flex-1')} />}
          <button type="button" onClick={() => go('billing')} className={cn(BTN, 'flex-1')}>All bills</button>
        </div>
      </div>
    </section>
  );
}

function ShareStrip({ clinical, prescriptions, onShare }: { clinical: boolean; prescriptions: boolean; onShare: (tab: PrintSendTab) => void }) {
  return (
    <div className="grid gap-3 sm:grid-cols-2">
      {(
        [
          ['print', Printer, 'Print', prescriptions ? 'Prescription, bill, receipt, estimate, slip, consent' : 'Bill, receipt, estimate, appointment slip, consent', 'from-[#E3ECFE] via-[#EEF4FF] to-white', 'bg-[#1D4ED8]'],
          ['send', Send, 'Send on WhatsApp', clinical ? 'Prescription, bill, payment request, appointment, follow-up' : 'Bill, payment request, appointment, follow-up', 'from-[#D9F7E4] via-[#ECFBF1] to-white', 'bg-[#15803D]'],
        ] as const
      ).map(([tab, Glyph, title, note, wash, tone]) => (
        <button key={tab} type="button" onClick={() => onShare(tab)} className={cn(CARD, 'flex items-center gap-3.5 bg-gradient-to-r p-4 text-left transition hover:border-[#9FD3E0] motion-safe:hover:-translate-y-0.5', wash)}>
          <span aria-hidden="true" className={cn('grid h-12 w-12 shrink-0 place-items-center rounded-2xl text-white', tone)}>
            <Glyph className="h-5 w-5" />
          </span>
          <span className="min-w-0 flex-1">
            <span className={cn('block text-[15px] font-extrabold', NAVY)}>{title}</span>
            <span className="block text-[12px] leading-4 text-[#5B6B82]">{note}</span>
          </span>
          <ArrowRight className="h-4 w-4 shrink-0 text-[#64748B]" aria-hidden="true" />
        </button>
      ))}
    </div>
  );
}

export function CareCard({ props, go }: { props: Patient360Props; go: Go | null }) {
  const care = props.overview?.current.active_care ?? [];
  const open = go !== null && (props.role_tabs ?? []).some((tab) => tab.key === 'treatment');

  return (
    <Section title="Treatment under way" icon={HeartPulse} tint="violet" className="h-full" aside={open ? <button type="button" className={BTN_SM} onClick={() => go?.('treatment')}>All treatment <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" /></button> : undefined}>
      {care.length === 0 ? (
        <p className="rounded-2xl bg-[#F6F9FC] px-3 py-3 text-[13px] text-[#5B6B82]">No treatment under way.</p>
      ) : (
        <ul className="grid gap-2.5 md:grid-cols-2">
          {care.slice(0, 4).map((item) => (
            <li key={item.id} className="rounded-2xl border border-[#EDF2F8] bg-gradient-to-br from-white to-[#F7F5FF] p-3.5">
              <p className={cn('text-[13.5px] font-bold [overflow-wrap:anywhere]', NAVY)}>{item.title}</p>
              <p className="text-[12px] text-[#5B6B82]">{[humanize(item.status), item.practitioner?.name, item.started_at ? `since ${day(item.started_at)}` : null].filter(Boolean).join(' · ')}</p>
              <div className="mt-2">
                {item.progress.total ? <Meter done={item.progress.done} total={item.progress.total} label={`${item.progress.done} of ${item.progress.total} ${item.progress.unit}`} /> : <p className="text-[11.5px] text-[#7B8CA3]">{item.progress.done} {item.progress.unit} done</p>}
              </div>
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}

function DetailsCard({ props, button }: { props: Patient360Props; button: (key: string) => RoleButton | null }) {
  const { profile, patient, context } = props;
  const edit = button('edit');
  const missing = <span className="font-medium text-[#B45309]">Not recorded</span>;
  const rows: [string, ReactNode][] = [
    ['Mobile', patient.phone ?? (patient.phone_last_digits ? `•••• ${patient.phone_last_digits}` : missing)],
    ['Email', patient.email ?? (profile.contact_visible ? missing : 'Not shown for your role')],
    ['Address', profile.address ?? (profile.contact_visible ? missing : 'Not shown for your role')],
    ['Date of birth', patient.date_of_birth ? day(patient.date_of_birth) : missing],
    ['Emergency contact', profile.emergency_contact ? [profile.emergency_contact.name, profile.emergency_contact.phone ?? (profile.emergency_contact.phone_last_digits ? `•••• ${profile.emergency_contact.phone_last_digits}` : null)].filter(Boolean).join(' · ') : missing],
    ['Prefers', profile.preferred_channel ? humanize(profile.preferred_channel) : missing],
  ];

  return (
    <Section title="Patient details" icon={ContactRound} tint="teal" className="h-full" aside={edit ? <Act button={edit} className={BTN_SM} /> : undefined}>
      {context.alerts.length > 0 && (
        <p className="mb-3 flex flex-wrap items-center gap-1.5 rounded-2xl bg-[#FFF0F2] px-3 py-2 text-[12.5px] font-bold text-[#AE1E3A]">
          <ShieldAlert className="h-4 w-4" aria-hidden="true" /> {context.alerts.map((alert) => alert.text).join(', ')}
        </p>
      )}
      <dl className="grid gap-x-4 gap-y-2.5 sm:grid-cols-2">
        {rows.map(([label, value]) => (
          <div key={label} className="min-w-0">
            <dt className="text-[10.5px] font-semibold uppercase tracking-wide text-[#7B8CA3]">{label}</dt>
            <dd className={cn('text-[13px] font-semibold [overflow-wrap:anywhere]', NAVY)}>{value}</dd>
          </div>
        ))}
      </dl>
    </Section>
  );
}

export function RoleOverview({ props, go, onShare, onAssign }: { props: Patient360Props; go: Go; onShare: (tab: PrintSendTab) => void; onAssign: () => void }) {
  const { overview, endpoints, patient, state } = props;
  const { button } = useRoleButtons(props, go, onAssign);
  const opens = (section: string) => (props.role_tabs ?? []).some((tab) => tab.sections.includes(section));
  const consents = useEndpoint<ConsentsPayload>(opens('consents') ? endpoints.consents : null);
  const dental = useEndpoint<DeskDental>(opens('dental') ? endpoints.dental : null);
  const finance = overview?.summary.finance ?? null;
  const followUp = overview?.next.follow_up ?? null;
  const care = overview?.current.active_care ?? [];
  const lab = (dental.data?.view === 'operational' ? (dental.data.lab ?? []) : []).filter((order) => !['fitted', 'completed', 'cancelled'].includes(order.status));

  const todos: Todo[] = [];
  const bill = button('checkout');
  const edit = button('edit');
  const book = button('book');
  if (bill?.href) {
    todos.push({ icon: Receipt, tint: 'amber', title: 'Make the bill', meta: 'A signed consultation is not billed yet', href: bill.href });
  }
  if (finance && finance.outstanding > 0) {
    todos.push({ icon: Wallet, tint: 'rose', title: `Collect ${money(finance.outstanding)}`, meta: 'Balance due', run: () => go('billing') });
  }
  if (followUp?.overdue) {
    todos.push({ icon: BellRing, tint: 'rose', title: 'Call for the follow-up', meta: `Overdue since ${day(followUp.due_on)}`, run: () => go('visits') });
  }
  if (care.length > 0 && !state.next_appointment && book) {
    todos.push({ icon: CalendarClock, tint: 'cyan', title: 'Book the next sitting', meta: 'Treatment is under way with nothing booked', run: book.run });
  }
  if (lab.length > 0) {
    todos.push({ icon: FlaskConical, tint: 'violet', title: `Lab work: ${lab[0].restoration ?? 'case'}`, meta: [lab[0].status_label, lab[0].laboratory, lab[0].due ? `due ${day(lab[0].due)}` : null].filter(Boolean).join(' · '), run: () => go('treatment') });
  }
  if ((overview?.next.investigations.length ?? 0) > 0) {
    todos.push({ icon: FlaskConical, tint: 'violet', title: `Report awaited: ${overview!.next.investigations[0].name}`, meta: humanize(overview!.next.investigations[0].status), run: () => go('papers') });
  }
  if (consents.data && consents.data.data.length === 0) {
    todos.push({ icon: FileSignature, tint: 'violet', title: 'Take consent', meta: 'No consent recorded', run: () => go('papers') });
  }
  if (edit?.href && props.profile.contact_visible && (!props.profile.address || !patient.date_of_birth || !props.profile.emergency_contact)) {
    todos.push({ icon: UserRoundCog, tint: 'blue', title: 'Complete patient details', meta: [!patient.date_of_birth ? 'date of birth' : null, !props.profile.address ? 'address' : null, !props.profile.emergency_contact ? 'emergency contact' : null].filter(Boolean).join(', ') + ' missing', href: edit.href });
  }

  const calendar = props.lens.fields.appointments;
  const cards = 1 + (calendar ? 1 : 0) + (finance ? 1 : 0);

  return (
    <div className="space-y-4">
      <div className={cn('grid gap-4', cards > 1 && 'md:grid-cols-2', cards === 3 && 'xl:grid-cols-3')}>
        {calendar && <TodayCard props={props} button={button} />}
        <TodoCard todos={todos} ready={Boolean(overview)} />
        {finance && <MoneyCard props={props} button={button} go={go} />}
      </div>

      <ShareStrip clinical={props.context.clinical} prescriptions={props.lens.fields.prescription_print} onShare={onShare} />

      <div className="grid gap-4 xl:grid-cols-12">
        <div className="min-w-0 xl:col-span-7"><CareCard props={props} go={go} /></div>
        <div className="min-w-0 xl:col-span-5"><DetailsCard props={props} button={button} /></div>
      </div>

      {props.context.clinical && <MedicalProfile record={medicalRecordOf(props)} editor={patient.status === 'merged' ? null : props.medical_editor} showAllergies={false} />}

      <Journey props={props} go={() => go('activity')} />

      {overview?.before_after && <BeforeAfterCard photos={overview.before_after} onOpenDocs={() => go('papers')} />}
      {overview?.packages && <PackageCard packages={overview.packages} />}
      {overview?.advance && <AdvanceCard advance={overview.advance} />}
      {overview?.family && <FamilyCard family={overview.family} />}
    </div>
  );
}
