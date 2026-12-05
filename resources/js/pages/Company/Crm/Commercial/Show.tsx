import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
  AlertTriangle,
  ArrowUpRight,
  Check,
  Download,
  FileCheck,
  FileText,
  History,
  IndianRupee,
  Lock,
  Percent,
  Receipt as ReceiptIcon,
  Send,
  X,
} from 'lucide-react';
import {
  CrmShell,
  CrmCard,
  CrmStatusPill,
  CrmButton,
  CrmBackButton,
  CrmValue,
  CrmSection,
  CrmChip,
  CrmEmpty,
  CrmItem,
  CrmNotice,
  CrmRing,
  washStyle,
  inr,
} from '@/pages/Company/design';
import type { CommercialDetailPayload, QuotationItemType } from './commercial';
import {
  RECONCILIATION_HELP,
  RECONCILIATION_LABEL,
  RECONCILIATION_TONE,
  STATUS_TONE,
  settledPercent,
  writtenDate,
  writtenMoment,
} from './commercialPresentation';
import { QuotationActionModal, type QuotationAction } from './components/QuotationActionModal';
import { QuotationDiscountModal } from './components/QuotationDiscountModal';
import { RecordPaymentModal } from './components/RecordPaymentModal';

/** `bank_transfer` is a column value; this is how it reads. */
const sentence = (value: string) => value.charAt(0).toUpperCase() + value.slice(1).replace(/_/g, ' ');

/** Labels for a package-derived line item — never shown for a custom one. */
const ITEM_TYPE_LABEL: Partial<Record<QuotationItemType, string>> = {
  package_base: 'Package',
  additional_users: 'Additional Users',
  addon: 'Add-on',
};

/**
 * One commercial record, in full.
 *
 * Six things a person comes here to find out: what was offered, on what terms,
 * whether it was agreed, whether it was paid, what changed along the way, and
 * what they may do about it now. The page it replaces answered the first two.
 *
 * Every action is gated on a server `can` flag. Nothing here decides a
 * permission in the browser.
 */
