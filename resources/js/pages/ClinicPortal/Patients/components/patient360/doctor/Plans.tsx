import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Activity, ChevronDown, FlaskConical, FolderHeart, Plus } from 'lucide-react';
import { cn } from '@/lib/utils';
import { AcceptPlanDialog, CompleteDialog, ReasonDialog, ReferPlanDialog, type PlanItem } from '../DentalSection';
import { LabSteps } from '../DentalSpecialtyPanels';
import type { Patient360Props } from '../types';
import { CasesZone } from '../v2/zones/CasesZone';
import { ItemDetails, SittingLog, approvalLine, planLabel } from '../v2/zones/ClinicalZone';
import { BTN_PRIMARY, BTN_SM, FOCUS, day, humanize, money } from '../v2/ui';
import { Chip, Empty, NAVY, Section, SubTabs, Waiting, type Status } from './kit';
import { CLOSED_PLANS, sectionOpen, useDental, type DentalPlan } from './record';
import { StartVisitDialog, type VisitActions } from './visit';

/*
 * Treatment Plans: every plan with its procedures and sittings and the moves
 * the server offers for it, then the laboratory work and the patient's cases.
 * Plans are written inside a consultation; nothing here creates one by itself.
 */

export type PlansPart = 'plans' | 'lab' | 'cases';

const PLAN_STATUS: Record<string, Status> = { proposed: 'planned', presented: 'wait', referred: 'wait', accepted: 'now', active: 'now', paused: 'wait', completed: 'done', declined: 'plain', cancelled: 'plain' };
const ITEM_STATUS: Record<string, [Status, string]> = {
  proposed: ['planned', 'Proposed'],
  planned: ['planned', 'Planned'],
  started: ['now', 'In progress'],
  resumed: ['now', 'In progress'],
  paused: ['wait', 'On hold'],
  completed: ['done', 'Completed'],
  aborted: ['plain', 'Stopped'],
};
/** Where a lab case stands, as five steps a doctor can read at a glance. */
const LAB_STEPS = ['Ordered', 'Sent', 'At lab', 'Received', 'Fitted'];
const LAB_STEP: Record<string, number> = { draft: 0, requested: 1, accepted: 1, in_production: 2, quality_check: 2, ready_for_delivery: 2, delivered: 3, trial: 3, trial_accepted: 3, fitted: 4, completed: 4 };

function Bars({ done, total }: { done: number; total: number }) {
  return (
    <span className="inline-flex items-center gap-2">
      <span className="inline-flex gap-1" aria-hidden="true">
        {Array.from({ length: Math.min(total, 8) }, (_, index) => (
          <span key={index} className={cn('h-2 w-5 rounded-full', index < done ? 'bg-[#22C55E]' : index === done && done > 0 ? 'bg-[#06B6D4]' : 'bg-[#E5EBF3]')} />
        ))}
      </span>
      <span className="text-[11.5px] font-bold text-[#5B6B82]">{done}/{total}<span className="sr-only"> sittings done</span></span>
    </span>
  );
}

