import { useState, type FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, FlaskConical, IndianRupee, Microscope, PackageCheck, Pencil, Send } from 'lucide-react';
import { BTN, Chip, EmptyBlock, FOCUS, Hero, PatientDialog, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { Figures, day, money } from '@/clinic/patients/records';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { cn } from '@/lib/utils';

type Stage = 'to_send' | 'at_lab' | 'to_fit' | 'done';
type Filter = Stage | 'open' | 'owed';

interface LabCase {
  id: number;
  number: string;
  stage: Stage;
  /** Where a try-in stands, for a case that has had one. */
  trial?: string | null;
  patient: { name: string; url: string };
  work: string;
  teeth: number[];
  material: string | null;
  shade: string | null;
  lab: string | null;
  doctor: string | null;
  due: string | null;
  late_days: number;
  charge: number | null;
  payment: 'waiting_approval' | 'paid' | null;
  steps: { key: string; label: string; url: string }[];
  update_url: string | null;
  pay_url: string | null;
}

/** `LabController::index`: the server is the contract. */
interface Props {
  cases: LabCase[];
  /** What the labs are still to be paid; null for someone who does not see money. */
  owed: { amount: number; ids: number[] } | null;
  labs: string[];
  methods: string[];
  can: { money: boolean };
  links: { tests: string | null };
}

const METHOD_LABELS: Record<string, string> = { cash: 'Cash', upi: 'UPI', card: 'Card', bank: 'Bank transfer', cheque: 'Cheque' };
const TITLES: Record<Filter, string> = {
  open: 'All open cases',
  to_send: 'Not sent to the lab yet',
  at_lab: 'With the lab',
  to_fit: 'Arrived, waiting to be fitted',
  owed: 'Lab bills not paid yet',
  done: 'Fitted cases',
};

function status(item: LabCase): [string, Tone] {
  if (item.late_days > 0) {
    return [`Late by ${item.late_days} ${item.late_days === 1 ? 'day' : 'days'}`, 'rose'];
  }
  const stages: Record<Stage, [string, Tone]> = { to_send: ['Not sent yet', 'amber'], at_lab: ['At the lab', 'blue'], to_fit: [item.trial ?? 'Arrived', 'violet'], done: ['Fitted', 'green'] };

  return stages[item.stage];
}

export default function LabIndex(props: Props) {
  return (
    <ClinicPortalShell title="Lab work">
      <LabPage {...props} />
    </ClinicPortalShell>
  );
}

function LabPage({ cases, owed, labs, methods, can, links }: Props) {
  const [filter, setFilter] = useState<Filter>('open');
  const [editing, setEditing] = useState<LabCase | null>(null);
  const [paying, setPaying] = useState<LabCase | null>(null);
  const of = (stage: Stage) => cases.filter((item) => item.stage === stage);
  const late = of('at_lab').filter((item) => item.late_days > 0).length;
  const shown = cases.filter((item) => {
    if (filter === 'open') {
      return item.stage !== 'done';
    }
    if (filter === 'owed') {
      return owed?.ids.includes(item.id) ?? false;
    }

    return item.stage === filter;
  });
  const pick = (next: Filter) => setFilter((current) => (current === next ? 'open' : next));

  return (
    <div className="space-y-4 pb-10">
      <Hero
        eyebrow="Clinical"
        title="Lab work"
        description="Crowns, bridges and dentures with your labs: where each one is, when it is due and what is owed."
        actions={
          links.tests ? (
            <Link href={links.tests} className={BTN}>
              <FlaskConical className="h-4 w-4" aria-hidden="true" /> Tests and X-rays
            </Link>
          ) : undefined
        }
      />

      <Figures
        label="Lab figures"
        items={[
          { label: 'To send', value: of('to_send').length, note: 'Ordered, still in the clinic', icon: Send, tone: 'amber', onClick: () => pick('to_send'), active: filter === 'to_send' },
          { label: 'At the lab', value: of('at_lab').length, note: late > 0 ? `${late} late` : 'None late', icon: Microscope, tone: late > 0 ? 'rose' : 'blue', onClick: () => pick('at_lab'), active: filter === 'at_lab' },
          { label: 'Arrived', value: of('to_fit').length, note: 'Book the patient to fit it', icon: PackageCheck, tone: 'violet', onClick: () => pick('to_fit'), active: filter === 'to_fit' },
          owed
            ? { label: 'To pay the labs', value: money(owed.amount), note: `${owed.ids.length} ${owed.ids.length === 1 ? 'bill' : 'bills'}`, icon: IndianRupee, tone: 'rose', onClick: () => pick('owed'), active: filter === 'owed' }
            : { label: 'Fitted, last 60 days', value: of('done').length, note: 'Finished work', icon: CheckCircle2, tone: 'green', onClick: () => pick('done'), active: filter === 'done' },
        ]}
      />

      <SectionCard
        title={TITLES[filter]}
        icon={Microscope}
        tone="teal"
        count={shown.length || null}
        actions={
          <>
            {filter !== 'open' && (
              <PButton variant="small" onClick={() => setFilter('open')}>
                All open
              </PButton>
            )}
            {filter !== 'done' && of('done').length > 0 && (
              <PButton variant="small" onClick={() => setFilter('done')}>
                Fitted ({of('done').length})
              </PButton>
            )}
          </>
        }
        flush
      >
        {shown.length === 0 ? (
          <EmptyBlock icon={Microscope} title="Nothing here">
            A lab case is ordered from the patient’s consultation, under Lab work. It then shows up here.
          </EmptyBlock>
        ) : (
          <ul className="divide-y divide-[#EEF4F3] border-t border-[#EEF4F3]">
            {shown.map((item) => {
              const [label, tone] = status(item);

              return (
                <li key={item.id} className="flex flex-col gap-3 px-4 py-3.5 sm:px-5 xl:flex-row xl:items-center">
                  <div className="min-w-0 flex-1">
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                      <Link href={item.patient.url} className={cn('break-words rounded text-[14.5px] font-bold hover:text-[#0F766E] hover:underline', FOCUS)}>
                        {item.patient.name}
                      </Link>
                      <Chip tone={tone}>{label}</Chip>
                    </p>
                    <p className="text-[13.5px] font-semibold">{[item.work, item.teeth.length ? `Tooth ${item.teeth.join(', ')}` : null, item.material, item.shade ? `Shade ${item.shade}` : null].filter(Boolean).join(' · ')}</p>
                    <p className="text-[12.5px] text-[#6E6E73]">{[item.lab ?? 'Lab not chosen', item.doctor, item.due ? `Due ${day(item.due)}` : 'No due date', item.number].filter(Boolean).join(' · ')}</p>
                  </div>
                  {can.money && (
                    <div className="shrink-0 xl:w-40 xl:text-right">
                      <p className="text-[15px] font-bold tabular-nums">{item.charge ? money(item.charge) : '—'}</p>
                      <p className="text-[12px] text-[#6E6E73]">{item.payment === 'paid' ? 'Paid' : item.payment === 'waiting_approval' ? 'In Expenses, to approve' : !item.charge ? 'Charge not entered' : item.stage === 'to_send' ? 'To pay once sent' : 'Not paid'}</p>
                    </div>
                  )}
                  <div className="flex shrink-0 flex-wrap items-center gap-1.5 xl:w-[360px] xl:justify-end">
                    {item.steps.map((step, index) => (
                      <PButton key={step.key} variant={index === 0 ? 'primary' : 'small'} onClick={() => router.post(step.url, {}, { preserveScroll: true })}>
                        {step.label}
                      </PButton>
                    ))}
                    {item.pay_url && (
                      <PButton variant="small" icon={IndianRupee} onClick={() => setPaying(item)}>
                        Mark paid
                      </PButton>
                    )}
                    {item.update_url && (
                      <PButton variant="small" icon={Pencil} aria-label={`Edit lab case for ${item.patient.name}`} onClick={() => setEditing(item)}>
                        Edit
                      </PButton>
                    )}
                  </div>
                </li>
              );
            })}
          </ul>
        )}
      </SectionCard>

      {editing && <EditDialog item={editing} labs={labs} showMoney={can.money} onClose={() => setEditing(null)} />}
      {paying && <PayDialog item={paying} methods={methods} onClose={() => setPaying(null)} />}
    </div>
  );
}

function EditDialog({ item, labs, showMoney, onClose }: { item: LabCase; labs: string[]; showMoney: boolean; onClose: () => void }) {
  const form = useForm({
    laboratory_name: item.lab ?? '',
    delivery_due_date: item.due ?? '',
    ...(showMoney ? { lab_charge: item.charge === null ? '' : String(item.charge) } : {}),
  });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.put(item.update_url as string, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <PatientDialog
      title={`${item.work} for ${item.patient.name}`}
      description={item.number}
      icon={Pencil}
      size="sm"
      busy={form.processing}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose}>
            Cancel
          </PButton>
          <PButton type="submit" variant="primary" form="lab-case" loading={form.processing}>
            Save
          </PButton>
        </>
      }
    >
      <form id="lab-case" onSubmit={submit} className="space-y-3">
        <Field label="Which lab" htmlFor="lab-name" error={form.errors.laboratory_name}>
          <Input id="lab-name" list="lab-names" value={form.data.laboratory_name} onChange={(event) => form.setData('laboratory_name', event.target.value)} placeholder="Name of the lab" />
          <datalist id="lab-names">
            {labs.map((lab) => (
              <option key={lab} value={lab} />
            ))}
          </datalist>
        </Field>
        <Field label="Due back on" htmlFor="lab-due" error={form.errors.delivery_due_date}>
          <Input id="lab-due" type="date" value={form.data.delivery_due_date} onChange={(event) => form.setData('delivery_due_date', event.target.value)} />
        </Field>
        {showMoney && (
          <Field label="Lab charges (₹)" htmlFor="lab-charge" error={form.errors.lab_charge}>
            <Input id="lab-charge" type="number" min={0} step="0.01" inputMode="decimal" value={form.data.lab_charge ?? ''} onChange={(event) => form.setData('lab_charge', event.target.value)} />
          </Field>
        )}
      </form>
    </PatientDialog>
  );
}

function PayDialog({ item, methods, onClose }: { item: LabCase; methods: string[]; onClose: () => void }) {
  const form = useForm({ payment_method: 'upi' });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.post(item.pay_url as string, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <PatientDialog
      title={`${money(item.charge)} paid to ${item.lab ?? 'the lab'}`}
      description="This only records the payment. It goes into Expenses, where it is approved like any other spending."
      icon={IndianRupee}
      tone="green"
      size="sm"
      busy={form.processing}
      onClose={onClose}
      footer={
        <>
          <PButton variant="ghost" onClick={onClose}>
            Cancel
          </PButton>
          <PButton type="submit" variant="primary" form="lab-pay" loading={form.processing}>
            Add to Expenses
          </PButton>
        </>
      }
    >
      <form id="lab-pay" onSubmit={submit}>
        <Field label="How it was paid" htmlFor="lab-method" error={form.errors.payment_method}>
          <Select id="lab-method" value={form.data.payment_method} onChange={(event) => form.setData('payment_method', event.target.value)} options={methods.map((method) => ({ value: method, label: METHOD_LABELS[method] ?? method }))} />
        </Field>
      </form>
    </PatientDialog>
  );
}
