import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Archive, CalendarRange, Coins, ListPlus, Plus, Wallet } from 'lucide-react';
import {
  CrmPageHead,
  CrmPageStat,
  CrmCard,
  CrmButton,
  CrmModal,
  CrmFormField,
  CrmInput,
  CrmStatusPill,
  CrmDataState,
  CrmPagination,
  type CrmStatusTone,
} from '@/pages/Company/design';
import { PeopleShell } from './components/PeopleShell';
import { SalaryComponentsModal, type SalaryComponent } from './components/SalaryComponentsModal';

/**
 * Payroll runs.
 *
 * What this replaces: a single table where somebody typed a gross figure and a
 * deductions figure, and the row was written `paid` in the same request. A run
 * here is a period that has to be calculated, submitted, approved and locked
 * before it can be paid, and its figures stop being editable once it is.
 */

interface PeriodRow {
  id: number;
  code: string;
  label: string;
  period_start: string | null;
  period_end: string | null;
  status: string;
  status_label: string;
  is_mutable: boolean;
  total_gross: number;
  total_deductions: number;
  total_net: number;
  entry_count: number;
}

interface Paginated<T> {
  data: T[];
  links?: Array<{ url: string | null; label: string; active: boolean }>;
  from?: number | null;
  to?: number | null;
  total?: number | null;
}

interface Props {
  periods: Paginated<PeriodRow>;
  components: SalaryComponent[];
  can: { manage: boolean; approve: boolean };
  legacy: { count: number; total_net: number };
}

const STATUS_TONE: Record<string, CrmStatusTone> = {
  draft: 'neutral',
  calculated: 'info',
  pending_approval: 'warn',
  approved: 'info',
  locked: 'good',
  paid: 'good',
};

const money = (value: number) =>
  new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(value ?? 0);

const window_ = (row: PeriodRow) => {
  if (!row.period_start || !row.period_end) {
    return '—';
  }

  const fmt = (iso: string) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });

  return `${fmt(row.period_start)} – ${fmt(row.period_end)}`;
};

const isoDate = (date: Date) =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

/**
 * The window a person is almost certainly about to type: the calendar month after the latest run,
 * or last month when there is none yet. Offered, never forced.
 */
const suggestedWindow = (rows: PeriodRow[]) => {
  const latestEnd = rows
    .map((row) => row.period_end)
    .filter((end): end is string => Boolean(end))
    .sort()
    .pop();
  const today = new Date();
  const first = latestEnd
    ? new Date(new Date(`${latestEnd}T00:00:00`).getFullYear(), new Date(`${latestEnd}T00:00:00`).getMonth() + 1, 1)
    : new Date(today.getFullYear(), today.getMonth() - 1, 1);
  const last = new Date(first.getFullYear(), first.getMonth() + 1, 0);

  return {
    label: first.toLocaleDateString('en-IN', { month: 'long', year: 'numeric' }),
    start: isoDate(first),
    end: isoDate(last),
  };
};

