import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { BellRing, CalendarClock, Check, CheckCircle2, Plus, TriangleAlert } from 'lucide-react';
import { BTN_SM, Chip, EmptyBlock, ErrorBlock, PatientDialog, PButton, SectionCard } from '@/clinic/patients/kit';
import { day, DatedRow, Figures, humanize, Loading, RunHeading, useShowMore } from '@/clinic/patients/records';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { useEndpoint } from '../v2/store';

type FollowUpRow = {
  id: number;
  due_on: string;
  reason: string | null;
  practitioner: string | null;
  status: string;
  overdue: boolean;
  source: string | null;
  source_url: string | null;
  booked_for: string | null;
  actions: { reschedule_url: string; complete_url: string; cancel_url: string } | null;
};

type Editing = { mode: 'add' } | { mode: 'move'; row: FollowUpRow } | { mode: 'cancel'; row: FollowUpRow } | null;

/** Who is due back and why: overdue first, then coming, then what is closed. */
export function FollowUpsTab({ endpoint, practitioners }: { endpoint: string; practitioners: { id: number; name: string }[] }) {
  const state = useEndpoint<{ data: FollowUpRow[]; add_url: string | null }>(endpoint);
  const [editing, setEditing] = useState<Editing>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const done = {
    preserveScroll: true,
    preserveState: true,
    onStart: () => setBusy(true),
    onFinish: () => setBusy(false),
    onError: (errors: Record<string, string>) => setProblem(Object.values(errors)[0] ?? 'Not done.'),
    onSuccess: () => {
      setProblem(null);
      setEditing(null);
      void state.reload();
    },
  };

  const all = state.data?.data ?? [];
  const open = all.filter((row) => row.actions !== null || row.status === 'pending');
  const overdue = open.filter((row) => row.overdue);
  const coming = open.filter((row) => !row.overdue);
  const closed = all.filter((row) => !open.includes(row));
  const history = useShowMore(closed, 5);

  const row = (item: FollowUpRow) => (
    <DatedRow
      key={item.id}
      date={item.due_on}
      tone={item.overdue ? 'rose' : item.status === 'completed' ? 'green' : item.status === 'cancelled' ? 'slate' : 'amber'}
      title={item.reason ?? 'Follow-up'}
      meta={[`Due ${day(item.due_on)}`, item.practitioner ? `with ${item.practitioner}` : null, item.booked_for ? `booked ${item.booked_for}` : null].filter(Boolean).join(' · ')}
      chips={<Chip tone={item.overdue ? 'rose' : item.status === 'completed' ? 'green' : item.status === 'cancelled' ? 'slate' : 'amber'}>{item.overdue ? 'Overdue' : humanize(item.status)}</Chip>}
      actions={
        item.actions || item.source_url ? (
          <>
            {item.actions && (
              <>
                <PButton variant="small" icon={Check} disabled={busy} onClick={() => router.post(item.actions!.complete_url, {}, done)}>
                  Done
                </PButton>
                <PButton variant="small" icon={CalendarClock} disabled={busy} onClick={() => setEditing({ mode: 'move', row: item })}>
                  Move
                </PButton>
                <PButton variant="small" disabled={busy} onClick={() => setEditing({ mode: 'cancel', row: item })}>
                  Cancel
                </PButton>
              </>
            )}
            {item.source_url && (
              <Link href={item.source_url} className={BTN_SM}>
                From {item.source ?? 'the visit'}
              </Link>
            )}
          </>
        ) : undefined
      }
    />
  );

  const add = state.data?.add_url ? (
    <PButton variant="primary" icon={Plus} onClick={() => setEditing({ mode: 'add' })}>
      Add follow-up
    </PButton>
  ) : null;

  return (
    <div className="space-y-4">
      {state.data && (
        <Figures
          label="Follow-up figures"
          items={[
            { label: 'Overdue', value: overdue.length, note: 'Call these first', icon: TriangleAlert, tone: 'rose' },
            { label: 'Coming up', value: coming.length, note: coming[0] ? `Next ${day(coming.map((item) => item.due_on).sort()[0])}` : 'None set', icon: BellRing, tone: 'amber' },
            { label: 'Closed', value: closed.length, note: 'Done or cancelled', icon: CheckCircle2, tone: 'green' },
          ]}
        />
      )}
      <SectionCard title="Follow-ups" icon={BellRing} tone="amber" actions={add ?? undefined}>
        {problem && (
          <div className="mb-3">
            <ErrorBlock>{problem}</ErrorBlock>
          </div>
        )}
        {!state.data ? (
          <Loading error={state.error} onRetry={state.reload} />
        ) : all.length === 0 ? (
          <EmptyBlock icon={BellRing} tone="amber" title="No follow-ups" action={add}>
            Set a date to call the patient back after a treatment.
          </EmptyBlock>
        ) : (
          <>
            {overdue.length > 0 && (
              <>
                <RunHeading count={overdue.length}>Overdue</RunHeading>
                <ul className="grid gap-2.5 xl:grid-cols-2">{overdue.map(row)}</ul>
              </>
            )}
            {coming.length > 0 && (
              <>
                <RunHeading count={coming.length}>Coming up</RunHeading>
                <ul className="grid gap-2.5 xl:grid-cols-2">{coming.map(row)}</ul>
              </>
            )}
            {closed.length > 0 && (
              <>
                <RunHeading count={closed.length}>Closed</RunHeading>
                <ul className="grid gap-2.5 xl:grid-cols-2">{history.shown.map(row)}</ul>
                {history.more}
              </>
            )}
          </>
        )}
      </SectionCard>

      {editing?.mode === 'add' && state.data?.add_url && (
        <FollowUpDialog title="Add a follow-up" practitioners={practitioners} busy={busy} problem={problem} onClose={() => setEditing(null)} onSave={(data) => router.post(state.data!.add_url as string, data, done)} />
      )}
      {editing?.mode === 'move' && editing.row.actions && (
        <FollowUpDialog title="Move the follow-up" initial={editing.row.due_on} busy={busy} problem={problem} onClose={() => setEditing(null)} onSave={(data) => router.patch(editing.row.actions!.reschedule_url, { due_on: data.due_on }, done)} />
      )}
      {editing?.mode === 'cancel' && editing.row.actions && (
        <PatientDialog
          title="Cancel this follow-up?"
          description={`Due ${day(editing.row.due_on)}${editing.row.reason ? ` · ${editing.row.reason}` : ''}`}
          icon={BellRing}
          tone="rose"
          size="sm"
          busy={busy}
          onClose={() => setEditing(null)}
          footer={
            <>
              <PButton variant="ghost" onClick={() => setEditing(null)} disabled={busy}>
                Keep it
              </PButton>
              <PButton variant="danger" loading={busy} onClick={() => router.post(editing.row.actions!.cancel_url, {}, done)}>
                Cancel follow-up
              </PButton>
            </>
          }
        >
          <p className="text-[13.5px] text-[#475569]">It stays in the list as cancelled.</p>
        </PatientDialog>
      )}
    </div>
  );
}

