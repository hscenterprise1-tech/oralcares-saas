import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { FileText, CheckCircle2, AlertCircle, Clock, Download, Search } from 'lucide-react';
import { FinanceShell } from './components/FinanceShell';
import {
  CrmEmpty,
  CrmPageHead,
  CrmPageStat,
  CrmAvatar,
  CrmSection,
  CrmFilterBar,
  CrmInput,
  CrmStatusPill,
  CrmPagination,
  CrmButton,
  CrmFormField,
  CrmModal,
  CrmSelect,
  CrmTextarea,
  inr,
} from '@/pages/Company/design';

/**
 * Finance → Invoices
 *
 * Commercial invoice ledger rebuilt on the shared CRM design system.
 * Uses Marketing-style dense operational rows instead of the OVS table
 * component, so it matches the rest of the product.
 */

/** A document the finance desk can open to send: the invoice or one of its credit notes. */
const DOCUMENT_LINK =
  'inline-flex items-center gap-1 rounded-full bg-ovs-crm-surface-inset px-2.5 py-1 text-[11px] font-medium tabular-nums text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary';

interface InvoiceItem {
  id: number;
  invoice_number: string;
  final_amount: number;
  currency: string;
  status: string;
  due_date: string;
  created_at: string;
  /** The clinic's name, or the deal's company before a clinic exists. */
  payer: string | null;
  /** Still paid on the invoice, after refunds. */
  net_paid: number;
  refunded: number;
  credited: number;
  /** What is left of the invoice's value that a credit note could still cover. */
  creditable: number;
  /** Each credit note issued against it, with the PDF to send. */
  credit_notes: { number: string; url: string }[];
  /** The tax invoice PDF, when the invoice was raised from a sale. */
  document_url: string | null;
}

interface InvoicesWorkspaceProps {
  can?: { reverse: boolean };
  refundMethods?: string[];
  invoices: {
    data: InvoiceItem[];
    current_page: number;
    last_page: number;
    total: number;
    from: number;
    to: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
  };
  filters: {
    search?: string;
    status?: string;
  };
  kpi: {
    total_invoiced: number;
    paid_amount: number;
    outstanding_amount: number;
    overdue_amount: number;
    draft_count: number;
  };
}

const STATUS_FILTERS = [
  { key: 'all', label: 'All' },
  { key: 'paid', label: 'Paid' },
  { key: 'sent', label: 'Issued' },
  { key: 'overdue', label: 'Overdue' },
  { key: 'draft', label: 'Draft' },
] as const;

const statusTone = (status: string): 'green' | 'blue' | 'red' | 'yellow' | 'neutral' => {
  switch (status) {
    case 'paid': return 'green';
    case 'sent':
    case 'issued': return 'blue';
    case 'overdue': return 'red';
    case 'draft': return 'yellow';
    case 'partially_refunded': return 'yellow';
    default: return 'neutral';
  }
};

const statusLabel = (status: string) => {
  switch (status) {
    case 'refunded': return 'Refunded';
    case 'partially_refunded': return 'Part refunded';
    case 'credited': return 'Credited';
    case 'paid': return 'Paid';
    case 'sent':
    case 'issued': return 'Issued';
    case 'overdue': return 'Overdue';
    case 'draft': return 'Draft';
    default: return status;
  }
};

const formatCurrency = (val: number) =>
  new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(val);

const shortDate = (iso: string | null | undefined) => {
  if (!iso) return '—';
  const d = new Date(iso);
  return Number.isNaN(d.getTime())
    ? '—'
    : d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: '2-digit' });
};

const METHOD_LABELS: Record<string, string> = {
  bank_transfer: 'Bank transfer',
  upi: 'UPI',
  cash: 'Cash',
  cheque: 'Cheque',
  manually_recorded: 'Other',
};

/**
 * One form for both reversals. A refund hands money back and is limited by what
 * is still paid; a credit note corrects the invoice and is limited by what is
 * left of its value. The server enforces both limits; the form only shows them.
 */
