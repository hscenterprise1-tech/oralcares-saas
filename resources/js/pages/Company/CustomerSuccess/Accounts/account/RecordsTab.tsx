import React from 'react';
import { FileText, LifeBuoy, Paperclip, Receipt, ReceiptText } from 'lucide-react';
import { CrmButton, CrmEmpty, CrmItem, CrmSection, CrmStatusPill, csToneHex, humanize, inr, priorityTone, statusTone } from '@/pages/Company/design';
import type { AccountPageProps } from './types';

/*
 * The money and the paper: what was priced, what was billed and paid, the
 * agreements and files, and every support ticket.
 */
export function RecordsTab({
  account,
  invoices = [],
  quotations = [],
  commercialDocuments = [],
  attachedFiles = [],
  supportTickets = [],
}: Pick<AccountPageProps, 'account' | 'invoices' | 'quotations' | 'commercialDocuments' | 'attachedFiles' | 'supportTickets'>) {
  const billed = invoices.reduce((sum, invoice) => sum + invoice.total_amount, 0);
  const paid = invoices.filter((invoice) => invoice.paid_at).reduce((sum, invoice) => sum + invoice.total_amount, 0);

  return (
    <div className="grid grid-cols-1 items-start gap-3.5 lg:grid-cols-2">
      <CrmSection
        title="Invoices"
        description={invoices.length > 0 ? `${inr(paid)} paid of ${inr(billed)} billed` : 'Raised when an approved quotation is paid'}
        icon={ReceiptText}
        hue={csToneHex('good')}
      >
        {invoices.length === 0 ? (
          <CrmEmpty compact icon={ReceiptText} hue={csToneHex('good')} title="No invoices" description="None raised for this customer yet." />
        ) : (
          <ul className="space-y-2">
            {invoices.map((invoice) => (
              <CrmItem
                key={invoice.id}
                as="li"
                compact
                icon={ReceiptText}
                hue={csToneHex(invoice.paid_at ? 'good' : 'warn')}
                kicker={invoice.invoice_number}
                title={inr(invoice.total_amount)}
                meta={invoice.paid_at ? `Paid ${invoice.paid_at}` : invoice.issued_at ? `Issued ${invoice.issued_at}` : undefined}
                badges={<CrmStatusPill tone={statusTone(invoice.status)}>{humanize(invoice.status)}</CrmStatusPill>}
              />
            ))}
          </ul>
        )}
      </CrmSection>

      <CrmSection title="Quotations" description="What was priced" icon={Receipt} hue={csToneHex('info')}>
        {quotations.length === 0 ? (
          <CrmEmpty compact icon={Receipt} hue={csToneHex('info')} title="No quotations" description="Quotations made on their deal in CRM appear here." />
        ) : (
          <ul className="space-y-2">
            {quotations.map((quotation) => (
              <CrmItem
                key={quotation.id}
                as="li"
                compact
                icon={Receipt}
                hue={csToneHex('info')}
                kicker={quotation.quotation_number}
                title={inr(quotation.total_amount)}
                meta={quotation.created_at ?? undefined}
                href={`/company/crm/quotations/${quotation.id}`}
                badges={<CrmStatusPill tone={statusTone(quotation.status)}>{humanize(quotation.status)}</CrmStatusPill>}
              />
            ))}
          </ul>
        )}
      </CrmSection>

      <CrmSection title="Documents and files" icon={Paperclip} hue={csToneHex('neutral')}>
        {commercialDocuments.length + attachedFiles.length === 0 ? (
          <CrmEmpty compact icon={Paperclip} hue={csToneHex('neutral')} title="Nothing attached" description="Agreements and files from their deal appear here." />
        ) : (
          <ul className="space-y-2">
            {commercialDocuments.map((document) => (
              <CrmItem
                key={`document-${document.id}`}
                as="li"
                compact
                icon={FileText}
                hue={csToneHex('neutral')}
                kicker={humanize(document.type)}
                title={document.document_number}
                meta={document.total_amount ? inr(document.total_amount) : undefined}
                badges={<CrmStatusPill tone={statusTone(document.status)}>{humanize(document.status)}</CrmStatusPill>}
              />
            ))}
            {attachedFiles.map((file) => (
              <CrmItem
                key={`file-${file.id}`}
                as="li"
                compact
                icon={Paperclip}
                hue={csToneHex('neutral')}
                title={file.title}
                meta={[file.uploader?.name, file.created_at ? new Date(file.created_at).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : null].filter(Boolean).join(' · ')}
              />
            ))}
          </ul>
        )}
      </CrmSection>

      <CrmSection
        title="Support tickets"
        icon={LifeBuoy}
        hue={csToneHex('bad')}
        actions={
          <CrmButton size="sm" href={`/company/support?search=${encodeURIComponent(account.name)}`}>
            Open Support
          </CrmButton>
        }
      >
        {supportTickets.length === 0 ? (
          <CrmEmpty compact icon={LifeBuoy} hue={csToneHex('info')} title="No tickets" description="Tickets raised by this customer appear here." />
        ) : (
          <ul className="space-y-2">
            {supportTickets.map((ticket) => (
              <CrmItem
                key={ticket.id}
                as="li"
                compact
                icon={LifeBuoy}
                hue={csToneHex(ticket.breaching_sla ? 'bad' : ticket.resolved_at ? 'good' : 'warn')}
                kicker={[ticket.reference, ticket.category ? humanize(ticket.category) : null].filter(Boolean).join(' · ')}
                title={ticket.subject}
                meta={ticket.resolved_at ? `Resolved ${ticket.resolved_at}` : `Opened ${ticket.opened_at ?? ''}`}
                href={`/company/support/${ticket.id}`}
                badges={
                  <>
                    <CrmStatusPill tone={statusTone(ticket.status)}>{humanize(ticket.status)}</CrmStatusPill>
                    <CrmStatusPill tone={priorityTone(ticket.priority)}>{humanize(ticket.priority)}</CrmStatusPill>
                    {ticket.breaching_sla && <CrmStatusPill tone="bad">Late</CrmStatusPill>}
                  </>
                }
              />
            ))}
          </ul>
        )}
      </CrmSection>
    </div>
  );
}
