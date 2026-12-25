import React, { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, CheckCircle2, Clock, IndianRupee, ReceiptText, Wallet } from 'lucide-react';
import { FinanceShell } from './components/FinanceShell';
import { useCanReach } from '@/pages/Company/design/useCanReach';
import {
  CrmAvatar,
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFigureCard,
  CrmFilterBar,
  CrmInput,
  CrmPageHead,
  CrmPagination,
  CrmStatusPill,
  CrmTabs,
  csToneHex,
  inkOf,
  inr,
  washStyle,
  type PaginatorLink,
} from '@/pages/Company/design';
import { ReceivePaymentModal, type PayTarget } from '../components/ReceivePaymentModal';
import { VoidPaymentModal, type VoidTarget } from './components/VoidPaymentModal';

/*
 * Payments: the one home for money. "To collect" is every agreed bill not yet
 * paid, a sale, a renewal, an upgrade or an add-on; "Received" is what came in.
 */

interface Due {
  id: number;
  number: string;
  customer: string;
  customer_id: number | null;
  lead_id: number | null;
  what: string;
  kind: string;
  total: number;
  received: number;
  balance: number;
  due_on: string | null;
  is_late: boolean;
  can_pay: boolean;
}

interface PaymentItem {
  id: number;
  transaction_reference: string;
  amount: number;
  payment_type?: string;
  payment_id: number | null;
  is_voided: boolean;
  can_void: boolean;
  payment_method: string;
  paid_at: string;
  payer: string | null;
  method_label: string;
  commercial_invoice?: { id: number; invoice_number: string } | null;
}

interface Paged {
  links?: PaginatorLink[];
  from?: number | null;
  to?: number | null;
  total?: number;
}

interface Props {
  view: 'due' | 'received';
  due: { rows: Due[]; paginator: Paged; totals: { count: number; amount: number; late: number; late_amount: number } };
  payments: Paged & { data: PaymentItem[] };
  filters: { search?: string; payment_method?: string; month?: string; from?: string; to?: string };
  kpi: { total_collected: number; this_month: number; transactions_count: number };
  methods?: Array<{ value: string; label: string }>;
  can?: { void: boolean };
}

const shortDate = (iso: string | null | undefined) => {
  if (! iso) return '—';
  const date = new Date(iso);

  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
};

const GRID = 'grid auto-rows-fr grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4';