function ReversalModal({
  mode,
  invoice,
  methods,
  onClose,
}: {
  mode: 'refund' | 'credit-note' | null;
  invoice: InvoiceItem | null;
  methods: string[];
  onClose: () => void;
}) {
  const [amount, setAmount] = useState('');
  const [method, setMethod] = useState(methods[0] ?? 'bank_transfer');
  const [reference, setReference] = useState('');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const open = mode !== null && invoice !== null;

  React.useEffect(() => {
    if (!open || !invoice) return;
    setAmount(String(mode === 'refund' ? invoice.net_paid : invoice.creditable));
    setMethod(methods[0] ?? 'bank_transfer');
    setReference('');
    setReason('');
    setError(null);
  }, [open, invoice?.id, mode]);

  if (!open || !invoice || !mode) return null;

  const limit = mode === 'refund' ? invoice.net_paid : invoice.creditable;

  const submit = () => {
    setBusy(true);
    setError(null);
    router.post(
      route(mode === 'refund' ? 'company.finance.invoices.refund' : 'company.finance.invoices.credit-note', invoice.id),
      {
        amount: Number(amount),
        reason,
        ...(mode === 'refund' ? { method, ...(reference ? { reference } : {}) } : {}),
      },
      {
        preserveScroll: true,
        onFinish: () => setBusy(false),
        onSuccess: onClose,
        onError: (errors) => setError(errors.amount ?? errors.reason ?? errors.method ?? 'That did not go through.'),
      },
    );
  };

  return (
    <CrmModal
      open={open}
      onClose={onClose}
      title={mode === 'refund' ? `Refund — ${invoice.invoice_number}` : `Credit note — ${invoice.invoice_number}`}
      description={
        mode === 'refund'
          ? `Records money handed back to the customer. Up to ${formatCurrency(limit)} is still paid on this invoice.`
          : `A tax document that reduces the invoice. It moves no money. Up to ${formatCurrency(limit)} is left to credit.`
      }
      footer={
        <div className="flex justify-end gap-2">
          <CrmButton tone="secondary" size="sm" onClick={onClose}>Close</CrmButton>
          <CrmButton
            tone="primary"
            size="sm"
            onClick={submit}
            disabled={busy || !(Number(amount) > 0) || reason.trim().length < 5}
          >
            {busy ? 'Working…' : mode === 'refund' ? 'Record refund' : 'Issue credit note'}
          </CrmButton>
        </div>
      }
    >
      <div className="space-y-4">
        <CrmFormField label="Amount (₹)">
          <CrmInput type="number" min={0} step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} />
        </CrmFormField>

        {mode === 'refund' && (
          <>
            <CrmFormField label="Returned by">
              <CrmSelect value={method} onChange={(e) => setMethod(e.target.value)}>
                {methods.map((m) => (
                  <option key={m} value={m}>{METHOD_LABELS[m] ?? m}</option>
                ))}
              </CrmSelect>
            </CrmFormField>
            <CrmFormField label="Reference (optional)" hint="Bank or UPI reference of the return.">
              <CrmInput value={reference} onChange={(e) => setReference(e.target.value)} />
            </CrmFormField>
          </>
        )}

        <CrmFormField label="Reason" hint="Required. Kept on the record with your name.">
          <CrmTextarea value={reason} onChange={(e) => setReason(e.target.value)} rows={3} />
        </CrmFormField>

        {error && <p role="alert" className="text-[12.5px] text-ovs-crm-danger">{error}</p>}
      </div>
    </CrmModal>
  );
}

