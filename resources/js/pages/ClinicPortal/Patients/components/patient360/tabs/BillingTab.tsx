import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { BadgeIndianRupee, CircleDollarSign, PiggyBank, Printer, Receipt, RotateCcw, Undo2, Wallet } from 'lucide-react';
import { ERROR_COPY, errorKind, requestJson, type ClinicHttpErrorKind } from '@/clinic/http';
import { BTN_PRIMARY, BTN_SM, Chip, EmptyBlock, ErrorBlock, Facts, PatientDialog, PButton, SectionCard, SkeletonRows, type Tone } from '@/clinic/patients/kit';
import { day, Figures, Loading, money, Pages, Records, RunHeading, useShowMore, type Column } from '@/clinic/patients/records';
import type { RecordButton } from '../record/actions';
import type { Patient360Props } from '../types';
import { AdvanceCard } from '../v2/AdvanceCard';
import { useEndpoint } from '../v2/store';

type BillRow = { id: number; number: string | null; status: string | null; date: string | null; total: number; paid: number | null; outstanding: number | null; detail_url: string | null; items?: { description: string | null; amount: number }[] };
type BillingPage = {
  data: BillRow[];
  meta: { page: number; last_page: number; total: number };
  scope?: 'own_fees';
  summary: { billed: number; paid: number; refunded: number; outstanding: number } | null;
  payments: { receipt: string | null; amount: number; method: string | null; date: string | null; bill: string | null; receipt_url?: string | null }[];
  refunds: { number: string | null; amount: number; reason: string | null; date: string | null; bill: string | null }[];
};
type BillDetail = {
  number: string | null;
  status: string;
  date: string | null;
  doctor: string | null;
  subtotal: number;
  discount: number;
  tax: number;
  total: number;
  paid: number;
  outstanding: number;
  items: { description: string; quantity: number; amount: number }[];
  payments: { id: number; receipt: string | null; amount: number; method: string | null; reference: string | null; date: string | null; receipt_url?: string | null }[];
  refunds: { number: string | null; amount: number; reason: string | null; date: string | null }[];
  actions: { print_url: string };
};

const STATUS: Record<string, [string, Tone]> = {
  paid: ['Paid', 'green'],
  partially_paid: ['Part paid', 'amber'],
  pending: ['Unpaid', 'amber'],
  cancelled: ['Cancelled', 'slate'],
  refunded: ['Refunded', 'slate'],
};

/**
 * The patient's money: figures, bills, the payments and refunds behind them,
 * and any advance. A doctor without the ledger sees only the fees charged for
 * their own care.
 */
