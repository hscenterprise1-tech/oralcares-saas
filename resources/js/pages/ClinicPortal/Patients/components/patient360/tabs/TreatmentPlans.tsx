import { useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { ChevronDown, FileText, FolderHeart } from 'lucide-react';
import { AcceptPlanDialog, ReferPlanDialog } from '@/clinic/ui/PlanDialogs';
import { BTN_SM, Chip, EmptyBlock, ErrorBlock, FOCUS, PatientDialog, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { day, humanize, money } from '@/clinic/patients/records';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import type { DentalPayload, DentalPlan, PlanItem } from './dentalTypes';

/*
 * Treatment plans with their procedures, sittings and the moves the server
 * offers. Plans are written inside a consultation; nothing here creates one.
 */

const CLOSED = ['completed', 'declined', 'cancelled', 'referred'];
const UNDER_WAY = ['started', 'resumed', 'paused'];

const PLAN_TONE: Record<string, Tone> = { proposed: 'slate', presented: 'teal', referred: 'amber', accepted: 'blue', active: 'violet', paused: 'amber', completed: 'green', declined: 'slate', cancelled: 'slate' };
const PLAN_LABEL: Record<string, string> = { presented: 'Presented to patient', active: 'In progress', paused: 'On hold' };
const ITEM_STATUS: Record<string, [Tone, string]> = {
  proposed: ['slate', 'Proposed'],
  planned: ['slate', 'Planned'],
  started: ['blue', 'In progress'],
  resumed: ['blue', 'In progress'],
  paused: ['amber', 'On hold'],
  completed: ['green', 'Completed'],
  aborted: ['slate', 'Stopped'],
};
const PRIORITY_TONE: Record<string, Tone> = { urgent: 'rose', high: 'amber', routine: 'slate', elective: 'slate' };

/** The status a doctor reads: an accepted plan with a visit booked is scheduled. */
const planLabel = (plan: DentalPlan): string => (plan.status === 'accepted' && plan.scheduled_for ? 'Scheduled' : (PLAN_LABEL[plan.status] ?? humanize(plan.status)));

/** Where the patient's approval stands, apart from any treatment having begun. */
function approvalLine(plan: DentalPlan): string {
  if (plan.status === 'referred') {
    return `Referred to ${plan.referred_to ?? 'another clinician'}${plan.status_reason ? ` · ${plan.status_reason}` : ''}`;
  }
  if (!plan.accepted_at) {
    return plan.presented_at ? `Shown to the patient ${day(plan.presented_at)}, waiting for their answer.` : plan.status === 'proposed' ? 'Proposed, not yet shown to the patient.' : '';
  }
  const consent = plan.consent;
  const how =
    !consent || consent.method === 'chairside' || !consent.method
      ? 'accepted in the visit, no consent form'
      : `consent recorded (${consent.method})${consent.by ? `, agreed by ${consent.by}` : ''}${consent.withdrawn ? ' · consent withdrawn' : ''}`;

  return [`Accepted ${day(plan.accepted_at)}, ${how}`, plan.scheduled_for ? `next visit ${day(plan.scheduled_for)}` : null].filter(Boolean).join(' · ');
}

export function ProgressBar({ done, total, label }: { done: number; total: number; label: string }) {
  return (
    <span className="block h-2 overflow-hidden rounded-full bg-[#EEF4F3]" role="progressbar" aria-label={label} aria-valuenow={done} aria-valuemin={0} aria-valuemax={total}>
      <span className="block h-full rounded-full bg-gradient-to-r from-[#0F766E] to-[#22C55E]" style={{ width: `${total ? Math.min(100, Math.round((done / total) * 100)) : 0}%` }} />
    </span>
  );
}

/** Each sitting as the record keeps it, and the doctor's sign-off once complete. */
function Sittings({ item }: { item: PlanItem }) {
  const log = item.sitting_log ?? [];
  const completion = item.completion ?? null;

  return (
    <>
      {log.length === 0 && !completion && <p className="text-[12.5px] text-[#6E6E73]">No sitting recorded yet.</p>}
      {log.length > 0 && (
        <ol className="space-y-2 border-l-2 border-[#D1E7E3] pl-4">
          {log.map((sitting) => (
            <li key={sitting.number} className="relative text-[12.5px] text-[#475569]">
              <span aria-hidden="true" className="absolute -left-[22px] top-1 h-2.5 w-2.5 rounded-full bg-[#0F766E] ring-4 ring-[#FAFDFC]" />
              <p className="text-[13px] font-bold text-[#1D1D1F]">
                Sitting {sitting.number} · {sitting.stage}
                <span className="font-medium text-[#6E6E73]">{[sitting.at ? day(sitting.at) : null, sitting.doctor].filter(Boolean).map((part) => ` · ${part}`)}</span>
              </p>
              {sitting.note && <p>Done: {sitting.note}</p>}
              {sitting.materials && <p>Materials: {sitting.materials}</p>}
              {sitting.next_plan && <p>Left for next: {sitting.next_plan}</p>}
              {sitting.next_instructions && <p>Patient told: {sitting.next_instructions}</p>}
              {sitting.next_visit_on && <p>Due back {day(sitting.next_visit_on)}</p>}
              {(sitting.chart ?? []).length > 0 && <p>Tooth chart: {(sitting.chart ?? []).map((entry) => `${entry.label}${entry.surfaces.length ? ` on ${entry.surfaces.join('')}` : ''}`).join(', ')}</p>}
              {(sitting.prescriptions ?? []).length > 0 && (
                <p>
                  Prescription:{' '}
                  {(sitting.prescriptions ?? []).map((rx, index) => (
                    <span key={rx.print_url}>
                      {index > 0 ? ', ' : ''}
                      <a href={rx.print_url} target="_blank" rel="noopener" className="font-bold text-[#0F766E] hover:underline">
                        {rx.number ?? 'Print'}
                      </a>
                    </span>
                  ))}
                </p>
              )}
              {(sitting.images ?? []).length > 0 && (
                <p>
                  Images:{' '}
                  {(sitting.images ?? []).map((image, index) => (
                    <span key={image.id}>
                      {index > 0 ? ', ' : ''}
                      {image.url ? (
                        <a href={image.url} target="_blank" rel="noopener" className="font-bold text-[#0F766E] hover:underline">
                          {image.label}
                        </a>
                      ) : (
                        image.label
                      )}
                      {image.taken_on ? ` (${day(image.taken_on)})` : ''}
                    </span>
                  ))}
                </p>
              )}
            </li>
          ))}
        </ol>
      )}
      {completion && (
        <div className="rounded-2xl bg-[#ECFDF5] px-3.5 py-2.5 text-[12.5px]">
          <p className="font-bold text-[#047857]">
            Completed {completion.at ? day(completion.at) : ''}
            {completion.doctor ? ` · signed off by ${completion.doctor}` : ''}
            {completion.outcome_label ? ` · ${completion.outcome_label}` : ''}
          </p>
          {completion.final_notes && <p>Final notes: {completion.final_notes}</p>}
          {completion.post_instructions && <p>After: {completion.post_instructions}</p>}
          {completion.follow_up_on && <p>Follow-up {day(completion.follow_up_on)}</p>}
        </div>
      )}
    </>
  );
}

function ItemRow({ item, open, onToggle, onComplete }: { item: PlanItem; open: boolean; onToggle: () => void; onComplete: () => void }) {
  const [tone, label] = ITEM_STATUS[item.status] ?? ['slate' as Tone, humanize(item.status)];
  const log = item.sitting_log ?? [];
  const total = Math.max(item.sittings ?? 1, log.length, 1);
  const done = item.status === 'completed' ? total : log.length;
  const next = item.ready_to_complete ? 'Sign off the treatment' : (log[log.length - 1]?.next_plan ?? (item.status === 'completed' && item.completed_at ? `Done ${day(item.completed_at)}` : null));
  const facts = [
    item.diagnosis ? `for ${item.diagnosis}` : null,
    item.duration ? `about ${item.duration}` : null,
    item.sittings && item.sittings > 1 ? `${item.sittings} sittings` : null,
    item.started_at && item.status !== 'completed' ? `started ${day(item.started_at)}` : null,
  ].filter(Boolean);

  return (
    <li className={cn('overflow-hidden rounded-[18px] border', open ? 'border-[#99D5CC]' : 'border-[#E6EFED]')}>
      <button type="button" aria-expanded={open} onClick={onToggle} className={cn('grid w-full grid-cols-[auto_minmax(0,1fr)_20px] items-center gap-x-3 gap-y-2 px-3 py-3 text-left hover:bg-[#FAFDFC] md:grid-cols-[auto_minmax(0,1.6fr)_minmax(0,1fr)_auto_20px]', FOCUS)}>
        <span className="grid h-11 w-11 place-items-center rounded-2xl bg-[#F0FDFA] text-[13px] font-bold tabular-nums text-[#0F766E]">{item.tooth ?? '—'}</span>
        <span className="min-w-0">
          <span className="block break-words text-[14px] font-bold">{item.description}</span>
          <span className="block break-words text-[12.5px] text-[#6E6E73]">{[item.surfaces.length ? `Surfaces ${item.surfaces.join('')}` : null, item.price !== null ? money(item.price) : null, next].filter(Boolean).join(' · ')}</span>
        </span>
        <span className="col-span-3 min-w-0 md:col-span-1">
          <ProgressBar done={done} total={total} label="Sittings done" />
          <span className="text-[12px] font-semibold text-[#6E6E73]">
            {done} of {total} {total === 1 ? 'sitting' : 'sittings'}
          </span>
        </span>
        <span className="col-span-3 flex flex-wrap gap-1 md:col-span-1">
          <Chip tone={item.ready_to_complete ? 'amber' : tone}>{item.ready_to_complete ? 'Ready to sign off' : label}</Chip>
          {item.priority && <Chip tone={PRIORITY_TONE[item.priority] ?? 'slate'}>{humanize(item.priority)}</Chip>}
        </span>
        <ChevronDown className={cn('col-start-3 row-start-1 h-4 w-4 text-[#94A3B8] md:col-start-5', open && 'rotate-180')} aria-hidden="true" />
      </button>
      {open && (
        <div className="space-y-3 border-t border-[#EEF4F3] bg-[#FAFDFC] px-4 py-3">
          {(facts.length > 0 || item.remarks) && (
            <p className="text-[12.5px] text-[#475569]">
              {facts.join(' · ')}
              {item.remarks && <span className="block italic">{item.remarks}</span>}
            </p>
          )}
          <Sittings item={item} />
          {item.complete_url && item.status !== 'completed' && (
            <PButton variant="small" onClick={onComplete}>
              Mark done
            </PButton>
          )}
        </div>
      )}
    </li>
  );
}

export function TreatmentPlans({ data, onChanged, newPlan }: { data: DentalPayload; onChanged: () => void; newPlan?: ReactNode }) {
  const [openItem, setOpenItem] = useState<number | null | undefined>(undefined);
  const [reasonFor, setReasonFor] = useState<{ url: string; label: string } | null>(null);
  const [completing, setCompleting] = useState<PlanItem | null>(null);
  const [accepting, setAccepting] = useState<{ url: string; title: string; canConsent: boolean } | null>(null);
  const [referring, setReferring] = useState<string | null>(null);
  const [problem, setProblem] = useState<string | null>(null);

  /** Every move on a plan is the server's own; the record is read again once it answers. */
  const act = (url: string, body: Record<string, unknown> = {}) =>
    router.post(url, body as never, {
      preserveScroll: true,
      preserveState: true,
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'Not done.'),
      onSuccess: () => {
        setProblem(null);
        setReasonFor(null);
        setCompleting(null);
        setAccepting(null);
        setReferring(null);
        onChanged();
      },
    });

  const plans = [...(data.plans ?? [])].sort((a, b) => Number(CLOSED.includes(a.status)) - Number(CLOSED.includes(b.status)));
  const firstOpen = plans.flatMap((plan) => plan.items).find((item) => UNDER_WAY.includes(item.status))?.id ?? null;
  const expanded = openItem === undefined ? firstOpen : openItem;

  return (
    <div className="space-y-4">
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      {plans.length === 0 ? (
        <SectionCard title="Treatment plans" icon={FolderHeart} tone="violet">
          <EmptyBlock icon={FolderHeart} tone="violet" title="No treatment plan yet" action={newPlan}>
            Plans are built from the procedures added in a consultation.
          </EmptyBlock>
        </SectionCard>
      ) : (
        <>
          {newPlan && <div className="flex justify-end">{newPlan}</div>}
          {plans.map((plan) => (
            <SectionCard
              key={plan.id}
              title={plan.title}
              icon={FolderHeart}
              tone={CLOSED.includes(plan.status) ? 'slate' : 'violet'}
              caption={[plan.author, day(plan.created_at), plan.estimate ? `Estimate ${money(plan.estimate.total)}` : null].filter(Boolean).join(' · ')}
              actions={<Chip tone={PLAN_TONE[plan.status] ?? 'slate'}>{planLabel(plan)}</Chip>}
            >
              <div className="grid items-center gap-3 md:grid-cols-[minmax(0,1fr)_auto]">
                <div>
                  <ProgressBar done={plan.done} total={plan.total} label="Procedures done" />
                  <p className="mt-1 text-[12.5px] text-[#475569]">
                    <b>
                      {plan.done} of {plan.total} done
                    </b>
                    {approvalLine(plan) ? ` · ${approvalLine(plan)}` : ''}
                  </p>
                </div>
                <div className="flex flex-wrap gap-1.5 md:justify-end">
                  {plan.actions?.estimate_url && (
                    <a href={plan.actions.estimate_url} target="_blank" rel="noreferrer" className={BTN_SM}>
                      <FileText className="h-3.5 w-3.5" aria-hidden="true" /> Estimate
                    </a>
                  )}
                  {plan.actions?.present_url && (
                    <PButton variant="small" onClick={() => act(plan.actions!.present_url!)}>
                      Show to patient
                    </PButton>
                  )}
                  {plan.actions?.accept_url && (
                    <PButton variant="small" onClick={() => setAccepting({ url: plan.actions!.accept_url!, title: plan.title, canConsent: plan.actions?.can_record_consent === true })}>
                      Patient accepts
                    </PButton>
                  )}
                  {plan.actions?.resume_url && (
                    <PButton variant="small" onClick={() => act(plan.actions!.resume_url!)}>
                      Resume
                    </PButton>
                  )}
                  {plan.actions?.pause_url && (
                    <PButton variant="small" onClick={() => setReasonFor({ url: plan.actions!.pause_url!, label: 'Pause plan' })}>
                      Put on hold
                    </PButton>
                  )}
                  {plan.actions?.decline_url && (
                    <PButton variant="small" onClick={() => setReasonFor({ url: plan.actions!.decline_url!, label: 'Decline plan' })}>
                      Decline
                    </PButton>
                  )}
                  {plan.actions?.refer_url && (
                    <PButton variant="small" onClick={() => setReferring(plan.actions!.refer_url!)}>
                      Refer
                    </PButton>
                  )}
                  {plan.actions?.cancel_url && (
                    <PButton variant="small" onClick={() => setReasonFor({ url: plan.actions!.cancel_url!, label: 'Cancel plan' })}>
                      Cancel plan
                    </PButton>
                  )}
                </div>
              </div>
              <ul className="mt-3 space-y-2">
                {plan.items.map((item) => (
                  <ItemRow key={item.id} item={item} open={expanded === item.id} onToggle={() => setOpenItem(expanded === item.id ? null : item.id)} onComplete={() => setCompleting(item)} />
                ))}
              </ul>
            </SectionCard>
          ))}
          <p className="text-[12px] text-[#6E6E73]">Finishing the last sitting does not close a procedure; the doctor signs it off separately.</p>
        </>
      )}

      {reasonFor && <ReasonDialog title={reasonFor.label} onClose={() => setReasonFor(null)} onConfirm={(reason) => act(reasonFor.url, { reason })} />}
      {accepting && <AcceptPlanDialog title={accepting.title} canRecordConsent={accepting.canConsent} onClose={() => setAccepting(null)} onConfirm={(body) => act(accepting.url, body)} />}
      {referring && <ReferPlanDialog onClose={() => setReferring(null)} onConfirm={(body) => act(referring, body)} />}
      {completing?.complete_url && data.conditions && <CompleteDialog item={completing} conditions={data.conditions} onClose={() => setCompleting(null)} onConfirm={(body) => act(completing.complete_url!, body)} />}
    </div>
  );
}

function ReasonDialog({ title, onClose, onConfirm }: { title: string; onClose: () => void; onConfirm: (reason: string) => void }) {
  const [reason, setReason] = useState('');

  return (
    <PatientDialog
      title={title}
      description="The reason is kept with the plan."
      icon={FolderHeart}
      tone="amber"
      size="sm"
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose}>
            Back
          </PButton>
          <PButton variant="primary" disabled={reason.trim().length < 3} onClick={() => onConfirm(reason.trim())}>
            Confirm
          </PButton>
        </>
      }
    >
      <Field label="Reason" htmlFor="plan-reason" required>
        <Input id="plan-reason" value={reason} maxLength={500} onChange={(event) => setReason(event.target.value)} />
      </Field>
    </PatientDialog>
  );
}

