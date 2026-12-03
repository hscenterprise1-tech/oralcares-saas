import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
  AlertTriangle,
  Building2,
  FileSignature,
  GaugeCircle,
  RefreshCw,
  Search,
  Sparkles,
} from 'lucide-react';
import {
  CrmTabs,
  CrmCard,
  CrmPageHead,
  CrmPageStat,
  CrmStatusPill,
  CrmButton,
  CrmFormField,
  CrmInput,
  CrmSelect,
  CrmPagination,
  CrmSection,
  CrmTable,
  healthTone,
  churnTone,
  lifecycleStageTone,
  utilizationTone,
  humanize,
  type PaginatorLink,
} from '@/pages/Company/design';

import { LifecycleShell } from './components/LifecycleShell';

interface Row {
  organization_id: number;
  account: string;
  owner: {
    id: number;
    name: string;
    email: string;
  } | null;
  has_subscription: boolean;
  subscription_status: string;
  plan_name: string | null;
  mrr: number | null;
  mrr_formatted: string;
  purchased_seats: number;
  used_seats: number;
  seat_utilization_pct: number | null;
  purchased_branches: number;
  active_branches: number;
  branch_utilization_pct: number | null;
  purchased_doctors: number | null;
  modules: string[];
  near_seat_limit: boolean;
  over_seat_limit: boolean;
  near_branch_limit: boolean;
  over_branch_limit: boolean;
  over_capacity: boolean;
  near_capacity: boolean;
  expansion_opportunity: boolean;
  potential_arr_upsell: number;
  health_score: number;
  churn_risk: string;
  renewal_probability: number | null;
  stage: string;
  days_to_expiry: number | null;
  ends_at: string | null;
  last_activity_at: string | null;
}

interface Props {
  rows: Row[];
  paginator: {
    links: PaginatorLink[];
    from: number | null;
    to: number | null;
    total: number | null;
    current_page?: number;
    last_page?: number;
    per_page?: number;
  };
  filters: {
    search?: string;
    type?: string;
    flag?: string;
    threshold?: string;
    expansion?: string;
    churn_risk?: string;
    stage?: string;
    subscription_status?: string;
    owner_id?: number | string;
    sort_by?: string;
    direction?: string;
    per_page?: number;
  };
  summary: {
    accounts_on_page: number;
    total_accounts: number;
    over_capacity: number;
    near_capacity: number;
    expansion_opportunities: number;
    near_seat_limit: number;
    over_seat_limit: number;
    without_subscription: number;
  };
  owners?: Array<{ id: number; name: string; email: string }>;
}