export default function CommercialShow({
  quotation,
  terms,
  paymentTerms,
  implementationTerms,
  supportTerms,
  cancellationTerms,
  notes,
  rejectionReason,
  sentAt,
  delivery,
  clientOpenedAt,
  approvedAt,
  versions,
  history,
  items,
  payments,
  approval,
  gst,
  documents,
  can,
}: CommercialDetailPayload) {
  const [action, setAction] = useState<QuotationAction | null>(null);
  const [editingDiscount, setEditingDiscount] = useState(false);
  const [recordingPayment, setRecordingPayment] = useState(false);
  const [issuingProforma, setIssuingProforma] = useState(false);

  const settlement = quotation.settlement;
  const reconciliation = settlement?.reconciliation;
  const attention = Boolean(settlement?.needsAttention);

  /*
   * `quotation.discount` as recorded, not re-derived from subtotal and grand
   * total. It used to be `subtotal - grandTotal`, which only worked back when
   * tax was always ₹0 — real GST now sits on top of the subtotal, so a
   * quotation with a real discount AND real tax can have `grandTotal` exceed
   * `subtotal`, and that arithmetic silently reported no discount at all.
   */
  const headerDiscount = quotation.discount;
  const lineDiscounts = items.reduce((sum, item) => sum + item.discount, 0);
  /**
   * Total tax, however it was reached: `grandTotal = (subtotal - discount) +
   * tax`. Valid whether or not the GST split could be resolved — used as the
   * flat fallback row below, and as the pre-discount-change preview the
   * discount modal shows.
   */
  const flatTax = Math.max(0, quotation.grandTotal - quotation.subtotal + headerDiscount);

  return (
    <CrmShell title={`Quotation — ${quotation.company}`}>
      <div className="mx-auto max-w-[1480px] pb-16">
        <div className="space-y-5">
          {/* ── Header ─────────────────────────────────────────────────── */}
          <CrmCard as="header" aria-label="Quotation summary" step={0} className="crm-record-head p-5 sm:p-6">
            <div className="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
              <div className="flex min-w-0 flex-col items-start gap-3">
              <CrmBackButton href={route('company.crm.quotations.index')} label="Commercials" />
              <div className="w-full min-w-0">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                  <h1 className="min-w-0 break-words text-[28px] font-light leading-[1.1] tracking-[-0.04em] text-ovs-crm-text-primary sm:text-[38px]">
                    {quotation.company}
                  </h1>
                  <CrmStatusPill tone={STATUS_TONE[quotation.status]}>{quotation.statusLabel}</CrmStatusPill>
                </div>

                <p className="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-ovs-crm-text-secondary">
                  <span className="tabular-nums text-xs">{quotation.number ?? '—'}</span>
                  {quotation.validUntil && <span>· valid to {writtenDate(quotation.validUntil)}</span>}
                  {sentAt && <span>· sent {writtenDate(sentAt)}</span>}
                  {approvedAt && <span>· approved {writtenDate(approvedAt)}</span>}
                </p>

                {/*
                  * What actually reached the client. "Sent" used to mean only that a
                  * status changed; each channel now says whether it went, and why not.
                  */}
                {delivery && (
                  <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ovs-crm-text-secondary">
                    {(['whatsapp', 'email'] as const).map((channel) => (
                      <span
                        key={channel}
                        className={delivery[channel].status === 'failed' ? 'text-ovs-crm-danger' : undefined}
                        title={delivery[channel].detail ?? undefined}
                      >
                        {channel === 'whatsapp' ? 'WhatsApp' : 'Email'}:{' '}
                        {delivery[channel].status === 'sent'
                          ? 'sent'
                          : `${delivery[channel].status}${delivery[channel].detail ? ` — ${delivery[channel].detail}` : ''}`}
                      </span>
                    ))}
                    <span>{clientOpenedAt ? `Client opened it ${writtenDate(clientOpenedAt)}` : 'Not opened yet'}</span>
                  </p>
                )}

                <div className="mt-3">
                  <CrmValue value={inr(quotation.grandTotal)} size="hero" />
                </div>
              </div>
              </div>

              <div className="flex shrink-0 flex-col gap-2 lg:items-end">
                <div className="flex flex-wrap items-center gap-2 lg:justify-end">
                  <span className="text-xs text-ovs-crm-text-secondary">
                    {quotation.owner ?? 'Unassigned'}
                  </span>
                  {quotation.leadId && (
                    <Link
                      href={route('company.crm.leads.show', quotation.leadId)}
                      className="inline-flex items-center gap-1.5 rounded-full bg-ovs-crm-surface-inset px-3 py-1.5 text-sm font-medium text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary"
                    >
                      Deal
                      <ArrowUpRight className="h-3.5 w-3.5" aria-hidden="true" />
                    </Link>
                  )}
                </div>

                <div className="flex flex-wrap items-center gap-2 lg:justify-end">
                  {/*
                    * Disabled rather than hidden once the terms are locked: a
                    * control that vanishes leaves somebody wondering where it
                    * went, and the reason is the useful part.
                    */}
                  {can.update && !['rejected', 'expired', 'converted'].includes(quotation.status) && (
                    <CrmButton
                      tone="ghost"
                      size="sm"
                      onClick={() => setEditingDiscount(true)}
                      disabled={quotation.financiallyLocked}
                      title={quotation.financiallyLocked
                        ? 'Settled and invoiced — revise the quotation to change the price.'
                        : undefined}
                    >
                      <Percent className="h-3.5 w-3.5" aria-hidden="true" />
                      Discount
                    </CrmButton>
                  )}

                  {/*
                    * Money is only recorded against an approved quotation, and
                    * only by someone holding `record-payment`. Both conditions
                    * are the server's — this renders what it already decided.
                    */}
                  {can.recordPayment && quotation.status === 'approved' && !quotation.financiallyLocked && (
                    <CrmButton tone="ghost" size="sm" onClick={() => setRecordingPayment(true)}>
                      <IndianRupee className="h-3.5 w-3.5" aria-hidden="true" />
                      Record payment
                    </CrmButton>
                  )}

                  {/*
                    * Online collection, when the gateway is set up. The link is
                    * raised for what is still owed; asking again hands back the
                    * one that already exists rather than making a second.
                    */}
                  {can.recordPayment && quotation.status === 'approved' && quotation.online.enabled && (reconciliation?.balance ?? 0) > 0 && (
                    quotation.online.pendingLink ? (
                      <CrmButton
                        tone="ghost"
                        size="sm"
                        onClick={() => navigator.clipboard?.writeText(quotation.online.pendingLink ?? '')}
                      >
                        <IndianRupee className="h-3.5 w-3.5" aria-hidden="true" />
                        Copy payment link
                      </CrmButton>
                    ) : (
                      <CrmButton
                        tone="ghost"
                        size="sm"
                        onClick={() => router.post(route('company.crm.quotations.payment-link', quotation.id), {}, { preserveScroll: true })}
                      >
                        <IndianRupee className="h-3.5 w-3.5" aria-hidden="true" />
                        Collect online
                      </CrmButton>
                    )
                  )}

                  {can.update && ['sent', 'negotiation'].includes(quotation.status) && (
                    <CrmButton
                      tone="ghost"
                      size="sm"
                      onClick={() => router.post(route('company.crm.quotations.resend', quotation.id), {}, { preserveScroll: true })}
                    >
                      <Send className="h-3.5 w-3.5" aria-hidden="true" />
                      Send again
                    </CrmButton>
                  )}

                  {can.update && quotation.status === 'draft' && (
                    <CrmButton tone="ghost" size="sm" onClick={() => setAction('send')}>
                      <Send className="h-3.5 w-3.5" aria-hidden="true" />
                      Send
                    </CrmButton>
                  )}

                  {/* A draft held back by its discount is approved here, before it can be sent. */}
                  {can.approve && (['sent', 'negotiation'].includes(quotation.status) || (quotation.status === 'draft' && Boolean(approval?.blocked_reason))) && (
                    <>
                      <CrmButton tone="ghost" size="sm" onClick={() => setAction('approve')}>
                        <Check className="h-3.5 w-3.5" aria-hidden="true" />
                        Approve
                      </CrmButton>
                      <CrmButton tone="ghost" size="sm" onClick={() => setAction('reject')}>
                        <X className="h-3.5 w-3.5" aria-hidden="true" />
                        Reject
                      </CrmButton>
                    </>
                  )}

                  {/*
                    * A proforma only makes sense between Approved and
                    * settled — the server's own guard, mirrored here so the
                    * button never offers something it will refuse.
                    */}
                  {documents.canIssueProforma && (
                    <CrmButton
                      tone="ghost"
                      size="sm"
                      loading={issuingProforma}
                      disabled={issuingProforma}
                      onClick={() => {
                        setIssuingProforma(true);
                        router.post(
                          route('company.crm.quotations.proforma.issue', quotation.id),
                          {},
                          { preserveScroll: true, onFinish: () => setIssuingProforma(false) },
                        );
                      }}
                    >
                      <FileCheck className="h-3.5 w-3.5" aria-hidden="true" />
                      Issue proforma
                    </CrmButton>
                  )}

                  {documents.proforma && (
                    <a
                      href={documents.proforma.pdfUrl}
                      className="inline-flex items-center gap-1.5 rounded-full bg-ovs-crm-surface-inset px-3 py-1.5 text-xs font-medium text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary"
                    >
                      <Download className="h-3.5 w-3.5" aria-hidden="true" />
                      Proforma
                    </a>
                  )}

                  {documents.taxInvoice && (
                    <a
                      href={documents.taxInvoice.pdfUrl}
                      className="inline-flex items-center gap-1.5 rounded-full bg-ovs-crm-surface-inset px-3 py-1.5 text-xs font-medium text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary"
                    >
                      <Download className="h-3.5 w-3.5" aria-hidden="true" />
                      Tax Invoice
                    </a>
                  )}

                  <a
                    href={route('company.crm.quotations.pdf', quotation.id)}
                    className="inline-flex items-center gap-1.5 rounded-full bg-ovs-crm-surface-inset px-3 py-1.5 text-xs font-medium text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary"
                  >
                    <Download className="h-3.5 w-3.5" aria-hidden="true" />
                    PDF
                  </a>
                </div>
              </div>
            </div>

            {/*
              * Why a send is blocked, said before somebody presses the button.
              * The threshold is commercial policy and comes from the approval
              * service, not from anything computed here.
              */}
            {approval?.blocked_reason && (
              <p className="mt-4 flex items-start gap-2 rounded-2xl bg-ovs-crm-accent-yellow-soft px-4 py-3 text-sm text-ovs-crm-accent-yellow-text">
                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                <span>
                  {approval.blocked_reason}
                  {approval.requires_approval && (
                    <> Discount is {approval.discount_percent}%, above the {approval.threshold_percent}% a rep may give unaided.</>
                  )}
                </span>
              </p>
            )}

            {quotation.financiallyLocked && (
              <p className="mt-4 flex items-start gap-2 rounded-2xl bg-ovs-crm-surface-inset px-4 py-3 text-sm text-ovs-crm-text-secondary">
                <Lock className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                <span>
                  Settled and invoiced, so the price and discount are fixed. The customer holds
                  that invoice — to charge something different, revise this quotation and the new
                  version gets its own terms.
                </span>
              </p>
            )}

            {rejectionReason && (
              <p className="mt-4 rounded-2xl bg-ovs-crm-accent-coral-soft px-4 py-3 text-sm text-ovs-crm-accent-coral-text">
                Rejected — {rejectionReason}
              </p>
            )}
          </CrmCard>

          {/* ── Money ──────────────────────────────────────────────────── */}
          <Zone title="Payment & invoice" step={1} icon={IndianRupee} hue="#1F9D66">
            {settlement && reconciliation ? (
              <>
                <div className="flex flex-wrap items-center gap-3">
                  <CrmStatusPill tone={RECONCILIATION_TONE[reconciliation.state]}>
                    {RECONCILIATION_LABEL[reconciliation.state]}
                  </CrmStatusPill>

                  {/*
                    * The invoice follows the money. Saying so stops an absent
                    * number reading as a document somebody forgot to attach.
                    */}
                  {settlement.number ? (
                    <span className="tabular-nums text-xs text-ovs-crm-text-secondary">{settlement.number}</span>
                  ) : (
                    <span className="text-sm text-ovs-crm-text-secondary">
                      Invoice is raised once this quotation is settled in full
                    </span>
                  )}
                </div>

                {/*
                  * The two states where the record itself is wrong get an
                  * explanation, not just a colour — a pill alone does not say
                  * what somebody should do next.
                  */}
                {attention && <CrmNotice tone="bad" className="mt-3" title={RECONCILIATION_HELP[reconciliation.state]} />}

                <div className="mt-4 flex flex-col items-center gap-4 md:flex-row md:items-center">
                  {/* A mismatched record has no honest share to draw. */}
                  {reconciliation.state !== 'mismatch' && (
                    <div
                      className="shrink-0"
                      role="progressbar"
                      aria-valuenow={settledPercent(reconciliation.settled, reconciliation.expected)}
                      aria-valuemin={0}
                      aria-valuemax={100}
                      aria-label="Settled against agreed"
                    >
                      <CrmRing
                        value={settledPercent(reconciliation.settled, reconciliation.expected)}
                        max={100}
                        color={attention ? '#E5484D' : '#1F9D66'}
                        size={156}
                        thickness={13}
                        caption={
                          <>
                            <span className="text-[40px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary">
                              {settledPercent(reconciliation.settled, reconciliation.expected)}%
                            </span>
                            <span className="mt-1 text-[12px] text-ovs-crm-text-secondary">collected</span>
                          </>
                        }
                      />
                    </div>
                  )}
                  <dl className="grid w-full min-w-0 flex-1 grid-cols-2 gap-2.5">
                    <Stat hue="#2F6BE4" label="Agreed" value={inr(reconciliation.expected)} />
                    <Stat hue="#1F9D66" label="Settled" value={inr(reconciliation.settled)} />
                    <Stat
                      hue={reconciliation.balance < 0 ? '#E5484D' : '#E8912D'}
                      label={reconciliation.balance < 0 ? 'Overpaid by' : 'Outstanding'}
                      value={inr(Math.abs(reconciliation.balance))}
                      tone={reconciliation.balance < 0 ? 'bad' : undefined}
                    />
                    <Stat hue="#7C6FE0" label="Payments" value={String(reconciliation.payments)} />
                  </dl>
                </div>

                {payments.length > 0 && (
                  <ul className="mt-3 space-y-2">
                    {payments.map((p) => (
                      <CrmItem
                        key={p.id}
                        as="li"
                        compact
                        icon={ReceiptIcon}
                        hue={p.receiptUrl ? '#1F9D66' : '#E8912D'}
                        title={inr(p.amount)}
                        meta={[p.status === 'successful' ? 'Settled' : sentence(p.status), p.gateway ? (p.gateway === 'upi' ? 'UPI' : sentence(p.gateway)) : null, p.reference, writtenMoment(p.at)].filter(Boolean).join(' · ')}
                        badges={
                          /* Never present for a pending or failed payment. */
                          p.receiptUrl ? (
                            <a href={p.receiptUrl} className="inline-flex items-center gap-1 rounded-full bg-white px-3 py-1 text-[11.5px] font-semibold text-ovs-crm-text-primary shadow-ovs-crmCard">
                              <ReceiptIcon className="h-3 w-3" aria-hidden="true" />
                              Receipt
                            </a>
                          ) : undefined
                        }
                      />
                    ))}
                  </ul>
                )}
              </>
            ) : (
              <CrmEmpty compact icon={Lock} hue="#E8912D" title="Not approved yet" description="Not approved yet — money is only recorded against an approved quotation." />
            )}
          </Zone>

          {/* ── Line items ─────────────────────────────────────────────── */}
          <Zone title="What was quoted" step={2} icon={FileText} hue="#7C6FE0" aside={`${items.length} ${items.length === 1 ? 'line' : 'lines'}`}>
            {items.length === 0 ? (
              <CrmEmpty compact icon={FileText} hue="#7C6FE0" title="No line items" description="No line items on this quotation." />
            ) : (
              /* A line each: what it is, how many at what price, and its total. */
              <ul className="space-y-2">
                {items.map((item) => (
                  <CrmItem
                    key={item.id}
                    as="li"
                    compact
                    icon={FileText}
                    hue="#7C6FE0"
                    title={item.title}
                    meta={[item.description, `${item.quantity} × ${inr(item.unitPrice)}`, item.discount ? `${inr(item.discount)} off` : null].filter(Boolean).join(' · ')}
                    value={inr(item.total)}
                    badges={item.itemType && item.itemType !== 'custom' ? <CrmChip dot>{ITEM_TYPE_LABEL[item.itemType] ?? ''}</CrmChip> : undefined}
                  />
                ))}
              </ul>
            )}

            <dl className="mt-3 space-y-1.5 rounded-[20px] p-4 text-sm" style={washStyle('#2F6BE4', 11)}>
              <TotalRow label="Subtotal" value={inr(quotation.subtotal)} />
              {lineDiscounts > 0 && <TotalRow label="Line discounts" value={`− ${inr(lineDiscounts)}`} />}
              {headerDiscount > 0 && (
                <TotalRow
                  label={`Discount${approval.discount_type === 'percentage' ? ` · ${approval.discount_value}%` : ''}`}
                  value={`− ${inr(headerDiscount)}`}
                />
              )}
              {/*
                * Null for a quotation that predates the GST breakdown — it
                * keeps showing only the flat total below rather than a split
                * fabricated for money nobody recorded the state data for.
                */}
              {gst && gst.type === 'igst' && (
                <TotalRow label={`IGST @ ${trimRate(gst.rate)}%`} value={`+ ${inr(gst.igst)}`} />
              )}
              {gst && gst.type === 'cgst_sgst' && (
                <>
                  <TotalRow label={`CGST @ ${trimRate(gst.rate / 2)}%`} value={`+ ${inr(gst.cgst)}`} />
                  <TotalRow label={`SGST @ ${trimRate(gst.rate / 2)}%`} value={`+ ${inr(gst.sgst)}`} />
                </>
              )}
              {/*
                * A rate still applies even where the intra-/inter-state split
                * could not be resolved (seller or lead state missing) — see
                * `GstCalculationService`. Shown as a flat figure rather than
                * silently absorbed into the jump from Subtotal to Total.
                */}
              {!gst && flatTax > 0 && <TotalRow label="Tax" value={`+ ${inr(flatTax)}`} />}
              <TotalRow label="Total" value={inr(quotation.grandTotal)} strong />
            </dl>

            {(terms || paymentTerms || implementationTerms || supportTerms || cancellationTerms || notes) && (
              <dl className="mt-3 grid grid-cols-1 gap-2.5 md:grid-cols-2">
                <TermRow label="Payment terms" value={paymentTerms} />
                <TermRow label="Implementation & setup" value={implementationTerms} />
                <TermRow label="Support / AMC" value={supportTerms} />
                <TermRow label="Cancellation & refund" value={cancellationTerms} />
                <TermRow label="Terms & conditions" value={terms} />
                {notes && (
                  <div className="col-span-full rounded-[18px] p-3.5" style={washStyle('#E8912D', 12)}>
                    <dt className="text-xs font-medium uppercase tracking-wide text-ovs-crm-text-secondary">Notes · internal</dt>
                    <dd className="mt-1 whitespace-pre-line break-words text-sm text-ovs-crm-text-primary">{notes}</dd>
                  </div>
                )}
              </dl>
            )}
          </Zone>

          {/* ── Revisions ──────────────────────────────────────────────── */}
          {versions.length > 1 && (
            <Zone title="Revisions" step={3} icon={History} hue="#2A9DB0" aside={`${versions.length} versions`}>
              <ol className="space-y-2">
                {versions.map((v) => (
                  <CrmItem
                    key={v.id}
                    as="li"
                    compact
                    icon={FileText}
                    hue={v.isCurrent ? '#2F6BE4' : '#8A93AA'}
                    title={`v${v.version} · ${v.number ?? '—'}`}
                    value={inr(v.grandTotal)}
                    href={v.isCurrent ? undefined : route('company.crm.quotations.show', v.id)}
                    openLabel={`Open version ${v.version}`}
                    badges={v.isCurrent ? <CrmStatusPill tone="info" className="!bg-white">Viewing</CrmStatusPill> : undefined}
                  />
                ))}
              </ol>
            </Zone>
          )}

          {/* ── History ────────────────────────────────────────────────── */}
          <Zone title="History" step={4} icon={History} hue="#2A9DB0">
            {history.length === 0 ? (
              <CrmEmpty compact icon={History} hue="#2A9DB0" title="Nothing recorded yet" />
            ) : (
              <ol className="space-y-2">
                {history.map((entry) => (
                  <CrmItem
                    key={entry.id}
                    as="li"
                    compact
                    icon={History}
                    hue="#2A9DB0"
                    kicker={
                      <>
                        {writtenMoment(entry.at)}
                        {entry.by && <> · {entry.by}</>}
                      </>
                    }
                    title={<span className="font-medium">{entry.description ?? entry.action}</span>}
                  />
                ))}
              </ol>
            )}
          </Zone>
        </div>
      </div>

      <QuotationDiscountModal
        isOpen={editingDiscount}
        onClose={() => setEditingDiscount(false)}
        quotationId={quotation.id}
        company={quotation.company}
        subtotal={quotation.subtotal}
        tax={flatTax}
        currentDiscount={headerDiscount}
        isApproved={quotation.status === 'approved'}
        approval={approval}
      />

      {reconciliation && (
        <RecordPaymentModal
          isOpen={recordingPayment}
          onClose={() => setRecordingPayment(false)}
          quotationId={quotation.id}
          company={quotation.company}
          reconciliation={reconciliation}
        />
      )}

      {action && (
        <QuotationActionModal
          isOpen
          kind={action}
          quotationId={quotation.id}
          company={quotation.company}
          discount={quotation.discount}
          onClose={() => setAction(null)}
        />
      )}
    </CrmShell>
  );
}

