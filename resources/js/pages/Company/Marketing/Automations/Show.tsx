import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { usePermissions } from '@/hooks/usePermissions';
import {
  CrmPageHead,
  CrmPageStat,
  CrmSection,
  CrmRing,
  CrmItem,
  CrmEmpty,
  CrmProgress,
  CrmStatusPill,
  CrmButton,
  CrmAvatar,
  CrmPagination,
  useCrmConfirm,
  type CrmStatusTone,
} from '@/pages/Company/design';
import {
  Archive,
  CheckCircle2,
  Copy,
  Edit3,
  ExternalLink,
  PauseCircle,
  PlayCircle,
  Zap,
} from 'lucide-react';
import { triggerLabel, stepLabel, stepDetail, STEP_ICON, STEP_HUE, humanize } from './labels';

interface ContactItem {
  id: number;
  name: string;
  phone: string;
  organization: string | null;
}

interface LeadItem {
  id: number;
  company_name: string;
  status: string;
}

interface ExecutionItem {
  id: number;
  status: 'queued' | 'running' | 'waiting' | 'completed' | 'stopped' | 'failed' | 'cancelled';
  stop_reason: string | null;
  last_error: string | null;
  started_at: string | null;
  completed_at: string | null;
  contact?: ContactItem | null;
  lead?: LeadItem | null;
}

/**
 * Laravel’s paginator, in full.
 *
 * The declaration here listed only three of its fields, so anything wanting to
 * render page links had no types for them — which is presumably why this page
 * had no pagination at all despite the controller paginating to 20 a page.
 */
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

interface AutomationModel {
  id: number;
  name: string;
  description: string | null;
  status: 'draft' | 'active' | 'paused' | 'archived';
  trigger_type: string;
  definition: any;
  created_at: string;
  activated_at: string | null;
}

interface ShowProps {
  automation: AutomationModel;
  executions: PaginatedData<ExecutionItem>;
  stats: {
    total: number;
    running: number;
    completed: number;
    stopped: number;
    failed: number;
  };
}

const AUTOMATION_TONE: Record<string, CrmStatusTone> = {
  draft: 'neutral', active: 'good', paused: 'warn', archived: 'neutral',
};

const EXECUTION_TONE: Record<string, CrmStatusTone> = {
  queued: 'neutral', running: 'warn', waiting: 'warn',
  completed: 'good', stopped: 'neutral', failed: 'bad', cancelled: 'neutral',
};

const shortDate = (iso: string | null) => {
  if (!iso) return '—';
  const d = new Date(iso);

  return Number.isNaN(d.getTime()) ? '—' : d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short' });
};

