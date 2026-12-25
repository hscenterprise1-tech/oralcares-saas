import React from 'react';
import { Link } from '@inertiajs/react';
import { MarketingShell } from '../../components/MarketingShell';
import {
  CrmPageHead,
  CrmPageStat,
  CrmEmpty,
  CrmFacts,
  CrmItem,
  CrmNotice,
  CrmTile,
  CrmSection,
  CrmStatusPill,
  CrmButton,
  toneClasses,
  type CrmStatusTone,
} from '@/pages/Company/design';
import { Activity, Clock, ExternalLink, ListChecks, ListOrdered, UserRound } from 'lucide-react';
import { humanize, stepLabel, stopReasonLabel } from '../labels';

/**
 * One run, step by step.
 *
 * The page a failure sends you to: which rule fired, for whom, how far it got,
 * and what stopped it. Steps read top to bottom in the order they happened,
 * because "it got to step three and then failed" is the shape of the answer.
 *
 * Like the index, this component was rendered by the controller and had never
 * existed on disk — the route threw for anyone who reached it.
 */

interface StepRow {
  id: number;
  step_type: string;
  status: string;
  attempts: number;
  error_message: string | null;
  scheduled_at: string | null;
  started_at: string | null;
  completed_at: string | null;
  output_payload: Record<string, unknown> | null;
}

interface ExecutionModel {
  id: number;
  status: string;
  stop_reason: string | null;
  last_error: string | null;
  started_at: string | null;
  completed_at: string | null;
  next_run_at: string | null;
  automation?: { id: number; name: string; trigger_type: string } | null;
  contact?: { id: number; name: string; phone: string; organization: string | null } | null;
  lead?: { id: number; company_name: string; status: string } | null;
  conversation?: { id: number } | null;
  steps?: StepRow[];
}

const TONE: Record<string, CrmStatusTone> = {
  queued: 'neutral',
  pending: 'neutral',
  running: 'warn',
  waiting: 'warn',
  completed: 'good',
  succeeded: 'good',
  stopped: 'neutral',
  failed: 'bad',
  cancelled: 'neutral',
  skipped: 'neutral',
};

const stamp = (iso: string | null) => {
  if (! iso) return '—';
  const d = new Date(iso);

  if (Number.isNaN(d.getTime())) return '—';

  /* "pm" stays with its time, so a narrow card breaks after the date rather than before "pm". */
  return d.toLocaleString('en-IN', {
    day: 'numeric',
    month: 'short',
    hour: 'numeric',
    minute: '2-digit',
  }).replace(/\s(am|pm)$/i, `${String.fromCharCode(160)}$1`);
};

export default function ExecutionShow({ execution }: { execution: ExecutionModel }) {
  const steps = execution.steps ?? [];
  const title = `Run #${execution.id}`;

  return (
    <MarketingShell title={title}>

      <CrmPageHead
        eyebrow={
          execution.automation
            ? `${execution.automation.name} · ${humanize(execution.automation.trigger_type)}`
            : 'No longer linked to an automation'
        }
        title={title}
        back={{ href: '/company/marketing/executions', label: 'All runs' }}
        stats={
          <>
            <CrmPageStat
              icon={Activity}
              value={humanize(execution.status)}
              caption="How this run ended"
            />
            <CrmPageStat icon={ListOrdered} value={steps.length} caption="Steps recorded" />
            <CrmPageStat icon={Clock} value={stamp(execution.started_at)} caption="Started" />
          </>
        }
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {execution.automation && (
              <CrmButton
                size="sm"
                icon={ExternalLink}
                href={`/company/marketing/automations/${execution.automation.id}`}
              >
                Automation
              </CrmButton>
            )}
          </div>
        }
      />

      {/*
        * The failure banner comes before anything else on the page.
        * If a run failed, that message is the reason the page was opened.
        */}
      {execution.last_error && (
        <CrmNotice tone="bad" className="mb-3.5" title="This run failed">
          <span className="break-words">{execution.last_error}</span>
        </CrmNotice>
      )}

      <div className="grid gap-3 lg:grid-cols-12">
        <div className="lg:col-span-8">
          <CrmSection
            title="Steps"
            icon={ListChecks}
            hue="#235496"
            description={
              steps.length === 0
                ? 'This run recorded no steps.'
                : `${steps.length} step${steps.length === 1 ? '' : 's'}, in order`
            }
          >
            {steps.length === 0 ? (
              <CrmEmpty icon={ListChecks} title="Nothing ran" description="The trigger fired but no step was reached." />
            ) : (
              <ol className="space-y-2">
                {steps.map((step, index) => {
                  const hue = step.error_message || step.status === 'failed' ? '#E5484D' : step.status === 'completed' ? '#1F9D66' : '#7C6FE0';

                  return (
                    <CrmItem
                      key={step.id}
                      as="li"
                      hue={hue}
                      leading={<CrmTile hue={hue}><span className="text-[15px] font-semibold">{index + 1}</span></CrmTile>}
                      title={stepLabel(step.step_type)}
                      meta={
                        step.error_message ? (
                          <span className={toneClasses('coral').text}>{step.error_message}</span>
                        ) : (
                          <>
                            {stamp(step.completed_at ?? step.started_at ?? step.scheduled_at)}
                            {step.attempts > 1 && ` · ${step.attempts} attempts`}
                          </>
                        )
                      }
                      badges={
                        <CrmStatusPill tone={TONE[step.status] ?? 'neutral'} className="!bg-white">
                          {humanize(step.status)}
                        </CrmStatusPill>
                      }
                    />
                  );
                })}
              </ol>
            )}
          </CrmSection>
        </div>

        <div className="lg:col-span-4">
          <CrmSection title="Who it ran for" icon={UserRound} hue="#235496">
            {! execution.contact && ! execution.lead && (
              <p className="mb-3 text-[12.5px] text-ovs-crm-text-secondary">No contact is attached to this run.</p>
            )}
            <CrmFacts
              className="!grid-cols-1"
              items={[
                ...(execution.contact
                  ? [
                      { label: 'Contact', value: execution.contact.name, hint: execution.contact.phone ?? undefined, hue: '#235496' },
                      { label: 'Organization', value: execution.contact.organization ?? '—', hue: '#0E8793' },
                    ]
                  : []),
                ...(execution.lead
                  ? [{
                      label: 'Lead created',
                      value: (
                        <Link href={`/company/crm/leads/${execution.lead.id}`} className="underline underline-offset-2">
                          {execution.lead.company_name}
                        </Link>
                      ),
                      hue: '#1F9D66',
                    }]
                  : []),
                ...(execution.stop_reason ? [{ label: 'Stopped because', value: stopReasonLabel(execution.stop_reason), hue: '#E8912D' }] : []),
                ...(execution.next_run_at ? [{ label: 'Next step due', value: stamp(execution.next_run_at), hue: '#235496' }] : []),
              ]}
            />
          </CrmSection>
        </div>
      </div>
    </MarketingShell>
  );
}


