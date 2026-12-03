import React from 'react';
import { Head, router } from '@inertiajs/react';
import {
  ArrowDownToLine,
  BarChart3,
  Briefcase,
  Building2,
  LifeBuoy,
  Receipt,
  TrendingUp,
  Users,
} from 'lucide-react';
import {
  CrmCard,
  CrmCardIcon,
  CrmPageHead,
  CrmPageStat,
  CrmButton,
  CrmFormField,
  CrmInput,
  CrmTile,
  washStyle,
} from '@/pages/Company/design';
import { AdministrationShell } from '@/pages/Company/design';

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
  blue: '#2F6BE4',
  violet: '#7C6FE0',
  orange: '#F59245',
  coral: '#EF5B39',
  teal: '#3E93A3',
} as const;

interface Props {
  report: {
    window: { from: string; to: string; label: string; days: number };
    revenue: Record<string, number | null>;
    pipeline: Record<string, number>;
    customers: Record<string, number>;
    spend: Record<string, unknown>;
    people: Record<string, number>;
    support: Record<string, number | null>;
    renewals: Record<string, number>;
    add_ons: Record<string, unknown>;
    conversion: Record<string, number | null>;
    lead_sources: Record<string, string>;
    sales_team: Record<string, string>;
    utilization: Record<string, number | null>;
    messaging: Record<string, number>;
    audit: Record<string, unknown>;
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

/** Null is a real answer here, and it says so. */
const show = (value: number | null | undefined, format: (input: number) => string = String) =>
  value === null || value === undefined ? 'Not available' : format(value);

function Panel({
  icon,
  title,
  hue,
  rows,
}: {
  icon: React.ComponentType<{ className?: string }>;
  title: string;
  hue: string;
  rows: Array<{ label: string; value: string; muted?: boolean }>;
}) {
  const [lead, ...rest] = rows;

  return (
    <CrmCard plain>
      <div className="mb-3 flex items-center gap-3">
        <CrmTile icon={icon} hue={hue} />
        <h2 className="min-w-0 flex-1 text-[17px] font-medium tracking-[-0.02em] text-ovs-crm-text-primary">{title}</h2>
      </div>

      {/* The first figure is the one the card is about; the rest sit under it. */}
      {lead && (
        <dl
          className="rounded-[20px] px-4 py-3.5 text-white"
          style={{ background: `linear-gradient(135deg, color-mix(in srgb, ${hue} 80%, #17123F), color-mix(in srgb, ${hue} 48%, #17123F))` }}
        >
          <dt className="text-[11.5px] font-semibold">{lead.label}</dt>
          <dd className="mt-1.5 break-words text-[32px] font-light leading-none tracking-[-0.04em] tabular-nums">{lead.value}</dd>
        </dl>
      )}

      {rest.length > 0 && (
        <dl className="mt-2 grid grid-cols-2 gap-2">
          {rest.map((row) => (
            <div key={row.label} className="flex min-w-0 flex-col justify-between gap-1 rounded-[16px] px-3 py-2.5" style={washStyle(hue, row.muted ? 7 : 14)}>
              <dt className="break-words text-[11.5px] leading-[15px] text-ovs-crm-text-secondary">{row.label}</dt>
              <dd className="break-words text-[16px] font-semibold leading-[20px] tabular-nums text-ovs-crm-text-primary">{row.value}</dd>
            </div>
          ))}
        </dl>
      )}
    </CrmCard>
  );
}

export default function ReportsWorkspace({ report, filters, presets }: Props) {
  const { window: period, revenue, pipeline, customers, spend, people, support, renewals, add_ons, conversion, lead_sources, sales_team, utilization, messaging, audit } = report;

  const byCategory = (spend.by_category ?? {}) as Record<string, number>;
  const addOnTypes = (add_ons.by_type ?? {}) as Record<string, number>;
  const auditEvents = (audit.by_event ?? {}) as Record<string, number>;
  const percent = (value: number | null | undefined) => show(value, (input) => `${input}%`);

  const exportUrl = `/company/reports/export?from=${filters.from}&to=${filters.to}`;

  return (
    <AdministrationShell title="Reports">
      <Head title="Reports — OralCares" />

      <CrmPageHead
        eyebrow="Admin"
        title="Reports"
        description={`${period.label} · ${period.days} day${period.days === 1 ? '' : 's'} · every figure read from the module that owns it`}
        stats={
          <>
            <CrmPageStat icon={TrendingUp} value={compact(revenue.collected ?? 0)} caption="Collected" />
            <CrmPageStat icon={Receipt} value={compact((spend.expenses_paid as number) ?? 0)} caption="Spent" />
            <CrmPageStat icon={Briefcase} value={pipeline.deals_won ?? 0} caption="Deals won" />
          </>
        }
      />

      <CrmCard className="crm-filters mb-4 flex flex-wrap items-end gap-3 px-5 py-3.5">
        <div className="flex flex-wrap gap-2">
          {presets.map((preset) => (
            <CrmButton
              key={preset.key}
              size="sm"
              onClick={() => router.get('/company/reports', { preset: preset.key }, { preserveState: true })}
            >
              {preset.label}
            </CrmButton>
          ))}
        </div>

        <div className="min-w-[150px]">
          <CrmFormField label="From">
            <CrmInput
              type="date"
              value={filters.from}
              onChange={(e) => router.get('/company/reports', { ...filters, from: e.target.value }, { preserveState: true })}
            />
          </CrmFormField>
        </div>

        <div className="min-w-[150px]">
          <CrmFormField label="To">
            <CrmInput
              type="date"
              value={filters.to}
              onChange={(e) => router.get('/company/reports', { ...filters, to: e.target.value }, { preserveState: true })}
            />
          </CrmFormField>
        </div>

        <CrmButton icon={ArrowDownToLine} href={exportUrl}>
          Export CSV
        </CrmButton>
      </CrmCard>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        <Panel
          icon={TrendingUp}
          title="Revenue"
          hue={HUE.green}
          rows={[
            { label: 'Collected in window', value: inr(revenue.collected ?? 0) },
            { label: 'Invoiced in window', value: inr(revenue.invoiced ?? 0) },
            { label: 'Payments', value: String(revenue.payment_count ?? 0), muted: true },
            { label: 'Refunded in window', value: inr(revenue.refunded ?? 0), muted: true },
            { label: 'Credit notes in window', value: inr(revenue.credit_notes ?? 0), muted: true },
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
          hue={HUE.teal}
          rows={[
            { label: 'Accounts', value: String(customers.accounts ?? 0) },
            { label: 'Active subscriptions', value: String(customers.active_subscriptions ?? 0) },
            { label: 'New in window', value: String(customers.new_subscriptions ?? 0) },
            { label: 'Expiring within 60 days', value: String(customers.expiring_soon ?? 0), muted: true },
          ]}
        />

        <Panel
          icon={Receipt}
          title="Spend"
          hue={HUE.violet}
          rows={[
            { label: 'Paid in window', value: inr((spend.expenses_paid as number) ?? 0) },
            { label: 'Committed, all time', value: inr((spend.expenses_committed as number) ?? 0) },
            { label: 'Awaiting approval', value: inr((spend.awaiting_approval as number) ?? 0), muted: true },
            ...Object.entries(byCategory).map(([category, total]) => ({
              label: category,
              value: inr(total),
              muted: true,
            })),
          ]}
        />

        <Panel
          icon={Users}
          title="People"
          hue={HUE.orange}
          rows={[
            { label: 'Headcount', value: String(people.headcount ?? 0) },
            { label: 'Active', value: String(people.active ?? 0) },
            { label: 'Leave requests in window', value: String(people.leave_requests ?? 0) },
            { label: 'Days approved', value: String(people.leave_days_approved ?? 0), muted: true },
            { label: 'Awaiting a decision', value: String(people.leave_pending ?? 0), muted: true },
          ]}
        />

        <Panel
          icon={LifeBuoy}
          title="Support"
          hue={HUE.coral}
          rows={[
            { label: 'Opened in window', value: String(support.opened ?? 0) },
            { label: 'Resolved in window', value: String(support.resolved ?? 0) },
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
          hue={HUE.teal}
          rows={[
            { label: 'Due in 30 days', value: String(renewals.due_30_days ?? 0) },
            { label: 'Due in 60 days', value: String(renewals.due_60_days ?? 0) },
            { label: 'Due in 90 days', value: String(renewals.due_90_days ?? 0), muted: true },
            { label: 'Monthly value due in 60 days', value: inr(renewals.mrr_due_60_days ?? 0) },
            { label: 'Renewal quotations raised', value: String(renewals.quotations_raised ?? 0) },
            { label: 'Renewed in window', value: String(renewals.renewed_in_window ?? 0) },
            { label: 'Lapsed in window', value: String(renewals.lapsed_in_window ?? 0) },
            { label: 'Cancelled in window', value: String(renewals.cancelled_in_window ?? 0), muted: true },
          ]}
        />

        <Panel
          icon={Receipt}
          title="Add-on sales"
          hue={HUE.violet}
          rows={[
            { label: 'Active add-ons', value: String(add_ons.active ?? 0) },
            { label: 'Monthly value', value: inr((add_ons.active_value as number) ?? 0) },
            { label: 'Sold in window', value: String(add_ons.sold_in_window ?? 0) },
            { label: 'Removed in window', value: String(add_ons.removed_in_window ?? 0), muted: true },
            ...Object.entries(addOnTypes).map(([label, quantity]) => ({ label, value: String(quantity), muted: true })),
          ]}
        />

        <Panel
          icon={Briefcase}
          title="Demo and trial conversion"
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
          hue={HUE.blue}
          rows={
            Object.keys(lead_sources).length > 0
              ? Object.entries(lead_sources).map(([label, value]) => ({ label, value }))
              : [{ label: 'No leads created in this window', value: '—', muted: true }]
          }
        />

        <Panel
          icon={Users}
          title="Sales team"
          hue={HUE.green}
          rows={
            Object.keys(sales_team).length > 0
              ? Object.entries(sales_team).map(([label, value]) => ({ label, value }))
              : [{ label: 'No assigned deals in this window', value: '—', muted: true }]
          }
        />

        <Panel
          icon={Building2}
          title="License utilization"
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
          hue={HUE.coral}
          rows={[
            { label: 'Recorded actions', value: String(audit.entries ?? 0) },
            ...Object.entries(auditEvents).map(([label, total]) => ({ label, value: String(total), muted: true })),
          ]}
        />
      </div>

      <CrmCard className="mt-4 flex items-start gap-3 px-5 py-4">
        <CrmCardIcon icon={BarChart3} hue={HUE.blue} />
        <p className="text-[12px] text-ovs-crm-text-secondary">
          {/*
            Said plainly rather than left for somebody to discover: this report
            has no margin, burn or runway because nothing in this system records
            a cost of revenue to derive them from.
          */}
          Margin, burn and runway are absent on purpose — there is no cost-of-revenue recorded anywhere in this system to
          derive them from, and an approximation would be worse than their absence.
        </p>
      </CrmCard>
    </AdministrationShell>
  );
}
