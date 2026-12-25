import React, { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Receipt, AlertCircle, DollarSign, Search, Plus } from 'lucide-react';
import { FinanceShell } from './components/FinanceShell';
import {
  CrmEmpty,
  CrmPageHead,
  CrmPageStat,
  CrmSection,
  CrmFilterBar,
  CrmInput,
  CrmSelect,
  CrmButton,
  CrmModal,
  CrmStatusPill,
  CrmPagination,
  CrmDatePicker,
} from '@/pages/Company/design';

/**
 * Finance → Expenses
 *
 * Operating expenses ledger rebuilt on the shared CRM design system.
 */

interface ExpenseItem {
  id: number;
  expense_number: string;
  description: string;
  category: string;
  amount: number;
  expense_date: string;
  status: string;
  notes?: string;
  submitter?: {
    id: number;
    name: string;
    email: string;
  };
  approver?: { id: number; name: string } | null;
  payer?: { id: number; name: string } | null;
  approved_at?: string | null;
  paid_at?: string | null;
  payment_reference?: string | null;
  rejection_reason?: string | null;
}

interface ExpensesWorkspaceProps {
  vendors: Array<{ id: number; name: string }>;
  expenses: {
    data: ExpenseItem[];
    current_page: number;
    last_page: number;
    total: number;
    from?: number;
    to?: number;
    links?: Array<{ url: string | null; label: string; active: boolean }>;
  };
  filters: {
    search?: string;
    category?: string;
    status?: string;
  };
  kpi: {
    total_expenses: number;
    pending_approval: number;
    approved_unpaid: number;
    paid: number;
    by_category: Record<string, number>;
  };
  can: { manage: boolean; approve: boolean; self_approve: boolean };
}

/*
 * `pending` is legacy — one row in this database carries it, written before the
 * workflow existed. Nothing produces it any more; it reads as Submitted and can
 * still be approved, exactly as it stands.
 */
const STATUS_LABEL: Record<string, string> = {
  pending: 'Submitted',
  submitted: 'Submitted',
  approved: 'Approved',
  paid: 'Paid',
  rejected: 'Rejected',
};

const STATUS_TONE: Record<string, 'green' | 'yellow' | 'blue' | 'red' | 'neutral'> = {
  pending: 'yellow',
  submitted: 'yellow',
  approved: 'blue',
  paid: 'green',
  rejected: 'red',
};

const CATEGORY_FILTERS = [
  { key: 'all', label: 'All' },
  { key: 'software', label: 'Software' },
  { key: 'infrastructure', label: 'Cloud Infra' },
  { key: 'marketing', label: 'Marketing' },
  { key: 'office', label: 'Office' },
  { key: 'travel', label: 'Travel' },
] as const;