export function BillingTab({ props, actions }: { props: Patient360Props; actions: RecordButton[] }) {
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState<string | null>(null);
  const state = useEndpoint<BillingPage>(props.endpoints.billing, page > 1 ? { page } : undefined);
  const data = state.data;
  const payments = useShowMore(data?.payments ?? [], 4);
  const refunds = useShowMore(data?.refunds ?? [], 3);
  const advance = props.overview?.advance;
  const collect = actions.find((item) => item.key === 'collect_payment');
  const bill = actions.find((item) => item.key === 'checkout');
  // The server offers these to whoever may use them, whichever view of the money they get.
  const moneyButtons = (
    <>
      {collect?.href && (
        <Link href={collect.href} className={BTN_PRIMARY}>
          Collect payment
        </Link>
      )}
      {bill?.href && (
        <Link href={bill.href} className={BTN_SM}>
          Bill consultation
        </Link>
      )}
    </>
  );

  if (!data) {
    return (
      <SectionCard title="Billing" icon={Wallet} tone="green" actions={moneyButtons}>
        <Loading error={state.error} onRetry={state.reload} />
      </SectionCard>
    );
  }

  if (data.scope === 'own_fees') {
    return (
      <div className="space-y-4">
      <SectionCard title="Your fees" icon={BadgeIndianRupee} tone="green" caption="Only the lines charged for your care of this patient" actions={moneyButtons}>
        {data.data.length === 0 ? (
          <EmptyBlock icon={BadgeIndianRupee} tone="green" title="No fees of yours yet" />
        ) : (
          <ul className="grid gap-3 md:grid-cols-2">
            {data.data.map((bill) => (
              <li key={bill.id} className="rounded-[18px] border border-[#E6EFED] p-3.5">
                <p className="flex justify-between gap-2 text-[14px] font-bold">
                  Bill {bill.number ?? bill.id} <span className="font-semibold text-[#6E6E73]">{day(bill.date)}</span>
                </p>
                <ul className="mt-2 divide-y divide-[#EEF4F3] text-[13px]">
                  {(bill.items ?? []).map((item, index) => (
                    <li key={index} className="flex justify-between gap-2 py-1.5">
                      <span>{item.description ?? 'Fee'}</span>
                      <span className="font-bold tabular-nums">{money(item.amount)}</span>
                    </li>
                  ))}
                </ul>
              </li>
            ))}
          </ul>
        )}
        <Pages page={data.meta.page} last={data.meta.last_page} onPage={setPage} busy={state.loading} />
      </SectionCard>
      {advance && <AdvanceCard advance={advance} />}
      </div>
    );
  }

  const columns: Column<BillRow>[] = [
    { key: 'number', label: 'Bill', head: true, cell: (bill) => bill.number ?? `#${bill.id}` },
    { key: 'date', label: 'Date', cell: (bill) => day(bill.date) ?? '—' },
    { key: 'total', label: 'Total', className: 'lg:text-right', cell: (bill) => <span className="font-bold tabular-nums">{money(bill.total)}</span> },
    { key: 'due', label: 'Due', className: 'lg:text-right', cell: (bill) => <span className={(bill.outstanding ?? 0) > 0 ? 'font-bold tabular-nums text-[#BE123C]' : 'tabular-nums text-[#6E6E73]'}>{money(bill.outstanding)}</span> },
    {
      key: 'status',
      label: 'Status',
      cell: (bill) => {
        const [label, tone] = STATUS[bill.status ?? ''] ?? [bill.status ?? '', 'slate' as Tone];

        return <Chip tone={tone}>{label}</Chip>;
      },
    },
  ];

  return (
    <div className="space-y-4">
      {data.summary && (
        <Figures
          label="Billing figures"
          items={[
            { label: 'Outstanding', value: money(data.summary.outstanding), note: data.summary.outstanding > 0 ? 'Owed by the patient' : 'All settled', icon: Wallet, tone: data.summary.outstanding > 0 ? 'rose' : 'green' },
            { label: 'Billed', value: money(data.summary.billed), note: `${data.meta.total} ${data.meta.total === 1 ? 'bill' : 'bills'}`, icon: Receipt, tone: 'blue' },
            { label: 'Paid', value: money(data.summary.paid), note: null, icon: CircleDollarSign, tone: 'teal' },
            advance ? { label: 'Advance', value: money(advance.balance), note: 'Paid ahead', icon: PiggyBank, tone: 'violet' as const } : { label: 'Refunded', value: money(data.summary.refunded), note: null, icon: Undo2, tone: 'slate' as const },
          ]}
        />
      )}

      <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <SectionCard
          title="Bills"
          icon={Receipt}
          tone="blue"
          count={data.meta.total}
          actions={
            <>
              {moneyButtons}
              {props.links.bills && (
                <Link href={props.links.bills} className={BTN_SM}>
                  Open in Billing
                </Link>
              )}
            </>
          }
        >
          {data.data.length === 0 ? (
            <EmptyBlock icon={Receipt} tone="blue" title="No bills yet">
              Bills appear here once a visit or package is billed.
            </EmptyBlock>
          ) : (
            <Records
              label="Bills"
              rows={data.data}
              columns={columns}
              rowKey={(row) => row.id}
              busy={state.loading}
              actions={(row) =>
                row.detail_url ? (
                  <button type="button" className={BTN_SM} onClick={() => setOpen(row.detail_url)}>
                    View
                  </button>
                ) : null
              }
            />
          )}
          <Pages page={data.meta.page} last={data.meta.last_page} onPage={setPage} busy={state.loading} />
        </SectionCard>

        <SectionCard title="Money received" icon={CircleDollarSign} tone="green" caption="Latest payments and refunds">
          {data.payments.length === 0 ? (
            <p className="text-[13.5px] text-[#6E6E73]">No payments yet.</p>
          ) : (
            <ol className="space-y-0 border-l-2 border-[#D1FAE5] pl-4">
              {payments.shown.map((payment, index) => (
                <li key={payment.receipt ?? index} className="relative pb-3 last:pb-0">
                  <span aria-hidden="true" className="absolute -left-[22px] top-1.5 h-2.5 w-2.5 rounded-full bg-[#059669] ring-4 ring-white" />
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="text-[15px] font-bold tabular-nums">{money(payment.amount)}</p>
                      <p className="break-words text-[12.5px] text-[#6E6E73]">{[day(payment.date), payment.method, payment.receipt, payment.bill ? `bill ${payment.bill}` : null].filter(Boolean).join(' · ')}</p>
                    </div>
                    {payment.receipt_url && (
                      <a href={payment.receipt_url} target="_blank" rel="noopener" className={BTN_SM} aria-label={`Print receipt ${payment.receipt ?? ''}`}>
                        <Printer className="h-3.5 w-3.5" aria-hidden="true" /> Receipt
                      </a>
                    )}
                  </div>
                </li>
              ))}
            </ol>
          )}
          {payments.more}
          {data.refunds.length > 0 && (
            <>
              <RunHeading count={data.refunds.length}>Refunds</RunHeading>
              <ul className="space-y-2">
                {refunds.shown.map((refund, index) => (
                  <li key={refund.number ?? index} className="flex items-start gap-2.5 rounded-2xl bg-[#F6F9F9] px-3 py-2">
                    <RotateCcw className="mt-0.5 h-4 w-4 shrink-0 text-[#475569]" aria-hidden="true" />
                    <span className="min-w-0 flex-1 text-[12.5px] text-[#6E6E73]">
                      <b className="block text-[14px] tabular-nums text-[#1D1D1F]">{money(refund.amount)}</b>
                      {[day(refund.date), refund.number, refund.bill ? `bill ${refund.bill}` : null].filter(Boolean).join(' · ')}
                      {refund.reason && <span className="block break-words">{refund.reason}</span>}
                    </span>
                  </li>
                ))}
              </ul>
              {refunds.more}
            </>
          )}
        </SectionCard>
      </div>

      {advance && <AdvanceCard advance={advance} />}
      {open && <BillDialog url={open} onClose={() => setOpen(null)} />}
    </div>
  );
}

