import React, { useEffect, useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowUpRight, Check, Clock, FileText, Plus, Wallet, Search, Send, X } from 'lucide-react';
import {
  CrmShell,
  CrmPageHead,
  CrmPageStat,
  CrmCard,
  CrmStatusPill,
  CrmButton,
  CrmInput,
  CrmDataState,
  washStyle,
  inkOf,
  inr,
} from '@/pages/Company/design';
import type { CommercialListPayload, QuotationRow, QuotationStatusValue } from './commercial';
import {
  RECONCILIATION_LABEL,
  RECONCILIATION_TONE,
  STATUS_TONE,
  settledPercent,
  writtenDate,
} from './commercialPresentation';
import { QuotationCreateModal } from './components/QuotationCreateModal';
import { QuotationActionModal, type QuotationAction } from './components/QuotationActionModal';

/**
 * Commercials.
 *
 * Rebuilt against the server contract rather than extended. The page it
 * replaces listed proposals and nothing else — a module named Commercials could
 * not answer *what have we billed, and who has paid?*, because agreements and
 * payments were only ever visible from inside one deal.
 *
 * Order is urgency, decided server-side, and a money discrepancy sits above
 * everything: an overpaid or internally inconsistent document is the only state
 * where the record itself is wrong rather than merely unfinished.
 */

const GROUPS: Array<{ key: string; label: string; match: (r: QuotationRow) => boolean; urgent?: boolean }> = [
  {
    key: 'attention',
    label: 'Money does not reconcile',
    match: (r) => Boolean(r.settlement?.needsAttention),
    urgent: true,
  },
  {
    key: 'awaiting-money',
    label: 'Approved, awaiting payment',
    match: (r) => r.status === 'approved'
      && !r.settlement?.needsAttention
      && (r.settlement?.reconciliation.state === 'unpaid' || r.settlement?.reconciliation.state === 'partially_paid'),
    urgent: true,
  },
  { key: 'negotiation', label: 'In negotiation', match: (r) => r.status === 'negotiation' && !r.settlement?.needsAttention, urgent: true },
  { key: 'sent', label: 'Awaiting the customer', match: (r) => r.status === 'sent' && !r.settlement?.needsAttention },
  {
    key: 'approved',
    label: 'Settled',
    /*
     * Only the ones actually settled. Without the payment-state check this
     * matched every approved row, so an unpaid quotation appeared twice — once
     * under "awaiting payment" and again here, which reads as two records.
     */
    match: (r) => r.status === 'approved'
      && !r.settlement?.needsAttention
      && r.settlement?.reconciliation.state === 'paid',
  },
  { key: 'draft', label: 'Drafts', match: (r) => r.status === 'draft' && !r.settlement?.needsAttention },
  { key: 'closed', label: 'Closed', match: (r) => ['rejected', 'expired', 'converted'].includes(r.status) && !r.settlement?.needsAttention },
];

