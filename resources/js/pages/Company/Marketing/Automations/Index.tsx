import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { usePermissions } from '@/hooks/usePermissions';
import {
  CrmPageHead,
  CrmPageStat,
  CrmCard,
  CrmSection,
  CrmValue,
  CrmHairlineBar,
  CrmStatusPill,
  CrmButton,
  CrmInput,
  CrmAvatar,
  CrmPagination,
  CrmTabs,
  CrmTable,
  CrmIconTile,
  CrmItem,
  CRM_HUES,
  type CrmColumn,
  type CrmStatusTone,
} from '@/pages/Company/design';
import {
  CheckCircle2,
  Copy,
  PauseCircle,
  PlayCircle,
  Plus,
  Search,
  Zap,
} from 'lucide-react';
import { triggerLabel, TRIGGER_ICON, humanize } from './labels';

interface AutomationItem {
  id: number;
  name: string;
  description: string | null;
  status: 'draft' | 'active' | 'paused' | 'archived';
  trigger_type: string;
  executions_count: number;
  steps_count: number;
  run_stats: { total: number; completed: number; failed: number; last_run_at: string | null };
  created_at: string;
  updated_at: string;
}

interface PaginatedData<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number;
  to: number;
  links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface Recipe {
  key: string;
  name: string;
  summary: string;
  /** The automation's status when it is already installed, otherwise null. */
  status: string | null;
}

interface IndexProps {
  recipes?: Recipe[];
  automations: PaginatedData<AutomationItem>;
  metrics: {
    totalAutomations: number;
    activeCount: number;
    runningExecutionsCount: number;
    completedTodayCount: number;
  };
  filters: {
    search: string;
    status: string;
  };
}

/** Automation status → the pill tone that means the same thing. */
const AUTOMATION_TONE: Record<string, CrmStatusTone> = {
  draft: 'neutral',
  active: 'good',
  paused: 'warn',
  archived: 'neutral',
};

