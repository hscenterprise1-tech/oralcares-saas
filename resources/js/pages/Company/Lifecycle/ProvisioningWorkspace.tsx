import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Building2, CheckCircle2, FlaskConical, Rocket, Workflow } from 'lucide-react';
import {
  CrmCard,
  CrmCardIcon,
  CrmPageHead,
  CrmPageStat,
  CrmStatusPill,
  CrmButton,
  CrmDataState,
  CrmPagination,
  CrmFilterBar,
  CrmSection,
  CrmTable,
  lifecycleStageTone,
  statusTone,
  humanize,
  type CrmStatusTone,
} from '@/pages/Company/design';
import { LifecycleShell } from './components/LifecycleShell';

/**
 * Lifecycle → Provisioning
 *
 * Where every account is in its life, derived from records that already exist:
 * the provisioning audit, the onboarding machine, the trial and the
 * subscription window. Nothing here maintains a stage column of its own.
 *
 * Retrying a failed provision is not offered. That path lives behind the trials
 * surface, and a second button calling the same engine is how two modules end
 * up disagreeing about whether something was retried.
 */

const HUE = { violet: '#7C6FE0', green: '#2FA96B', orange: '#F59245', coral: '#EF5B39', blue: '#2F6BE4' } as const;

interface Row {
  organization_id: number;
  account: string;
  stage: string;
  window_state: string | null;
  onboarding_step: string | null;
  onboarding_status: string | null;
  trial_status: string | null;
  provisioning_error: string | null;
  last_provisioning: { status: string; profile: string; at: string | null; error: string | null } | null;
  subscription_id: number | null;
}

interface Props {
  rows: Row[];
  paginator: {
    links: Array<{ url: string | null; label: string; active: boolean }>;
    from: number | null;
    to: number | null;
    total: number | null;
  };
  filters: Record<string, string | undefined>;
  summary: {
    accounts: number;
    subscriptions: number;
    onboarding_open: number;
    trials_active: number;
    provisioning_failed: number;
    audits: number;
    audits_failed: number;
  };
}

/*
 * The stage *colours* live in `crmTheme`, not here.
 *
 * This file carried its own copy which had drifted: it painted `onboarding`
 * amber while the canonical map paints it blue, so the same account read as a
 * warning on this page and as in-progress on the Accounts list. Only the
 * wording is local now, because "In grace" is nicer than what `humanize()`
 * would produce and no other page needs it.
 */
const STAGE_LABEL: Record<string, string> = {
  live: 'Live',
  trialling: 'Trialling',
  grace: 'In grace',
  onboarding: 'Onboarding',
  lapsed: 'Lapsed',
  not_provisioned: 'Not provisioned',
};

/* "Completed" is the trial record being closed off; access can still be open. */
const trialLabel = (status: string) =>
  ({ active: 'Trial running', completed: 'Trial marked complete' })[status] ?? `Trial ${humanize(status).toLowerCase()}`;

const STAGES = ['not_provisioned', 'onboarding', 'trialling', 'grace', 'live', 'lapsed'] as const;