export default function CommercialIndex({
  rows = [],
  truncated = null,
  counts,
  money,
  filters,
  can,
  leads = [],
  statuses = [],
  packages = [],
  addons = [],
}: CommercialListPayload) {
  const [search, setSearch] = useState(filters?.search ?? '');
  const [status, setStatus] = useState<QuotationStatusValue | null>(filters?.status ?? null);
  /*
   * `?new=<deal id>` opens the New quotation form on that deal — the link the
   * deal page's Closing card offers. The parameter is dropped once read so a
   * refresh does not reopen the form.
   */
  const requestedDeal = useMemo(() => {
    if (typeof window === 'undefined') return null;
    const value = Number(new URLSearchParams(window.location.search).get('new'));

    return Number.isInteger(value) && value > 0 ? value : null;
  }, []);
  const [creating, setCreating] = useState(Boolean(can.create && requestedDeal));

  useEffect(() => {
    if (! requestedDeal) return;

    const timer = window.setTimeout(() => window.history.replaceState(window.history.state, '', window.location.pathname), 300);

    return () => window.clearTimeout(timer);
  }, [requestedDeal]);

  const [action, setAction] = useState<{ row: QuotationRow; kind: QuotationAction } | null>(null);

  const visible = useMemo(() => {
    const term = search.trim().toLowerCase();

    return rows.filter((row) => {
      if (status && row.status !== status) return false;
      if (!term) return true;

      return `${row.company} ${row.number ?? ''} ${row.owner ?? ''}`.toLowerCase().includes(term);
    });
  }, [rows, search, status]);

  const grouped = useMemo(
    () => GROUPS
      .map((g) => ({ ...g, rows: visible.filter(g.match) }))
      .filter((g) => g.rows.length > 0),
    [visible],
  );

  return (
    <CrmShell title="Commercials">
      <div className="pb-16">
        <CrmPageHead
          eyebrow="CRM"
          title="Commercials"
          /* Agreed beside received: the gap is what a commercial team chases. */
          stats={
            <>
              <CrmPageStat icon={FileText} hue="#235496" value={inr(money.proposed)} caption="Proposed" />
              <CrmPageStat icon={Check} hue="#235496" value={inr(money.agreed)} caption="Agreed" />
              <CrmPageStat icon={Wallet} hue="#1F9D66" value={inr(money.settled)} caption="Received" />
              <CrmPageStat icon={Clock} hue={money.outstanding > 0 ? '#E8912D' : '#8A93AA'} value={inr(money.outstanding)} caption="Outstanding" />
            </>
          }
          actions={can.create ? (
            <CrmButton tone="primary" icon={Plus} onClick={() => setCreating(true)}>
              New quotation
            </CrmButton>
          ) : undefined}
        />

        {counts.needsAttention > 0 && (
          <p className="mb-5 flex items-start gap-2 rounded-2xl bg-ovs-crm-accent-coral-soft px-4 py-3 text-sm text-ovs-crm-accent-coral-text">
            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            <span>
              {counts.needsAttention} {counts.needsAttention === 1 ? 'agreement does' : 'agreements do'} not
              reconcile — the money received does not match what was agreed.
            </span>
          </p>
        )}

        {/* Search and the status views */}
        <div className="mb-5 mt-3 flex flex-col gap-3 lg:flex-row lg:items-center">
          <div className="relative flex-1">
            <label className="sr-only" htmlFor="commercial-search">Search commercials</label>
            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ovs-crm-text-secondary" aria-hidden="true" />
            <CrmInput
              id="commercial-search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search by company, number or owner"
              className="pl-9"
            />
          </div>

          {/* One line that scrolls, so nine views never stack into a block. */}
          <div className="rail-scroll -mx-1 flex max-w-full items-center gap-2 overflow-x-auto px-1 py-1">
            <ViewChip label="All" count={counts.total} active={status === null} onClick={() => setStatus(null)} />
            {statuses.filter((s) => s.value === status || rows.some((r) => r.status === s.value)).map((s) => (
              <ViewChip
                key={s.value}
                label={s.label}
                count={rows.filter((r) => r.status === s.value).length}
                active={status === s.value}
                onClick={() => setStatus(status === s.value ? null : s.value)}
              />
            ))}
          </div>
        </div>

        {truncated && (
          <p className="mb-4 text-[13px] text-ovs-crm-text-secondary" role="status">
            Showing the {truncated.shown.toLocaleString()} most urgent of {truncated.total.toLocaleString()} quotations. The oldest settled and closed ones are not listed here; the figures above include every quotation.
          </p>
        )}

        {grouped.length === 0 ? (
          <CrmDataState
            kind="empty"
            title={search || status ? 'Nothing matches' : 'No commercials yet'}
            description={search || status
              ? 'Try a different search or view.'
              : 'Quotations appear here once one is raised against a deal.'}
          />
        ) : (
          <div className="space-y-6">
            {grouped.map((group) => (
              <section key={group.key} aria-labelledby={`group-${group.key}`}>
                <h2
                  id={`group-${group.key}`}
                  className="mb-3 flex items-center gap-2.5 text-[22px] font-light leading-[27px] tracking-[-0.035em] text-ovs-crm-text-primary sm:text-[24px]"
                >
                  {group.urgent && <AlertTriangle className="h-5 w-5 shrink-0 text-ovs-crm-accent-coral" aria-hidden="true" />}
                  {group.label}
                  <span className="rounded-full bg-ovs-crm-ink px-2.5 py-0.5 text-[12px] font-semibold tracking-normal text-white">{group.rows.length}</span>
                </h2>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                  {group.rows.map((row, index) => (
                    <CommercialRow
                      key={row.id}
                      row={row}
                      step={index}
                      onAction={(kind) => setAction({ row, kind })}
                    />
                  ))}
                </div>
              </section>
            ))}
          </div>
        )}
      </div>

      <QuotationCreateModal
        isOpen={creating}
        onClose={() => setCreating(false)}
        leads={leads}
        packages={packages}
        addons={addons}
        initialLeadId={requestedDeal}
      />

      {action && (
        <QuotationActionModal
          isOpen
          kind={action.kind}
          quotationId={action.row.id}
          company={action.row.company}
          discount={action.row.discount}
          onClose={() => setAction(null)}
        />
      )}
    </CrmShell>
  );
}

function ViewChip({ label, count, active, onClick }: { label: string; count: number; active: boolean; onClick: () => void }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={active}
      className={`inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-3.5 py-2 text-[12.5px] font-medium transition ${
        active
          ? 'bg-ovs-crm-ink text-white'
          : 'bg-white text-ovs-crm-text-secondary shadow-ovs-crmCard hover:text-ovs-crm-text-primary'
      }`}
    >
      {label}
      <span className={active ? 'text-white/70' : 'text-ovs-crm-text-secondary'}>{count}</span>
    </button>
  );
}

/**
 * One commercial record: the proposal, and whatever it became.
 *
 * The agreement column is the half the old list did not have. Without it a rep
 * could see that a quotation was approved and still had no way to learn whether
 * the customer had paid.
 */
