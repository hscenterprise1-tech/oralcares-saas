import { CalendarClock, Check, LifeBuoy, Wallet } from 'lucide-react';
import { day } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { ButtonLink } from '@/clinic/ui/Button';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { formatMoney } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';

/** `SubscriptionPageController::index`: the server is the contract. */
interface Props {
  plan: { name: string; state: string | null; started_on: string | null; ends_on: string | null; days_left: number | null; monthly: number | null; monthly_includes_gst: boolean } | null;
  usage: { label: string; used: number; allowed: number | null }[];
  bills: { id: number; number: string; issued_on: string | null; amount: number; paid: number; status: string; payments: { on: string | null; amount: number; method: string | null; receipt: string | null }[] }[];
  includes: string[];
  links: { support: string };
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const STATES: Record<string, { text: string; tone: string }> = {
  paid: { text: 'Active', tone: 'bg-cx-green-bg text-cx-green-ink' },
  trial: { text: 'Free trial', tone: 'bg-[#E0EEFF] text-[#1D4ED8]' },
  grace: { text: 'Payment overdue', tone: 'bg-cx-amber-bg text-cx-amber-ink' },
  lapsed: { text: 'Ended', tone: 'bg-cx-rose-bg text-cx-rose-ink' },
};

export default function SubscriptionIndex(props: Props) {
  return (
    <ClinicPortalShell title="My plan">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ plan, usage, bills, includes, links }: Props) {
  const state = plan?.state ? STATES[plan.state] : undefined;

  return (
    <div className="w-full space-y-4 pb-10">
      <PageHeader
        className="mb-0"
        icon={Wallet}
        title="My plan"
        description="Your plan with OralCares, and how much of it you are using."
        actions={
          <ButtonLink href={links.support} tone="primary" icon={LifeBuoy}>
            Ask for a change
          </ButtonLink>
        }
      />

      <section className={cn(SURFACE, 'flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between')}>
        {plan ? (
          <>
            <div>
              <p className="flex flex-wrap items-center gap-2">
                <span className="text-[20px] font-bold text-cx-nav-ink">{plan.name}</span>
                {state && <span className={cn('rounded-full px-2.5 py-0.5 text-[12px] font-semibold', state.tone)}>{state.text}</span>}
              </p>
              <p className="mt-1 text-[13px] text-cx-text-2">
                {[plan.monthly ? `${formatMoney(plan.monthly)} a month${plan.monthly_includes_gst ? ' with GST' : ''}` : null, plan.started_on ? `Since ${day(plan.started_on)}` : null].filter(Boolean).join(' · ')}
              </p>
            </div>
            <div className="flex items-center gap-3 rounded-2xl bg-[#E6F6F5] px-4 py-3">
              <CalendarClock className="h-6 w-6 shrink-0 text-[#0F766E]" aria-hidden="true" />
              <div>
                <p className="text-[14px] font-bold text-cx-nav-ink">{plan.ends_on ? `Valid till ${day(plan.ends_on)}` : 'No end date set'}</p>
                {plan.days_left !== null && plan.ends_on && (
                  <p className="text-[12.5px] text-cx-text-2">
                    {plan.days_left} {plan.days_left === 1 ? 'day' : 'days'} left
                  </p>
                )}
              </div>
            </div>
          </>
        ) : (
          <p className="text-[14px] text-cx-text-2">No plan is set up for this clinic yet. Ask OralCares support.</p>
        )}
      </section>

      <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,230px),1fr))] gap-3">
        {usage.map((item) => {
          const full = item.allowed !== null && item.used >= item.allowed;
          const share = item.allowed ? Math.min(100, (item.used / item.allowed) * 100) : 0;

          return (
            <section key={item.label} className={cn(SURFACE, 'p-4')}>
              <p className="text-[13px] font-semibold text-cx-text-2">{item.label}</p>
              <p className="mt-1 text-[24px] font-bold tabular-nums text-cx-nav-ink">
                {item.used}
                {item.allowed !== null && <span className="text-[15px] font-semibold text-cx-text-2"> of {item.allowed} used</span>}
              </p>
              {item.allowed !== null && (
                <span className="mt-2 block h-2 overflow-hidden rounded-full bg-[#E6F0F3]">
                  <span className={cn('block h-full rounded-full', full ? 'bg-[#D97706]' : 'bg-gradient-to-r from-[#0F766E] to-[#0E7C93]')} style={{ width: `${share}%` }} />
                </span>
              )}
              <p className="mt-1.5 text-[12px] text-cx-text-2">{item.allowed === null ? 'No limit set' : full ? 'All used. Ask us to add more.' : `${item.allowed - item.used} left`}</p>
            </section>
          );
        })}
      </div>

      {bills.length > 0 && (
        <section aria-label="Payments to OralCares" className={cn(SURFACE, 'p-5')}>
          <h2 className="text-[15px] font-bold text-cx-nav-ink">Your bills and payments</h2>
          <ul className="mt-3 divide-y divide-cx-line/60">
            {bills.map((bill) => {
              const settled = bill.paid >= bill.amount && bill.amount > 0;

              return (
                <li key={bill.id} className="py-3">
                  <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <p className="text-[14px] font-bold text-cx-nav-ink">Bill {bill.number}</p>
                    <span className={cn('rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold', settled ? 'bg-cx-green-bg text-cx-green-ink' : bill.paid > 0 ? 'bg-cx-amber-bg text-cx-amber-ink' : 'bg-cx-rose-bg text-cx-rose-ink')}>
                      {settled ? 'Paid' : bill.paid > 0 ? `${formatMoney(bill.amount - bill.paid)} left to pay` : 'Not paid yet'}
                    </span>
                    <p className="ml-auto text-[14px] font-bold tabular-nums text-cx-nav-ink">{formatMoney(bill.amount)}</p>
                  </div>
                  <p className="text-[12.5px] text-cx-text-2">{bill.issued_on ? `Made on ${day(bill.issued_on)}` : 'Date not set'}</p>
                  {bill.payments.length > 0 && (
                    <ul className="mt-2 space-y-1">
                      {bill.payments.map((payment, index) => (
                        <li key={index} className="flex flex-wrap items-center gap-x-3 rounded-xl bg-[#F0FDF4] px-3 py-1.5 text-[12.5px] text-cx-nav-ink">
                          <span className="font-semibold tabular-nums">{formatMoney(payment.amount)}</span>
                          <span>{[payment.on ? `paid on ${day(payment.on)}` : null, payment.method, payment.receipt ? `receipt ${payment.receipt}` : null].filter(Boolean).join(' · ')}</span>
                        </li>
                      ))}
                    </ul>
                  )}
                </li>
              );
            })}
          </ul>
        </section>
      )}

      {includes.length > 0 && (
        <section className={cn(SURFACE, 'p-5')}>
          <h2 className="text-[15px] font-bold text-cx-nav-ink">Your plan includes</h2>
          <ul className="mt-3 flex flex-wrap gap-2">
            {includes.map((name) => (
              <li key={name} className="inline-flex items-center gap-1.5 rounded-full bg-[#E6F6F5] px-3 py-1.5 text-[13px] font-semibold text-[#0F766E]">
                <Check className="h-4 w-4" aria-hidden="true" /> {name}
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}