export default function AutomationsIndex({ recipes = [], automations, metrics, filters }: IndexProps) {
  const [search, setSearch] = useState(filters.search || '');
  const [status, setStatus] = useState(filters.status || 'all');
  /* An automation sends messages by itself, so running one takes the sending permission. */
  const mayManage = usePermissions().hasPermission('send-marketing-campaigns');

  const applyFilters = (newFilters: { search?: string; status?: string }) => {
    router.get(
      '/company/marketing/automations',
      {
        search: newFilters.search !== undefined ? newFilters.search : search,
        status: newFilters.status !== undefined ? newFilters.status : status,
      },
      {
        preserveState: true,
        preserveScroll: true,
      }
    );
  };

  const handleToggleActive = (id: number, currentStatus: string) => {
    if (currentStatus === 'active') {
      router.post(`/company/marketing/automations/${id}/pause`);
    } else {
      router.post(`/company/marketing/automations/${id}/activate`);
    }
  };

  const handleDuplicate = (id: number) => {
    router.post(`/company/marketing/automations/${id}/duplicate`);
  };

  /*
   * An automation is a rule that runs without anyone watching, so the two
   * things worth knowing are how many are switched on and whether their runs
   * are getting through. The old strip counted four unrelated totals; these
   * two questions are what someone opens this page to answer.
   */
  const openAutomation = (id: number) => router.visit(`/company/marketing/automations/${id}`);

  /*
   * An automation runs without anyone watching, so what matters is whether it is
   * on and whether its runs get through. Each row says what starts it, how many
   * steps it has, how many runs there have been, how many of those ended in
   * failure, and when it last ran — the figures that tell a healthy rule from one
   * failing every time.
   */
  const automationColumns: CrmColumn<AutomationItem>[] = [
    {
      key: 'name',
      header: 'Automation',
      primary: true,
      cell: (a) => {
        const TriggerIcon = TRIGGER_ICON[a.trigger_type];

        return (
          <div className="flex min-w-0 items-center gap-3">
            <CrmIconTile icon={TriggerIcon ?? Zap} />
            <div className="min-w-0">
              <p className="truncate text-[13px] font-semibold text-ovs-crm-text-primary">{a.name}</p>
              <p className="truncate text-[11.5px] text-ovs-crm-text-muted">{triggerLabel(a.trigger_type)}</p>
            </div>
          </div>
        );
      },
    },
    {
      key: 'status',
      header: 'Status',
      width: '104px',
      cell: (a) => <CrmStatusPill tone={AUTOMATION_TONE[a.status] ?? 'neutral'}>{a.status === 'active' ? 'On' : humanize(a.status)}</CrmStatusPill>,
    },
    {
      key: 'steps',
      header: 'Steps',
      align: 'right',
      width: '72px',
      hideOnMobile: true,
      cell: (a) => <span className="text-[13px] tabular-nums text-ovs-crm-text-secondary">{a.steps_count}</span>,
    },
    {
      key: 'runs',
      header: 'Runs',
      align: 'right',
      width: '88px',
      cell: (a) =>
        a.run_stats.total > 0 ? (
          <span className="text-[13px] tabular-nums text-ovs-crm-text-primary">{a.run_stats.total.toLocaleString('en-IN')}</span>
        ) : (
          <span className="text-ovs-crm-text-muted">—</span>
        ),
    },
    {
      key: 'health',
      header: 'Succeeded',
      align: 'right',
      width: '112px',
      hideOnMobile: true,
      cell: (a) => {
        const done = a.run_stats.completed + a.run_stats.failed;

        if (done === 0) return <span className="text-ovs-crm-text-muted">—</span>;

        const rate = Math.round((a.run_stats.completed / done) * 100);

        return (
          <div className="text-right">
            <p className={`text-[13px] font-medium tabular-nums ${rate >= 90 ? 'text-ovs-crm-success' : rate >= 60 ? 'text-ovs-crm-text-primary' : 'text-ovs-crm-danger-text'}`}>{rate}%</p>
            {a.run_stats.failed > 0 && <p className="text-[11px] tabular-nums text-ovs-crm-danger-text">{a.run_stats.failed} failed</p>}
          </div>
        );
      },
    },
    {
      key: 'last',
      header: 'Last run',
      width: '128px',
      hideOnMobile: true,
      cell: (a) =>
        a.run_stats.last_run_at ? (
          <span className="text-[12px] tabular-nums text-ovs-crm-text-secondary">
            {new Date(a.run_stats.last_run_at).toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}
          </span>
        ) : (
          <span className="text-[12px] text-ovs-crm-text-muted">Never</span>
        ),
    },
  ];

  return (
    <MarketingShell title="Automations">
      <CrmPageHead
        eyebrow="Marketing"
        title="Automations"
        stats={
          <>
            <CrmPageStat
              icon={Zap}
              value={metrics.activeCount}
              chip={
                metrics.runningExecutionsCount > 0
                  ? `${metrics.runningExecutionsCount} running`
                  : undefined
              }
              chipHue="#235496"
              caption="Rules running without you"
            />
            <CrmPageStat
              icon={CheckCircle2}
              value={metrics.completedTodayCount}
              caption="Runs finished today"
            />
          </>
        }
        actions={
          mayManage ? (
            <CrmButton tone="primary" icon={Plus} href="/company/marketing/automations/create">
              New automation
            </CrmButton>
          ) : undefined
        }
      />
      {/* One strip of filters with counts, in place of two tall cards that repeated them. */}
      <CrmTabs
        className="mb-4"
        value={status as 'all' | 'active' | 'not_live'}
        onChange={(key) => {
          setStatus(key);
          applyFilters({ status: key });
        }}
        tabs={[
          { key: 'all', label: 'All', count: metrics.totalAutomations },
          { key: 'active', label: 'Switched on', count: metrics.activeCount },
          { key: 'not_live', label: 'Not live', count: Math.max(metrics.totalAutomations - metrics.activeCount, 0) },
        ]}
      />

      {/*
        * Ready-made rules. Without these a client tapping "Interested" did nothing
        * until somebody built the automation by hand; one click installs and
        * switches each one on.
        */}
      {recipes.some((recipe) => !recipe.status) && (
        <CrmSection
          step={1}
          icon={PlayCircle}
          hue="#1F9D66"
          title="Quick start"
          description="Ready-made rules for replies to your messages. Each works on the buttons of your templates."
          className="mb-4"
        >
          <ul className="grid grid-cols-1 gap-2.5 lg:grid-cols-2">
            {recipes.map((recipe, index) => (
              <CrmItem
                key={recipe.key}
                as="li"
                icon={Zap}
                hue={CRM_HUES[index % CRM_HUES.length]}
                title={recipe.name}
                meta={recipe.summary}
                badges={
                  recipe.status ? (
                    <CrmStatusPill tone={AUTOMATION_TONE[recipe.status] ?? 'neutral'} className="!bg-white">
                      {recipe.status === 'active' ? 'On' : recipe.status.charAt(0).toUpperCase() + recipe.status.slice(1)}
                    </CrmStatusPill>
                  ) : mayManage ? (
                    <CrmButton
                      size="sm"
                      tone="primary"
                      className="ml-auto"
                      onClick={() => router.post(route('company.marketing.automations.recipes.install', recipe.key), {}, { preserveScroll: true })}
                    >
                      Turn on
                    </CrmButton>
                  ) : undefined
                }
              />
            ))}
          </ul>
        </CrmSection>
      )}

      {/* ═══ The rules ══════════════════════════════════════════════════ */}
      <CrmSection
        step={2}
        icon={Zap}
        hue="#235496"
        title="All automations"
        description={`${automations.total} rule${automations.total === 1 ? '' : 's'} matching`}
        actions={
          <div className="relative">
            <Search
              className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ovs-crm-text-muted"
              aria-hidden="true"
            />
            <CrmInput
              type="search"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                applyFilters({ search: e.target.value });
              }}
              placeholder="Search automation names"
              aria-label="Search automations"
              className="w-full pl-9 sm:w-72"
            />
          </div>
        }
      >
        <CrmTable
          variant="ruled"
          columns={automationColumns}
          rows={automations.data}
          rowKey={(a) => a.id}
          onRowClick={(a) => openAutomation(a.id)}
          isFiltered={Boolean(search) || status !== 'all'}
          empty={{
            icon: Zap,
            title: 'No automations yet',
            description:
              'A campaign sends planned outreach to a segment. An automation reacts on its own — for example, the moment a contact replies on WhatsApp it can become a CRM lead.',
            action: mayManage ? (
              <CrmButton tone="primary" icon={Plus} href="/company/marketing/automations/create">
                Build the first one
              </CrmButton>
            ) : undefined,
          }}
          emptyFiltered={{ title: 'Nothing matches these filters', description: 'Try another tab or clear the search.' }}
          rowActions={! mayManage ? undefined : (automation) => (
            <div className="flex items-center gap-1">
              <CrmButton
                size="sm"
                icon={Copy}
                onClick={(e) => {
                  e.stopPropagation();
                  handleDuplicate(automation.id);
                }}
              >
                Duplicate
              </CrmButton>
              {automation.status !== 'archived' && (
                <CrmButton
                  size="sm"
                  tone={automation.status === 'active' ? 'secondary' : 'primary'}
                  icon={automation.status === 'active' ? PauseCircle : PlayCircle}
                  onClick={(e) => {
                    e.stopPropagation();
                    handleToggleActive(automation.id, automation.status);
                  }}
                >
                  {automation.status === 'active' ? 'Pause' : 'Switch on'}
                </CrmButton>
              )}
            </div>
          )}
        />

        <CrmPagination
          links={automations.links}
          from={automations.from}
          to={automations.to}
          total={automations.total}
          className="mt-4"
        />
      </CrmSection>
    </MarketingShell>
  );
}
