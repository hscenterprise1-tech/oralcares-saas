import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import {
  ArrowDownToLine,
  BarChart3,
  Briefcase,
  Building2,
  CalendarRange,
  LifeBuoy,
  Receipt,
  TrendingUp,
  Users,
} from 'lucide-react';
import {
  CrmPageHead,
  CrmPageStat,
  CrmButton,
  CrmFormField,
  CrmInput,
  CrmModal,
  humanize,
} from '@/pages/Company/design';
import { AdministrationShell, CrmTitledCard, washStyle } from '@/pages/Company/design';

/**
 * Operations → Reports
 *
 * Company-wide, and it owns no figures. Every number is read from the module
 * that is authoritative for it, so a report can never disagree with the page it
 * came from.
 *
 * A metric this system cannot support is absent rather than approximated —
 * there is no margin, burn or runway here, because there is no cost-of-revenue
 * anywhere to derive them from. A figure with no data behind it reads "not
 * available", never zero.
 */

const HUE = {
  green: '#2FA96B',
  blue: '#235496',
  violet: '#235496',
  orange: '#F59245',
  coral: '#EF5B39',
  teal: '#0E8793',
} as const;

interface Props {
  report: {
    window: { from: string; to: string; label: string; days: number };
    revenue?: Record<string, number | null>;
    pipeline?: Record<string, number>;
    customers?: Record<string, number>;
    spend?: Record<string, unknown>;
    people?: Record<string, number>;
    support?: Record<string, number | null>;
    renewals?: Record<string, number>;
    add_ons?: Record<string, unknown>;
    conversion?: Record<string, number | null>;
    lead_sources?: Record<string, string>;
    sales_team?: Record<string, string>;
    utilization?: Record<string, number | null>;
    messaging?: Record<string, number>;
    audit?: Record<string, unknown>;
  };
  filters: { from: string; to: string };
  presets: Array<{ key: string; label: string }>;
}

const inr = (value: number) =>
  new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(value ?? 0);

const compact = (value: number) => {
  const abs = Math.abs(value);
  if (abs >= 10000000) return `₹${(value / 10000000).toFixed(2)}Cr`;
  if (abs >= 100000) return `₹${(value / 100000).toFixed(2)}L`;
  if (abs >= 1000) return `₹${(value / 1000).toFixed(1)}K`;

  return `₹${Math.round(value)}`;
};

/** Stored keys such as "cold_call" or "crm.sales_target_set", as words. */
const plain = (key: string) =>
  humanize(key.replace(/\./g, ' '))
    .replace(/\bcrm\b/i, 'CRM')
    .replace(/\bwhatsapp\b/i, 'WhatsApp');

/** Null is a real answer here, and it says so. */
const show = (value: number | null | undefined, format: (input: number) => string = String) =>
  value === null || value === undefined ? 'Not available' : format(value);

function Panel({
  icon,
  title,
  hue,
  rows,
  when,
}: {
  icon: React.ComponentType<{ className?: string }>;
  title: string;
  hue: string;
  rows: Array<{ label: string; value: string; muted?: boolean }>;
  /** The section's data; the server leaves out what this person may not see. */
  when: unknown;
}) {
  const [lead, ...rest] = rows;

  if (!when) return null;

  return (
    <CrmTitledCard title={title} icon={icon as never} hue={hue}>
      {/* The first figure is the one the card is about; the rest sit under it. */}
      {lead && (
        <dl className="mt-3 flex flex-wrap items-baseline justify-between gap-x-3 rounded-[14px] px-3 py-2.5" style={washStyle(hue, 14)}>
          <dt className="text-[11.5px] font-semibold text-ovs-crm-text-secondary">{lead.label}</dt>
          <dd className="break-words text-[22px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">{lead.value}</dd>
        </dl>
      )}

      {rest.length > 0 && (
        <dl className="mt-1.5 divide-y divide-black/5 px-1">
          {rest.map((row) => (
            <div key={row.label} className="flex min-w-0 items-baseline justify-between gap-3 py-1.5">
              <dt className="min-w-0 break-words text-[12.5px] text-ovs-crm-text-secondary">{row.label}</dt>
              <dd className="shrink-0 text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">{row.value}</dd>
            </div>
          ))}
        </dl>
      )}
    </CrmTitledCard>
  );
}