export default function PaymentsWorkspace({ view, due, payments, filters = {}, kpi, methods = [], can }: Props) {
  const canReach = useCanReach();
  const [search, setSearch] = useState(filters.search ?? '');
  const [shown, setShown] = useState(view);
  const [paying, setPaying] = useState<PayTarget | null>(null);
  const [voiding, setVoiding] = useState<VoidTarget | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  useEffect(() => setShown(view), [view]);
  useEffect(() => () => clearTimeout(timer.current), []);

  const apply = (changes: Record<string, string | undefined>) => {
    const next: Record<string, string> = {};
    Object.entries({ view: shown, search: search || undefined, payment_method: filters.payment_method, month: filters.month, from: filters.from, to: filters.to, ...changes }).forEach(([key, value]) => {
      if (value && value !== 'all') next[key] = value;
    });

    router.get('/company/finance/payments', next, { preserveState: true, preserveScroll: true, replace: true });
  };

  const { totals } = due;

  return (
    <FinanceShell title="Payments">
      <CrmPageHead eyebrow="Finance" title="Payments" description="What is still to be collected, and what has come in." />

      <div className="space-y-4 pb-16">
        <div className="grid grid-cols-2 gap-2.5 sm:gap-3 lg:grid-cols-4">
          <CrmFigureCard icon={Wallet} label="To collect" value={inr(totals.amount, { compact: true })} hint={`${totals.count} ${totals.count === 1 ? 'bill' : 'bills'}`} href="/company/finance/payments?view=due" hue={csToneHex('warn')} />
          <CrmFigureCard icon={AlertTriangle} label="Past its date" value={inr(totals.late_amount, { compact: true })} hint={`${totals.late} ${totals.late === 1 ? 'bill' : 'bills'} late`} href="/company/finance/payments?view=due" hue={csToneHex(totals.late > 0 ? 'bad' : 'good')} />
          <CrmFigureCard icon={Clock} label="This month" value={inr(kpi.this_month, { compact: true })} hint="Received this month" href="/company/finance/payments?view=received" hue={csToneHex('info')} />
          <CrmFigureCard icon={CheckCircle2} label="All received" value={inr(kpi.total_collected, { compact: true })} hint={`${kpi.transactions_count} payments`} href="/company/finance/payments?view=received" hue={csToneHex('good')} />
        </div>

        <CrmTabs
          tabs={[
            { key: 'due', label: 'To collect', count: totals.count },
            { key: 'received', label: 'Received', count: kpi.transactions_count },
          ]}
          value={shown}
          onChange={(key) => {
            setShown(key as 'due' | 'received');
            apply({ view: key });
          }}
        />

        <CrmFilterBar
          searchValue={search}
          onSearchChange={(value) => {
            setSearch(value);
            clearTimeout(timer.current);
            timer.current = setTimeout(() => apply({ search: value || undefined }), 300);
          }}
          searchPlaceholder={shown === 'due' ? 'Search a customer' : 'Search reference or customer'}
          filters={
            shown === 'received'
              ? [{ key: 'payment_method', label: 'Method', value: filters.payment_method ?? 'all', options: [{ value: 'all', label: 'All methods' }, ...methods] }]
              : []
          }
          onFilterChange={(key, value) => apply({ [key]: value })}
          actions={
            shown === 'received' ? (
              <CrmInput type="month" value={filters.month ?? ''} onChange={(event) => apply({ month: event.target.value || undefined })} aria-label="Filter by month" className="w-auto" />
            ) : undefined
          }
        />

        {shown === 'received' && (filters.from || filters.to) && (
          <p className="mb-3 flex flex-wrap items-center gap-2 text-[12.5px] text-ovs-crm-text-secondary" role="status">
            Showing payments received {filters.from ? `from ${filters.from}` : ''} {filters.to ? `to ${filters.to}` : ''}.
            <button type="button" className="font-semibold underline" onClick={() => apply({ from: undefined, to: undefined })}>
              Show all dates
            </button>
          </p>
        )}

        {shown === 'due' ? (
          due.rows.length === 0 ? (
            <CrmCard plain className="!p-3">
              <CrmEmpty
                icon={CheckCircle2}
                hue={csToneHex('good')}
                title={filters.search ? 'No bill matches' : 'Nothing to collect'}
                description={filters.search ? 'Try another name.' : 'Bills appear here as soon as they are agreed: sales, renewals, upgrades and add-ons.'}
              />
            </CrmCard>
          ) : (
            <>
              <ul className={GRID}>
                {due.rows.map((row) => {
                  const hue = csToneHex(row.is_late ? 'bad' : 'warn');
                  const open = row.customer_id ? `/company/customer-success/accounts/${row.customer_id}?tab=contract` : `/company/crm/leads/${row.lead_id}`;
                  /* A bill raised on a deal links to the deal only for a reader who may open deals. */
                  const canOpen = canReach(open);

                  return (
                    <li key={row.id} className="min-w-0">
                      <article className="flex h-full min-w-0 flex-col rounded-[26px] bg-white p-4 shadow-ovs-crmPanel">
                        <div className="flex min-w-0 items-center gap-2.5">
                          <CrmAvatar name={row.customer} size="sm" />
                          <div className="min-w-0 flex-1">
                            {canOpen ? (
                              <Link href={open} title={row.customer} className="block truncate text-[14px] font-semibold leading-[19px] text-ovs-crm-text-primary hover:underline">
                                {row.customer}
                              </Link>
                            ) : (
                              <span title={row.customer} className="block truncate text-[14px] font-semibold leading-[19px] text-ovs-crm-text-primary">
                                {row.customer}
                              </span>
                            )}
                            <span className="block truncate text-[12px] leading-[16px] text-ovs-crm-text-secondary" title={row.what}>
                              {row.what}
                            </span>
                          </div>
                        </div>

                        <div className="mt-3 rounded-[18px] px-3.5 py-3" style={washStyle(hue, 12)}>
                          <span className="block text-[28px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">{inr(row.balance)}</span>
                          <span className="mt-1.5 block truncate text-[12px] font-semibold" style={{ color: inkOf(hue) }}>
                            {row.received > 0 ? `${inr(row.received)} of ${inr(row.total)} received` : row.is_late ? 'Past its date' : 'Waiting'}
                          </span>
                        </div>

                        <p className="mt-2.5 flex justify-between gap-2 text-[12px] text-ovs-crm-text-secondary">
                          <span className="truncate">{row.number}</span>
                          <span className="shrink-0 tabular-nums">{row.due_on ? `Due ${row.due_on}` : 'No due date'}</span>
                        </p>

                        <div className="mt-auto flex gap-2 pt-3">
                          {row.can_pay ? (
                            <CrmButton
                              tone="primary"
                              size="sm"
                              icon={IndianRupee}
                              className="flex-1 justify-center"
                              onClick={() => setPaying({ key: row.id, url: `/company/finance/payments/${row.id}`, title: `${row.customer} · ${row.what}`, number: row.number, balance: row.balance })}
                            >
                              Record payment
                            </CrmButton>
                          ) : (
                            canOpen && (
                              <CrmButton size="sm" icon={ArrowRight} href={open} className="flex-1 justify-center">
                                Open
                              </CrmButton>
                            )
                          )}
                        </div>
                      </article>
                    </li>
                  );
                })}
              </ul>
              {(due.paginator.total ?? 0) > due.rows.length && <CrmPagination links={due.paginator.links ?? []} from={due.paginator.from} to={due.paginator.to} total={due.paginator.total} />}
            </>
          )
        ) : payments.data.length === 0 ? (
          <CrmCard plain className="!p-3">
            <CrmEmpty
              icon={ReceiptText}
              hue={csToneHex('info')}
              title={filters.search || filters.payment_method || filters.month || filters.from || filters.to ? 'Nothing matches' : 'No payments yet'}
              description={filters.search || filters.payment_method || filters.month || filters.from || filters.to ? 'Try other filters.' : 'Money recorded against a bill appears here.'}
            />
          </CrmCard>
        ) : (
          <>
            <ul className={GRID}>
              {payments.data.map((payment) => (
                <li key={payment.id} className="min-w-0">
                  <article className="flex h-full min-w-0 flex-col rounded-[26px] bg-white p-4 shadow-ovs-crmPanel">
                    <div className="flex min-w-0 items-center gap-2.5">
                      <CrmAvatar name={payment.payer ?? '?'} size="sm" />
                      <div className="min-w-0 flex-1">
                        <span className="block truncate text-[14px] font-semibold leading-[19px] text-ovs-crm-text-primary" title={payment.payer ?? undefined}>
                          {payment.payer ?? 'Payer not recorded'}
                        </span>
                        <span className="block truncate text-[12px] leading-[16px] text-ovs-crm-text-secondary">{shortDate(payment.paid_at)}</span>
                      </div>
                      <CrmStatusPill tone={payment.payment_type === 'refund' || payment.payment_type === 'void' || payment.is_voided ? 'bad' : 'good'}>
                        {payment.is_voided ? 'Voided' : payment.payment_type === 'void' ? 'Void entry' : payment.payment_type === 'refund' ? 'Refund' : 'In'}
                      </CrmStatusPill>
                    </div>
                    <p className="mt-3 text-[28px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">{inr(Number(payment.amount))}</p>
                    <p className="mt-auto flex justify-between gap-2 pt-3 text-[12px] text-ovs-crm-text-secondary">
                      <span className="truncate">{payment.method_label}</span>
                      <span className="truncate tabular-nums">{payment.commercial_invoice?.invoice_number ?? payment.transaction_reference ?? 'No invoice'}</span>
                    </p>
                    {can?.void && payment.can_void && payment.payment_id !== null && (
                      <CrmButton
                        size="sm"
                        tone="ghost"
                        className="mt-2 justify-center"
                        onClick={() => setVoiding({ paymentId: payment.payment_id as number, payer: payment.payer ?? 'Payer not recorded', amount: Number(payment.amount) })}
                      >
                        Void
                      </CrmButton>
                    )}
                  </article>
                </li>
              ))}
            </ul>
            {(payments.total ?? 0) > payments.data.length && <CrmPagination links={payments.links ?? []} from={payments.from} to={payments.to} total={payments.total} />}
          </>
        )}
      </div>

      <ReceivePaymentModal target={paying} onClose={() => setPaying(null)} />
      <VoidPaymentModal target={voiding} onClose={() => setVoiding(null)} />
    </FinanceShell>
  );
}