export default function InvoicesWorkspace({ invoices, filters = {}, kpi, can, refundMethods = [] }: InvoicesWorkspaceProps) {
  const [search, setSearch] = useState(filters.search || '');
  const [reversal, setReversal] = useState<{ mode: 'refund' | 'credit-note'; invoice: InvoiceItem } | null>(null);

  const apply = (changes: Record<string, string | undefined>) => {
    const next: Record<string, string | undefined> = { ...filters, ...changes };
    for (const key of Object.keys(next)) {
      if (!next[key] || next[key] === 'all') delete next[key];
    }
    delete (next as any).page;
    router.get('/company/finance/invoices', next as any, {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    });
  };

  const searchTimer = React.useRef<ReturnType<typeof setTimeout> | undefined>(undefined);
  const onSearchChange = (value: string) => {
    setSearch(value);
    clearTimeout(searchTimer.current);
    searchTimer.current = setTimeout(() => apply({ search: value }), 300);
  };
  React.useEffect(() => () => clearTimeout(searchTimer.current), []);

  return (
    <FinanceShell title="Invoices">
      <CrmPageHead
        eyebrow="Finance"
        title="Invoices"
        stats={
          <>
            <CrmPageStat
              icon={FileText}
              value={formatCurrency(kpi.total_invoiced)}
              caption="Total invoiced"
            />
            <CrmPageStat
              icon={CheckCircle2}
              value={formatCurrency(kpi.paid_amount)}
              caption="Collected revenue"
            />
            <CrmPageStat
              icon={AlertCircle}
              value={formatCurrency(kpi.outstanding_amount)}
              chip={kpi.overdue_amount > 0 ? 'Overdue' : undefined}
              chipHue="#EF5B39"
              caption="Pending collection"
            />
          </>
        }
      />

      <CrmSection
        title="Invoice ledger"
        description={`${invoices.total?.toLocaleString('en-IN') ?? 0} invoice${(invoices.total ?? 0) === 1 ? '' : 's'}`}
        actions={
          <div className="relative">
            <Search
              className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ovs-crm-text-muted"
              aria-hidden="true"
            />
            <CrmInput
              type="search"
              value={search}
              onChange={(e) => onSearchChange(e.target.value)}
              placeholder="Search number or customer"
              aria-label="Search invoices"
              className="w-full pl-9 sm:w-64"
            />
          </div>
        }
      >
        <CrmFilterBar
          className="mb-4"
          segments={STATUS_FILTERS.map((f) => ({
            key: f.key,
            label: f.label,
          }))}
          segmentValue={filters.status || 'all'}
          onSegmentChange={(key) => apply({ status: key })}
          inlineSegments
        />

        {invoices.data.length === 0 ? (
          <CrmEmpty title="Nothing to show" description={<>{search || filters.status
                ? 'Nothing matches these filters.'
                : 'No invoices yet. Invoices will appear here once customers are billed.'}</>} />
        ) : (
          <div className="-mx-2.5">
            {invoices.data.map((inv) => (
              <div
                key={inv.id}
                className="group flex flex-wrap items-center gap-3 crm-row mt-1.5 rounded-[18px] px-3 py-3 transition-shadow first:mt-0 hover:shadow-ovs-crmCard sm:flex-nowrap"
              >
                <CrmAvatar name={inv.payer ?? '?'} size="sm" />

                {/* Invoice number: it keeps its width, and what does not fit moves below it. */}
                <div className="min-w-0 flex-[999_1_9.5rem] sm:flex-[1.5]">
                  <p className="truncate text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">
                    {inv.invoice_number}
                  </p>
                  <p className="truncate text-[11.5px] text-ovs-crm-text-muted">
                    {inv.payer ?? 'Customer not recorded'}
                  </p>
                </div>

                {/* Amount */}
                <div className="ml-auto shrink-0 text-right sm:ml-0 sm:min-w-0 sm:flex-1 sm:shrink">
                  <p className="text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">
                    {formatCurrency(inv.final_amount)}
                  </p>
                </div>

                {/* Due date */}
                <div className="hidden min-w-0 w-28 shrink-0 lg:block">
                  <p className="text-[11.5px] tabular-nums text-ovs-crm-text-secondary">
                    Due {shortDate(inv.due_date)}
                  </p>
                  <p className="text-[11.5px] tabular-nums text-ovs-crm-text-muted">
                    Created {shortDate(inv.created_at)}
                  </p>
                </div>

                {/* Status */}
                <span className="hidden w-28 shrink-0 justify-end md:flex">
                  <CrmStatusPill tone={statusTone(inv.status)}>{statusLabel(inv.status)}</CrmStatusPill>
                </span>

                {/* Reversals: what has gone back, and the two ways to put more right. */}
                <div className="flex w-full shrink-0 flex-wrap items-center justify-end gap-1.5 empty:hidden sm:w-52">
                  {inv.refunded > 0 && (
                    <span className="text-[11px] tabular-nums text-ovs-crm-text-muted">
                      {formatCurrency(inv.refunded)} refunded
                    </span>
                  )}
                  {inv.document_url && (
                    <a href={inv.document_url} className={DOCUMENT_LINK}>
                      <Download className="h-3 w-3" aria-hidden="true" />
                      Invoice PDF
                    </a>
                  )}
                  {inv.credit_notes.map((note) => (
                    <a key={note.number} href={note.url} className={DOCUMENT_LINK}>
                      <Download className="h-3 w-3" aria-hidden="true" />
                      {note.number}
                    </a>
                  ))}
                  {can?.reverse && inv.net_paid > 0 && (
                    <CrmButton size="sm" tone="secondary" onClick={() => setReversal({ mode: 'refund', invoice: inv })}>
                      Refund
                    </CrmButton>
                  )}
                  {can?.reverse && inv.creditable > 0 && inv.status !== 'draft' && (
                    <CrmButton size="sm" tone="ghost" onClick={() => setReversal({ mode: 'credit-note', invoice: inv })}>
                      Credit note
                    </CrmButton>
                  )}
                </div>
              </div>
            ))}
          </div>
        )}

        {invoices.links && (
          <CrmPagination
            links={invoices.links}
            from={invoices.from}
            to={invoices.to}
            total={invoices.total}
            className="mt-4"
          />
        )}
      </CrmSection>
      <ReversalModal
        mode={reversal?.mode ?? null}
        invoice={reversal?.invoice ?? null}
        methods={refundMethods}
        onClose={() => setReversal(null)}
      />
    </FinanceShell>
  );
}