export default function UsageWorkspace({ rows, paginator, filters, summary, owners = [] }: Props) {
  const activeTab = filters.type ?? filters.flag ?? 'all';

  const apply = (changes: Record<string, string | number | undefined>) => {
    const next = { ...filters, ...changes };
    Object.keys(next).forEach((k) => {
      if (next[k as keyof typeof next] === undefined || next[k as keyof typeof next] === '' || next[k as keyof typeof next] === null) {
        delete next[k as keyof typeof next];
      }
    });

    router.get('/company/customer-success/usage', next as any, {
      preserveState: true,
      preserveScroll: true,
      replace: true,
    });
  };

  const resetFilters = () => {
    router.get(
      '/company/customer-success/usage',
      {},
      { preserveState: true, preserveScroll: true, replace: true }
    );
  };

  const hasActiveFilters = Boolean(
    filters.search ||
      (filters.type && filters.type !== 'all') ||
      filters.threshold ||
      filters.expansion ||
      filters.churn_risk ||
      filters.stage ||
      filters.subscription_status ||
      filters.owner_id
  );

  return (
    /*
     * Named "Usage", because that is what the rail calls it.
     *
     * The page titled itself "Capacity & Expansion Worklist" while the one link
     * that reaches it says "Usage" — so the reader clicked one word and arrived
     * somewhere with a different name at the top. What it is *for* is the
     * description line's job.
     */
    <LifecycleShell title="Usage">
      <Head title="Usage — OralCares" />

      <CrmPageHead
        eyebrow="Customers"
        title="Usage"
        description="What each account is consuming against what it bought — and who is at or over capacity."
        stats={
          <>
          <CrmPageStat
            icon={Building2}
            value={summary.total_accounts}
            caption="Customer Accounts"
          />
          <CrmPageStat
            icon={AlertTriangle}
            value={summary.over_capacity}
            caption="Over Capacity"
          />
          <CrmPageStat
            icon={GaugeCircle}
            value={summary.near_capacity}
            caption="Near Capacity"
          />
          <CrmPageStat
            icon={Sparkles}
            value={summary.expansion_opportunities}
            caption="Expansion Potential"
          />
          </>
        }
      />

      {/* ── 2. Capacity Worklist Horizon Tabs ─────────────────────────────────── */}
      <CrmTabs
        className="mb-4"
        value={activeTab}
        onChange={(key) => apply({ type: key, flag: undefined })}
        tabs={[
          { key: 'all', label: 'All accounts', count: summary.total_accounts },
          { key: 'over_capacity', label: 'Over capacity', count: summary.over_capacity },
          { key: 'near_capacity', label: 'Near capacity', count: summary.near_capacity },
          { key: 'expansion', label: 'Room to grow', count: summary.expansion_opportunities },
        ]}
      />

      {/* ── 3. Filters Toolbar ──────────────────────────────────────────────── */}
      <CrmCard className="mb-4 px-5 py-4">
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <div className="col-span-2">
            <CrmFormField label="Search">
              <div className="relative">
                <CrmInput
                  type="search"
                  placeholder="Search account, contact or clinic..."
                  defaultValue={filters.search ?? ''}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter') {
                      apply({ search: (e.target as HTMLInputElement).value || undefined });
                    }
                  }}
                  className="pl-8 text-[12.5px]"
                />
                <Search className="pointer-events-none absolute left-2.5 top-2.5 h-3.5 w-3.5 text-ovs-crm-text-muted" />
              </div>
            </CrmFormField>
          </div>

          <div>
            <CrmFormField label="Churn Risk">
              <CrmSelect
                value={filters.churn_risk ?? ''}
                onChange={(e) => apply({ churn_risk: e.target.value || undefined })}
              >
                <option value="">All churn risks</option>
                <option value="low">Low Risk</option>
                <option value="medium">Medium Risk</option>
                <option value="high">High Risk</option>
                <option value="critical">Critical Risk</option>
              </CrmSelect>
            </CrmFormField>
          </div>

          <div>
            <CrmFormField label="Sort By">
              <CrmSelect
                value={`${filters.sort_by ?? 'seat_utilization'}:${filters.direction ?? 'desc'}`}
                onChange={(e) => {
                  const [sort_by, direction] = e.target.value.split(':');
                  apply({ sort_by, direction });
                }}
              >
                <option value="seat_utilization:desc">Seat Util: High to Low</option>
                <option value="seat_utilization:asc">Seat Util: Low to High</option>
                <option value="branch_utilization:desc">Branch Util: High to Low</option>
                <option value="health_score:asc">Health: At-Risk First</option>
                <option value="health_score:desc">Health: High to Low</option>
                <option value="account:asc">Account Name: A-Z</option>
                <option value="days_to_expiry:asc">Renewal: Soonest First</option>
                <option value="last_activity:desc">Recent Activity First</option>
              </CrmSelect>
            </CrmFormField>
          </div>
        </div>

        {/* Extended filters row */}
        <div className="mt-3 flex flex-wrap items-center justify-between border-t border-ovs-crm-border pt-3 text-[12px]">
          {/* On a phone each is a line: its name at the left, its choice filling the rest. */}
          <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center sm:gap-3 max-sm:[&>div>select]:min-h-[38px] max-sm:[&>div>select]:w-[62%]">
            {owners.length > 0 && (
              <div className="flex items-center justify-between gap-1.5 sm:justify-start">
                <span className="text-ovs-crm-text-muted">Owner:</span>
                <select
                  value={filters.owner_id ?? ''}
                  onChange={(e) => apply({ owner_id: e.target.value || undefined })}
                  className="rounded-md border border-ovs-crm-border bg-white px-2 py-1 text-[11.5px] text-ovs-crm-text-primary focus:outline-hidden"
                >
                  <option value="">All Owners</option>
                  {owners.map((o) => (
                    <option key={o.id} value={o.id}>
                      {o.name}
                    </option>
                  ))}
                </select>
              </div>
            )}

            <div className="flex items-center justify-between gap-1.5 sm:justify-start">
              <span className="text-ovs-crm-text-muted">Subscription:</span>
              <select
                value={filters.subscription_status ?? ''}
                onChange={(e) => apply({ subscription_status: e.target.value || undefined })}
                className="rounded-md border border-ovs-crm-border bg-white px-2 py-1 text-[11.5px] text-ovs-crm-text-primary focus:outline-hidden"
              >
                <option value="">All Subscriptions</option>
                <option value="active">Active Subscription</option>
                <option value="trialing">Trialing</option>
                <option value="none">No Subscription</option>
              </select>
            </div>

            <div className="flex items-center justify-between gap-1.5 sm:justify-start">
              <span className="text-ovs-crm-text-muted">Lifecycle Stage:</span>
              <select
                value={filters.stage ?? ''}
                onChange={(e) => apply({ stage: e.target.value || undefined })}
                className="rounded-md border border-ovs-crm-border bg-white px-2 py-1 text-[11.5px] text-ovs-crm-text-primary focus:outline-hidden"
              >
                <option value="">All Stages</option>
                <option value="live">Live</option>
                <option value="onboarding">Onboarding</option>
                <option value="not_provisioned">Not Provisioned</option>
                <option value="churned">Churned</option>
              </select>
            </div>

            {hasActiveFilters && (
              <button
                type="button"
                onClick={resetFilters}
                className="inline-flex items-center gap-1 rounded px-2 py-1 text-[11.5px] font-medium text-ovs-crm-text-muted hover:bg-ovs-crm-surface-inset hover:text-ovs-crm-text-primary"
              >
                <RefreshCw className="h-3 w-3" />
                Reset Filters
              </button>
            )}
          </div>

          <div className="text-ovs-crm-text-muted">
            Showing <span className="font-semibold text-ovs-crm-text-primary tabular-nums">{rows.length}</span> of{' '}
            <span className="font-semibold text-ovs-crm-text-primary tabular-nums">{paginator.total ?? rows.length}</span> accounts
          </div>
        </div>
      </CrmCard>

      {/* ── 4. Main Operational Capacity Table ─────────────────────────────── */}
      <CrmSection
        flush
        title="Capacity"
        description={
          (paginator?.total ?? 0) > 0
            ? `${paginator?.from ?? 0}–${paginator?.to ?? 0} of ${paginator?.total ?? 0}`
            : undefined
        }
      >
        <CrmTable<Row>
          columns={[
            {
              key: 'account',
              header: 'Account',
              mobileLabel: 'Account',
              primary: true,
              width: '22%',
              cell: (row) => (
                <span className="block min-w-0">
                  <span className="block truncate text-[13px] font-semibold text-ovs-crm-text-primary">
                    {row.account}
                  </span>
                  <span className="block truncate text-[11.5px] text-ovs-crm-text-muted">
                    {row.plan_name ?? 'No plan'}
                    {row.owner?.name ? ` · ${row.owner.name}` : ''}
                  </span>
                </span>
              ),
            },
            {
              key: 'seats',
              header: 'Seats',
              mobileLabel: 'Seats',
              width: '160px',
              cell: (row) => (
                <span className="block">
                  <span className="block text-[12.5px] tabular-nums text-ovs-crm-text-primary">
                    {row.used_seats} / {row.purchased_seats || '—'}
                  </span>
                  {row.seat_utilization_pct !== null && (
                    <CrmStatusPill tone={utilizationTone(row.seat_utilization_pct)}>
                      {row.seat_utilization_pct}%
                    </CrmStatusPill>
                  )}
                </span>
              ),
            },
            {
              key: 'branches',
              header: 'Branches',
              mobileLabel: 'Branches',
              width: '160px',
              hideOnMobile: true,
              cell: (row) => (
                <span className="block">
                  <span className="block text-[12.5px] tabular-nums text-ovs-crm-text-primary">
                    {row.active_branches} / {row.purchased_branches || '—'}
                  </span>
                  {row.branch_utilization_pct !== null && (
                    <CrmStatusPill tone={utilizationTone(row.branch_utilization_pct)}>
                      {row.branch_utilization_pct}%
                    </CrmStatusPill>
                  )}
                </span>
              ),
            },
            {
              key: 'state',
              header: 'Capacity state',
              mobileLabel: 'Capacity state',
              width: '150px',
              cell: (row) =>
                row.over_capacity ? (
                  <CrmStatusPill tone="bad">Over capacity</CrmStatusPill>
                ) : row.near_capacity ? (
                  <CrmStatusPill tone="warn">Near limit</CrmStatusPill>
                ) : (
                  <CrmStatusPill tone="good">Within plan</CrmStatusPill>
                ),
            },
            {
              key: 'health',
              header: 'Health',
              mobileLabel: 'Health',
              width: '150px',
              hideOnMobile: true,
              cell: (row) => (
                <span className="flex flex-wrap items-center gap-1.5">
                  <CrmStatusPill tone={healthTone(row.health_score)}>{row.health_score}/100</CrmStatusPill>
                  <CrmStatusPill tone={churnTone(row.churn_risk)}>{humanize(row.churn_risk)}</CrmStatusPill>
                </span>
              ),
            },
            {
              key: 'stage',
              header: 'Stage',
              mobileLabel: 'Stage',
              width: '130px',
              hideOnMobile: true,
              cell: (row) => (
                <CrmStatusPill tone={lifecycleStageTone(row.stage)}>{humanize(row.stage)}</CrmStatusPill>
              ),
            },
          ]}
          rows={rows}
          rowKey={(row) => row.organization_id}
          onRowClick={(row) =>
            router.visit(
              route('company.customer-success.accounts.show', { organization: row.organization_id, tab: 'usage' })
            )
          }
          isFiltered={hasActiveFilters}
          rowActions={(row) => (
            /* More capacity is a change to the contract, made on the account. */
            <CrmButton
              size="sm"
              tone="ghost"
              icon={FileSignature}
              href={`${route('company.customer-success.accounts.show', row.organization_id)}?tab=contract`}
              aria-label={`Change the plan or capacity of ${row.account}`}
            >
              Change plan
            </CrmButton>
          )}
          empty={{
            icon: GaugeCircle,
            title: 'Nobody is near a limit',
            description:
              'Accounts appear here as they approach or exceed the seats and branches they bought.',
          }}
          emptyFiltered={{
            title: 'No accounts match this capacity filter',
            description: 'Try another horizon tab, or reset the search and threshold filters.',
            action: <CrmButton onClick={resetFilters}>Reset filters</CrmButton>,
          }}
          footer={
            paginator ? (
              <CrmPagination
                links={paginator.links}
                from={paginator.from}
                to={paginator.to}
                total={paginator.total}
              />
            ) : undefined
          }
        />
      </CrmSection>
    </LifecycleShell>
  );
}
