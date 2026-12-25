import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Stethoscope } from 'lucide-react';
import { PatientDialog, PButton } from '@/clinic/patients/kit';
import type { Patient360Props } from '../types';

/*
 * The one way into a visit from Patient 360. The server decides what is
 * offered (`Patient360SectionPolicy::actions`): an open consultation is
 * continued, else one is started — from today's queue entry when the patient
 * was checked in, so no second visit is made.
 */

export type VisitActions = {
  /** The open consultation, when there is one. */
  openUrl: string | null;
  canStart: boolean;
  busy: boolean;
  problem: string | null;
  /** Start (or pick up) today's visit; `hash` is the part of the visit screen to land on. */
  start: (data?: Record<string, number>, hash?: string) => void;
  /** Today's visit is already finished, so starting asks first: these answer it. */
  asking: boolean;
  confirm: () => void;
  dismiss: () => void;
};

export function useVisitActions(props: Patient360Props): VisitActions {
  const find = (key: string) => props.actions.find((action) => action.key === key && action.available && action.url);
  const startUrl = find('start_consultation')?.url ?? null;
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const [pending, setPending] = useState<{ data: Record<string, number>; hash?: string } | null>(null);
  const finishedToday = props.doctor_visit?.today?.status === 'completed';

  const post = (data: Record<string, number>, hash?: string) => {
    if (!startUrl) {
      return;
    }
    setProblem(null);
    router.post(startUrl, data, {
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'The visit could not be started.'),
      onSuccess: () => {
        if (hash) {
          window.setTimeout(() => document.getElementById(hash)?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 200);
        }
      },
    });
  };

  return {
    openUrl: find('continue_consultation')?.url ?? null,
    canStart: startUrl !== null,
    busy,
    problem,
    start: (data = {}, hash) => {
      if (finishedToday) {
        setPending({ data, hash });
      } else {
        post(data, hash);
      }
    },
    asking: pending !== null,
    confirm: () => {
      if (pending) {
        post(pending.data, pending.hash);
        setPending(null);
      }
    },
    dismiss: () => setPending(null),
  };
}

/** Today's visit is signed off; a second consultation is only opened on purpose. */
export function FinishedTodayDialog({ visit }: { visit: VisitActions }) {
  if (!visit.asking) {
    return null;
  }

  return (
    <PatientDialog
      title="Today’s visit is already finished"
      icon={Stethoscope}
      tone="amber"
      onClose={visit.dismiss}
      footer={
        <>
          <PButton variant="ghost" onClick={visit.dismiss}>
            Cancel
          </PButton>
          <PButton variant="primary" disabled={visit.busy} onClick={visit.confirm}>
            Start another consultation
          </PButton>
        </>
      }
    >
      <p className="text-[13.5px]">This opens a second consultation for today. If the patient has come back, ask the front desk to check them in again so it gets its own visit.</p>
    </PatientDialog>
  );
}

/** Asked before a visit is opened from a button that is not itself "Start consultation". */
export function StartVisitDialog({ title, note, confirm, visit, data, hash, onClose }: { title: string; note: string; confirm: string; visit: VisitActions; data?: Record<string, number>; hash?: string; onClose: () => void }) {
  return (
    <PatientDialog
      title={title}
      icon={Stethoscope}
      tone="teal"
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose}>
            Not now
          </PButton>
          <PButton
            variant="primary"
            disabled={visit.busy}
            onClick={() => {
              visit.start(data, hash);
              onClose();
            }}
          >
            {confirm}
          </PButton>
        </>
      }
    >
      <p className="text-[13.5px]">{note}</p>
    </PatientDialog>
  );
}