export default function PayrollWorkspace({ periods, components, can, legacy }: Props) {
  const [componentsOpen, setComponentsOpen] = useState(false);
  const [form, setForm] = useState({ open: false, label: '', start: '', end: '' });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);

  const rows = periods.data ?? [];
  const open = rows.find((row) => row.status !== 'paid');

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    router.post(
      '/company/people/payroll',
      { label: form.label, period_start: form.start, period_end: form.end },
      {
        preserveScroll: true,
        onSuccess: () => setForm({ open: false, label: '', start: '', end: '' }),
        onError: setErrors,
        onFinish: () => setSaving(false),
      },
    );
  };

  return (
    <PeopleShell title="Payroll">
      <CrmPageHead
        eyebrow="People"
        title="Payroll"
        stats={
          <>
            <CrmPageStat icon={CalendarRange} value={periods.total ?? rows.length} caption="Runs" />
            <CrmPageStat icon={Wallet} value={open ? open.status_label : 'None open'} caption="Current run" />
            <CrmPageStat icon={Coins} value={open ? money(open.total_net) : '—'} caption="Net this run" />
          </>
        }
        actions={
          can.manage ? (
            <div className="flex flex-wrap items-center gap-2">
              <CrmButton icon={ListPlus} onClick={() => setComponentsOpen(true)}>
                Salary components
              </CrmButton>
              <CrmButton
                tone="primary"
                icon={Plus}
                onClick={() => {
                  setErrors({});
                  setForm({ ...suggestedWindow(rows), open: true });
                }}
              >
                New run
              </CrmButton>
            </div>
          ) : undefined
        }
      />

      {rows.length === 0 ? (
        <CrmDataState
          kind="empty"
          icon={Wallet}
          title="No payroll runs yet"
          description="A run covers one pay window. Create it, calculate it from each person's compensation, then send it for approval."
        />
      ) : (
        <div className="space-y-2">
          {rows.map((row) => (
            <Link key={row.id} href={`/company/people/payroll/${row.id}`} className="block">
              <CrmCard className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 px-5 py-3.5 transition hover:border-ovs-crm-accent/40">
                <span className="min-w-0">
                  <span className="flex flex-wrap items-center gap-2">
                    <span className="text-[13.5px] font-medium text-ovs-crm-text-primary">{row.label}</span>
                    <CrmStatusPill tone={STATUS_TONE[row.status] ?? 'neutral'}>{row.status_label}</CrmStatusPill>
                  </span>
                  <span className="mt-0.5 block break-words text-[11.5px] tabular-nums text-ovs-crm-text-muted">
                    {row.code} · {window_(row)}
                  </span>
                </span>

                <span className="text-right tabular-nums">
                  <span className="block text-[13px] font-semibold text-ovs-crm-text-primary">{money(row.total_net)}</span>
                  <span className="block text-[11px] text-ovs-crm-text-muted">
                    net · {row.entry_count} {row.entry_count === 1 ? 'person' : 'people'}
                  </span>
                </span>
              </CrmCard>
            </Link>
          ))}

          <CrmPagination links={periods.links} from={periods.from} to={periods.to} total={periods.total} className="pt-1" />
        </div>
      )}

      {legacy.count > 0 && (
        <CrmCard className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3.5">
          <Archive className="h-4 w-4 shrink-0 text-ovs-crm-text-muted" aria-hidden />
          <span className="min-w-[200px] flex-1">
            <span className="block text-[13px] font-medium text-ovs-crm-text-primary">
              {legacy.count} records from before this system
            </span>
            {/*
              Read-only on purpose. These rows carry no period, no components
              and no approval, because none of that existed when they were
              written. Recalculating them would rewrite history.
            */}
            <span className="mt-0.5 block text-[11.5px] text-ovs-crm-text-muted">
              Kept exactly as written, with no period or approval trail. They are not recalculated.
            </span>
          </span>
          <span className="text-[13px] font-semibold tabular-nums text-ovs-crm-text-secondary">
            {money(legacy.total_net)}
          </span>
        </CrmCard>
      )}

      <SalaryComponentsModal open={componentsOpen} onClose={() => setComponentsOpen(false)} components={components} />

      <CrmModal
        open={form.open}
        onClose={() => setForm({ ...form, open: false })}
        title="New payroll run"
        description="One run per pay window. Figures come from each person's compensation when you calculate it."
        footer={
          <>
            <CrmButton onClick={() => setForm({ ...form, open: false })}>Cancel</CrmButton>
            <CrmButton tone="primary" type="submit" form="payroll-run-form" disabled={saving}>
              {saving ? 'Creating…' : 'Create run'}
            </CrmButton>
          </>
        }
      >
        <form id="payroll-run-form" onSubmit={submit} className="flex flex-col gap-3.5">
          <CrmFormField label="Label" required hint="How people will refer to it, e.g. September 2026." error={errors.label}>
            <CrmInput required value={form.label} onChange={(e) => setForm({ ...form, label: e.target.value })} />
          </CrmFormField>

          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <CrmFormField label="Period start" required error={errors.period_start}>
              <CrmInput type="date" required value={form.start} onChange={(e) => setForm({ ...form, start: e.target.value })} />
            </CrmFormField>

            <CrmFormField label="Period end" required error={errors.period_end}>
              <CrmInput type="date" required value={form.end} onChange={(e) => setForm({ ...form, end: e.target.value })} />
            </CrmFormField>
          </div>
        </form>
      </CrmModal>
    </PeopleShell>
  );
}
