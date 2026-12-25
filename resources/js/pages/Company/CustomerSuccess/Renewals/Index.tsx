import React, { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowUpRight, CalendarClock, IndianRupee, RefreshCw, Search } from 'lucide-react';
import {
  CrmAvatar,
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFilterBar,
  CrmPageHead,
  CrmPagination,
  CrmSelect,
  csToneHex,
  inkOf,
  inr,
  washStyle,
  type CsStatusTone,
  type PaginatorLink,
} from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { BillModal, PayModal, type BillKind, type OrderRow, type PlanChoice } from '../components/Billing';
import { CustomerSuccessShell } from '../components/CustomerSuccessShell';
import { accountHref, money } from '../components/care';

/*
 * Renewals: the paid contracts to renew, soonest first.
 *
 * Four periods say how much is coming and when; choosing one lists those
 * contracts below. Every contract is the same card, so any number of them reads
 * the same way, a page at a time. Renewing raises a bill; the end date moves by
 * itself when it is paid.
 */

type PeriodKey = 'overdue' | '0-30' | '31-90' | 'later';

interface Period {
  key: PeriodKey;
  count: number;
  mrr: number;
}

interface Contract {
  id: number;
  organizationId: number;
  companyName: string;
  planName: string;
  planId?: number | null;
  mrrRaw?: number | null;
  renewalDate: string | null;
  daysToRenewal: number;
  accountManager?: { name: string } | null;
}

interface Props {
  periods: Period[];
  renewals: Contract[];
  eligibleOwners?: Array<{ id: number; name: string }>;
  paginator?: { links?: PaginatorLink[]; from?: number | null; to?: number | null; total?: number };
  metrics?: { retention_rate: number | null; retention_sample_size: number; retention_available: boolean };
  filters?: { search?: string; horizon?: string; owner_id?: string | number };
  plans?: PlanChoice[];
  gstFactor?: number;
  orders?: OrderRow[];
  can?: { manageContract?: boolean };
}

const PERIOD: Record<PeriodKey, { title: string; tone: CsStatusTone; empty: string }> = {
  overdue: { title: 'Overdue', tone: 'bad', empty: 'Nothing is past its date' },
  '0-30': { title: 'Next 30 days', tone: 'warn', empty: 'Nothing ends in the next 30 days' },
  '31-90': { title: '31 to 90 days', tone: 'info', empty: 'Nothing ends in 31 to 90 days' },
  later: { title: 'After 90 days', tone: 'good', empty: 'Nothing ends after 90 days' },
};

const TERMS = [1, 3, 6, 12, 24, 36];

/** How soon a contract ends, as the one big figure on its card. */
function timeLeft(days: number): { figure: string; words: string; tone: CsStatusTone } {
  if (days < 0) return { figure: String(Math.abs(days)), words: Math.abs(days) === 1 ? 'day overdue' : 'days overdue', tone: 'bad' };
  if (days === 0) return { figure: 'Today', words: 'it ends', tone: 'warn' };

  return { figure: String(days), words: days === 1 ? 'day left' : 'days left', tone: days <= 30 ? 'warn' : days <= 90 ? 'info' : 'good' };
}