function CommercialRow({
  row,
  step,
  onAction,
}: {
  row: QuotationRow;
  step: number;
  onAction: (kind: QuotationAction) => void;
}) {
  const attention = Boolean(row.settlement?.needsAttention);
  const reconciliation = row.settlement?.reconciliation;

  return (
    <CrmCard step={step} className={`flex min-w-0 flex-col !p-4 ${attention ? 'ring-1 ring-ovs-crm-accent-coral/40' : ''}`}>
      <div className="flex min-w-0 flex-1 flex-col gap-3">
        {/* Who and what */}
        <div className="min-w-0">
          <Link
            href={route('company.crm.quotations.show', row.id)}
            className="mb-2 line-clamp-2 break-words text-[16px] font-semibold leading-[21px] text-ovs-crm-text-primary hover:underline"
          >
            {row.company}
          </Link>
          <div className="flex flex-wrap items-center gap-1.5">
            {/* Once approved, the payment state below says it. */}
            {! (row.status === 'approved' && row.settlement) && (
              <CrmStatusPill tone={STATUS_TONE[row.status]}>{row.statusLabel}</CrmStatusPill>
            )}
            {row.expiringSoon && (
              <span className="text-xs font-medium text-ovs-crm-accent-yellow-text">Expiring soon</span>
            )}
          </div>

          <p className="mt-1.5 flex flex-wrap items-center gap-x-1.5 text-[12px] text-ovs-crm-text-secondary">
            <span className="tabular-nums text-xs">{row.number ?? '—'}</span>
            <span>· {row.lineCount} {row.lineCount === 1 ? 'line' : 'lines'}</span>
            {row.validUntil && <span>· valid to {writtenDate(row.validUntil)}</span>}
          </p>
        </div>

        {/* The money */}
        <p className="text-[30px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">
          {inr(row.grandTotal)}
        </p>

        {/* Whether it turned into money */}
        <div className="rounded-[16px] px-3 py-2.5" style={washStyle(attention ? '#E5484D' : row.settlement ? '#1F9D66' : '#8A93AA', 11)}>
          {row.settlement && reconciliation ? (
            <>
              <div className="flex items-center gap-2">
                <CrmStatusPill tone={RECONCILIATION_TONE[reconciliation.state]}>
                  {RECONCILIATION_LABEL[reconciliation.state]}
                </CrmStatusPill>
              </div>
              <p className="mt-1 text-xs tabular-nums text-ovs-crm-text-secondary">
                {inr(reconciliation.settled)} of {inr(reconciliation.expected)}
              </p>
              {reconciliation.state !== 'mismatch' && (
                <div
                  className="mt-1.5 h-1 w-full overflow-hidden rounded-full bg-ovs-crm-surface-inset"
                  role="progressbar"
                  aria-valuenow={settledPercent(reconciliation.settled, reconciliation.expected)}
                  aria-valuemin={0}
                  aria-valuemax={100}
                  aria-label="Settled"
                >
                  <div
                    className={`h-full rounded-full ${attention ? 'bg-ovs-crm-accent-coral' : 'bg-ovs-crm-accent-green'}`}
                    style={{ width: `${settledPercent(reconciliation.settled, reconciliation.expected)}%` }}
                  />
                </div>
              )}
            </>
          ) : (
            /*
             * Not zeros. An unapproved proposal is not money owed, which is a
             * different thing from an approved one nobody has paid.
             */
            <p className="text-sm text-ovs-crm-text-secondary">Not approved yet</p>
          )}
        </div>

        {/* Owner */}
        <p className="truncate text-[12px] text-ovs-crm-text-secondary" title={row.owner ?? 'Unassigned'}>
          Owner: {row.owner ?? 'Unassigned'}
        </p>

        {/* What to do about it */}
        <div className="mt-auto flex flex-wrap items-center gap-2">
          {row.can.update && row.status === 'draft' && (
            <CrmButton tone="secondary" size="sm" onClick={() => onAction('send')}>
              <Send className="h-3.5 w-3.5" aria-hidden="true" />
              Send
            </CrmButton>
          )}

          {row.can.approve && ['sent', 'negotiation'].includes(row.status) && (
            <>
              <CrmButton tone="secondary" size="sm" onClick={() => onAction('approve')}>
                <Check className="h-3.5 w-3.5" aria-hidden="true" />
                Approve
              </CrmButton>
              <CrmButton tone="secondary" size="sm" onClick={() => onAction('reject')}>
                <X className="h-3.5 w-3.5" aria-hidden="true" />
                Reject
              </CrmButton>
            </>
          )}

          <Link
            href={route('company.crm.quotations.show', row.id)}
            className="ml-auto inline-flex items-center gap-1 rounded-full bg-ovs-crm-ink px-3.5 py-2 text-[12px] font-semibold text-white"
          >
            Open
            <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
          </Link>
        </div>
      </div>
    </CrmCard>
  );
}
