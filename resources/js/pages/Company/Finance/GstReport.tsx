import React from 'react';
import { router } from '@inertiajs/react';
import { Download, FileText, IndianRupee, Receipt } from 'lucide-react';
import { CrmCard, CrmEmpty, CrmInput, CrmPageHead, CrmPageStat, inr } from '@/pages/Company/design';
import { FinanceShell } from './components/FinanceShell';
import { employeeDate } from '@/pages/Company/People/employeeStatus';

interface Props {
  month: string;
  invoices: Array<{
    id: number;
    number: string;
    date: string | null;
    customer: string | null;
    gstin: string | null;
    taxable: number;
    cgst: number;
    sgst: number;
    igst: number;
    total: number;
    tax: number;
  }>;
  totals: { taxable: number; cgst: number; sgst: number; igst: number; total: number; credit_notes: number; input_tax: number; tax: number; unsplit: number };
}

export default function GstReport({ month, invoices, totals }: Props) {
  const rows: Array<[string, number]> = [
    ['Taxable value', totals.taxable],
    ['CGST', totals.cgst],
    ['SGST', totals.sgst],
    ['IGST', totals.igst],
    ...(totals.unsplit > 0 ? ([['Tax not split', totals.unsplit]] as Array<[string, number]>) : []),
    ['Total GST', totals.tax],
    ['Invoice total', totals.total],
    ['Credit notes issued', totals.credit_notes],
    ['GST recorded on expenses', totals.input_tax],
  ];

  return (
    <FinanceShell title="GST report">
      <CrmPageHead
        eyebrow="Finance"
        title="GST report"
        description="One month of recorded figures for your accountant. Nothing is filed from here."
        actions={
          <>
            <CrmInput
              type="month"
              aria-label="Month"
              value={month}
              onChange={(e) => e.target.value && router.get('/company/finance/gst', { month: e.target.value }, { preserveScroll: true })}
              className="w-44"
            />
            <a
              href={`/company/finance/gst/export?month=${month}`}
              className="inline-flex h-10 items-center gap-2 rounded-full bg-white px-4 text-[13px] font-semibold text-ovs-crm-text-primary shadow-ovs-crmCard"
            >
              <Download className="h-4 w-4" aria-hidden="true" /> Download CSV
            </a>
          </>
        }
        stats={
          <>
            <CrmPageStat icon={IndianRupee} value={inr(totals.tax)} caption="GST charged on invoices" />
            <CrmPageStat icon={Receipt} value={inr(totals.input_tax)} caption="GST on expenses" />
            <CrmPageStat icon={FileText} value={invoices.length} caption="Invoices this month" />
          </>
        }
      />

      <div className="grid grid-cols-1 gap-3 lg:grid-cols-[320px_minmax(0,1fr)]">
        <CrmCard className="p-5">
          <h2 className="mb-3 text-[15px] font-semibold text-ovs-crm-text-primary">Month totals</h2>
          {totals.unsplit > 0 && (
            <p className="mb-3 rounded-[14px] bg-[#FFF3D6] px-3 py-2 text-[12.5px] text-[#7A5200]">
              Some invoices have tax with no CGST, SGST or IGST split. Add your company state and GSTIN in{' '}
              <a href="/company/administration/settings" className="font-semibold underline">
                Settings
              </a>{' '}
              so new invoices are split.
            </p>
          )}
          <dl className="space-y-2">
            {rows.map(([label, value]) => (
              <div key={label} className="flex items-baseline justify-between gap-3">
                <dt className="text-[13px] text-ovs-crm-text-secondary">{label}</dt>
                <dd className="text-[13.5px] font-semibold tabular-nums text-ovs-crm-text-primary">{inr(value)}</dd>
              </div>
            ))}
          </dl>
        </CrmCard>

        <CrmCard className="p-5">
          <h2 className="mb-3 text-[15px] font-semibold text-ovs-crm-text-primary">Invoices</h2>
          {invoices.length === 0 ? (
            <CrmEmpty compact icon={FileText} title="No invoices in this month" />
          ) : (
            <ul className="space-y-2">
              {invoices.map((row) => (
                <li key={row.id} className="crm-row grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 rounded-[16px] px-4 py-3">
                  <span className="min-w-0">
                    <span className="block break-words text-[13.5px] font-medium text-ovs-crm-text-primary">
                      {row.number} · {row.customer ?? 'Customer'}
                    </span>
                    <span className="block break-words text-[12px] text-ovs-crm-text-secondary">
                      {employeeDate(row.date)}
                      {row.gstin ? ` · ${row.gstin}` : ''}
                    </span>
                  </span>
                  {/* The two figures stay one under the other, so they sit in the same place on every row. */}
                  <span className="text-right tabular-nums">
                    <span className="block text-[13.5px] font-semibold text-ovs-crm-text-primary">{inr(row.total)}</span>
                    <span className="block text-[12px] text-ovs-crm-text-secondary">GST {inr(row.tax)}</span>
                  </span>
                </li>
              ))}
            </ul>
          )}
        </CrmCard>
      </div>
    </FinanceShell>
  );
}