/** Record a planned item as done in the open consultation, with the tooth's resulting condition (required for surface work). */
function CompleteDialog({ item, conditions, onClose, onConfirm }: { item: PlanItem; conditions: Record<string, { label: string; surface: boolean }>; onClose: () => void; onConfirm: (data: Record<string, unknown>) => void }) {
  const choices = Object.entries(conditions).filter(([, condition]) => item.surfaces.length === 0 || condition.surface);
  const [condition, setCondition] = useState(item.surfaces.length > 0 ? (choices.find(([key]) => key === 'filled')?.[0] ?? '') : '');
  const [note, setNote] = useState('');

  return (
    <PatientDialog
      title={`Mark done: ${item.description}`}
      description={item.tooth ? `Tooth ${item.tooth}${item.surfaces.length ? ` (${item.surfaces.join('')})` : ''}, in the open consultation.` : 'In the open consultation.'}
      icon={FolderHeart}
      tone="green"
      size="sm"
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose}>
            Back
          </PButton>
          <PButton variant="primary" disabled={item.surfaces.length > 0 && condition === ''} onClick={() => onConfirm({ resulting_condition: condition || null, note: note.trim() || null })}>
            Mark done
          </PButton>
        </>
      }
    >
      <Field label="Tooth afterwards" htmlFor="complete-condition" hint={item.surfaces.length ? 'Required for work on surfaces.' : 'Leave empty to keep the chart as it is.'}>
        <Select id="complete-condition" value={condition} onChange={(event) => setCondition(event.target.value)} placeholder={item.surfaces.length ? 'Choose' : 'No change'} options={choices.map(([value, entry]) => ({ value, label: entry.label }))} />
      </Field>
      <Field label="Note" htmlFor="complete-note">
        <Input id="complete-note" value={note} maxLength={500} onChange={(event) => setNote(event.target.value)} />
      </Field>
    </PatientDialog>
  );
}
