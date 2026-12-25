import { Link } from '@inertiajs/react';
import { BellRing, CalendarClock, Check, ChevronRight, ClipboardList, ContactRound, FileSignature, FlaskConical, HeartPulse, History, ListChecks, Receipt, UserRoundCog, Wallet, type LucideIcon } from 'lucide-react';
import { BTN, BTN_PRIMARY, BTN_SM, Chip, EmptyBlock, Facts, FOCUS, SectionCard, SkeletonRows, Tile, type Tone } from '@/clinic/patients/kit';
import { cn } from '@/lib/utils';
import { shortDate } from '../../format';
import type { ConsentsPayload } from '../tabs/documentTypes';
import type { Patient360Props } from '../types';
import { AdvanceCard } from '../v2/AdvanceCard';
import { BeforeAfterCard } from '../v2/BeforeAfterCard';
import { PackageCard } from '../v2/PackageCard';
import { useEndpoint } from '../v2/store';
import { humanize, Meter } from '../v2/ui';
import type { RecordButton } from './actions';
import { MergedRecords } from './MergedRecords';
import type { TabKey } from './tabs';

/*
 * The first screen: what is waiting for this patient, money, treatment under
 * way, their details and what happened last. Each card is drawn only from
 * what the server sent this member.
 */

type Todo = { icon: LucideIcon; tone: Tone; title: string; meta: string; run?: () => void; href?: string };