function FollowUpDialog({ title, initial, practitioners, busy, problem, onClose, onSave }: { title: string; initial?: string; practitioners?: { id: number; name: string }[]; busy: boolean; problem: string | null; onClose: () => void; onSave: (data: { due_on: string; reason?: string | null; practitioner_id?: number | null }) => void }) {
  const [due, setDue] = useState(initial ?? '');
  const [reason, setReason] = useState('');
  const [doctor, setDoctor] = useState('');

  return (
    <PatientDialog
      title={title}
      icon={BellRing}
      tone="amber"
      size="sm"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} disabled={!due} onClick={() => onSave({ due_on: due, reason: reason.trim() || null, practitioner_id: doctor ? Number(doctor) : null })}>
            Save
          </PButton>
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      <Field label="Due on" htmlFor="fu-due" required>
        <Input id="fu-due" type="date" value={due} onChange={(event) => setDue(event.target.value)} />
      </Field>
      {practitioners && (
        <>
          <Field label="Reason" htmlFor="fu-reason">
            <Input id="fu-reason" value={reason} maxLength={255} onChange={(event) => setReason(event.target.value)} />
          </Field>
          <Field label="Doctor" htmlFor="fu-doctor">
            <Select id="fu-doctor" value={doctor} onChange={(event) => setDoctor(event.target.value)} options={[{ value: '', label: 'Any doctor' }, ...practitioners.map((item) => ({ value: String(item.id), label: item.name }))]} />
          </Field>
        </>
      )}
    </PatientDialog>
  );
}
