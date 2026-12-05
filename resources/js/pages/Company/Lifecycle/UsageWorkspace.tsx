import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
  AlertTriangle,
  Building2,
  FileSignature,
  GaugeCircle,
  Sparkles,
} from 'lucide-react';
import {
  CrmPageHead,
  CrmPageStat,
  CrmStatusPill,
  CrmButton,
  CrmPagination,
  CrmFilterBar,
  type CrmFilterDef,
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

  const [search, setSearch] = React.useState(filters.search ?? '');
  const searchTimer = React.useRef<ReturnType<typeof setTimeout>>(undefined);

  const onSearchChange = (value: string) => {
    setSearch(value);
    clearTimeout(searchTimer.current);
    searchTimer.current = setTimeout(() => apply({ search: value || undefined }), 350);
  };

  const resetFilters = () => {
    clearTimeout(searchTimer.current);
    setSearch('');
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

  const filterDefs: CrmFilterDef[] = [
    ...(owners.length > 0
      ? [{
          key: 'owner_id',
          label: 'Owner',
          value: String(filters.owner_id ?? ''),
          emptyValue: '',
          options: [{ value: '', label: 'Any owner' }, ...owners.map((o) => ({ value: String(o.id), label: o.name }))],
        }]
      : []),
    {
      key: 'sort',
      label: 'Sort',
      value: `${filters.sort_by ?? 'seat_utilization'}:${filters.direction ?? 'desc'}`,
      emptyValue: 'seat_utilization:desc',
      namedDefault: true,
      options: [
        { value: 'seat_utilization:desc', label: 'Most seats used' },
        { value: 'seat_utilization:asc', label: 'Fewest seats used' },
        { value: 'branch_utilization:desc', label: 'Most branches used' },
        { value: 'health_score:asc', label: 'Weakest health first' },
        { value: 'health_score:desc', label: 'Best health first' },
        { value: 'account:asc', label: 'Name A–Z' },
        { value: 'days_to_expiry:asc', label: 'Renewal soonest' },
        { value: 'last_activity:desc', label: 'Recently active' },
      ],
    },
    {
      key: 'stage',
      label: 'Stage',
      value: filters.stage ?? '',
      emptyValue: '',
      advanced: true,
      options: [
        { value: '', label: 'Any stage' },
        { value: 'onboarding', label: 'Onboarding' },
        { value: 'live', label: 'Live' },
        { value: 'churned', label: 'Churned' },
      ],
    },
    {
      key: 'subscription_status',
      label: 'Subscription',
      value: filters.subscription_status ?? '',
      emptyValue: '',
      advanced: true,
      options: [
        { value: '', label: 'Any subscription' },
        { value: 'active', label: 'Active' },
        { value: 'trialing', label: 'Trialing' },
        { value: 'none', label: 'No subscription' },
      ],
    },
    {
      key: 'churn_risk',
      label: 'Churn risk',
      value: filters.churn_risk ?? '',
      emptyValue: '',
      advanced: true,
      options: [
        { value: '', label: 'Any risk' },
        { value: 'low', label: 'Low' },
        { value: 'medium', label: 'Medium' },
        { value: 'high', label: 'High' },
        { value: 'critical', label: 'Critical' },
      ],
    },
  ];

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

      <CrmFilterBar
        className="mb-4"
        segments={[
          { key: 'all', label: 'All accounts', count: summary.total_accounts },
          { key: 'over_capacity', label: 'Over capacity', count: summary.over_capacity },
          { key: 'near_capacity', label: 'Near capacity', count: summary.near_capacity },
          { key: 'expansion', label: 'Room to grow', count: summary.expansion_opportunities },
        ]}
        segmentValue={activeTab}
        onSegmentChange={(key) => apply({ type: key, flag: undefined })}
        searchValue={search}
        onSearchChange={onSearchChange}
        searchPlaceholder="Search account…"
        filters={filterDefs}
        onFilterChange={(key, value) => {
          if (key === 'sort') {
            const [sort_by, direction] = value.split(':');
            apply({ sort_by, direction });
          } else {
            apply({ [key]: value || undefined });
          }
        }}
        onClearAll={resetFilters}
        resultCount={paginator.total ?? rows.length}
        resultNoun="account"
      />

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
                    <CrmStatusPill tone={row.purchased_branches === 1 && row.active_branches === 1 ? 'neutral' : utilizationTone(row.branch_utilization_pct)}>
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