export default function Renewals({ periods = [], renewals = [], eligibleOwners = [], paginator, metrics, filters = {}, plans = [], gstFactor, orders = [], can = {} }: Props) {
  const [search, setSearch] = useState(filters.search ?? '');
  const [period, setPeriod] = useState<string>(filters.horizon ?? 'all');
  const [selected, setSelected] = useState<number[]>([]);
  const [months, setMonths] = useState('12');
  const [renewing, setRenewing] = useState(false);
  const [bill, setBill] = useState<{ kind: BillKind; row: Contract } | null>(null);
  const [paying, setPaying] = useState<OrderRow | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  useEffect(() => setPeriod(filters.horizon ?? 'all'), [filters.horizon]);
  useEffect(() => () => clearTimeout(timer.current), []);
  /* A choice made on one page of contracts does not carry to another. */
  useEffect(() => setSelected([]), [renewals]);

  const everything = periods.reduce((sum, entry) => sum + entry.count, 0);
  const filtered = Boolean(filters.search || filters.owner_id);
  const manage = Boolean(can.manageContract);

  const apply = (changes: Record<string, string | undefined>) => {
    const next: Record<string, string> = {};
    Object.entries({ search, horizon: period, owner_id: filters.owner_id ? String(filters.owner_id) : undefined, ...changes }).forEach(([key, value]) => {
      if (value && value !== 'all') next[key] = value;
    });

    router.get('/company/customer-success/renewals', next, {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      only: ['renewals', 'paginator', 'periods', 'filters', 'orders'],
    });
  };

  const choose = (key: PeriodKey) => {
    const next = period === key ? 'all' : key;
    setPeriod(next);
    apply({ horizon: next });
  };

  const toggle = (id: number) => setSelected((held) => (held.includes(id) ? held.filter((other) => other !== id) : [...held, id]));

  const bulkRenew = () => {
    if (selected.length === 0) return;

    setRenewing(true);
    router.post(
      '/company/customer-success/subscriptions/bill-renewals',
      { ids: selected, months: Number(months) || 12 },
      { preserveScroll: true, onSuccess: () => setSelected([]), onFinish: () => setRenewing(false) },
    );
  };

  const allChosen = renewals.length > 0 && selected.length === renewals.length;

  return (
    <CustomerSuccessShell title="Renewals">
      <CrmPageHead
        eyebrow="Customers"
        title="Renewals"
        description={
          metrics?.retention_available && metrics.retention_rate !== null
            ? `Paid contracts, soonest first. ${Math.round(metrics.retention_rate)}% of the ${metrics.retention_sample_size} due in the last 12 months were renewed.`
            : 'Paid contracts, soonest first. Choose a period to see only those.'
        }
      />

      <div className="space-y-4 pb-16">
        <div className="grid grid-cols-2 gap-2.5 lg:grid-cols-4 lg:gap-3">
          {periods.map((entry) => {
            const meta = PERIOD[entry.key];
            const hue = csToneHex(meta.tone);
            const active = period === entry.key;

            return (
              <button
                key={entry.key}
                type="button"
                aria-pressed={active}
                onClick={() => choose(entry.key)}
                className={cn(
                  'flex min-w-0 flex-col rounded-[18px] p-3 text-left transition-shadow focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-ovs-crm-ink/25',
                  active ? 'text-white shadow-ovs-crmCard' : 'shadow-ovs-crmPanel hover:shadow-ovs-crmCard',
                )}
                style={active ? { background: `linear-gradient(145deg, ${hue}, color-mix(in srgb, ${hue} 55%, #08162B))` } : washStyle(hue, 12)}
              >
                <span className={cn('truncate text-[13px] font-semibold', ! active && 'text-ovs-crm-text-primary')}>{meta.title}</span>
                <span className={cn('mt-1 text-[26px] font-light leading-none tracking-[-0.05em] tabular-nums', ! active && 'text-ovs-crm-text-primary')}>{entry.count}</span>
                <span className="mt-1 truncate text-[12px] tabular-nums" style={active ? undefined : { color: inkOf(hue) }}>
                  {entry.count === 0 ? 'No contracts' : `${money(entry.mrr)} a month`}
                </span>
              </button>
            );
          })}
        </div>

        <CrmFilterBar
          searchValue={search}
          onSearchChange={(value) => {
            setSearch(value);
            clearTimeout(timer.current);
            timer.current = setTimeout(() => apply({ search: value }), 300);
          }}
          searchPlaceholder="Search a customer"
          filters={
            eligibleOwners.length > 0
              ? [{ key: 'owner_id', label: 'Owner', value: filters.owner_id ? String(filters.owner_id) : 'all', options: [{ value: 'all', label: 'Any owner' }, ...eligibleOwners.map((person) => ({ value: String(person.id), label: person.name }))] }]
              : []
          }
          onFilterChange={(key, value) => apply({ [key]: value })}
          onClearAll={() => {
            setSearch('');
            setPeriod('all');
            router.get('/company/customer-success/renewals', {}, { preserveState: true, preserveScroll: true, replace: true });
          }}
          resultCount={paginator?.total ?? renewals.length}
          resultNoun="contract"
          actions={
            manage && renewals.length > 1 ? (
              <CrmButton size="sm" onClick={() => setSelected(allChosen ? [] : renewals.map((row) => row.id))}>
                {allChosen ? 'Choose none' : 'Choose all on this page'}
              </CrmButton>
            ) : undefined
          }
        />

        {renewals.length === 0 ? (
          <CrmCard plain className="!p-3">
            <CrmEmpty
              icon={filtered ? Search : CalendarClock}
              hue={csToneHex(filtered ? 'neutral' : 'good')}
              title={filtered ? 'No contract matches' : everything === 0 ? 'No paid contracts yet' : (PERIOD[period as PeriodKey]?.empty ?? 'No contracts')}
              description={filtered ? 'Try another name or owner.' : everything === 0 ? 'A contract appears here as soon as a deal is won.' : undefined}
            />
          </CrmCard>
        ) : (
          <ul className="grid auto-rows-fr grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
            {renewals.map((row) => {
              const when = timeLeft(row.daysToRenewal);
              const hue = csToneHex(when.tone);
              const owner = row.accountManager?.name && row.accountManager.name !== 'Unassigned' ? row.accountManager.name : 'No owner';
              const chosen = selected.includes(row.id);
              const waiting = orders.find((order) => order.subscription_id === row.id && order.status === 'awaiting_payment');
              const booked = orders.find((order) => order.subscription_id === row.id && order.status === 'scheduled');

              return (
                <li key={row.id} className="min-w-0">
                  <article className={cn('flex h-full min-w-0 flex-col rounded-[26px] bg-white p-4 shadow-ovs-crmPanel', chosen && 'ring-2 ring-ovs-crm-ink')}>
                    <div className="flex min-w-0 items-center gap-2.5">
                      <CrmAvatar name={row.companyName} size="sm" />
                      <div className="min-w-0 flex-1">
                        <Link href={accountHref(row.organizationId, 'contract')} title={row.companyName} className="block truncate text-[14px] font-semibold leading-[19px] text-ovs-crm-text-primary hover:underline">
                          {row.companyName}
                        </Link>
                        <span className="block truncate text-[12px] leading-[16px] text-ovs-crm-text-secondary" title={booked ? booked.title : `${row.planName} · ${owner}`}>
                          {booked ? booked.title : `${row.planName} · ${owner}`}
                        </span>
                      </div>
                      {manage && (
                        <label className="grid h-9 w-9 shrink-0 cursor-pointer place-items-center rounded-full hover:bg-ovs-crm-surface-inset">
                          <input type="checkbox" checked={chosen} onChange={() => toggle(row.id)} className="h-4 w-4 rounded" />
                          <span className="sr-only">Choose {row.companyName}</span>
                        </label>
                      )}
                    </div>

                    <div className="mt-3 flex items-end justify-between gap-3 rounded-[18px] px-3.5 py-3" style={washStyle(hue, 12)}>
                      <p className="min-w-0">
                        <span className="block text-[30px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">{when.figure}</span>
                        <span className="mt-1 block truncate text-[12px] font-semibold" style={{ color: inkOf(hue) }}>
                          {when.words}
                        </span>
                      </p>
                      <p className="min-w-0 text-right">
                        <span className="block truncate text-[15px] font-semibold leading-[19px] tabular-nums text-ovs-crm-text-primary">
                          {row.mrrRaw === null || row.mrrRaw === undefined ? 'No price' : `${inr(row.mrrRaw)} / mo`}
                        </span>
                        <span className="mt-1 block truncate text-[12px] tabular-nums text-ovs-crm-text-secondary">{row.renewalDate}</span>
                      </p>
                    </div>

                    {manage &&
                      (waiting ? (
                        <div className="mt-auto pt-3">
                          <p className="mb-2 truncate text-[12px] font-semibold text-ovs-crm-text-primary" title={waiting.title}>
                            {waiting.title} · {waiting.balance !== null ? `${inr(waiting.balance)} to be paid` : 'to be paid'}
                          </p>
                          {waiting.can_pay ? (
                            <CrmButton tone="primary" size="sm" icon={IndianRupee} className="w-full justify-center" onClick={() => setPaying(waiting)}>
                              Record payment
                            </CrmButton>
                          ) : (
                            <CrmButton size="sm" href={accountHref(row.organizationId, 'contract')} className="w-full justify-center">
                              Open the bill
                            </CrmButton>
                          )}
                        </div>
                      ) : (
                        <div className="mt-auto flex gap-2 pt-3">
                          <CrmButton tone="primary" size="sm" icon={RefreshCw} className="flex-1 justify-center" onClick={() => setBill({ kind: 'renewal', row })}>
                            Renew
                          </CrmButton>
                          <CrmButton size="sm" icon={ArrowUpRight} className="flex-1 justify-center" onClick={() => setBill({ kind: 'plan', row })}>
                            Change plan
                          </CrmButton>
                        </div>
                      ))}
                  </article>
                </li>
              );
            })}
          </ul>
        )}

        {paginator && (paginator.total ?? 0) > renewals.length && <CrmPagination links={paginator.links ?? []} from={paginator.from} to={paginator.to} total={paginator.total} />}

        {manage && selected.length > 0 && (
          <div className="sticky bottom-3 z-20 flex flex-wrap items-center justify-center gap-3 rounded-[24px] bg-white p-3 shadow-ovs-crmCard">
            <span className="text-[13px] font-semibold text-ovs-crm-text-primary">{selected.length} chosen</span>
            <CrmSelect value={months} onValueChange={setMonths} aria-label="How long to add" className="w-40">
              {TERMS.map((term) => (
                <option key={term} value={String(term)}>
                  {term} {term === 1 ? 'month' : 'months'}
                </option>
              ))}
            </CrmSelect>
            <CrmButton tone="primary" icon={RefreshCw} onClick={bulkRenew} loading={renewing}>
              Make {selected.length} {selected.length === 1 ? 'bill' : 'bills'}
            </CrmButton>
            <CrmButton tone="ghost" onClick={() => setSelected([])}>
              Clear
            </CrmButton>
            <span className="basis-full text-center text-[11.5px] text-ovs-crm-text-muted">Each end date moves when its bill is paid. Plan and price stay as they are.</span>
          </div>
        )}
      </div>

      <BillModal
        kind={bill?.kind ?? null}
        contract={
          bill
            ? { id: bill.row.id, account: bill.row.companyName, planId: bill.row.planId ?? null, mrr: bill.row.mrrRaw ?? null, daysLeft: bill.row.daysToRenewal, endsAt: bill.row.renewalDate }
            : null
        }
        plans={plans}
        gstFactor={gstFactor}
        onClose={() => setBill(null)}
      />
      <PayModal order={paying} onClose={() => setPaying(null)} />
    </CustomerSuccessShell>
  );
}
