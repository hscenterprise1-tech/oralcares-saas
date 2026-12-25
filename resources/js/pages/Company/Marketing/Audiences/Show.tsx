import React from 'react';
import { router } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { usePermissions } from '@/hooks/usePermissions';
import {
  CrmPageHead,
  CrmSection,
  CrmEmpty,
  CrmItem,
  CrmTile,
  CrmStatusPill,
  CrmButton,
  CrmAvatar,
  useCrmConfirm,
} from '@/pages/Company/design';
import { ArrowRight, BarChart3, Copy, Edit3, Target, Trash2, Users } from 'lucide-react';
import { describeRules, segmentContactsUrl } from './rules';
import type { CampaignUsage, SegmentDetail, SegmentPreviewContact } from './types';

/**
 * A single Segment: what it targets, how many people it matches right now,
 * and where it has actually been used.
 *
 * There is no member list here. The full list a Segment describes already
 * has a page — Contacts, filtered by these same rules — so "view matching
 * contacts" leads there rather than this page trying to be a second,
 * smaller version of it.
 */

interface ShowProps {
  audience: SegmentDetail;
  campaigns: CampaignUsage[];
  preview: SegmentPreviewContact[];
}

const CAMPAIGN_STATUS_TONE: Record<string, 'good' | 'warn' | 'bad' | 'neutral'> = {
  completed: 'good',
  sending: 'warn',
  preparing: 'warn',
  scheduled: 'warn',
  draft: 'neutral',
  paused: 'warn',
  cancelled: 'bad',
  failed: 'bad',
};

const humanizeStatus = (status: string) => status.charAt(0).toUpperCase() + status.slice(1);

export default function AudienceShow({ audience, campaigns, preview }: ShowProps) {
  const { confirm, dialog: confirmDialog } = useCrmConfirm();
  const mayManage = usePermissions().hasPermission('manage-marketing-contacts');

  const handleDuplicate = () => {
    confirm({
      title: `Duplicate "${audience.name}"?`,
      description: 'A copy is created with the same rules, paused, so it can be adjusted before it targets anyone.',
      confirmLabel: 'Create the copy',
      onConfirm: () => router.post(`/company/marketing/audiences/${audience.id}/duplicate`),
    });
  };

  const handleDelete = () => {
    confirm({
      title: `Delete "${audience.name}"?`,
      description:
        'Only the Segment goes — every contact it matched stays exactly where it is. Campaigns that already used it keep their sent history.',
      confirmLabel: 'Delete Segment',
      destructive: true,
      onConfirm: () => router.delete(`/company/marketing/audiences/${audience.id}`),
    });
  };

  const chips = describeRules(audience.rules);
  const contactsUrl = segmentContactsUrl(audience.rules);

  return (
    <MarketingShell title={audience.name}>
      <CrmPageHead
        eyebrow="Marketing"
        title={audience.name}
        back={{ href: '/company/marketing/audiences', label: 'Segments' }}
        actions={
          <>
            {/*
              * How this segment has actually performed — every campaign sent
              * to it, with reply rates. The page already existed and was
              * fully built, but nothing linked to it, so it could only be
              * reached by typing the URL.
              */}
            <CrmButton
              icon={BarChart3}
              href={`/company/marketing/analytics/audiences/${audience.id}`}
            >
              Performance
            </CrmButton>
            {mayManage && (
              <>
                <CrmButton icon={Copy} onClick={handleDuplicate}>
                  Duplicate
                </CrmButton>
                <CrmButton icon={Trash2} onClick={handleDelete}>
                  Delete
                </CrmButton>
                <CrmButton tone="primary" icon={Edit3} href={`/company/marketing/audiences/${audience.id}/edit`}>
                  Edit rules
                </CrmButton>
              </>
            )}
          </>
        }
      />

      <div className="mb-4 grid grid-cols-1 items-start gap-4 lg:grid-cols-12">
        {/* ═══ What this is ═══════════════════════════════════════════ */}
        {/* Who this includes, read as a plain AND-chain. */}
        <CrmSection
          step={0}
          className="lg:col-span-5"
          icon={Target}
          hue="#235496"
          title="Who this includes"
          description={audience.description || 'Every rule has to be true'}
        >
          <div className="mb-3">
            <CrmStatusPill tone={audience.status === 'active' ? 'good' : 'neutral'}>
              {audience.status === 'active' ? 'Switched on' : 'Paused'}
            </CrmStatusPill>
          </div>

          {chips.length === 0 ? (
            <CrmEmpty compact icon={Target} title="Everybody" description="No rules — this Segment currently matches everybody." />
          ) : (
            <ol className="space-y-2">
              {chips.map((chip, index) => (
                <CrmItem
                  key={chip.key}
                  as="li"
                  compact
                  hue="#235496"
                  leading={<CrmTile hue="#235496" size="sm"><span className="text-[13px] font-semibold">{index + 1}</span></CrmTile>}
                  kicker={index > 0 ? 'and' : 'where'}
                  title={chip.label}
                />
              ))}
            </ol>
          )}
        </CrmSection>

        {/* ═══ How many match right now ═══════════════════════════════ */}
        <CrmSection
          step={1}
          className="lg:col-span-7"
          icon={Users}
          hue="#235496"
          title="Matching contacts"
          description="Updated based on current contact data — this is never a saved copy."
        >
          <p className="mb-4 text-[52px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary sm:text-[64px]">
            {audience.match_count.toLocaleString('en-IN')}
            <span className="ml-2 text-[17px] tracking-[-0.01em] text-ovs-crm-text-muted">people right now</span>
          </p>

          {preview.length > 0 && (
            <ul className="grid grid-cols-1 gap-2 sm:grid-cols-2">
              {preview.map((contact) => (
                <CrmItem
                  key={contact.id}
                  as="li"
                  compact
                  leading={<CrmAvatar name={contact.name} size="md" />}
                  title={contact.name}
                  meta={[contact.organization, contact.city].filter(Boolean).join(', ') || undefined}
                />
              ))}
            </ul>
          )}

          {audience.match_count > preview.length && preview.length > 0 && (
            <p className="mt-2 text-[12.5px] text-ovs-crm-text-secondary">
              and {(audience.match_count - preview.length).toLocaleString('en-IN')} more
            </p>
          )}

          <CrmButton tone="primary" icon={ArrowRight} href={contactsUrl} className="mt-4">
            View matching contacts
          </CrmButton>
        </CrmSection>
      </div>

      {/* ═══ Where this has been used ══════════════════════════════════ */}
      <CrmSection
        step={2}
        icon={BarChart3}
        hue="#1F9D66"
        title="Used in"
        description={
          campaigns.length > 0
            ? `${campaigns.length} campaign${campaigns.length === 1 ? '' : 's'} targeted this Segment`
            : 'Not used in a campaign yet'
        }
      >
        {campaigns.length === 0 ? (
          <CrmEmpty icon={BarChart3} title="No campaign yet" description="When a campaign is created against this Segment, it will show up here." />
        ) : (
          <ul className="space-y-2">
            {campaigns.map((campaign) => (
              <CrmItem
                key={campaign.id}
                as="li"
                compact
                icon={BarChart3}
                hue="#1F9D66"
                title={campaign.name}
                href={`/company/marketing/campaigns/${campaign.id}`}
                badges={
                  <CrmStatusPill tone={CAMPAIGN_STATUS_TONE[campaign.status] ?? 'neutral'} className="!bg-white">
                    {humanizeStatus(campaign.status)}
                  </CrmStatusPill>
                }
              />
            ))}
          </ul>
        )}
      </CrmSection>

      {confirmDialog}
    </MarketingShell>
  );
}
