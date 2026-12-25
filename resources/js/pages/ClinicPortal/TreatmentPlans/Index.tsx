import { useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { CheckCircle2, ClipboardList, Hourglass, PauseCircle, Printer, Search, Stethoscope, XCircle } from 'lucide-react';
import { clean, type PagedList } from '@/clinic/billing/BillingFrame';
import { BTN_SM, Chip, EmptyBlock, Hero, PButton, SectionCard, type Tone } from '@/clinic/patients/kit';
import { Figures, Pages, day, money } from '@/clinic/patients/records';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Input } from '@/clinic/ui/controls';

type View = 'waiting' | 'running' | 'paused' | 'completed' | 'dropped';

interface Plan {
  id: number;
  title: string;
  status: string;
  patient: { name: string; url: string };
  doctor: string | null;
  made_on: string | null;
  items_total: number;
  items_done: number;
  estimate: number | null;
  pending: number | null;
  reason: string | null;
  estimate_url: string;
}

/** `TreatmentPlanListController::index`: the server is the contract. */
interface Props {
  plans: PagedList<Plan>;
  counts: Record<View, number>;
  acceptance: { yes: number; answered: number } | null;
  filters: { view: View; q: string };
}

const TITLES: Record<View, string> = {
  waiting: 'Waiting for the patient to say yes',
  running: 'Treatment under way',
  paused: 'On hold',
  completed: 'Finished',
  dropped: 'Declined, cancelled or referred',
};
const STATUS: Record<string, [string, Tone]> = {
  draft: ['Being written', 'amber'],
  proposed: ['Waiting for yes', 'amber'],
  presented: ['Shown, waiting for yes', 'amber'],
  referred: ['Referred', 'violet'],
  accepted: ['Said yes', 'blue'],
  active: ['Under way', 'blue'],
  paused: ['On hold', 'violet'],
  completed: ['Finished', 'green'],
  declined: ['Declined', 'rose'],
  cancelled: ['Cancelled', 'rose'],
};

export default function TreatmentPlansIndex(props: Props) {
  return (
    <ClinicPortalShell title="Treatment plans">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ plans, counts, acceptance, filters }: Props) {
  const [q, setQ] = useState(filters.q);
  const show = (view: View, search = filters.q, page = 1) => router.get(window.location.pathname, clean({ view, q: search, ...(page > 1 ? { page: String(page) } : {}) }), { preserveState: true, preserveScroll: true });
  const find = (event: FormEvent) => {
    event.preventDefault();
    show(filters.view, q.trim());
  };

  return (
    <div className="space-y-4 pb-10">
      <Hero
        eyebrow="Clinical"
        title="Treatment plans"
        description={acceptance ? `${acceptance.yes} of ${acceptance.answered} patients who answered said yes to their plan.` : 'Every plan you may open, and where it stands.'}
        actions={
          counts.dropped > 0 && filters.view !== 'dropped' ? (
            <PButton icon={XCircle} onClick={() => show('dropped')}>
              Declined or cancelled ({counts.dropped})
            </PButton>
          ) : undefined
        }
      />

      <Figures
        label="Plan figures"
        items={[
          { label: 'Waiting for yes', value: counts.waiting, note: 'Call and explain', icon: Hourglass, tone: 'amber', onClick: () => show('waiting'), active: filters.view === 'waiting' },
          { label: 'Under way', value: counts.running, note: 'Sittings still left', icon: Stethoscope, tone: 'blue', onClick: () => show('running'), active: filters.view === 'running' },
          { label: 'On hold', value: counts.paused, note: 'Stopped for now', icon: PauseCircle, tone: 'violet', onClick: () => show('paused'), active: filters.view === 'paused' },
          { label: 'Finished', value: counts.completed, note: 'All dates', icon: CheckCircle2, tone: 'green', onClick: () => show('completed'), active: filters.view === 'completed' },
        ]}
      />

      <form role="search" onSubmit={find} className="apple-card flex flex-wrap items-center gap-2 rounded-[22px] p-4">
        <Input aria-label="Find a patient" placeholder="Patient name or mobile" value={q} onChange={(event) => setQ(event.target.value)} className="min-w-0 max-w-[420px] flex-1" />
        <PButton type="submit" variant="primary" icon={Search}>
          Find
        </PButton>
      </form>

      <SectionCard title={TITLES[filters.view]} icon={ClipboardList} tone="teal" count={plans.total || null} flush>
        {plans.data.length === 0 ? (
          <EmptyBlock icon={ClipboardList} title={filters.q ? 'No plan matches that name' : 'No plans here'}>
            A treatment plan is made during the patient’s dental consultation and then shows up here.
          </EmptyBlock>
        ) : (
          <ul className="divide-y divide-[#EEF4F3] border-t border-[#EEF4F3]">
            {plans.data.map((plan) => {
              const [label, tone] = STATUS[plan.status] ?? STATUS.proposed;

              return (
                <li key={plan.id} className="flex flex-col gap-3 px-4 py-3.5 sm:px-5 lg:flex-row lg:items-center">
                  <div className="min-w-0 flex-1">
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                      <Link href={plan.patient.url} className="break-words text-[14.5px] font-bold hover:text-[#0F766E] hover:underline">
                        {plan.patient.name}
                      </Link>
                      <Chip tone={tone}>{label}</Chip>
                    </p>
                    <p className="break-words text-[13.5px] font-semibold">{plan.title}</p>
                    <p className="text-[12.5px] text-[#6E6E73]">{[plan.doctor, plan.made_on ? `Made ${day(plan.made_on)}` : null, plan.reason].filter(Boolean).join(' · ')}</p>
                  </div>
                  <div className="w-full lg:w-48">
                    <p className="text-[12.5px] font-bold">
                      {plan.items_done} of {plan.items_total} treatments done
                    </p>
                    <span className="mt-1.5 block h-2 overflow-hidden rounded-full bg-[#E6F0EE]">
                      <span className="block h-full rounded-full bg-[#0F766E]" style={{ width: `${plan.items_total ? (plan.items_done / plan.items_total) * 100 : 0}%` }} />
                    </span>
                  </div>
                  {plan.estimate !== null && (
                    <div className="lg:w-36 lg:text-right">
                      <p className="text-[15px] font-bold tabular-nums">{money(plan.estimate)}</p>
                      <p className="text-[12px] text-[#6E6E73]">{plan.pending ? `${money(plan.pending)} still to do` : 'Estimate'}</p>
                    </div>
                  )}
                  <a href={plan.estimate_url} target="_blank" rel="noopener" className={BTN_SM}>
                    <Printer className="h-4 w-4" aria-hidden="true" /> Estimate
                  </a>
                </li>
              );
            })}
          </ul>
        )}
        <div className="px-4 pb-4 sm:px-5">
          <Pages page={plans.current_page} last={plans.last_page} onPage={(page) => show(filters.view, filters.q, page)} />
        </div>
      </SectionCard>
    </div>
  );
}
