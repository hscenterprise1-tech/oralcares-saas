import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Activity, ClipboardCheck, Dumbbell, Gauge, LineChart, Package, Target } from 'lucide-react';
import { BTN_SM, Chip, EmptyBlock, ErrorBlock, PatientDialog, PButton, SectionCard } from '@/clinic/patients/kit';
import { day, DatedRow, Figures, humanize, Loading, useShowMore } from '@/clinic/patients/records';
import { Field, Input } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';
import { useEndpoint } from '../v2/store';
import { ProgressBar } from './TreatmentPlans';

/*
 * Physiotherapy (only where it is part of the clinic's plan): the plan of
 * care, sessions, packages, outcomes and assessments. Sessions and
 * assessments are written in the consultation; this reads them.
 */

type Physio = {
  assessments: {
    id: number;
    kind: string;
    date: string | null;
    by: string | null;
    consultation: string | null;
    presenting_problem: string | null;
    diagnosis: string | null;
    pain_at_rest: number | null;
    pain_on_activity: number | null;
    goals: string | null;
    clinical_impression: string | null;
    functional_measures: { measure: string | null; label: string; max: number | null; score: number | null }[];
  }[];
  plan: {
    id: number;
    title: string;
    goals: string | null;
    frequency: string | null;
    planned: number | null;
    done: number;
    starts_on: string | null;
    exercises: { id: number; name: string; sets: number | null; reps: number | null; hold_seconds: number | null; frequency: string | null; instructions: string | null; is_home: boolean }[];
  } | null;
  sessions: {
    id: number;
    number: number | null;
    date: string | null;
    therapist: string | null;
    package: string | null;
    signed: boolean;
    pain_before: number | null;
    pain_after: number | null;
    subjective: string | null;
    objective: string | null;
    assessment: string | null;
    plan: string | null;
    treatment_performed: string | null;
    consultation_url: string;
  }[];
  packages: { id: number; name: string; remaining: number; total: number; status: string; valid_until: string | null; expired: boolean }[];
  progress: {
    pain: { pain_before: number | null; pain_after: number | null }[];
    outcomes: { measure: string; label: string; max: number | null; points: { score: number | null }[] }[];
  };
  discharges: { id: number; title: string; status: string; closed_at: string | null; done: number; planned: number | null; note: string | null }[];
  open_consultation?: { number: string | null; url: string } | null;
  links: { sell_package?: string | null; sell_treatment_id?: number | null };
};