function BillDialog({ url, onClose }: { url: string; onClose: () => void }) {
  const [bill, setBill] = useState<BillDetail | null>(null);
  const [error, setError] = useState<ClinicHttpErrorKind | null>(null);
  useEffect(() => {
    requestJson<BillDetail>('GET', url)
      .then(setBill)
      .catch((failure) => setError(errorKind(failure)));
  }, [url]);

  return (
    <PatientDialog
      title={bill ? `Bill ${bill.number ?? ''}` : 'Bill'}
      description={bill ? [day(bill.date), bill.doctor].filter(Boolean).join(' · ') : undefined}
      icon={Receipt}
      tone="blue"
      size="lg"
      onClose={onClose}
      footer={
        <>
          {bill && (
            <a href={bill.actions.print_url} target="_blank" rel="noopener" className={BTN_SM}>
              <Printer className="h-3.5 w-3.5" aria-hidden="true" /> Print
            </a>
          )}
          <PButton variant="primary" onClick={onClose}>
            Close
          </PButton>
        </>
      }
    >
      {error ? (
        <ErrorBlock>{ERROR_COPY[error]}</ErrorBlock>
      ) : !bill ? (
        <SkeletonRows rows={3} />
      ) : (
        <>
          <ul className="divide-y divide-[#EEF4F3] rounded-2xl border border-[#E6EFED]">
            {bill.items.map((item, index) => (
              <li key={index} className="flex justify-between gap-3 px-3.5 py-2.5 text-[13.5px]">
                <span className="break-words">
                  {item.description}
                  {item.quantity > 1 && <span className="text-[#6E6E73]"> × {item.quantity}</span>}
                </span>
                <span className="whitespace-nowrap font-bold tabular-nums">{money(item.amount)}</span>
              </li>
            ))}
          </ul>
          <Facts
            items={[
              ['Subtotal', money(bill.subtotal)],
              ['Discount', bill.discount ? money(-bill.discount) : null],
              ['Tax', bill.tax ? money(bill.tax) : null],
              ['Total', money(bill.total)],
              ['Paid', money(bill.paid)],
              ['Outstanding', money(bill.outstanding)],
            ]}
          />
          {bill.payments.length > 0 && (
            <div>
              <RunHeading>Payments</RunHeading>
              <ul className="space-y-1.5">
                {bill.payments.map((payment) => (
                  <li key={payment.id} className="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-[#F6F9F9] px-3 py-2 text-[13px]">
                    <span className="min-w-0 break-words text-[#6E6E73]">{[payment.receipt, payment.method, payment.reference ? `ref ${payment.reference}` : null, day(payment.date)].filter(Boolean).join(' · ')}</span>
                    <span className="flex items-center gap-2">
                      <b className="tabular-nums text-[#047857]">{money(payment.amount)}</b>
                      {payment.receipt_url && (
                        <a href={payment.receipt_url} target="_blank" rel="noopener" className="font-bold text-[#0F766E] underline-offset-2 hover:underline">
                          Receipt
                        </a>
                      )}
                    </span>
                  </li>
                ))}
              </ul>
            </div>
          )}
          {bill.refunds.length > 0 && (
            <div>
              <RunHeading>Refunds</RunHeading>
              <ul className="space-y-1.5">
                {bill.refunds.map((refund, index) => (
                  <li key={refund.number ?? index} className="flex justify-between gap-3 rounded-2xl bg-[#F6F9F9] px-3 py-2 text-[13px]">
                    <span className="min-w-0 break-words text-[#6E6E73]">{[refund.number, refund.reason, day(refund.date)].filter(Boolean).join(' · ')}</span>
                    <b className="tabular-nums">{money(refund.amount)}</b>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </>
      )}
    </PatientDialog>
  );
}