export default function AutomationShow({ automation, executions, stats }: ShowProps) {
  const handlePause = () => {
    router.post(`/company/marketing/automations/${automation.id}/pause`, {}, { preserveScroll: true });
  };

  const handleResume = () => {
    router.post(`/company/marketing/automations/${automation.id}/resume`, {}, { preserveScroll: true });
  };

  const handleDuplicate = () => {
    router.post(`/company/marketing/automations/${automation.id}/duplicate`, {}, { preserveScroll: true });
  };

  const { confirm, dialog } = useCrmConfirm();
  const mayManage = usePermissions().hasPermission('send-marketing-campaigns');

  const handleArchive = () => {
    confirm({
      title: `Archive ${automation.name}?`,
      description: 'It stops running and cannot be switched on again. Its history stays, and you can duplicate it to start over.',
      confirmLabel: 'Archive',
      onConfirm: () => router.post(`/company/marketing/automations/${automation.id}/archive`, {}, { preserveScroll: true }),
    });
  };

  /*
   * An automation is judged on whether its runs finish. So the page leads with
   * that split — completed against stopped and failed — rather than with the
   * rule's own configuration, which matters far less once it is live.
   */
  const live = automation.status === 'active';
  const finished = stats.completed + stats.stopped + stats.failed;
  const successRate = finished > 0 ? (stats.completed / finished) * 100 : 0;

  const outcomes = [
    { label: 'Completed', count: stats.completed, hue: '#2FA96B', caption: 'Ran all the way through' },
    { label: 'Waiting', count: stats.running, hue: '#2F6BE4', caption: 'Still going' },
    { label: 'Stopped', count: stats.stopped, hue: '#E0B21E', caption: 'A condition said no' },
    { label: 'Failed', count: stats.failed, hue: '#EF5B39', caption: 'Something broke' },
  ];

  const steps: { type?: string; [key: string]: unknown }[] = automation.definition?.steps ?? [];

  return (
    <MarketingShell title={automation.name}>
      <CrmPageHead
        eyebrow="Marketing"
        title={automation.name}
        back={{ href: '/company/marketing/automations', label: 'Automations' }}
        stats={
          <>
            <CrmPageStat
              icon={Zap}
              value={stats.total}
              chip={stats.failed > 0 ? `${stats.failed} failed` : undefined}
              chipHue="#EF5B39"
              caption="Times this rule has run"
            />
            <CrmPageStat
              icon={CheckCircle2}
              value={`${Math.round(successRate)}%`}
              caption="Of finished runs completed"
            />
          </>
        }
        actions={! mayManage ? undefined : (
          <>
            <CrmButton icon={Copy} onClick={handleDuplicate}>
              Duplicate
            </CrmButton>
            <CrmButton
              icon={Edit3}
              href={`/company/marketing/automations/${automation.id}/edit`}
            >
              Edit
            </CrmButton>
            {automation.status !== 'archived' && (
              <CrmButton
                tone={live ? 'secondary' : 'primary'}
                icon={live ? PauseCircle : PlayCircle}
                onClick={live ? handlePause : handleResume}
              >
                {live ? 'Pause' : 'Switch on'}
              </CrmButton>
            )}
            {automation.status !== 'archived' && (
              <CrmButton icon={Archive} onClick={handleArchive}>
                Archive
              </CrmButton>
            )}
          </>
        )}
      />

      {dialog}

      {/* ═══ What it is, and whether it works ═══════════════════════════ */}
      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        <CrmSection step={0} className="lg:col-span-7" icon={Zap} hue="#7C6FE0" title="What it does" description={automation.description || 'The steps, in the order they run'}>
          <CrmItem
            className="mb-2"
            icon={Zap}
            hue="#E8912D"
            kicker="Runs when"
            title={triggerLabel(automation.trigger_type)}
            badges={
              <CrmStatusPill tone={AUTOMATION_TONE[automation.status] ?? 'neutral'} className="!bg-white">
                {humanize(automation.status)}
              </CrmStatusPill>
            }
          />

          {/*
            * The steps, in order, as a sequence rather than a JSON dump. What a
            * rule does is the thing people come here to check.
            */}
          {steps.length === 0 ? (
            <CrmEmpty compact icon={Zap} title="No steps" description="This automation has no steps — it will trigger and do nothing." />
          ) : (
            <ol className="space-y-2">
              {steps.map((step, index) => {
                const stepType = String(step.type ?? 'step');
                const StepIcon = STEP_ICON[stepType];

                return (
                  <CrmItem
                    key={index}
                    as="li"
                    icon={StepIcon ?? CheckCircle2}
                    hue={STEP_HUE[stepType] ?? '#565F73'}
                    kicker={`Step ${index + 1}`}
                    title={stepLabel(stepType)}
                    meta={stepDetail(step) || undefined}
                  />
                );
              })}
            </ol>
          )}
        </CrmSection>

        <div className="grid grid-cols-1 content-start gap-4 lg:col-span-5">
          <CrmSection
            step={1}
            icon={CheckCircle2}
            hue="#1F9D66"
            title="Runs that finished cleanly"
            description="A stop is not a failure — a condition simply said no"
            bodyClassName="flex flex-col items-center gap-3"
          >
            <CrmRing
              value={stats.completed}
              max={Math.max(finished, 1)}
              color="#1F9D66"
              size={156}
              thickness={12}
              caption={
                <>
                  <span className="text-[40px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary">{Math.round(successRate)}%</span>
                  <span className="mt-1 text-[12px] text-ovs-crm-text-secondary">finished</span>
                </>
              }
            />
            <p className="text-[12.5px] text-ovs-crm-text-secondary">{stats.completed} of {finished}</p>
          </CrmSection>

          <CrmSection step={2} title="Every run" description="Grouped by how it ended" icon={PlayCircle} hue="#2F6BE4">
            <div className="space-y-2">
              {outcomes.map((band) => (
                <CrmProgress
                  key={band.label}
                  label={band.label}
                  hint={band.caption}
                  value={band.count}
                  max={Math.max(stats.total, 1)}
                  hue={band.hue}
                />
              ))}
            </div>
          </CrmSection>
        </div>
      </div>

      {/* ═══ Run by run ═════════════════════════════════════════════════ */}
      <CrmSection
        step={3}
        icon={ExternalLink}
        hue="#2A9DB0"
        title="Run history"
        description={`${executions.total} run${executions.total === 1 ? '' : 's'}, newest first`}
      >
        {executions.data.length === 0 ? (
          <CrmEmpty
            icon={PlayCircle}
            title="No runs yet"
            description={
              live
                ? 'Switched on, but nothing has triggered it yet.'
                : 'This automation has never run — it is not switched on.'
            }
          />
        ) : (
          <ul className="space-y-2">
            {executions.data.map((execution) => (
              <CrmItem
                key={execution.id}
                as="li"
                compact
                hue={execution.last_error ? '#E5484D' : execution.status === 'completed' ? '#1F9D66' : '#2F6BE4'}
                leading={<CrmAvatar name={execution.contact?.name ?? 'Run'} size="md" />}
                title={execution.contact?.name ?? `Run #${execution.id}`}
                meta={
                  execution.last_error
                    ? execution.last_error
                    : execution.stop_reason
                      ? humanize(execution.stop_reason)
                      : execution.lead
                        ? 'Created a lead'
                        : shortDate(execution.started_at)
                }
                value={undefined}
                badges={
                  <>
                    <CrmStatusPill tone={EXECUTION_TONE[execution.status] ?? 'neutral'} className="!bg-white">
                      {humanize(execution.status)}
                    </CrmStatusPill>
                    {execution.lead && (
                      <CrmButton size="sm" icon={ExternalLink} className="ml-auto" href={`/company/crm/leads/${execution.lead.id}`}>
                        Lead
                      </CrmButton>
                    )}
                  </>
                }
              />
            ))}
          </ul>
        )}

        <CrmPagination
          links={executions.links}
          from={executions.from}
          to={executions.to}
          total={executions.total}
          className="mt-4"
        />
      </CrmSection>
    </MarketingShell>
  );
}