export function PhysioRecord({ endpoint }: { endpoint: string }) {
  const state = useEndpoint<Physio>(endpoint);
  const data = state.data;
  const [selling, setSelling] = useState(false);
  const sessions = useShowMore(data?.sessions ?? [], 5);

  if (!data) {
    return (
      <SectionCard title="Physiotherapy" icon={Activity} tone="violet">
        <Loading error={state.error} onRetry={state.reload} />
      </SectionCard>
    );
  }
  const plan = data.plan;
  const pain = data.progress.pain.filter((point) => point.pain_before !== null || point.pain_after !== null).slice(-12);
  const latest = pain[pain.length - 1];
  const left = data.packages.filter((item) => !item.expired).reduce((total, item) => total + item.remaining, 0);
  const canSell = Boolean(data.links.sell_package && data.links.sell_treatment_id);

  return (
    <div className="space-y-4">
      <Figures
        label="Physiotherapy figures"
        items={[
          { label: 'Sessions done', value: plan ? plan.done : data.sessions.length, note: plan?.planned ? `of ${plan.planned} planned` : null, icon: ClipboardCheck, tone: 'violet' },
          { label: 'Latest pain', value: latest ? (latest.pain_after ?? latest.pain_before ?? '—') : '—', note: 'out of 10', icon: LineChart, tone: 'rose' },
          { label: 'Package sessions', value: left, note: 'left to use', icon: Package, tone: 'teal' },
          { label: 'Assessments', value: data.assessments.length, note: null, icon: Gauge, tone: 'blue' },
        ]}
      />

      <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1.8fr)_minmax(0,1fr)]">
        <div className="space-y-4">
          <SectionCard
            title="Plan of care"
            icon={Target}
            tone="violet"
            actions={
              data.open_consultation ? (
                <Link href={data.open_consultation.url} className={BTN_SM}>
                  Open consultation {data.open_consultation.number}
                </Link>
              ) : undefined
            }
          >
            {!plan ? (
              <EmptyBlock icon={Target} tone="violet" title="No active plan of care">
                It is set in a consultation.
              </EmptyBlock>
            ) : (
              <div className="space-y-3">
                <div>
                  <p className="text-[15px] font-bold">{plan.title}</p>
                  <p className="text-[12.5px] text-[#6E6E73]">{[plan.frequency, plan.starts_on ? `from ${day(plan.starts_on)}` : null].filter(Boolean).join(' · ')}</p>
                </div>
                {plan.planned !== null && <ProgressBar done={plan.done} total={plan.planned} label="Sessions done" />}
                {plan.goals && (
                  <p className="rounded-2xl bg-[#F5F3FF] px-3.5 py-2.5 text-[13.5px]">
                    <b className="text-[#6D28D9]">Goals:</b> {plan.goals}
                  </p>
                )}
                {plan.exercises.length > 0 && (
                  <ul className="grid gap-2 sm:grid-cols-2">
                    {plan.exercises.map((exercise) => (
                      <li key={exercise.id} className="flex gap-2.5 rounded-[18px] border border-[#E6EFED] p-3 text-[12.5px]">
                        <Dumbbell className="mt-0.5 h-4 w-4 shrink-0 text-[#6D28D9]" aria-hidden="true" />
                        <span className="min-w-0">
                          <span className="flex flex-wrap items-center gap-1.5 text-[13.5px] font-bold">
                            {exercise.name}
                            {exercise.is_home && <Chip tone="teal">Home</Chip>}
                          </span>
                          <span className="block text-[#6E6E73]">{[exercise.sets ? `${exercise.sets} sets` : null, exercise.reps ? `${exercise.reps} reps` : null, exercise.hold_seconds ? `hold ${exercise.hold_seconds}s` : null, exercise.frequency].filter(Boolean).join(' · ')}</span>
                          {exercise.instructions && <span className="block text-[#6E6E73]">{exercise.instructions}</span>}
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            )}
          </SectionCard>

          <SectionCard title="Sessions" icon={ClipboardCheck} tone="blue" count={data.sessions.length || null} caption="SOAP notes, pain before and after">
            {data.sessions.length === 0 ? (
              <EmptyBlock icon={ClipboardCheck} tone="blue" title="No sessions yet" />
            ) : (
              <ol className="space-y-2.5">
                {sessions.shown.map((session) => (
                  <DatedRow
                    key={session.id}
                    date={session.date}
                    tone="violet"
                    title={`Session ${session.number ?? '—'}`}
                    meta={[session.therapist, session.package ? `from ${session.package}` : null].filter(Boolean).join(' · ') || null}
                    chips={
                      <>
                        {(session.pain_before !== null || session.pain_after !== null) && (
                          <Chip tone="rose">
                            Pain {session.pain_before ?? '–'} → {session.pain_after ?? '–'}
                          </Chip>
                        )}
                        <Chip tone={session.signed ? 'green' : 'amber'}>{session.signed ? 'Signed' : 'Draft'}</Chip>
                      </>
                    }
                    actions={
                      <Link href={session.consultation_url} className={BTN_SM}>
                        Open
                      </Link>
                    }
                  >
                    <dl className="grid gap-x-4 gap-y-1 sm:grid-cols-2">
                      {(
                        [
                          ['Subjective', session.subjective],
                          ['Objective', session.objective],
                          ['Assessment', session.assessment],
                          ['Plan', session.plan],
                          ['Treatment', session.treatment_performed],
                        ] as const
                      )
                        .filter(([, text]) => text)
                        .map(([name, text]) => (
                          <div key={name}>
                            <dt className="text-[12px] font-bold text-[#6E6E73]">{name}</dt>
                            <dd className="break-words">{text}</dd>
                          </div>
                        ))}
                    </dl>
                  </DatedRow>
                ))}
              </ol>
            )}
            {sessions.more}
          </SectionCard>

          {data.assessments.length > 0 && (
            <SectionCard title="Assessments" icon={Gauge} tone="teal">
              <ol className="space-y-2.5">
                {data.assessments.map((assessment) => (
                  <DatedRow
                    key={assessment.id}
                    date={assessment.date}
                    tone="teal"
                    title={humanize(assessment.kind)}
                    meta={assessment.by}
                    chips={
                      assessment.pain_at_rest !== null || assessment.pain_on_activity !== null ? (
                        <Chip tone="rose">
                          Pain at rest {assessment.pain_at_rest ?? '–'} · on activity {assessment.pain_on_activity ?? '–'}
                        </Chip>
                      ) : undefined
                    }
                  >
                    {assessment.presenting_problem && (
                      <p>
                        <b>Problem:</b> {assessment.presenting_problem}
                      </p>
                    )}
                    {assessment.diagnosis && (
                      <p>
                        <b>Diagnosis:</b> {assessment.diagnosis}
                      </p>
                    )}
                    {assessment.clinical_impression && <p>{assessment.clinical_impression}</p>}
                    {assessment.functional_measures.length > 0 && (
                      <p className="mt-1.5 flex flex-wrap gap-1.5">
                        {assessment.functional_measures.map((measure, index) => (
                          <Chip key={index} tone="slate">
                            {measure.label} {measure.score ?? '–'}
                            {measure.max ? `/${measure.max}` : ''}
                          </Chip>
                        ))}
                      </p>
                    )}
                  </DatedRow>
                ))}
              </ol>
            </SectionCard>
          )}
        </div>

        <div className="space-y-4">
          <SectionCard
            title="Packages"
            icon={Package}
            tone="violet"
            actions={
              canSell ? (
                <PButton variant="small" onClick={() => setSelling(true)}>
                  Sell a package
                </PButton>
              ) : undefined
            }
          >
            {data.packages.length === 0 ? (
              <p className="text-[13.5px] text-[#6E6E73]">No session packages.</p>
            ) : (
              <ul className="space-y-3">
                {data.packages.map((item) => (
                  <li key={item.id}>
                    <p className="flex justify-between gap-2 text-[13px]">
                      <b>{item.name}</b>
                      <span className="tabular-nums text-[#6E6E73]">
                        {item.remaining} of {item.total} left
                      </span>
                    </p>
                    <span className="mt-1 block h-2 overflow-hidden rounded-full bg-[#EEF4F3]">
                      <span className={cn('block h-full rounded-full', item.expired ? 'bg-[#94A3B8]' : 'bg-[#059669]')} style={{ width: `${Math.round((item.remaining / Math.max(item.total, 1)) * 100)}%` }} />
                    </span>
                    <p className="mt-0.5 text-[12px] text-[#6E6E73]">{[humanize(item.status), item.valid_until ? `valid until ${day(item.valid_until)}` : null, item.expired ? 'expired' : null].filter(Boolean).join(' · ')}</p>
                  </li>
                ))}
              </ul>
            )}
          </SectionCard>

          {pain.length > 0 && (
            <SectionCard title="Pain trend" icon={LineChart} tone="rose" caption="Per session, 0 to 10">
              <div className="flex h-28 items-end gap-1.5" role="img" aria-label="Pain before and after each session">
                {pain.map((point, index) => (
                  <div key={index} className="flex h-full flex-1 items-end gap-0.5">
                    <span className="flex-1 rounded-t bg-[#FB7185]" style={{ height: `${(point.pain_before ?? 0) * 10}%` }} title={`Before ${point.pain_before ?? '–'}`} />
                    <span className="flex-1 rounded-t bg-[#34D399]" style={{ height: `${(point.pain_after ?? 0) * 10}%` }} title={`After ${point.pain_after ?? '–'}`} />
                  </div>
                ))}
              </div>
              <p className="mt-2 flex gap-3 text-[12px] text-[#6E6E73]">
                <span className="flex items-center gap-1">
                  <span className="h-2 w-2 rounded-sm bg-[#FB7185]" aria-hidden="true" /> Before
                </span>
                <span className="flex items-center gap-1">
                  <span className="h-2 w-2 rounded-sm bg-[#34D399]" aria-hidden="true" /> After
                </span>
              </p>
            </SectionCard>
          )}

          {data.progress.outcomes.length > 0 && (
            <SectionCard title="Outcomes" icon={Gauge} tone="teal">
              <ul className="space-y-2 text-[13px]">
                {data.progress.outcomes.map((outcome) => (
                  <li key={outcome.measure}>
                    <b>{outcome.label}</b>
                    <span className="block text-[#6E6E73]">{outcome.points.map((point) => `${point.score ?? '–'}${outcome.max ? `/${outcome.max}` : ''}`).join(' → ')}</span>
                  </li>
                ))}
              </ul>
            </SectionCard>
          )}

          {data.discharges.length > 0 && (
            <SectionCard title="Discharges" icon={ClipboardCheck} tone="green">
              <ul className="space-y-2 text-[13px]">
                {data.discharges.map((discharge) => (
                  <li key={discharge.id}>
                    <b>{discharge.title}</b>
                    <span className="block text-[#6E6E73]">{[humanize(discharge.status), day(discharge.closed_at), `${discharge.done}${discharge.planned ? ` of ${discharge.planned}` : ''} sessions`].filter(Boolean).join(' · ')}</span>
                    {discharge.note && <span className="block text-[#6E6E73]">{discharge.note}</span>}
                  </li>
                ))}
              </ul>
            </SectionCard>
          )}
        </div>
      </div>

      {selling && data.links.sell_package && data.links.sell_treatment_id && (
        <SellPackageDialog
          url={data.links.sell_package}
          treatmentId={data.links.sell_treatment_id}
          planTitle={plan?.title ?? null}
          onClose={() => setSelling(false)}
          onSold={() => {
            setSelling(false);
            void state.reload();
          }}
        />
      )}
    </div>
  );
}

/** Sells a prepaid block of sessions; the key made when the dialog opens stops a double sale. */
function SellPackageDialog({ url, treatmentId, planTitle, onClose, onSold }: { url: string; treatmentId: number; planTitle: string | null; onClose: () => void; onSold: () => void }) {
  const [form, setForm] = useState({ name: planTitle ? `${planTitle} package` : 'Session package', sessions_total: '10', price: '', valid_until: '' });
  const [key] = useState(() => `pkg-p360-${treatmentId}-${Date.now()}`);
  const [problem, setProblem] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const sell = () => {
    if (busy) {
      return;
    }
    router.post(
      url,
      { patient_treatment_id: treatmentId, name: form.name.trim(), sessions_total: Number(form.sessions_total), price: form.price === '' ? null : Number(form.price), valid_until: form.valid_until || null, idempotency_key: key },
      {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setBusy(true),
        onError: (errors) => setProblem(Object.values(errors as Record<string, string>)[0] ?? 'The package was not sold.'),
        onSuccess: onSold,
        onFinish: () => setBusy(false),
      },
    );
  };

  return (
    <PatientDialog
      title="Sell a session package"
      description="Prepaid sessions for the active plan of care. Each completed session can use one."
      icon={Package}
      tone="violet"
      busy={busy}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose} disabled={busy}>
            Cancel
          </PButton>
          <PButton variant="primary" loading={busy} disabled={form.name.trim() === '' || form.sessions_total === ''} onClick={sell}>
            Sell package
          </PButton>
        </>
      }
    >
      {problem && <ErrorBlock>{problem}</ErrorBlock>}
      <Field label="Package" htmlFor="p360-pkg-name">
        <Input id="p360-pkg-name" value={form.name} maxLength={150} onChange={(event) => setForm({ ...form, name: event.target.value })} />
      </Field>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field label="Sessions" htmlFor="p360-pkg-n">
          <Input id="p360-pkg-n" type="number" min={1} max={200} value={form.sessions_total} onChange={(event) => setForm({ ...form, sessions_total: event.target.value })} />
        </Field>
        <Field label="Price" htmlFor="p360-pkg-price" hint="Leave empty to bill it separately.">
          <Input id="p360-pkg-price" type="number" min={0} value={form.price} onChange={(event) => setForm({ ...form, price: event.target.value })} />
        </Field>
      </div>
      <Field label="Valid until (optional)" htmlFor="p360-pkg-until">
        <Input id="p360-pkg-until" type="date" value={form.valid_until} onChange={(event) => setForm({ ...form, valid_until: event.target.value })} />
      </Field>
    </PatientDialog>
  );
}
