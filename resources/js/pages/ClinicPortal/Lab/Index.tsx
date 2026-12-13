import { useState, type FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { CheckCircle2, FlaskConical, IndianRupee, Microscope, PackageCheck, Pencil, Send } from 'lucide-react';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button, ButtonLink, IconButton } from '@/clinic/ui/Button';
import { Field, Input, Select } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { EmptyState } from '@/clinic/ui/states';
import { cn } from '@/lib/utils';
import { KpiCard } from '../CommandCenter/sections';
import { day, money } from '../Patients/components/patient360/v2/ui';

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

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const METHOD_LABELS: Record<string, string> = { cash: 'Cash', upi: 'UPI', card: 'Card', bank: 'Bank transfer', cheque: 'Cheque' };
const TITLES: Record<Filter, string> = {
  open: 'All open cases',
  to_send: 'Not sent to the lab yet',
  at_lab: 'With the lab',
  to_fit: 'Arrived, waiting to be fitted',
  owed: 'Lab bills not paid yet',
  done: 'Fitted cases',
};

function status(item: LabCase): { text: string; tone: string } {
  if (item.late_days > 0) {
    return { text: `Late by ${item.late_days} ${item.late_days === 1 ? 'day' : 'days'}`, tone: 'bg-cx-rose-bg text-cx-rose-ink' };
  }

  return {
    to_send: { text: 'Not sent yet', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
    at_lab: { text: 'At the lab', tone: 'bg-[#E0EEFF] text-[#1D4ED8]' },
    to_fit: { text: item.trial ?? 'Arrived', tone: 'bg-cx-violet-bg text-cx-violet-ink' },
    done: { text: 'Fitted', tone: 'bg-cx-green-bg text-cx-green-ink' },
  }[item.stage];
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
    <div className="w-full space-y-4 pb-10">
      <PageHeader
        className="mb-0"
        icon={Microscope}
        title="Lab work"
        description="Crowns, bridges and dentures with your labs: where each one is, when it is due and what is owed."
        actions={
          links.tests ? (
            <ButtonLink href={links.tests} tone="secondary" icon={FlaskConical}>
              Tests &amp; X-rays
            </ButtonLink>
          ) : undefined
        }
      />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <KpiCard tone="amber" icon={Send} label="To send" period="Now" description="Cases not sent to the lab yet" value={String(of('to_send').length)} note="Ordered, still in the clinic" href={null} onSelect={() => pick('to_send')} active={filter === 'to_send'} />
        <KpiCard tone="blue" icon={Microscope} label="At the lab" period="Now" description="Cases with a lab" value={String(of('at_lab').length)} note={late > 0 ? `${late} late` : 'None late'} href={null} onSelect={() => pick('at_lab')} active={filter === 'at_lab'} />
        <KpiCard tone="violet" icon={PackageCheck} label="Arrived" period="Now" description="Cases arrived and waiting to be fitted" value={String(of('to_fit').length)} note="Book the patient to fit it" href={null} onSelect={() => pick('to_fit')} active={filter === 'to_fit'} />
        {owed ? (
          <KpiCard tone="rose" icon={IndianRupee} label="To pay the labs" shortLabel="To pay" period="All dates" description="Lab bills not paid yet" value={money(owed.amount)} note={`${owed.ids.length} ${owed.ids.length === 1 ? 'bill' : 'bills'}`} href={null} onSelect={() => pick('owed')} active={filter === 'owed'} />
        ) : (
          <KpiCard tone="mint" icon={CheckCircle2} label="Fitted" period="Last 60 days" description="Cases fitted in the last 60 days" value={String(of('done').length)} note="Finished work" href={null} onSelect={() => pick('done')} active={filter === 'done'} />
        )}
      </div>

      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-[15px] font-bold text-cx-nav-ink">
          {TITLES[filter]} <span className="font-semibold text-cx-text-2">· {shown.length}</span>
        </h2>
        <div className="flex gap-2">
          {filter !== 'open' && (
            <Button tone="ghost" size="sm" onClick={() => setFilter('open')}>
              All open
            </Button>
          )}
          {filter !== 'done' && of('done').length > 0 && (
            <Button tone="ghost" size="sm" onClick={() => setFilter('done')}>
              Fitted ({of('done').length})
            </Button>
          )}
        </div>
      </div>

      {shown.length === 0 ? (
        <section className={cn(SURFACE, 'p-6')}>
          <EmptyState title="Nothing here" description="A lab case is ordered from the patient’s consultation, under Lab work. It then shows up on this page." />
        </section>
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-cx-line/70')}>
          {shown.map((item) => {
            const state = status(item);

            return (
              <li key={item.id} className="flex flex-col gap-3 p-4 xl:flex-row xl:items-center">
                <div className="flex min-w-0 flex-1 items-start gap-3">
                  <PersonAvatar name={item.patient.name} />
                  <div className="min-w-0">
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                      <Link href={item.patient.url} className="break-words text-[14.5px] font-bold text-cx-nav-ink hover:underline">
                        {item.patient.name}
                      </Link>
                      <span className={cn('rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold', state.tone)}>{state.text}</span>
                    </p>
                    <p className="mt-0.5 text-[13px] font-semibold text-cx-nav-ink">
                      {[item.work, item.teeth.length ? `Tooth ${item.teeth.join(', ')}` : null, item.material, item.shade ? `Shade ${item.shade}` : null].filter(Boolean).join(' · ')}
                    </p>
                    <p className="mt-0.5 text-[12.5px] text-cx-text-2">
                      {[item.lab ?? 'Lab not chosen', item.doctor, item.due ? `Due ${day(item.due)}` : 'No due date', item.number].filter(Boolean).join(' · ')}
                    </p>
                  </div>
                </div>

                {can.money && (
                  <div className="shrink-0 pl-[52px] xl:w-40 xl:pl-0 xl:text-right">
                    <p className="text-[15px] font-bold tabular-nums text-cx-nav-ink">{item.charge ? money(item.charge) : '—'}</p>
                    <p className="text-[12px] text-cx-text-2">
                      {item.payment === 'paid' ? 'Paid' : item.payment === 'waiting_approval' ? 'In Expenses, to approve' : !item.charge ? 'Charge not entered' : item.stage === 'to_send' ? 'To pay once sent' : 'Not paid'}
                    </p>
                  </div>
                )}

                <div className="flex shrink-0 flex-wrap items-center gap-2 sm:pl-[52px] xl:w-[370px] xl:justify-end xl:pl-0">
                  {item.steps.map((step, index) => (
                    <Button key={step.key} size="sm" tone={index === 0 ? 'primary' : 'secondary'} onClick={() => router.post(step.url, {}, { preserveScroll: true })}>
                      {step.label}
                    </Button>
                  ))}
                  {item.pay_url && (
                    <Button size="sm" tone="secondary" icon={IndianRupee} onClick={() => setPaying(item)}>
                      Mark paid
                    </Button>
                  )}
                  {item.update_url && <IconButton icon={Pencil} label={`Edit lab case for ${item.patient.name}`} tone="secondary" onClick={() => setEditing(item)} />}
                </div>
              </li>
            );
          })}
        </ul>
      )}

      {editing && <EditDialog item={editing} labs={labs} money={can.money} onClose={() => setEditing(null)} />}
      {paying && <PayDialog item={paying} methods={methods} onClose={() => setPaying(null)} />}
    </div>
  );
}