const categoryLabel = (cat: string) => {
  switch (cat) {
    case 'software': return 'Software / SaaS';
    case 'infrastructure': return 'Cloud Infra';
    case 'marketing': return 'Marketing';
    case 'office': return 'Office & Admin';
    case 'travel': return 'Travel & Field';
    default: return cat;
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

export default function ExpensesWorkspace({ expenses, filters = {}, kpi, can, vendors }: ExpensesWorkspaceProps) {
  const [search, setSearch] = useState(filters.search || '');
  const [addModalOpen, setAddModalOpen] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [payFor, setPayFor] = useState<ExpenseItem | null>(null);
  const [rejectFor, setRejectFor] = useState<ExpenseItem | null>(null);
  const [approveFor, setApproveFor] = useState<ExpenseItem | null>(null);
  const [rejectReason, setRejectReason] = useState('');
  const [paymentReference, setPaymentReference] = useState('');
  /* Own claims are signed by someone else, unless there is nobody else to sign. */
  const myId = (usePage().props as { auth?: { user?: { id: number } } }).auth?.user?.id;

  /*
   * Moving an expense along. Approving is a different authority from claiming,
   * so the two buttons are gated separately — the same split the server
   * enforces.
   */
  const move = (expense: ExpenseItem, status: string, body: Record<string, unknown> = {}) =>
    router.post(`/company/finance/expenses/${expense.id}/transition`, { status, ...body }, { preserveScroll: true });

  const [formData, setFormData] = useState({
    description: '',
    category: 'software',
    amount: '',
    expense_date: new Date().toLocaleDateString('en-CA'),
    notes: '',
    vendor_id: '',
    tax_amount: '',
  });

  const apply = (changes: Record<string, string | undefined>) => {
    const next: Record<string, string | undefined> = { ...filters, ...changes };
    for (const key of Object.keys(next)) {
      if (!next[key] || next[key] === 'all') delete next[key];
    }
    delete (next as any).page;
    router.get('/company/finance/expenses', next as any, {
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
  React.useEffect(() => {
    if (new URLSearchParams(window.location.search).get('create') === '1') {
      setAddModalOpen(true);
      /* After Inertia has written its own history entry, or it puts the parameter straight back. */
      window.setTimeout(() => window.history.replaceState(window.history.state, '', window.location.pathname), 300);
    }
  }, []);

  React.useEffect(() => () => clearTimeout(searchTimer.current), []);

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    router.post('/company/finance/expenses', formData, {
      preserveScroll: true,
      onSuccess: () => {
        setAddModalOpen(false);
        setSubmitting(false);
        setFormData({
          description: '',
          category: 'software',
          amount: '',
          expense_date: new Date().toLocaleDateString('en-CA'),
          notes: '',
          vendor_id: '',
          tax_amount: '',
        });
      },
      onError: () => {
        setSubmitting(false);
      },
    });
  };

  return (
    <FinanceShell title="Expenses">
      <CrmPageHead
        eyebrow="Finance"
        title="Expenses"
        actions={
          can.manage ? (
            <CrmButton tone="primary" onClick={() => setAddModalOpen(true)}>
              <Plus className="mr-1.5 h-4 w-4" aria-hidden="true" />
              Submit expense
            </CrmButton>
          ) : undefined
        }
        stats={
          <>
            <CrmPageStat
              icon={Receipt}
              value={formatCurrency(kpi.total_expenses)}
              caption="Committed operating spend"
            />
            <CrmPageStat
              icon={AlertCircle}
              value={formatCurrency(kpi.pending_approval)}
              chip={kpi.pending_approval > 0 ? 'Pending' : undefined}
              chipHue="#F59245"
              caption="Pending approval"
            />
            <CrmPageStat
              icon={DollarSign}
              value={formatCurrency(
                Number(kpi.by_category?.['software'] || 0) + Number(kpi.by_category?.['infrastructure'] || 0)
              )}
              caption="Software & Infra"
            />
          </>
        }
      />

      <CrmSection
        title="Operating expenses"
        description={`${expenses.total?.toLocaleString('en-IN') ?? 0} record${(expenses.total ?? 0) === 1 ? '' : 's'}`}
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
              placeholder="Search expenses"
              aria-label="Search expenses"
              className="w-full pl-9 sm:w-64"
            />
          </div>
        }
      >
        <CrmFilterBar
          className="mb-4"
          segments={CATEGORY_FILTERS.map((c) => ({
            key: c.key,
            label: c.label,
          }))}
          segmentValue={filters.category || 'all'}
          onSegmentChange={(key) => apply({ category: key })}
          inlineSegments
        />

        {expenses.data.length === 0 ? (
          <CrmEmpty title="Nothing to show" description={<>{search || filters.category
                ? 'Nothing matches these filters.'
                : 'Nothing recorded yet. A submitted expense waits for approval before it can be paid.'}</>} />
        ) : (
          <div className="-mx-2.5">
            {expenses.data.map((exp) => (
              <div
                key={exp.id}
                className="group flex cursor-default flex-wrap items-center gap-x-3 gap-y-2 crm-row mt-1.5 rounded-[18px] px-3 py-3 transition-shadow first:mt-0 hover:shadow-ovs-crmCard sm:flex-nowrap"
              >
                {/* Number & Description */}
                <div className="min-w-0 flex-[1_1_55%] sm:flex-[1.5]">
                  <p className="line-clamp-2 break-words text-[13px] font-semibold text-ovs-crm-text-primary sm:line-clamp-1">
                    {exp.description}
                  </p>
                  <p className="truncate text-[11.5px] tabular-nums text-ovs-crm-text-muted">
                    {exp.expense_number} • {categoryLabel(exp.category)}
                  </p>
                  {exp.approver && exp.approver.id === exp.submitter?.id && (
                    <p className="text-[11.5px] text-ovs-crm-text-muted">Self-approved</p>
                  )}
                  {/* The columns a phone has no room for, said in one line. */}
                  <p className="mt-1 flex flex-wrap items-center gap-2 text-[11.5px] tabular-nums text-ovs-crm-text-secondary md:hidden">
                    {shortDate(exp.expense_date)}
                    <CrmStatusPill tone={STATUS_TONE[exp.status] ?? 'neutral'}>{STATUS_LABEL[exp.status] ?? exp.status}</CrmStatusPill>
                  </p>
                </div>

                {/* Submitter */}
                <div className="hidden min-w-0 flex-1 lg:block">
                  <p className="truncate text-[12px] text-ovs-crm-text-secondary">
                    {exp.submitter?.name || 'Finance Admin'}
                  </p>
                  {exp.notes && (
                    <p className="truncate text-[11px] text-ovs-crm-text-muted">
                      {exp.notes}
                    </p>
                  )}
                </div>

                {/* Amount */}
                <div className="min-w-0 shrink-0 text-right sm:w-28">
                  <p className="text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">
                    {formatCurrency(exp.amount)}
                  </p>
                </div>

                {/* Date */}
                <span className="hidden w-24 shrink-0 text-right text-[11.5px] tabular-nums text-ovs-crm-text-muted md:block">
                  {shortDate(exp.expense_date)}
                </span>

                {/*
                  Four states, not two. This rendered everything as either
                  Approved or Pending, which could not show a paid expense and
                  had no idea a submitted one existed.
                */}
                <span className="hidden w-28 shrink-0 justify-end md:flex">
                  <CrmStatusPill tone={STATUS_TONE[exp.status] ?? 'neutral'}>
                    {STATUS_LABEL[exp.status] ?? exp.status}
                  </CrmStatusPill>
                </span>

                <span className="flex shrink-0 basis-full items-center justify-end gap-1.5 empty:hidden sm:basis-auto sm:empty:flex">
                  {can.approve && (exp.status === 'submitted' || exp.status === 'pending') && exp.submitter?.id === myId && !can.self_approve && (
                    <span className="text-[11.5px] text-ovs-crm-text-muted">Yours: another approver signs</span>
                  )}
                  {can.approve && (exp.status === 'submitted' || exp.status === 'pending') && (exp.submitter?.id !== myId || can.self_approve) && (
                    <CrmButton size="sm" onClick={() => setApproveFor(exp)}>
                      Approve
                    </CrmButton>
                  )}
                  {can.approve && (exp.status === 'submitted' || exp.status === 'pending') && (
                    <CrmButton size="sm" onClick={() => { setRejectFor(exp); setRejectReason(''); }}>
                      Reject
                    </CrmButton>
                  )}
                  {exp.status === 'rejected' && exp.rejection_reason && (
                    <span className="text-[11.5px] text-ovs-crm-text-muted">Reason: {exp.rejection_reason}</span>
                  )}
                  {can.manage && exp.status === 'approved' && (
                    <CrmButton size="sm" tone="primary" onClick={() => { setPayFor(exp); setPaymentReference(''); }}>
                      Mark paid
                    </CrmButton>
                  )}
                </span>
              </div>
            ))}
          </div>
        )}

        {expenses.links && (
          <CrmPagination
            links={expenses.links}
            from={expenses.from ?? 0}
            to={expenses.to ?? 0}
            total={expenses.total}
            className="mt-4"
          />
        )}
      </CrmSection>

      {/* Log Expense Modal */}
      <CrmModal
        open={addModalOpen}
        onClose={() => setAddModalOpen(false)}
        title="Log Company Expense"
        description="Record an operational expense or vendor invoice."
        size="sm"
        footer={
          <>
            <CrmButton tone="ghost" onClick={() => setAddModalOpen(false)}>
              Cancel
            </CrmButton>
            <CrmButton tone="primary" onClick={handleSubmit} loading={submitting}>
              Save expense
            </CrmButton>
          </>
        }
      >
        <form onSubmit={handleSubmit} className="space-y-4 pt-1">
          <div>
            <label className="block text-[11.5px] font-semibold text-ovs-crm-text-secondary">
              Description
            </label>
            <CrmInput
              required
              value={formData.description}
              onChange={(e) => setFormData({ ...formData, description: e.target.value })}
              placeholder="e.g. AWS Cloud Hosting — August 2026"
              className="mt-1 w-full"
            />
          </div>

          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-[11.5px] font-semibold text-ovs-crm-text-secondary">
                Category
              </label>
              <CrmSelect
                value={formData.category}
                onChange={(e) => setFormData({ ...formData, category: e.target.value })}
                className="mt-1 w-full"
              >
                <option value="software">Software / SaaS</option>
                <option value="infrastructure">Cloud Infra</option>
                <option value="marketing">Marketing</option>
                <option value="office">Office & Admin</option>
                <option value="travel">Travel & Field</option>
              </CrmSelect>
            </div>

            <div>
              <label className="block text-[11.5px] font-semibold text-ovs-crm-text-secondary">
                Amount (₹)
              </label>
              <CrmInput
                required
                type="number"
                step="0.01"
                min="0.01"
                value={formData.amount}
                onChange={(e) => setFormData({ ...formData, amount: e.target.value })}
                placeholder="45000"
                className="mt-1 w-full tabular-nums"
              />
            </div>
          </div>

          <div>
            <label className="block text-[11.5px] font-semibold text-ovs-crm-text-secondary">
              Expense Date
            </label>
            <CrmDatePicker
              required
              value={formData.expense_date}
              onChange={(e) => setFormData({ ...formData, expense_date: e.target.value })}
              className="mt-1 w-full"
            />
          </div>

          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-[11.5px] font-semibold text-ovs-crm-text-secondary">
                Vendor
              </label>
              <CrmSelect
                value={formData.vendor_id}
                onChange={(e) => setFormData({ ...formData, vendor_id: e.target.value })}
                className="mt-1 w-full"
              >
                <option value="">None</option>
                {vendors.map((vendor) => (
                  <option key={vendor.id} value={vendor.id}>
                    {vendor.name}
                  </option>
                ))}
              </CrmSelect>
            </div>
            <div>
              <label className="block text-[11.5px] font-semibold text-ovs-crm-text-secondary">
                GST inside it (₹)
              </label>
              <CrmInput
                type="number"
                step="0.01"
                min="0"
                value={formData.tax_amount}
                onChange={(e) => setFormData({ ...formData, tax_amount: e.target.value })}
                className="mt-1 w-full tabular-nums"
              />
            </div>
          </div>

          <div>
            <label className="block text-[11.5px] font-semibold text-ovs-crm-text-secondary">
              Notes (Optional)
            </label>
            <CrmInput
              value={formData.notes}
              onChange={(e) => setFormData({ ...formData, notes: e.target.value })}
              placeholder="Vendor ref, invoice no, or internal context"
              className="mt-1 w-full"
            />
          </div>
        </form>
      </CrmModal>

      {/*
        Paying is a deliberate step, not a side effect of approving. The
        reference is stored against the expense so the movement can be traced
        back to how it was settled.
      */}
      <CrmModal
        open={payFor !== null}
        onClose={() => setPayFor(null)}
        title="Record payment"
        description={payFor ? `${payFor.expense_number} — ${formatCurrency(payFor.amount)}` : ''}
        size="sm"
        footer={
          <>
            <CrmButton tone="ghost" onClick={() => setPayFor(null)}>
              Cancel
            </CrmButton>
            <CrmButton
              tone="primary"
              onClick={() => {
                if (payFor) {
                  move(payFor, 'paid', { payment_reference: paymentReference || null });
                  setPayFor(null);
                }
              }}
            >
              Mark paid
            </CrmButton>
          </>
        }
      >
        <div className="pt-1">
          <label className="block text-[11.5px] font-semibold text-ovs-crm-text-secondary">
            Payment reference
          </label>
          <CrmInput
            value={paymentReference}
            onChange={(e) => setPaymentReference(e.target.value)}
            placeholder="Bank reference, batch id, however it was settled"
            className="mt-1 w-full"
          />
          <p className="mt-2 text-[11.5px] text-ovs-crm-text-muted">
            No ledger entry is posted. This records that the money moved, and when.
          </p>
        </div>
      </CrmModal>
      <CrmModal
        open={approveFor !== null}
        onClose={() => setApproveFor(null)}
        title="Approve expense"
        description={approveFor ? `${approveFor.expense_number} — ${formatCurrency(approveFor.amount)}` : ''}
        size="sm"
        footer={
          <>
            <CrmButton tone="ghost" onClick={() => setApproveFor(null)}>
              Cancel
            </CrmButton>
            <CrmButton
              tone="primary"
              onClick={() => {
                if (approveFor) {
                  move(approveFor, 'approved');
                  setApproveFor(null);
                }
              }}
            >
              {approveFor ? `Approve ${formatCurrency(approveFor.amount)}` : 'Approve'}
            </CrmButton>
          </>
        }
      >
        {approveFor && (
          <div className="pt-1 text-[13px] text-ovs-crm-text-primary">
            <p>
              You are signing off {formatCurrency(approveFor.amount)} for <span className="font-semibold">{approveFor.description}</span>
              {approveFor.submitter ? `, claimed by ${approveFor.submitter.name}` : ''}.
            </p>
            <p className="mt-2 text-[11.5px] text-ovs-crm-text-muted">
              It then counts in the expense totals and can be paid. Your name and the time are recorded as the approval.
            </p>
          </div>
        )}
      </CrmModal>
      <CrmModal
        open={rejectFor !== null}
        onClose={() => setRejectFor(null)}
        title="Reject expense"
        description={rejectFor ? `${rejectFor.expense_number} — ${formatCurrency(rejectFor.amount)}` : ''}
        size="sm"
        footer={
          <>
            <CrmButton tone="ghost" onClick={() => setRejectFor(null)}>
              Cancel
            </CrmButton>
            <CrmButton
              tone="primary"
              disabled={rejectReason.trim() === ''}
              onClick={() => {
                if (rejectFor) {
                  move(rejectFor, 'rejected', { reason: rejectReason.trim() });
                  setRejectFor(null);
                }
              }}
            >
              Reject
            </CrmButton>
          </>
        }
      >
        <div className="pt-1">
          <label className="block text-[11.5px] font-semibold text-ovs-crm-text-secondary">Reason</label>
          <CrmInput
            value={rejectReason}
            onChange={(e) => setRejectReason(e.target.value)}
            placeholder="The person who claimed it will see this"
            maxLength={500}
            className="mt-1 w-full"
          />
          <p className="mt-2 text-[11.5px] text-ovs-crm-text-muted">A rejected expense is not counted in any total and cannot be approved later.</p>
        </div>
      </CrmModal>
    </FinanceShell>
  );
}
