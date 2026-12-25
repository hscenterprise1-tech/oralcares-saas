import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Check, FlaskConical } from 'lucide-react';
import { Chip, EmptyBlock, PatientDialog, PButton, SectionCard } from '@/clinic/patients/kit';
import { day, humanize } from '@/clinic/patients/records';
import { Field, Textarea } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import type { LabRow } from './dentalTypes';

/** Where a lab case stands, as five steps read at a glance. */
const STAGES = ['Ordered', 'Sent', 'At lab', 'Received', 'Fitted'];
const STAGE: Record<string, number> = { draft: 0, requested: 1, accepted: 1, design: 2, in_production: 2, quality_check: 2, ready_for_delivery: 2, dispatched: 2, delivered: 3, trial: 3, trial_accepted: 3, fitted: 4, completed: 4 };
const STEP_LABEL: Record<string, string> = { send: 'Send to lab', acknowledge: 'Lab received order', design: 'Design started', ready: 'Ready at lab', dispatch: 'Dispatched', start: 'Lab started', receive: 'Received from lab', trial: 'Tried in', accept: 'Trial accepted', fit: 'Fitted', complete: 'Complete', remake: 'Remake', cancel: 'Cancel case' };
const OVER = ['fitted', 'completed', 'cancelled'];

/** Crowns, bridges and dentures at the laboratory, open cases first. The server decides which next steps each role is offered. */
export function LabCases({ orders, onChanged }: { orders: LabRow[]; onChanged: () => void }) {
  const sorted = [...orders].sort((a, b) => Number(OVER.includes(a.status ?? '')) - Number(OVER.includes(b.status ?? '')));

  return (
    <SectionCard title="Lab work" icon={FlaskConical} tone="violet" count={orders.length || null}>
      {orders.length === 0 ? (
        <EmptyBlock icon={FlaskConical} tone="violet" title="No lab case">
          Crowns, bridges and dentures appear here once they are sent to a laboratory.
        </EmptyBlock>
      ) : (
        <ul className="grid gap-3 xl:grid-cols-2">
          {sorted.map((order, index) => (
            <LabCase key={order.id ?? index} order={order} onChanged={onChanged} />
          ))}
        </ul>
      )}
    </SectionCard>
  );
}

function LabCase({ order, onChanged }: { order: LabRow; onChanged: () => void }) {
  const [cancelling, setCancelling] = useState(false);
  const [busy, setBusy] = useState(false);
  const stage = STAGE[order.status ?? ''];
  const steps = order.steps ?? [];
  const cancel = steps.find((step) => step.step === 'cancel');
  const go = (url: string, data: Record<string, unknown> = {}, done?: () => void) =>
    router.post(url, data as never, {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: () => {
        done?.();
        onChanged();
      },
    });

  return (
    <li className="flex min-w-0 flex-col gap-3 rounded-[18px] border border-[#E6EFED] p-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="break-words text-[14.5px] font-bold">{[order.restoration ?? 'Lab case', order.teeth?.length ? `tooth ${order.teeth.join(', ')}` : null].filter(Boolean).join(' · ')}</p>
          <p className="text-[12.5px] text-[#6E6E73]">{[order.laboratory ?? order.lab, order.due ? `due ${day(order.due)}` : null].filter(Boolean).join(' · ') || 'No laboratory named'}</p>
        </div>
        <Chip tone={order.status === 'cancelled' ? 'slate' : stage === 4 ? 'green' : 'violet'}>{order.status_label ?? humanize(order.status)}</Chip>
      </div>
      {stage !== undefined && order.status !== 'cancelled' && (
        <ol className="grid grid-cols-5" aria-label="Lab case progress">
          {STAGES.map((label, position) => {
            const reached = position < stage || stage === 4;

            return (
              <li key={label} aria-current={position === stage ? 'step' : undefined} className="relative min-w-0 text-center">
                {position > 0 && <span aria-hidden="true" className={cn('absolute right-1/2 top-3 h-0.5 w-full', position <= stage ? 'bg-[#0F766E]' : 'bg-[#E6EFED]')} />}
                <span aria-hidden="true" className={cn('relative mx-auto grid h-6 w-6 place-items-center rounded-full text-[12px] font-bold', reached ? 'bg-[#0F766E] text-white' : position === stage ? 'bg-white text-[#0F766E] ring-2 ring-[#0F766E]' : 'bg-[#EEF4F3] text-[#6E6E73]')}>
                  {reached ? <Check className="h-3.5 w-3.5" /> : position + 1}
                </span>
                <span className={cn('mt-1 block truncate text-[12px] font-bold', position <= stage ? 'text-[#1D1D1F]' : 'text-[#6E6E73]')}>{label}</span>
              </li>
            );
          })}
        </ol>
      )}
      {steps.length > 0 && (
        <div className="mt-auto flex flex-wrap gap-1.5">
          {steps.map((step) => (
            <PButton key={step.step} variant="small" className={cn(step.step === 'cancel' && 'text-[#BE123C]')} disabled={busy} onClick={() => (step.step === 'cancel' ? setCancelling(true) : go(step.url))}>
              {STEP_LABEL[step.step] ?? humanize(step.step)}
            </PButton>
          ))}
        </div>
      )}
      {cancelling && cancel && <CancelDialog busy={busy} onClose={() => setCancelling(false)} onConfirm={(reason) => go(cancel.url, { reason }, () => setCancelling(false))} />}
    </li>
  );
}

function CancelDialog({ busy, onClose, onConfirm }: { busy: boolean; onClose: () => void; onConfirm: (reason: string) => void }) {
  const [reason, setReason] = useState('');

  return (
    <PatientDialog
      title="Cancel this lab case?"
      icon={FlaskConical}
      tone="rose"
      size="sm"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Keep it
          </PButton>
          <PButton variant="danger" loading={busy} disabled={reason.trim().length < 3} onClick={() => onConfirm(reason.trim())}>
            Cancel the case
          </PButton>
        </>
      }
    >
      <Field label="Why" htmlFor="p360-lab-why" required>
        <Textarea id="p360-lab-why" value={reason} maxLength={500} onChange={(event) => setReason(event.target.value)} />
      </Field>
    </PatientDialog>
  );
}