export default function ProvisioningWorkspace({ rows, paginator, filters, summary }: Props) {
  const apply = (changes: Record<string, string | undefined>) =>
    router.get(
      '/company/customer-success/lifecycle',
      { ...filters, ...changes },
      { preserveState: true, preserveScroll: true, replace: true },
    );

  const [search, setSearch] = React.useState(filters.search ?? '');
  const searchTimer = React.useRef<ReturnType<typeof setTimeout>>(undefined);

  const onSearchChange = (value: string) => {
    setSearch(value);
    clearTimeout(searchTimer.current);
    searchTimer.current = setTimeout(() => apply({ search: value || undefined }), 350);
  };

  const failing = rows.filter((row) => row.provisioning_error || row.last_provisioning?.status === 'failed');

  return (
    <LifecycleShell title="Lifecycle">
      <Head title="Lifecycle — OralCares" />

      <CrmPageHead
        eyebrow="Customers"
        title="Lifecycle"
        description="Provisioning, onboarding, trial and go-live, across every account."
        stats={
          <>
            <CrmPageStat icon={Building2} value={summary.accounts} caption="Accounts" />
            <CrmPageStat icon={Rocket} value={summary.onboarding_open} caption="Still onboarding" />
            <CrmPageStat icon={FlaskConical} value={summary.trials_active} caption="Trials running" />
            <CrmPageStat icon={AlertTriangle} value={summary.provisioning_failed} caption="Provisioning failed" />
          </>
        }
      />

      {failing.length > 0 && (
        <CrmCard className="mb-4 p-6" frostHue={HUE.coral}>
          <div className="mb-3 flex items-start gap-3">
            <div className="min-w-0 flex-1">
              <h2 className="text-[15px] font-semibold tracking-[-0.01em] text-ovs-crm-text-primary">
                Provisioning that did not finish
              </h2>
              {/* Retry lives with trials, deliberately, and is linked rather than duplicated. */}
              <p className="mt-0.5 text-[11.5px] text-ovs-crm-text-muted">
                Retrying is done from the trial itself, which is the one place that owns the engine.
              </p>
            </div>
            <CrmCardIcon icon={AlertTriangle} hue={HUE.coral} />
          </div>

          <ul className="space-y-2">
            {failing.map((row) => (
              <li
                key={row.organization_id}
                className="flex flex-wrap items-center gap-x-4 gap-y-1.5 rounded-[16px] crm-row px-4 py-2.5"
              >
                <span className="min-w-[150px] flex-1 text-[12.5px] font-medium text-ovs-crm-text-primary">
                  {row.account}
                </span>
                <span className="min-w-[200px] flex-1 text-[11.5px] text-ovs-crm-text-secondary">
                  {row.provisioning_error ?? row.last_provisioning?.error}
                </span>
                <CrmButton size="sm" href={`/company/customer-success/accounts/${row.organization_id}?tab=lifecycle`}>
                  Open
                </CrmButton>
              </li>
            ))}
          </ul>
        </CrmCard>
      )}

      <CrmFilterBar
        className="mb-4"
        searchValue={search}
        onSearchChange={onSearchChange}
        searchPlaceholder="Search account…"
        filters={[
          {
            key: 'stage',
            label: 'Stage',
            value: filters.stage ?? '',
            emptyValue: '',
            options: [{ value: '', label: 'Every stage' }, ...STAGES.map((stage) => ({ value: stage as string, label: STAGE_LABEL[stage] }))],
          },
        ]}
        onFilterChange={(key, value) => apply({ [key]: value || undefined })}
        onClearAll={() => {
          clearTimeout(searchTimer.current);
          setSearch('');
          router.get('/company/customer-success/lifecycle', {}, { preserveState: true, preserveScroll: true, replace: true });
        }}
        actions={<CrmButton size="sm" href="/company/customer-success/subscriptions">Subscriptions</CrmButton>}
      />

      <CrmSection
        flush
        title="Accounts"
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
              width: '30%',
              cell: (row) => (
                <span className="block min-w-0">
                  <span className="block truncate text-[13px] font-semibold text-ovs-crm-text-primary">
                    {row.account}
                  </span>
                  <span className="block truncate text-[11.5px] text-ovs-crm-text-muted">
                    {/*
                      * By status, not by whether a step is named: a finished onboarding
                      * still names its last step, and an account that never started one
                      * has neither a step nor a status — which this used to call
                      * "complete".
                      */}
                    {row.onboarding_status === null
                      ? 'No onboarding yet'
                      : row.onboarding_status === 'completed'
                        ? 'Onboarding complete'
                        : `Onboarding: ${humanize(row.onboarding_step ?? row.onboarding_status)}`}
                    {row.trial_status ? ` · ${trialLabel(row.trial_status)}` : ''}
                  </span>
                </span>
              ),
            },
            {
              key: 'stage',
              header: 'Stage',
              mobileLabel: 'Stage',
              width: '160px',
              cell: (row) => (
                <span className="flex flex-wrap items-center gap-1.5">
                  <CrmStatusPill tone={lifecycleStageTone(row.stage)}>{STAGE_LABEL[row.stage] ?? humanize(row.stage)}</CrmStatusPill>
                  {row.provisioning_error && <CrmStatusPill tone="bad">Failed</CrmStatusPill>}
                </span>
              ),
            },
            {
              key: 'window',
              header: 'Access window',
              mobileLabel: 'Access window',
              width: '150px',
              cell: (row) =>
                row.window_state ? (
                  <CrmStatusPill tone={statusTone(row.window_state)}>{humanize(row.window_state)}</CrmStatusPill>
                ) : (
                  <span className="text-[12.5px] text-ovs-crm-text-muted">No subscription</span>
                ),
            },
            {
              key: 'provisioned',
              header: 'Last provisioned',
              mobileLabel: 'Last provisioned',
              width: '170px',
              hideOnMobile: true,
              cell: (row) => (
                <span className="text-[12.5px] tabular-nums text-ovs-crm-text-secondary">
                  {row.last_provisioning?.at ?? 'Never'}
                </span>
              ),
            },
          ]}
          rows={rows}
          rowKey={(row) => row.organization_id}
          onRowClick={(row) =>
            router.visit(`/company/customer-success/accounts/${row.organization_id}?tab=lifecycle`)
          }
          isFiltered={Object.values(filters).some(Boolean)}
          empty={{
            icon: Workflow,
            title: 'No accounts to show',
            description: 'An account appears here once it has a provisioned clinic behind it.',
          }}
          emptyFiltered={{
            title: 'Nothing matches this cut',
            description: 'No account satisfies every filter currently applied.',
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