const rupees = (value: number) => `₹${value.toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;

export function RecordOverview({ props, go, has, button }: { props: Patient360Props; go: (tab: TabKey) => void; has: (tab: TabKey) => boolean; button: (key: string) => RecordButton | null }) {
  const { overview, endpoints, patient, state, profile, lens, context } = props;
  const opens = (section: string) => props.sections.some((item) => item.built && item.key === section);
  const consents = useEndpoint<ConsentsPayload>(opens('consents') ? endpoints.consents : null);

  if (!overview) {
    return <SkeletonRows rows={5} />;
  }

  const finance = overview.summary.finance;
  const followUp = overview.next.follow_up;
  const care = overview.current.active_care;
  const bill = button('checkout');
  const edit = button('edit');
  const book = button('book');
  const collect = finance && finance.outstanding > 0 ? button('collect_payment') : null;

  const todos: Todo[] = [];
  if (bill?.href) {
    todos.push({ icon: Receipt, tone: 'amber', title: 'Make the bill', meta: 'A signed consultation is not billed yet', href: bill.href });
  }
  if (finance && finance.outstanding > 0 && has('billing')) {
    todos.push({ icon: Wallet, tone: 'rose', title: `Collect ${rupees(finance.outstanding)}`, meta: 'Balance due', run: () => go('billing') });
  }
  if (followUp?.overdue && has('followups')) {
    todos.push({ icon: BellRing, tone: 'rose', title: 'Call for the follow-up', meta: `Overdue since ${shortDate(followUp.due_on)}`, run: () => go('followups') });
  }
  if (care.length > 0 && !state.next_appointment && book) {
    todos.push({ icon: CalendarClock, tone: 'blue', title: 'Book the next sitting', meta: 'Treatment is under way with nothing booked', run: book.run });
  }
  if (overview.next.investigations.length > 0 && has('documents')) {
    todos.push({ icon: FlaskConical, tone: 'violet', title: `Report awaited: ${overview.next.investigations[0].name}`, meta: humanize(overview.next.investigations[0].status), run: () => go('documents') });
  }
  if (consents.data && consents.data.data.length === 0 && has('documents')) {
    todos.push({ icon: FileSignature, tone: 'violet', title: 'Take consent', meta: 'No consent recorded', run: () => go('documents') });
  }
  if (edit?.href && profile.contact_visible && (!profile.address || !patient.date_of_birth || !profile.emergency_contact)) {
    todos.push({
      icon: UserRoundCog,
      tone: 'blue',
      title: 'Complete patient details',
      meta: `${[!patient.date_of_birth ? 'date of birth' : null, !profile.address ? 'address' : null, !profile.emergency_contact ? 'emergency contact' : null].filter(Boolean).join(', ')} missing`,
      href: edit.href,
    });
  }

  const conditions = [...context.conditions.reported, ...context.conditions.diagnosed.map((row) => row.description)];
  const medicines = [...context.medications.reported, ...context.medications.prescribed.map((row) => row.name)];
  const recent = overview.recent;
  const happened = [
    recent.consultation && { key: 'consultation', title: `Consultation ${recent.consultation.number ?? ''}`.trim(), meta: [shortDate(recent.consultation.date), recent.consultation.practitioner, recent.consultation.diagnosis ?? recent.consultation.complaint].filter(Boolean).join(' · '), url: recent.consultation.url },
    recent.prescription && { key: 'prescription', title: 'Prescription', meta: [shortDate(recent.prescription.date), recent.prescription.medicines.slice(0, 3).join(', ')].filter(Boolean).join(' · '), url: recent.prescription.print_url },
    recent.investigation && { key: 'investigation', title: recent.investigation.name, meta: [shortDate(recent.investigation.date), humanize(recent.investigation.status), recent.investigation.summary].filter(Boolean).join(' · '), url: recent.investigation.url },
    recent.procedure && { key: 'procedure', title: recent.procedure.name, meta: [shortDate(recent.procedure.date), recent.procedure.tooth ? `tooth ${recent.procedure.tooth}` : null].filter(Boolean).join(' · '), url: null },
  ].filter(Boolean) as { key: string; title: string; meta: string; url: string | null }[];

  const masked = (digits: string | null) => (digits ? `•••• ${digits}` : 'Not recorded');
  const hidden = 'Not shown for your role';

  return (
    <div className="space-y-4">
      <div className={cn('grid gap-4', finance && 'lg:grid-cols-2')}>
        <SectionCard title="To do for this patient" icon={ListChecks} tone="amber" count={todos.length || null}>
          {todos.length === 0 ? (
            <p className="flex items-center gap-2 rounded-2xl bg-[#ECFDF5] px-3.5 py-3 text-[13.5px] font-bold text-[#047857]">
              <Check className="h-4 w-4" aria-hidden="true" /> Nothing is waiting.
            </p>
          ) : (
            <ul className="space-y-2">
              {todos.slice(0, 6).map((todo) => {
                const body = (
                  <>
                    <Tile icon={todo.icon} tone={todo.tone} size="sm" />
                    <span className="min-w-0 flex-1">
                      <span className="block text-[13.5px] font-bold leading-[18px]">{todo.title}</span>
                      <span className="block text-[12px] text-[#6E6E73]">{todo.meta}</span>
                    </span>
                    <ChevronRight className="h-4 w-4 shrink-0 text-[#94A3B8]" aria-hidden="true" />
                  </>
                );
                const look = cn('flex w-full items-center gap-3 rounded-2xl border border-[#EEF4F3] px-2.5 py-2 text-left hover:border-[#99E6DA] hover:bg-[#F6FDFB]', FOCUS);

                return (
                  <li key={todo.title}>
                    {todo.href ? (
                      <Link href={todo.href} className={look}>
                        {body}
                      </Link>
                    ) : (
                      <button type="button" onClick={todo.run} className={look}>
                        {body}
                      </button>
                    )}
                  </li>
                );
              })}
            </ul>
          )}
        </SectionCard>

        {finance && (
          <SectionCard title="Money" icon={Wallet} tone={finance.outstanding > 0 ? 'rose' : 'green'} caption={finance.bills === 0 ? 'No bill raised yet' : finance.outstanding > 0 ? 'Still to be paid' : 'Everything is paid'}>
            <p className={cn('text-[34px] font-bold leading-10 tracking-[-0.03em] tabular-nums', finance.outstanding > 0 && 'text-[#BE123C]')}>{rupees(finance.outstanding)}</p>
            <Facts className="mt-3" items={[['Billed', rupees(finance.billed)], ['Paid', rupees(finance.paid)], ['Refunded', finance.refunded ? rupees(finance.refunded) : null], ['Advance', overview.advance ? rupees(overview.advance.balance) : null]]} />
            <div className="mt-3 flex flex-wrap gap-2">
              {collect?.href && (
                <Link href={collect.href} className={BTN_PRIMARY}>
                  Collect payment
                </Link>
              )}
              {bill?.href && (
                <Link href={bill.href} className={BTN}>
                  Bill consultation
                </Link>
              )}
              {has('billing') && (
                <button type="button" onClick={() => go('billing')} className={BTN}>
                  All bills
                </button>
              )}
            </div>
          </SectionCard>
        )}
      </div>

      <SectionCard
        title="Treatment under way"
        icon={HeartPulse}
        tone="violet"
        count={care.length || null}
        actions={
          has('treatment') ? (
            <button type="button" className={BTN_SM} onClick={() => go('treatment')}>
              All treatment
            </button>
          ) : undefined
        }
      >
        {care.length === 0 ? (
          <p className="text-[13.5px] text-[#6E6E73]">No treatment under way.</p>
        ) : (
          <ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            {care.slice(0, 6).map((item) => (
              <li key={item.id} className="rounded-[18px] border border-[#E6EFED] p-3.5">
                <p className="break-words text-[14px] font-bold">{item.title}</p>
                <p className="text-[12.5px] text-[#6E6E73]">{[humanize(item.status), item.practitioner?.name, item.started_at ? `since ${shortDate(item.started_at)}` : null].filter(Boolean).join(' · ')}</p>
                <div className="mt-2">
                  {item.progress.total ? (
                    <Meter done={item.progress.done} total={item.progress.total} label={`${item.progress.done} of ${item.progress.total} ${item.progress.unit}`} />
                  ) : (
                    <p className="text-[12px] text-[#6E6E73]">
                      {item.progress.done} {item.progress.unit} done
                    </p>
                  )}
                </div>
              </li>
            ))}
          </ul>
        )}
      </SectionCard>

      <div className={cn('grid gap-4', (context.clinical || happened.length > 0) && 'xl:grid-cols-2')}>
        <SectionCard
          title="Patient details"
          icon={ContactRound}
          tone="blue"
          actions={
            edit?.href ? (
              <Link href={edit.href} className={BTN_SM}>
                Edit
              </Link>
            ) : undefined
          }
        >
          <Facts
            className="md:grid-cols-2"
            items={[
              ['Mobile', patient.phone ?? masked(patient.phone_last_digits)],
              ['Email', patient.email ?? (profile.contact_visible ? 'Not recorded' : hidden)],
              ['Date of birth', patient.date_of_birth ? shortDate(patient.date_of_birth) : 'Not recorded'],
              ['Address', profile.address ?? (profile.contact_visible ? 'Not recorded' : hidden)],
              ['Emergency contact', profile.emergency_contact ? [profile.emergency_contact.name, profile.emergency_contact.phone ?? masked(profile.emergency_contact.phone_last_digits)].filter(Boolean).join(' · ') : 'Not recorded'],
              // An old record may still say SMS. It is kept as recorded; nothing is sent that way.
              ['Prefers', profile.preferred_channel === 'sms' ? 'SMS (not used)' : profile.preferred_channel ? humanize(profile.preferred_channel) : 'Not recorded'],
            ]}
          />
        </SectionCard>

        {context.clinical && (
          <SectionCard
            title="Medical summary"
            icon={ClipboardList}
            tone="rose"
            actions={
              has('clinical') ? (
                <button type="button" className={BTN_SM} onClick={() => go('clinical')}>
                  Full record
                </button>
              ) : undefined
            }
          >
            {(
              [
                ['Conditions', conditions, 'rose'],
                ['Medicines', medicines, 'violet'],
              ] as const
            ).map(([label, list, tone]) => (
              <div key={label} className="mb-3 last:mb-0">
                <p className="mb-1.5 text-[12px] font-bold uppercase tracking-wide text-[#475569]">{label}</p>
                {list.length === 0 ? (
                  <p className="text-[13px] text-[#6E6E73]">None recorded.</p>
                ) : (
                  <div className="flex flex-wrap gap-1.5">
                    {[...new Set(list)].slice(0, 12).map((entry) => (
                      <Chip key={entry} tone={tone}>
                        {entry}
                      </Chip>
                    ))}
                  </div>
                )}
              </div>
            ))}
          </SectionCard>
        )}

        {happened.length > 0 && (
          <SectionCard
            title="Latest from the record"
            icon={History}
            tone="teal"
            actions={
              has('activity') ? (
                <button type="button" className={BTN_SM} onClick={() => go('activity')}>
                  All activity
                </button>
              ) : undefined
            }
          >
            <ul className="space-y-2">
              {happened.map((item) => (
                <li key={item.key} className="rounded-2xl border border-[#EEF4F3] px-3.5 py-2.5">
                  {item.url ? (
                    <a href={item.url} className={cn('block rounded', FOCUS)}>
                      <span className="block text-[13.5px] font-bold text-[#0F766E]">{item.title}</span>
                      <span className="block text-[12.5px] text-[#6E6E73]">{item.meta}</span>
                    </a>
                  ) : (
                    <>
                      <span className="block text-[13.5px] font-bold">{item.title}</span>
                      <span className="block text-[12.5px] text-[#6E6E73]">{item.meta}</span>
                    </>
                  )}
                </li>
              ))}
            </ul>
          </SectionCard>
        )}
      </div>

      {lens.fields.appointments && !state.next_appointment && care.length === 0 && todos.length === 0 && patient.last_visit_on === null && (
        <EmptyBlock icon={CalendarClock} tone="teal" title="A new patient" action={book ? <button type="button" className={BTN_PRIMARY} onClick={book.run}>Book the first appointment</button> : undefined}>
          Nothing has been recorded yet.
        </EmptyBlock>
      )}

      {overview.before_after && <BeforeAfterCard photos={overview.before_after} onOpenDocs={() => go('documents')} />}
      {overview.packages && <PackageCard packages={overview.packages} />}
      {endpoints.merges && lens.governance['patient.unmerge'] && endpoints.governance_request && endpoints.governance_direct && (
        <MergedRecords url={endpoints.merges} mode={lens.governance['patient.unmerge']!} endpoints={{ request: endpoints.governance_request, direct: endpoints.governance_direct }} />
      )}
      {!has('billing') && overview.advance && <AdvanceCard advance={overview.advance} />}
    </div>
  );
}