function Zone({
  title,
  step,
  icon,
  hue,
  aside,
  children,
}: {
  title: string;
  step: number;
  icon: React.ElementType;
  hue: string;
  aside?: string;
  children: React.ReactNode;
}) {
  return (
    <CrmSection title={title} description={aside} icon={icon} hue={hue} step={step}>
      {children}
    </CrmSection>
  );
}

function TermRow({ label, value }: { label: string; value: string | null }) {
  if (!value) return null;

  return (
    <div className="min-w-0 rounded-[18px] p-3.5" style={washStyle('#7C6FE0', 10)}>
      <dt className="text-xs font-medium uppercase tracking-wide text-ovs-crm-text-secondary">{label}</dt>
      <dd className="mt-1 whitespace-pre-line break-words text-sm text-ovs-crm-text-primary">{value}</dd>
    </div>
  );
}

function TotalRow({ label, value, strong }: { label: string; value: string; strong?: boolean }) {
  return (
    <div className="flex items-baseline justify-between gap-3">
      <dt className={strong ? 'font-medium text-ovs-crm-text-primary' : 'text-ovs-crm-text-secondary'}>{label}</dt>
      <dd className={`tabular-nums ${strong ? 'text-base font-semibold text-ovs-crm-text-primary' : 'text-ovs-crm-text-secondary'}`}>
        {value}
      </dd>
    </div>
  );
}

/** "18" rather than "18.00"; "9" rather than "9.00" for a halved rate. */
function trimRate(rate: number): string {
  return Number(rate.toFixed(2)).toString();
}

function Stat({ label, value, tone, hue }: { label: string; value: string; tone?: 'bad'; hue: string }) {
  return (
    <div className="min-w-0 rounded-[18px] p-3.5" style={washStyle(hue, 13)}>
      <dt className="text-[12px] font-medium text-ovs-crm-text-secondary">{label}</dt>
      <dd className={`mt-1.5 break-words text-[23px] font-light leading-[1.15] tracking-[-0.035em] tabular-nums sm:text-[28px] ${
        tone === 'bad' ? 'text-ovs-crm-accent-coral-text' : 'text-ovs-crm-text-primary'
      }`}
      >
        {value}
      </dd>
    </div>
  );
}
