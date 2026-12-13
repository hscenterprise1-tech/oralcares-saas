import { useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { CheckCircle2, ClipboardList, Hourglass, PauseCircle, Printer, Search, Stethoscope, XCircle } from 'lucide-react';
import { clean, day, Pager, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { SearchPill } from '@/clinic/ui/colourful';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { EmptyState } from '@/clinic/ui/states';
import { formatMoney } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { KpiCard } from '../CommandCenter/sections';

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

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const TITLES: Record<View, string> = {
  waiting: 'Waiting for the patient to say yes',
  running: 'Treatment under way',
  paused: 'On hold',
  completed: 'Finished',
  dropped: 'Declined, cancelled or referred',
};
const CHIP: Record<string, { text: string; tone: string }> = {
  draft: { text: 'Being written', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
  proposed: { text: 'Waiting for yes', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
  presented: { text: 'Shown, waiting for yes', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
  referred: { text: 'Referred', tone: 'bg-cx-violet-bg text-cx-violet-ink' },
  accepted: { text: 'Said yes', tone: 'bg-[#E0EEFF] text-[#1D4ED8]' },
  active: { text: 'Under way', tone: 'bg-[#E0EEFF] text-[#1D4ED8]' },
  paused: { text: 'On hold', tone: 'bg-cx-violet-bg text-cx-violet-ink' },
  completed: { text: 'Finished', tone: 'bg-cx-green-bg text-cx-green-ink' },
  declined: { text: 'Declined', tone: 'bg-cx-rose-bg text-cx-rose-ink' },
  cancelled: { text: 'Cancelled', tone: 'bg-cx-rose-bg text-cx-rose-ink' },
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
  const show = (view: View, search = filters.q) => router.get(window.location.pathname, clean({ view, q: search }), { preserveState: true, preserveScroll: true });
  const find = (event: FormEvent) => {
    event.preventDefault();
    show(filters.view, q.trim());
  };

  return (
    <div className="w-full space-y-4 pb-10">
      <PageHeader
        className="mb-0"
        icon={ClipboardList}
        title="Treatment plans"
        description={acceptance ? `${acceptance.yes} of ${acceptance.answered} patients who answered said yes to their plan.` : 'Every plan in the clinic and where it stands.'}
      />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <KpiCard tone="amber" icon={Hourglass} label="Waiting for yes" period="Now" description="Plans waiting for the patient" value={String(counts.waiting)} note="Call and explain" href={null} onSelect={() => show('waiting')} active={filters.view === 'waiting'} />
        <KpiCard tone="blue" icon={Stethoscope} label="Under way" period="Now" description="Plans under way" value={String(counts.running)} note="Sittings still left" href={null} onSelect={() => show('running')} active={filters.view === 'running'} />
        <KpiCard tone="violet" icon={PauseCircle} label="On hold" period="Now" description="Plans on hold" value={String(counts.paused)} note="Stopped for now" href={null} onSelect={() => show('paused')} active={filters.view === 'paused'} />
        <KpiCard tone="mint" icon={CheckCircle2} label="Finished" period="All dates" description="Finished plans" value={String(counts.completed)} note="Treatment done" href={null} onSelect={() => show('completed')} active={filters.view === 'completed'} />
      </div>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-[15px] font-bold text-cx-nav-ink">
          {TITLES[filters.view]} <span className="font-semibold text-cx-text-2">· {plans.total}</span>
        </h2>
        <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
          {counts.dropped > 0 && filters.view !== 'dropped' && (
            <Button tone="ghost" size="sm" icon={XCircle} onClick={() => show('dropped')}>
              Declined, cancelled or referred ({counts.dropped})
            </Button>
          )}
          <form role="search" onSubmit={find} className="flex w-full min-w-0 gap-2 sm:w-auto">
            <SearchPill label="Find a patient" placeholder="Patient name or mobile" value={q} onChange={setQ} className="min-w-0 sm:w-72" />
            <Button type="submit" tone="primary" icon={Search} className="!h-11 shrink-0">
              Find
            </Button>
          </form>
        </div>
      </div>

      {plans.data.length === 0 ? (
        <section className={cn(SURFACE, 'p-6')}>
          <EmptyState title={filters.q ? 'No plan matches that name' : 'No plans here'} description="A treatment plan is made during the patient’s dental consultation. It then shows up on this page." />
        </section>
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-cx-line/70')}>
          {plans.data.map((plan) => {
            const chip = CHIP[plan.status] ?? CHIP.proposed;

            return (
              <li key={plan.id} className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center">
                <div className="flex min-w-0 flex-1 items-start gap-3">
                  <PersonAvatar name={plan.patient.name} />
                  <div className="min-w-0">
                    <p className="flex flex-wrap items-center gap-x-2 gap-y-1">
                      <Link href={plan.patient.url} className="break-words text-[14.5px] font-bold text-cx-nav-ink hover:underline">
                        {plan.patient.name}
                      </Link>
                      <span className={cn('rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold', chip.tone)}>{chip.text}</span>
                    </p>
                    <p className="mt-0.5 break-words text-[13px] font-semibold text-cx-nav-ink">{plan.title}</p>
                    <p className="mt-0.5 text-[12.5px] text-cx-text-2">{[plan.doctor, plan.made_on ? `Made ${day(plan.made_on)}` : null, plan.reason].filter(Boolean).join(' · ')}</p>
                  </div>
                </div>

                <div className="w-full lg:w-44">
                  <p className="text-[12.5px] font-semibold text-cx-nav-ink">
                    {plan.items_done} of {plan.items_total} treatments done
                  </p>
                  <span className="mt-1.5 block h-2 overflow-hidden rounded-full bg-[#E6F0F3]">
                    <span className="block h-full rounded-full bg-gradient-to-r from-[#0F766E] to-[#0E7C93]" style={{ width: `${plan.items_total ? (plan.items_done / plan.items_total) * 100 : 0}%` }} />
                  </span>
                </div>

                {plan.estimate !== null && (
                  <div className="lg:w-36 lg:text-right">
                    <p className="text-[16px] font-bold tabular-nums text-cx-nav-ink">{formatMoney(plan.estimate)}</p>
                    <p className="text-[12px] text-cx-text-2">{plan.pending ? `${formatMoney(plan.pending)} still to do` : 'Estimate'}</p>
                  </div>
                )}

                {/* A printable page of its own, so a plain link in a new tab. */}
                <a href={plan.estimate_url} target="_blank" rel="noopener" className="inline-flex min-h-9 w-fit shrink-0 items-center gap-1.5 rounded-full border border-[#D6E7EC] bg-white px-3.5 text-[13px] font-semibold text-cx-nav-ink hover:bg-[#E6F6F5]">
                  <Printer className="h-4 w-4" aria-hidden="true" /> Estimate
                </a>
              </li>
            );
          })}
        </ul>
      )}
      <Pager page={plans} query={{ view: filters.view, q: filters.q }} />
    </div>
  );
}