function EditDialog({ item, labs, money: showMoney, onClose }: { item: LabCase; labs: string[]; money: boolean; onClose: () => void }) {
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
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title={`${item.work} for ${item.patient.name}`}
      description={item.number}
      size="sm"
      footer={
        <>
          <Button tone="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" tone="primary" form="lab-case" loading={form.processing}>
            Save
          </Button>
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
    </Modal>
  );
}

function PayDialog({ item, methods, onClose }: { item: LabCase; methods: string[]; onClose: () => void }) {
  const form = useForm({ payment_method: 'upi' });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    form.post(item.pay_url as string, { preserveScroll: true, onSuccess: onClose });
  };

  return (
    <Modal
      open
      onOpenChange={(open) => !open && onClose()}
      title={`${money(item.charge)} paid to ${item.lab ?? 'the lab'}`}
      description="This only records the payment. It goes into Expenses, where it is approved like any other spending."
      size="sm"
      footer={
        <>
          <Button tone="secondary" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" tone="primary" form="lab-pay" loading={form.processing}>
            Add to Expenses
          </Button>
        </>
      }
    >
      <form id="lab-pay" onSubmit={submit}>
        <Field label="How it was paid" htmlFor="lab-method" error={form.errors.payment_method}>
          <Select id="lab-method" value={form.data.payment_method} onChange={(event) => form.setData('payment_method', event.target.value)} options={methods.map((method) => ({ value: method, label: METHOD_LABELS[method] ?? method }))} />
        </Field>
      </form>
    </Modal>
  );
}