export default function ReportsWorkspace({ report, filters, presets }: Props) {
  const { window: period } = report;
  const {
    revenue = {},
    pipeline = {},
    customers = {},
    spend = {},
    people = {},
    support = {},
    renewals = {},
    add_ons = {},
    conversion = {},
    lead_sources = {},
    sales_team = {},
    utilization = {},
    messaging = {},
    audit = {},
  } = report;

  const byCategory = (spend.by_category ?? {}) as Record<string, number>;
  const addOnTypes = (add_ons.by_type ?? {}) as Record<string, number>;
  const auditEvents = (audit.by_event ?? {}) as Record<string, number>;
  const percent = (value: number | null | undefined) => show(value, (input) => `${input}%`);

  const [choosing, setChoosing] = useState(false);
  const [range, setRange] = useState(filters);

  const show_period = (query: Record<string, string>) =>
    router.get('/company/reports', query, {
      preserveState: true,
      onSuccess: (page) => {
        setRange((page.props as unknown as Props).filters);
        setChoosing(false);
      },
    });

  const exportUrl = `/company/reports/export?from=${filters.from}&to=${filters.to}`;

  return (
    <AdministrationShell title="Reports">
      <Head title="Reports — OralCares" />

      <CrmPageHead
        eyebrow="Admin"
        title="Reports"
        description={`${period.label} · ${period.days} day${period.days === 1 ? '' : 's'}`}
        actions={
          <>
            <CrmButton icon={CalendarRange} onClick={() => setChoosing(true)}>
              Change period
            </CrmButton>
            <CrmButton icon={ArrowDownToLine} href={exportUrl}>
              Export CSV
            </CrmButton>
          </>
        }
        stats={
          <>
            {report.revenue && <CrmPageStat icon={TrendingUp} value={compact(revenue.collected ?? 0)} caption="Collected" />}
            {report.spend && <CrmPageStat icon={Receipt} value={compact(((spend.expenses_paid as number) ?? 0) + ((spend.payroll_paid as number) ?? 0))} caption="Spent" />}
            {report.pipeline && <CrmPageStat icon={Briefcase} value={pipeline.deals_won ?? 0} caption="Deals won" />}
          </>
        }
      />

      <CrmModal
        open={choosing}
        onClose={() => setChoosing(false)}
        title="Choose the period"
        footer={
          <CrmButton tone="primary" type="submit" form="report-period">
            Show
          </CrmButton>
        }
      >
        <div className="flex flex-col gap-4">
          <div className="flex flex-wrap gap-2">
            {presets.map((preset) => (
              <CrmButton key={preset.key} size="sm" onClick={() => show_period({ preset: preset.key })}>
                {preset.label}
              </CrmButton>
            ))}
          </div>
          <form
            id="report-period"
            className="grid grid-cols-1 gap-3 sm:grid-cols-2"
            onSubmit={(event) => {
              event.preventDefault();
              show_period(range);
            }}
          >
            <CrmFormField label="From">
              <CrmInput type="date" required value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} />
            </CrmFormField>
            <CrmFormField label="To">
              <CrmInput type="date" required min={range.from} value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} />
            </CrmFormField>
          </form>
        </div>
      </CrmModal>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        <Panel
          icon={TrendingUp}
          title="Revenue"
          when={report.revenue}
          hue={HUE.green}
          rows={[
            { label: 'Collected in this period', value: inr(revenue.collected ?? 0) },
            { label: 'Invoiced in this period', value: inr(revenue.invoiced ?? 0) },
            { label: 'Booked ARR in this period', value: inr(revenue.booked_arr ?? 0) },
            { label: 'Payments', value: String(revenue.payment_count ?? 0), muted: true },
            { label: 'Refunded in this period', value: inr(revenue.refunded ?? 0), muted: true },
            { label: 'Credit notes in this period', value: inr(revenue.credit_notes ?? 0), muted: true },
            { label: 'Outstanding now', value: inr(revenue.outstanding ?? 0) },
            { label: 'MRR now', value: show(revenue.mrr_now, inr) },
            { label: 'ARR now', value: show(revenue.arr_now, inr) },
            {
              label: 'Growth',
              value: revenue.growth_rate === null ? 'Not enough history' : `${revenue.growth_rate}%`,
            },
            {
              label: 'Subscriptions without MRR',
              value: String(revenue.mrr_unrecorded ?? 0),
              muted: true,
            },
          ]}
        />

        <Panel
          icon={Briefcase}
          title="Pipeline"
          when={report.pipeline}
          hue={HUE.blue}
          rows={[
            { label: 'Deals created', value: String(pipeline.deals_created ?? 0) },
            { label: 'Won', value: String(pipeline.deals_won ?? 0) },
            { label: 'Lost', value: String(pipeline.deals_lost ?? 0) },
            { label: 'Still open', value: String(pipeline.open_deals ?? 0), muted: true },
          ]}
        />

        <Panel
          icon={Building2}
          title="Customers"
          when={report.customers}
          hue={HUE.teal}
          rows={[
            { label: 'Accounts', value: String(customers.accounts ?? 0) },
            { label: 'Active subscriptions', value: String(customers.active_subscriptions ?? 0) },
            { label: 'New in this period', value: String(customers.new_subscriptions ?? 0) },
            { label: 'Expiring within 60 days', value: String(customers.expiring_soon ?? 0), muted: true },
          ]}
        />

        <Panel
          icon={Receipt}
          title="Spend"
          when={report.spend}
          hue={HUE.violet}
          rows={[
            { label: 'Expenses paid in this period', value: inr((spend.expenses_paid as number) ?? 0) },
            /* Absent for anyone who may not see payroll, so the row is left out rather than shown as ₹0. */
            ...(spend.payroll_paid === undefined ? [] : [{ label: 'Payroll paid in this period', value: inr(spend.payroll_paid as number) }]),
            { label: 'Committed, all time', value: inr((spend.expenses_committed as number) ?? 0) },
            { label: 'Awaiting approval', value: inr((spend.awaiting_approval as number) ?? 0), muted: true },
            ...Object.entries(byCategory).map(([category, total]) => ({
              label: humanize(category),
              value: inr(total),
              muted: true,
            })),
          ]}
        />

        <Panel
          icon={Users}
          title="People"
          when={report.people}
          hue={HUE.orange}
          rows={[
            { label: 'Headcount', value: String(people.headcount ?? 0) },
            { label: 'Active', value: String(people.active ?? 0) },
            { label: 'Leave requests in this period', value: String(people.leave_requests ?? 0) },
            { label: 'Days approved', value: String(people.leave_days_approved ?? 0), muted: true },
            { label: 'Awaiting a decision', value: String(people.leave_pending ?? 0), muted: true },
          ]}
        />

        <Panel
          icon={LifeBuoy}
          title="Support"
          when={report.support}
          hue={HUE.coral}
          rows={[
            { label: 'Opened in this period', value: String(support.opened ?? 0) },
            { label: 'Resolved in this period', value: String(support.resolved ?? 0) },
            { label: 'Open now', value: String(support.open_now ?? 0) },
            {
              label: 'Median time to resolve',
              value: show(support.median_resolution_hours, (hours) => `${hours}h`),
            },
            /* Null where no SLA target exists — not "none". */
            { label: 'Past due', value: show(support.sla_breaches), muted: true },
          ]}
        />

        <Panel
          icon={TrendingUp}
          title="Renewals"
          when={report.renewals}
          hue={HUE.teal}
          rows={[
            { label: 'Due in 30 days', value: String(renewals.due_30_days ?? 0) },
            { label: 'Due in 60 days', value: String(renewals.due_60_days ?? 0) },
            { label: 'Due in 90 days', value: String(renewals.due_90_days ?? 0), muted: true },
            ...(renewals.mrr_due_60_days === undefined ? [] : [{ label: 'Monthly value due in 60 days', value: inr(renewals.mrr_due_60_days) }]),
            { label: 'Renewal quotations raised', value: String(renewals.quotations_raised ?? 0) },
            { label: 'Renewed in this period', value: String(renewals.renewed_in_window ?? 0) },
            { label: 'Lapsed in this period', value: String(renewals.lapsed_in_window ?? 0) },
            { label: 'Cancelled in this period', value: String(renewals.cancelled_in_window ?? 0), muted: true },
          ]}
        />

        <Panel
          icon={Receipt}
          title="Add-on sales"
          when={report.add_ons}
          hue={HUE.violet}
          rows={[
            { label: 'Active add-ons', value: String(add_ons.active ?? 0) },
            ...(add_ons.active_value === undefined ? [] : [{ label: 'Monthly value', value: inr(add_ons.active_value as number) }]),
            { label: 'Sold in this period', value: String(add_ons.sold_in_window ?? 0) },
            { label: 'Removed in this period', value: String(add_ons.removed_in_window ?? 0), muted: true },
            ...Object.entries(addOnTypes).map(([label, quantity]) => ({ label, value: String(quantity), muted: true })),
          ]}
        />

        <Panel
          icon={Briefcase}
          title="Demo and trial conversion"
          when={report.conversion}
          hue={HUE.orange}
          rows={[
            { label: 'Demos scheduled', value: String(conversion.demos_scheduled ?? 0) },
            { label: 'Demos completed', value: String(conversion.demos_completed ?? 0) },
            { label: 'No-shows', value: String(conversion.demos_no_show ?? 0), muted: true },
            { label: 'Trials started', value: String(conversion.trials_started ?? 0) },
            { label: 'Trials won', value: String(conversion.trials_won ?? 0) },
            { label: 'Demo to trial', value: percent(conversion.demo_to_trial_pct) },
            { label: 'Trial to won', value: percent(conversion.trial_to_won_pct) },
          ]}
        />

        <Panel
          icon={Briefcase}
          title="Lead sources"
          when={report.lead_sources}
          hue={HUE.blue}
          rows={
            Object.keys(lead_sources).length > 0
              ? Object.entries(lead_sources).map(([label, value]) => ({ label: plain(label), value }))
              : [{ label: 'No leads created in this period', value: '—', muted: true }]
          }
        />

        <Panel
          icon={Users}
          title="Sales team"
          when={report.sales_team}
          hue={HUE.green}
          rows={
            Object.keys(sales_team).length > 0
              ? Object.entries(sales_team).map(([label, value]) => ({ label, value }))
              : [{ label: 'No assigned deals in this period', value: '—', muted: true }]
          }
        />

        <Panel
          icon={Building2}
          title="License utilization"
          when={report.utilization}
          hue={HUE.teal}
          rows={[
            { label: 'Accounts with a subscription', value: String(utilization.accounts ?? 0) },
            { label: 'Average seat use', value: percent(utilization.avg_seat_utilization_pct) },
            { label: 'Over their seats', value: String(utilization.seats_over_capacity ?? 0) },
            { label: 'Near their seats (80%+)', value: String(utilization.seats_near_capacity ?? 0), muted: true },
            { label: 'Over their branches', value: String(utilization.branches_over_capacity ?? 0), muted: true },
          ]}
        />

        <Panel
          icon={LifeBuoy}
          title="WhatsApp volume"
          when={report.messaging}
          hue={HUE.green}
          rows={[
            { label: 'Company messages', value: String(messaging.company_messages ?? 0) },
            { label: 'Company failed', value: String(messaging.company_failed ?? 0), muted: true },
            { label: 'Clinic messages', value: String(messaging.clinic_messages ?? 0) },
            { label: 'Clinic failed', value: String(messaging.clinic_failed ?? 0), muted: true },
          ]}
        />

        <Panel
          icon={BarChart3}
          title="Audit activity"
          when={report.audit}
          hue={HUE.coral}
          rows={[
            { label: 'Recorded actions', value: String(audit.entries ?? 0) },
            ...Object.entries(auditEvents).map(([label, total]) => ({ label: plain(label), value: String(total), muted: true })),
          ]}
        />
      </div>
    </AdministrationShell>
  );
}
