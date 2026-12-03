import React from 'react';
import { Clock, ExternalLink, Megaphone, MessageSquare, Users } from 'lucide-react';
import { MarketingShell } from '../components/MarketingShell';
import {
  CrmPageHead,
  CrmPageStat,
  CrmSection,
  CrmEmpty,
  CrmItem,
  CrmHairlineBar,
  CrmRing,
  CrmStatusPill,
  CrmButton,
  type CrmStatusTone,
} from '@/pages/Company/design';

/**
 * How one audience has actually performed.
 *
 * A segment's own page tells you who is in it; this one tells you whether
 * writing to them was worth doing. So the figure that leads is the reply rate,
 * not the headcount — a big list nobody answers is not a good audience.
 */

interface AudienceModel {
  id: number;
  name: string;
  description: string | null;
  created_at: string;
}

interface CampaignRow {
  id: number;
  name: string;
  status: string;
  recipients: number;
  replies: number;
  created_at: string;
}

interface AudienceProps {
  audience: AudienceModel;
  campaigns: CampaignRow[];
  summary: {
    campaigns_count: number;
    total_recipients: number;
    total_replies: number;
  };
}

const CAMPAIGN_TONE: Record<string, CrmStatusTone> = {
  draft: 'neutral',
  scheduled: 'warn',
  preparing: 'warn',
  sending: 'warn',
  paused: 'warn',
  completed: 'good',
  cancelled: 'neutral',
  failed: 'bad',
};

const humanize = (value: string) => value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

const shortDate = (iso: string) => {
  const d = new Date(iso);

  return Number.isNaN(d.getTime())
    ? iso
    : d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
};

export default function AudienceAnalyticsDetail({ audience, campaigns, summary }: AudienceProps) {
  const replyRate =
    summary.total_recipients > 0 ? (summary.total_replies / summary.total_recipients) * 100 : 0;

  const best = campaigns.reduce(
    (top, c) =>
      c.recipients > 0 && c.replies / c.recipients > (top ? top.replies / Math.max(top.recipients, 1) : -1)
        ? c
        : top,
    null as CampaignRow | null
  );

  return (
    <MarketingShell title={audience.name}>
      <CrmPageHead
        eyebrow="Marketing"
        title={audience.name}
        back={{ href: '/company/marketing/analytics', label: 'Analytics' }}
        stats={
          <>
            <CrmPageStat
              icon={MessageSquare}
              value={summary.total_replies}
              caption="People from this segment who wrote back"
            />
            <CrmPageStat
              icon={Users}
              value={summary.total_recipients.toLocaleString('en-IN')}
              caption="Messages this segment has received"
            />
          </>
        }
        actions={
          <>
            <CrmButton href="/company/marketing/analytics">Analytics</CrmButton>
            <CrmButton
              tone="primary"
              icon={ExternalLink}
              href={`/company/marketing/audiences/${audience.id}`}
            >
              Open the segment
            </CrmButton>
          </>
        }
      />

      <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-12">
        <CrmSection
          step={0}
          className="lg:col-span-4"
          icon={MessageSquare}
          hue={replyRate >= 5 ? '#1F9D66' : '#E8912D'}
          title="Reply rate"
          description="The measure of whether this segment is worth writing to"
          bodyClassName="flex flex-col items-center gap-3"
        >
          <CrmRing
            value={summary.total_replies}
            max={Math.max(summary.total_recipients, 1)}
            color={replyRate >= 5 ? '#1F9D66' : '#E8912D'}
            size={170}
            thickness={13}
            caption={
              <>
                <span className="text-[40px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary">{replyRate.toFixed(1)}%</span>
                <span className="mt-1 text-[12px] text-ovs-crm-text-secondary">wrote back</span>
              </>
            }
          />
          <p className="text-[12.5px] text-ovs-crm-text-secondary">
            {summary.total_replies} of {summary.total_recipients.toLocaleString('en-IN')}
          </p>
        </CrmSection>

        <CrmSection
          step={1}
          className="lg:col-span-8"
          icon={Users}
          hue="#2F6BE4"
          title="Campaigns sent to this segment"
          description={
            best && best.recipients > 0
              ? `"${best.name}" did best — ${((best.replies / best.recipients) * 100).toFixed(1)}% wrote back`
              : audience.description || 'No campaign has produced a reply yet'
          }
        >
          <p className="mb-4 text-[64px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary">
            {summary.campaigns_count}
            <span className="ml-2 text-[17px] tracking-[-0.01em] text-ovs-crm-text-muted">campaign{summary.campaigns_count === 1 ? '' : 's'}</span>
          </p>
          <CrmItem compact icon={Clock} hue="#7C6FE0" kicker="Segment created" title={shortDate(audience.created_at)} />
        </CrmSection>
      </div>

      <CrmSection
        step={2}
        icon={Megaphone}
        hue="#8B5CF6"
        title="Campaign by campaign"
        description="Ordered as sent — the bar is how many wrote back"
      >
        {campaigns.length === 0 ? (
          <CrmEmpty icon={Megaphone} title="No campaign yet" description="No campaign has been sent to this segment yet." />
        ) : (
          <ul className="space-y-2">
            {campaigns.map((campaign) => (
              <CrmItem
                key={campaign.id}
                as="li"
                icon={Megaphone}
                hue="#8B5CF6"
                title={campaign.name}
                href={`/company/marketing/campaigns/${campaign.id}`}
                meta={`${campaign.recipients.toLocaleString('en-IN')} recipients · ${shortDate(campaign.created_at)}`}
                value={campaign.recipients > 0 ? `${((campaign.replies / campaign.recipients) * 100).toFixed(1)}%` : '—'}
                valueHint={campaign.recipients > 0 ? 'replied' : 'not sent'}
                badges={
                  <CrmStatusPill tone={CAMPAIGN_TONE[campaign.status] ?? 'neutral'} className="!bg-white">
                    {humanize(campaign.status)}
                  </CrmStatusPill>
                }
              >
                <CrmHairlineBar
                  className="mt-2.5 !bg-white"
                  value={campaign.replies}
                  max={Math.max(campaign.recipients, 1)}
                  color="#1F9D66"
                  tooltip={`${campaign.replies} of ${campaign.recipients} wrote back`}
                />
              </CrmItem>
            ))}
          </ul>
        )}
      </CrmSection>
    </MarketingShell>
  );
}
