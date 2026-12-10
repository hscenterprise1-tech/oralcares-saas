import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Award, Coins, Plus } from 'lucide-react';
import {
  CrmPageHead,
  CrmPageStat,
  CrmCard,
  CrmButton,
  CrmModal,
  CrmFormField,
  CrmInput,
  CrmSelect,
  CrmStatusPill,
  CrmDataState,
  CrmPagination,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';

/**
 * Incentive awards.
 *
 * An award is paid with salary: the next payroll run that reaches its date adds
 * it to that person's payslip. Each row says where its money has got to.
 */

interface IncentiveRow {
  id: number;
  employee_name: string | null;
  employee_code: string | null;
  description: string;
  amount: number;
  awarded_date: string | null;
  deal: { id: number; company_name: string } | null;
  recorded_at: string | null;
  pay: { state: 'paid' | 'in_payroll' | 'waiting' | 'outside'; label: string };
}

const PAY_TONE = { paid: 'good', in_payroll: 'warn', waiting: 'info', outside: 'neutral' } as const;

interface Props {
  incentives: {
    data: IncentiveRow[];
    links?: Array<{ url: string | null; label: string; active: boolean }>;
    from?: number | null;
    to?: number | null;
    total?: number | null;
  };
  filters: { search?: string; employee_id?: string };
  employees: Array<{ id: number; name: string; employee_code: string }>;
  deals: Array<{ id: number; name: string }>;
  totals: { awarded: number; count: number };
  can: { manage: boolean };
}

const money = (value: number) =>
  new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(value ?? 0);

/* Most awards are recorded the day they are given: start there, still editable. Local date, not London's. */
const today = () => {
  const now = new Date();

  return new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 10);
};

const day = (iso: string | null) =>
  iso ? new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }) : '—';

export default function IncentivesWorkspace({ incentives, filters, employees, deals, totals, can }: Props) {
  const [search, setSearch] = useState(filters.search ?? '');
  const [employeeId, setEmployeeId] = useState(filters.employee_id ?? '');
  const [form, setForm] = useState({ open: false, employeeId: '', description: '', amount: '', date: '', dealId: '' });

  const rows = incentives.data ?? [];

  const applyFilters = (next: { search?: string; employee_id?: string }) =>
    router.get(
      '/company/people/incentives',
      { search: next.search || undefined, employee_id: next.employee_id || undefined },
      { preserveState: true, preserveScroll: true, replace: true },
    );

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    router.post(
      '/company/people/incentives',
      {
        employee_id: Number(form.employeeId),
        description: form.description,
        amount: Number(form.amount),
        awarded_date: form.date,
        related_lead_id: form.dealId ? Number(form.dealId) : null,
      },
      {
        preserveScroll: true,
        onSuccess: () => setForm({ open: false, employeeId: '', description: '', amount: '', date: '', dealId: '' }),
      },
    );
  };

  return (
    <PeopleShell title="Incentives">
      <CrmPageHead
        eyebrow="People"
        title="Incentives"
        stats={
          <>
            <CrmPageStat icon={Award} value={totals.count} caption="Awards" />
            <CrmPageStat icon={Coins} value={money(totals.awarded)} caption="Awarded to date" />
          </>
        }
        actions={
          can.manage ? (
            <CrmButton tone="primary" icon={Plus} onClick={() => setForm({ ...form, open: true, date: form.date || today() })}>
              Award incentive
            </CrmButton>
          ) : undefined
        }
      />

      {/* Nothing to search until something has been awarded. */}
      {totals.count > 0 && (
        <CrmCard className="crm-filters mb-3 flex flex-wrap items-end gap-3 px-5 py-3.5">
          <div className="min-w-[200px] flex-1">
            <CrmFormField label="Search">
              <CrmInput
                type="search"
                placeholder="Award or person"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter') {
                    applyFilters({ search, employee_id: employeeId });
                  }
                }}
              />
            </CrmFormField>
          </div>

          <div className="min-w-[180px]">
            <CrmFormField label="Employee">
              <CrmSelect
                value={employeeId}
                onChange={(e) => {
                  setEmployeeId(e.target.value);
                  applyFilters({ search, employee_id: e.target.value });
                }}
              >
                <option value="">Everyone</option>
                {employees.map((employee) => (
                  <option key={employee.id} value={employee.id}>
                    {employee.name}
                  </option>
                ))}
              </CrmSelect>
            </CrmFormField>
          </div>

          <CrmButton onClick={() => applyFilters({ search, employee_id: employeeId })}>Apply</CrmButton>
        </CrmCard>
      )}

      {rows.length === 0 ? (
        <CrmDataState
          kind="empty"
          icon={Award}
          title="No incentives recorded"
          description="An award names a person, an amount and a date, and can point at the deal it came from."
        />
      ) : (
        <div className="space-y-2">
          {rows.map((row) => (
            <CrmCard key={row.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5">
              <span className="min-w-[200px] flex-1">
                <span className="flex flex-wrap items-center gap-2">
                  <span className="text-[13.5px] font-medium text-ovs-crm-text-primary">{row.description}</span>
                  {row.deal && <CrmStatusPill tone="info">{row.deal.company_name}</CrmStatusPill>}
                  <CrmStatusPill tone={PAY_TONE[row.pay.state]}>{row.pay.label}</CrmStatusPill>
                </span>
                <span className="mt-0.5 block text-[11.5px] text-ovs-crm-text-muted">
                  {row.employee_name}
                  {row.employee_code && <span className="tabular-nums"> · {row.employee_code}</span>}
                </span>
              </span>

              <span className="text-[12.5px] tabular-nums text-ovs-crm-text-secondary">{day(row.awarded_date)}</span>

              <span className="min-w-[100px] text-right text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">
                {money(row.amount)}
              </span>
            </CrmCard>
          ))}

          <CrmPagination
            links={incentives.links}
            from={incentives.from}
            to={incentives.to}
            total={incentives.total}
            className="pt-1"
          />
        </div>
      )}

      <CrmModal
        open={form.open}
        onClose={() => setForm({ ...form, open: false })}
        title="Award an incentive"
        description="Added to this person's payslip by the next payroll that reaches the award date."
        footer={
          <>
            <CrmButton onClick={() => setForm({ ...form, open: false })}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="incentive-form">
              Record award
            </CrmButton>
          </>
        }
      >
        <form id="incentive-form" onSubmit={submit} className="flex flex-col gap-3.5">
          <CrmFormField label="Employee" required>
            <CrmSelect required value={form.employeeId} onChange={(e) => setForm({ ...form, employeeId: e.target.value })}>
              <option value="">Choose a person…</option>
              {employees.map((employee) => (
                <option key={employee.id} value={employee.id}>
                  {employee.name} ({employee.employee_code})
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>

          <CrmFormField label="Description" required hint="What the award is for.">
            <CrmInput required value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
          </CrmFormField>

          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Amount" required>
              <CrmInput type="number" min={0} step="0.01" required value={form.amount} onChange={(e) => setForm({ ...form, amount: e.target.value })} />
            </CrmFormField>

            <CrmFormField label="Awarded on" required>
              <CrmInput type="date" required value={form.date} onChange={(e) => setForm({ ...form, date: e.target.value })} />
            </CrmFormField>
          </div>

          <CrmFormField label="Related deal" hint="Optional.">
            <CrmSelect value={form.dealId} onChange={(e) => setForm({ ...form, dealId: e.target.value })}>
              <option value="">No deal</option>
              {deals.map((deal) => (
                <option key={deal.id} value={deal.id}>
                  {deal.name}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>
        </form>
      </CrmModal>
    </PeopleShell>
  );
}
