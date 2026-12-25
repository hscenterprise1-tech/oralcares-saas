import React from 'react';
import { ArrowDownLeft, ArrowUpRight, Dot, ExternalLink, Route } from 'lucide-react';
import { MarketingShell } from '../components/MarketingShell';
import {
  CrmPageHead,
  CrmCard,
  CrmSection,
  CrmStatusPill,
  CrmButton,
  CrmAvatar,
  CrmEmpty,
  CrmItem,
  type CrmStatusTone,
} from '@/pages/Company/design';

/**
 * One person's journey.
 *
 * Everything the module did to this contact and everything they did back, in
 * order. The page is deliberately a single column: a journey is a sequence, and
 * splitting it into panels asks the reader to reassemble the order themselves.
 */

interface TimelineEvent {
  type: string;
  title: string;
  description: string;
  timestamp: string;
  icon: string;
}

interface ContactModel {
  id: number;
  name: string;
  phone: string;
  organization: string | null;
  city: string | null;
  marketing_status: string;
  tags?: { id: number; name: string }[];
}

interface JourneyProps {
  contact: ContactModel;
  timeline: TimelineEvent[];
}

const STATUS_TONE: Record<string, CrmStatusTone> = {
  active: 'good',
  subscribed: 'good',
  opted_out: 'bad',
  suppressed: 'warn',
};

/*
 * Which side an event came from. An outbound message and an inbound reply are
 * not the same kind of fact, and a timeline that paints them identically hides
 * the only rhythm worth reading — who spoke last.
 *
 * These are the exact event `type` strings MarketingJourneyService::buildContactTimeline()
 * emits for something the customer did (app/Services/Marketing/Analytics/MarketingJourneyService.php) —
 * not the generic names ('reply', 'inbound') the set previously held, which
 * never matched anything the backend actually produces.
 */
const INBOUND_TYPES = new Set(['whatsapp_msg_inbound', 'campaign_replied']);

/* Only a message actually going out is "We sent"; everything else is just something that happened. */
const OUTBOUND_TYPES = new Set(['whatsapp_msg_outbound', 'campaign_delivered']);

const humanize = (value: string) => value.replace(/[_.]/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

const fullDate = (iso: string) => {
  const d = new Date(iso);

  return Number.isNaN(d.getTime())
    ? iso
    : d.toLocaleString('en-IN', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
      });
};

export default function CustomerJourneyView({ contact, timeline }: JourneyProps) {
  const reachable = contact.marketing_status === 'active' || contact.marketing_status === 'subscribed';

  return (
    <MarketingShell title={contact.name}>
      <CrmPageHead
        eyebrow="Marketing"
        title={contact.name}
        back={{ href: `/company/marketing/contacts/${contact.id}`, label: contact.name }}
        actions={
          <>
            <CrmButton href="/company/marketing/analytics">Analytics</CrmButton>
            <CrmButton
              tone="primary"
              icon={ExternalLink}
              href={`/company/marketing/contacts/${contact.id}`}
            >
              Open the contact
            </CrmButton>
          </>
        }
      />

      <CrmCard step={0} className="crm-record-head mb-3.5">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex min-w-0 items-center gap-3">
            <CrmAvatar name={contact.name} size="lg" />
            <div className="min-w-0">
              <h2 className="truncate text-[19px] font-semibold tracking-[-0.02em] text-ovs-crm-text-primary">
                {contact.name}
              </h2>
              <p className="break-words text-[12.5px] text-ovs-crm-text-secondary">
                {[contact.phone, contact.organization, contact.city].filter(Boolean).join(' · ')}
              </p>
            </div>
          </div>
          <CrmStatusPill tone={STATUS_TONE[contact.marketing_status] ?? 'neutral'} className="!bg-white">
            {reachable ? 'Reachable' : humanize(contact.marketing_status)}
          </CrmStatusPill>
        </div>
      </CrmCard>

      <CrmSection
        step={1}
        icon={Route}
        hue="#235496"
        title="Everything that happened"
        description={
          timeline.length === 0
            ? 'Nothing recorded for this contact yet'
            : `${timeline.length} event${timeline.length === 1 ? '' : 's'}, newest first`
        }
      >
        {timeline.length === 0 ? (
          <CrmEmpty icon={Route} title="Nothing yet" description="This contact has not been messaged and has not written in." />
        ) : (
          <ol className="space-y-2">
            {[...timeline].reverse().map((event, index) => {
              const inbound = INBOUND_TYPES.has(event.type);
              const outbound = OUTBOUND_TYPES.has(event.type);

              return (
                <CrmItem
                  key={index}
                  as="li"
                  icon={inbound ? ArrowDownLeft : outbound ? ArrowUpRight : Dot}
                  hue={inbound ? '#1F9D66' : outbound ? '#235496' : '#235496'}
                  kicker={`${inbound ? 'They wrote · ' : outbound ? 'We sent · ' : ''}${fullDate(event.timestamp)}`}
                  title={event.title}
                  meta={event.description ? <span className="whitespace-pre-wrap">{event.description}</span> : undefined}
                />
              );
            })}
          </ol>
        )}
      </CrmSection>
    </MarketingShell>
  );
}