function ItemRow({ item, open, onToggle, onComplete }: { item: PlanItem; open: boolean; onToggle: () => void; onComplete: () => void }) {
  const [tone, label] = ITEM_STATUS[item.status] ?? ['plain', humanize(item.status)];
  const log = item.sitting_log ?? [];
  const total = Math.max(item.sittings ?? 1, log.length, 1);
  const done = item.status === 'completed' ? total : log.length;
  const next = item.ready_to_complete ? 'Sign off the treatment' : (log[log.length - 1]?.next_plan ?? (item.status === 'completed' ? (item.completed_at ? `Done ${day(item.completed_at)}` : 'Done') : null));

  return (
    <li className={cn('overflow-hidden rounded-2xl border', open ? 'border-[#BFE3EC]' : 'border-[#E7EEF6]')}>
      <button type="button" aria-expanded={open} onClick={onToggle} className={cn('grid w-full grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 px-3 py-2.5 text-left hover:bg-[#F6FBFD] md:grid-cols-[minmax(0,1.6fr)_auto_auto_minmax(0,1fr)_20px]', FOCUS)}>
        <span className="flex min-w-0 items-center gap-2.5">
          <span className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-[#E6F7FA] font-mono text-[12.5px] font-bold text-[#0E7490]">{item.tooth ?? '—'}</span>
          <span className={cn('min-w-0 text-[13.5px] font-bold leading-[18px] [overflow-wrap:anywhere]', NAVY)}>{item.description}</span>
        </span>
        <span className="justify-self-end md:justify-self-start">
          <Chip status={item.ready_to_complete ? 'wait' : tone}>{item.ready_to_complete ? 'Ready to sign off' : label}</Chip>
        </span>
        <span><Bars done={done} total={total} /></span>
        <span className="text-right text-[12px] text-[#5B6B82] [overflow-wrap:anywhere] md:text-left">{next}</span>
        <ChevronDown className={cn('hidden h-4 w-4 text-[#A8B7C9] md:block', open && 'rotate-180')} aria-hidden="true" />
      </button>
      {open && (
        <div className="border-t border-[#EEF3F8] bg-[#F9FCFE] px-3 py-3 text-[12.5px]">
          <p className="text-[#5B6B82]">
            {[item.tooth ? `Tooth ${item.tooth}` : null, item.surfaces.length ? `surfaces ${item.surfaces.join('')}` : null, item.price !== null ? money(item.price) : null].filter(Boolean).join(' · ') || 'No tooth or surface named.'}
          </p>
          <ItemDetails item={item} />
          <SittingLog item={item} defaultOpen />
          {log.length === 0 && !item.completion && <p className="mt-1 text-[12px] text-[#7B8CA3]">No sitting recorded yet.</p>}
          {item.complete_url && item.status !== 'completed' && (
            <button type="button" className={cn(BTN_SM, 'mt-2')} onClick={onComplete}>Mark done</button>
          )}
        </div>
      )}
    </li>
  );
}

export function Plans({ props, part, setPart, selectedCase, onSelectCase, visit }: { props: Patient360Props; part: string | null; setPart: (part: string) => void; selectedCase: number | null; onSelectCase: (id: number | null) => void; visit: VisitActions }) {
  const dental = useDental(props);
  const data = dental.data;
  const [openItem, setOpenItem] = useState<number | null | undefined>(undefined);
  const [reasonFor, setReasonFor] = useState<{ url: string; label: string } | null>(null);
  const [completing, setCompleting] = useState<PlanItem | null>(null);
  const [accepting, setAccepting] = useState<{ url: string; title: string; canConsent: boolean } | null>(null);
  const [referring, setReferring] = useState<string | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [starting, setStarting] = useState(false);
  const { endpoints } = props;
  const casesOpen = (sectionOpen(props, 'cases') || sectionOpen(props, 'treatment')) && Boolean(endpoints.cases);
  const options: [PlansPart, string][] = [
    ['plans', 'Plans & sittings'],
    ['lab', 'Lab cases'],
    ...(casesOpen ? ([['cases', 'Cases']] as [PlansPart, string][]) : []),
  ];
  const current: PlansPart = options.find(([key]) => key === part)?.[0] ?? (selectedCase && casesOpen ? 'cases' : 'plans');
  const planUrl = props.actions.find((action) => action.key === 'treatment_plan' && action.available)?.url ?? null;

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
        void dental.reload();
      },
    });

  const newPlan = planUrl ? (
    <Link href={planUrl} className={BTN_SM}><Plus className="h-3.5 w-3.5" aria-hidden="true" /> New treatment plan</Link>
  ) : visit.canStart ? (
    <button type="button" className={BTN_SM} onClick={() => setStarting(true)}><Plus className="h-3.5 w-3.5" aria-hidden="true" /> New treatment plan</button>
  ) : null;

  const plans = [...(data?.plans ?? [])].sort((a, b) => Number(CLOSED_PLANS.includes(a.status)) - Number(CLOSED_PLANS.includes(b.status)));
  const firstOpen = plans.flatMap((plan) => plan.items).find((item) => ['started', 'resumed', 'paused'].includes(item.status))?.id ?? null;
  const expanded = openItem === undefined ? firstOpen : openItem;
  const other = (data?.ongoing ?? []).filter((row) => ['endodontic', 'implant', 'orthodontic'].includes(row.source));
  const lab = data?.lab ?? [];

  const planActions = (plan: DentalPlan) => (
    <div className="flex flex-wrap gap-1.5">
      {plan.actions?.estimate_url && <a href={plan.actions.estimate_url} target="_blank" rel="noreferrer" className={BTN_SM}>Estimate</a>}
      {plan.actions?.present_url && <button type="button" className={BTN_SM} onClick={() => act(plan.actions!.present_url!)}>Show to patient</button>}
      {plan.actions?.accept_url && <button type="button" className={BTN_SM} onClick={() => setAccepting({ url: plan.actions!.accept_url!, title: plan.title, canConsent: plan.actions?.can_record_consent === true })}>Patient accepts</button>}
      {plan.actions?.resume_url && <button type="button" className={BTN_SM} onClick={() => act(plan.actions!.resume_url!)}>Resume</button>}
      {plan.actions?.pause_url && <button type="button" className={BTN_SM} onClick={() => setReasonFor({ url: plan.actions!.pause_url!, label: 'Pause plan' })}>Put on hold</button>}
      {plan.actions?.decline_url && <button type="button" className={BTN_SM} onClick={() => setReasonFor({ url: plan.actions!.decline_url!, label: 'Decline plan' })}>Decline</button>}
      {plan.actions?.refer_url && <button type="button" className={BTN_SM} onClick={() => setReferring(plan.actions!.refer_url!)}>Refer</button>}
      {plan.actions?.cancel_url && <button type="button" className={BTN_SM} onClick={() => setReasonFor({ url: plan.actions!.cancel_url!, label: 'Cancel plan' })}>Cancel plan</button>}
    </div>
  );

  return (
    <div className="space-y-3">
      <SubTabs options={options} value={current} onChange={setPart} />
      {problem && <p role="alert" className="rounded-xl bg-[#FFE7EB] px-4 py-2.5 text-[13px] font-semibold text-[#AE1E3A]">{problem}</p>}

      {current !== 'cases' && !data && (
        <Section title={current === 'lab' ? 'Lab cases' : 'Treatment plans'} icon={current === 'lab' ? FlaskConical : FolderHeart} tint="violet">
          <Waiting error={dental.error} onRetry={dental.reload} />
        </Section>
      )}

      {current === 'plans' && data && (
        <>
          {plans.length === 0 ? (
            <Section title="Treatment plans" icon={FolderHeart} tint="violet">
              <Empty icon={FolderHeart} title="No treatment plan yet" note="Add procedures to teeth during a consultation and the plan builds here.">
                {planUrl ? (
                  <Link href={planUrl} className={BTN_PRIMARY}><Plus className="h-4 w-4" aria-hidden="true" /> New treatment plan</Link>
                ) : (
                  visit.canStart && <button type="button" className={BTN_PRIMARY} onClick={() => setStarting(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New treatment plan</button>
                )}
              </Empty>
            </Section>
          ) : (
            <>
              {newPlan && <div className="flex justify-end">{newPlan}</div>}
              {plans.map((plan) => (
                <Section
                  key={plan.id}
                  title={plan.title}
                  icon={FolderHeart}
                  tint={CLOSED_PLANS.includes(plan.status) ? 'slate' : 'violet'}
                  aside={<Chip status={PLAN_STATUS[plan.status] ?? 'plain'}>{planLabel(plan)}</Chip>}
                >
                  <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                    <div className="min-w-0 text-[12px] text-[#5B6B82] [overflow-wrap:anywhere]">
                      <p>{[plan.author, day(plan.created_at), plan.estimate ? `Estimate ${money(plan.estimate.total)}` : null, `${plan.done} of ${plan.total} done`].filter(Boolean).join(' · ')}</p>
                      <p>{approvalLine(plan)}</p>
                    </div>
                    {planActions(plan)}
                  </div>
                  <span className="mb-3 block h-1.5 overflow-hidden rounded-full bg-[#EDF2F8]" role="progressbar" aria-label="Procedures done" aria-valuenow={plan.done} aria-valuemin={0} aria-valuemax={plan.total}>
                    <span className="block h-full rounded-full bg-gradient-to-r from-[#22C55E] to-[#06B6D4]" style={{ width: `${plan.total ? Math.round((plan.done / plan.total) * 100) : 0}%` }} />
                  </span>
                  <ul className="space-y-2">
                    {plan.items.map((item) => (
                      <ItemRow key={item.id} item={item} open={expanded === item.id} onToggle={() => setOpenItem(expanded === item.id ? null : item.id)} onComplete={() => setCompleting(item)} />
                    ))}
                  </ul>
                </Section>
              ))}
              <p className="text-[11.5px] text-[#7B8CA3]">Finishing the last sitting does not close a procedure; the doctor signs it off separately.</p>
            </>
          )}
          {other.length > 0 && (
            <Section title="Also under way" icon={Activity} tint="amber">
              <ul className="space-y-2">
                {other.map((row) => (
                  <li key={row.key} className="rounded-2xl bg-[#FFF7E8] px-3 py-2 text-[12.5px]">
                    <p className={cn('font-bold', NAVY)}>{row.procedure}{row.tooth ? ` · tooth ${row.tooth}` : ''}</p>
                    {row.next_step && <p className="text-[#7A5B3A]">{row.next_step}</p>}
                  </li>
                ))}
              </ul>
            </Section>
          )}
        </>
      )}

      {current === 'lab' && data && (
        <Section title="Lab cases" icon={FlaskConical} tint="violet">
          {lab.length === 0 ? (
            <Empty icon={FlaskConical} title="No lab case" note="Crowns, bridges and dentures appear here once they are sent to a laboratory." />
          ) : (
            <ul className="space-y-3">
              {lab.map((order, index) => {
                const step = LAB_STEP[order.status ?? ''];

                return (
                  <li key={order.id ?? index} className="rounded-2xl border border-[#E7EEF6] p-3.5">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div className="min-w-0 [overflow-wrap:anywhere]">
                        <p className={cn('text-[14px] font-bold', NAVY)}>{[order.restoration ?? 'Lab case', order.teeth?.length ? `tooth ${order.teeth.join(', ')}` : null].filter(Boolean).join(' · ')}</p>
                        <p className="text-[12px] text-[#5B6B82]">{[order.laboratory ?? order.lab, order.due ? `due ${day(order.due)}` : null].filter(Boolean).join(' · ') || 'No laboratory named'}</p>
                      </div>
                      <Chip status={order.status === 'cancelled' ? 'plain' : step === 4 ? 'done' : 'now'}>{order.status_label ?? humanize(order.status)}</Chip>
                    </div>
                    {step !== undefined && (
                      <ol className="mt-3.5 grid grid-cols-5 gap-1" aria-label="Lab case progress">
                        {LAB_STEPS.map((label, position) => (
                          <li key={label} aria-current={position === step ? 'step' : undefined} className="min-w-0 text-center">
                            <span aria-hidden="true" className={cn('block h-2 rounded-full', position < step || step === 4 ? 'bg-[#22C55E]' : position === step ? 'bg-[#06B6D4] motion-safe:animate-pulse' : 'bg-[#E5EBF3]')} />
                            <span className={cn('mt-1.5 block truncate text-[11px] font-bold', position <= step ? NAVY : 'text-[#97A6BA]')}>{label}</span>
                          </li>
                        ))}
                      </ol>
                    )}
                    <LabSteps order={order} onChanged={() => void dental.reload()} />
                  </li>
                );
              })}
            </ul>
          )}
        </Section>
      )}

      {current === 'cases' && endpoints.cases && (
        <CasesZone endpoint={endpoints.cases} treatmentEndpoint={sectionOpen(props, 'treatment') ? endpoints.treatment : null} selected={selectedCase} onSelect={onSelectCase} />
      )}

      {reasonFor && <ReasonDialog title={reasonFor.label} onClose={() => setReasonFor(null)} onConfirm={(reason) => act(reasonFor.url, { reason })} />}
      {accepting && <AcceptPlanDialog title={accepting.title} canRecordConsent={accepting.canConsent} onClose={() => setAccepting(null)} onConfirm={(body) => act(accepting.url, body)} />}
      {referring && <ReferPlanDialog onClose={() => setReferring(null)} onConfirm={(body) => act(referring, body)} />}
      {completing?.complete_url && data?.conditions && <CompleteDialog item={completing} conditions={data.conditions} onClose={() => setCompleting(null)} onConfirm={(body) => act(completing.complete_url!, body)} />}
      {starting && (
        <StartVisitDialog
          title="Make a treatment plan"
          note="A treatment plan is made inside a consultation: you choose the teeth and add the procedures there. Today’s visit opens now."
          confirm="Start consultation"
          visit={visit}
          hash="dental"
          onClose={() => setStarting(false)}
        />
      )}
    </div>
  );
}
