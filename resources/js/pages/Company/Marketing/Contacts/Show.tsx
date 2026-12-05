import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
  Building2,
  Clock,
  Edit3,
  ExternalLink,
  GitMerge,
  Globe,
  Mail,
  MapPin,
  MessageSquare,
  Phone,
  Route,
  ShieldAlert,
  UserRound,
} from 'lucide-react';
import { INTEREST_STAGES } from './ContactFilters';
import { MarketingShell } from '../components/MarketingShell';
import { suppressionReason } from '../components/suppressionReason';
import {
  CrmPageHead,
  CrmCard,
  CrmChip,
  CrmEmpty,
  CrmFacts,
  CrmItem,
  CrmNotice,
  CrmSection,
  CrmStatusPill,
  CrmButton,
  CrmAvatar,
  CrmInput,
  CrmModal,
} from '@/pages/Company/design';
import { ContactFormModal } from './Partials/ContactFormModal';
import type { MarketingContact, MarketingTag } from './types';

/**
 * A marketing contact.
 *
 * This page replaces the slide-over the contacts list used to open, which
 * summarised the record and offered "open the full page" as its main action —
 * a detour on the way somewhere the reader was already going. It has a URL
 * now, so it can be sent to someone.
 *
 * The page leads with whether this person can be messaged at all, because
 * every other fact about them is moot if they cannot.
 */

interface MergeCandidate {
  id: number;
  name: string;
  phone: string;
  organization: string | null;
}

interface ActivityItem {
  id: string;
  title: string;
  description: string | null;
  user: string | null;
  timestamp: string;
  type: 'creation' | 'campaign' | 'reply' | 'status' | string;
}

interface ContactStats {
  campaigns: number;
  replies: number;
  last_contacted_at: string | null;
}

interface ShowProps {
  contact: MarketingContact;
  activities: ActivityItem[];
  stats: ContactStats;
  /** For the edit modal's tag picker — the organisation's full tag list. */
  tags: MarketingTag[];
  /** This contact's own chat, when they have one. */
  conversationId?: number | null;
}

const formatDate = (iso: string) => {
  const d = new Date(iso);

  return Number.isNaN(d.getTime())
    ? iso
    : d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
};

/** The dot each kind of event wears in the history. */
const EVENT_HUE: Record<string, string> = {
  creation: '#8C9BB5',
  campaign: '#2F6BE4',
  reply: '#2FA96B',
  status: '#EF5B39',
};

const formatDateTime = (iso: string) => {
  const d = new Date(iso);

  return Number.isNaN(d.getTime())
    ? iso
    : d.toLocaleString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });
};

export default function ContactShow({
  contact,
  activities = [],
  stats = { campaigns: 0, replies: 0, last_contacted_at: null },
  tags = [],
  conversationId = null,
}: ShowProps) {
  const reachable = contact.marketing_status === 'active' || contact.marketing_status === 'subscribed';
  const [isEditOpen, setIsEditOpen] = useState(false);
  const [isMergeOpen, setIsMergeOpen] = useState(false);
  const [mergeQuery, setMergeQuery] = useState('');
  const [mergeCandidates, setMergeCandidates] = useState<MergeCandidate[]>([]);

  const searchMergeCandidates = async (query: string) => {
    setMergeQuery(query);
    if (query.trim().length < 2) {
      setMergeCandidates([]);
      return;
    }
    try {
      const res = await fetch(`/company/marketing/contacts/${contact.id}/merge-candidates?q=${encodeURIComponent(query)}`, {
        headers: { Accept: 'application/json' },
      });
      setMergeCandidates(res.ok ? await res.json() : []);
    } catch {
      setMergeCandidates([]);
    }
  };

  /*
   * Always the same six boxes, a dash where a fact is unknown. Dropping the
   * blanks left a ragged grid with a hole in it, and hid the fact that a
   * contact has no organisation or city on file — which is itself useful.
   */
  /* The short extras pair up; a lone last one takes the row so no hole is left. */
  const shortExtras = [
    { icon: UserRound, label: 'Role', value: contact.designation },
    { icon: Building2, label: 'Type', value: contact.contact_type },
    { icon: Route, label: 'Source', value: contact.source },
  ].filter((fact) => fact.value);

  const facts = [
    { icon: Phone, label: 'Phone', value: contact.phone },
    { icon: Building2, label: 'Organisation', value: contact.organization },
    { icon: MapPin, label: 'City', value: contact.city },
    { icon: Clock, label: 'First added', value: formatDate(contact.created_at) },
    {
      icon: ShieldAlert,
      label: 'Consent',
      value: contact.consent_source
        ? `${contact.consent_source} · ${formatDate(contact.consent_recorded_at ?? contact.created_at)}`
        : 'Not recorded',
    },
    { icon: MessageSquare, label: 'Last messaged', value: stats.last_contacted_at ? formatDate(stats.last_contacted_at) : 'Never' },
    /* The rest only appear once known; the six above are always there so the grid keeps its shape. */
    ...shortExtras.map((fact, index) => ({ ...fact, wide: shortExtras.length % 2 === 1 && index === shortExtras.length - 1 })),
    /* Long values get a row each: half a phone's width breaks an email in the middle. */
    ...[
      { icon: Mail, label: 'Email', value: contact.email },
      { icon: Globe, label: 'Website', value: contact.website },
      { icon: MapPin, label: 'Address', value: [contact.address, contact.area, contact.city, contact.state, contact.pincode].filter(Boolean).join(', ') },
    ].filter((fact) => fact.value).map((fact) => ({ ...fact, wide: true })),
  ];

  return (
    <MarketingShell title={contact.name}>
      <CrmPageHead
        eyebrow="Marketing"
        title={contact.name}
        back={{ href: '/company/marketing/contacts', label: 'Contacts' }}
        actions={
          <>
            {/*
              * The one place this record can be edited.
              *
              * The list this page is opened from used to carry its own Edit
              * button on every row — a second way to reach the same form the
              * row's own click already led to. Now the row just opens the
              * contact, and editing lives here, on the record itself.
              */}
            <CrmButton icon={Edit3} onClick={() => setIsEditOpen(true)}>
              Edit
            </CrmButton>
            <CrmButton icon={GitMerge} onClick={() => setIsMergeOpen(true)}>
              Merge duplicate
            </CrmButton>
            {/*
              * Everything the module ever did to this person and everything
              * they did back, in order. Built and complete, but until now
              * unreachable — nothing anywhere linked to it.
              */}
            <CrmButton icon={Route} href={`/company/marketing/analytics/journey/${contact.id}`}>
              Journey
            </CrmButton>
            {contact.crm_lead_id && (
              <CrmButton
                tone="primary"
                icon={ExternalLink}
                href={`/company/crm/leads/${contact.crm_lead_id}`}
              >
                Open the lead
              </CrmButton>
            )}
          </>
        }
      />

      <ContactFormModal open={isEditOpen} onClose={() => setIsEditOpen(false)} contact={contact} tags={tags} />

      <CrmModal
        open={isMergeOpen}
        onClose={() => setIsMergeOpen(false)}
        size="sm"
        title="Merge a duplicate into this contact"
        description="Their conversations, campaign history and deals move here, and the duplicate is removed. If either one is opted out, this contact stays opted out."
        footer={<CrmButton onClick={() => setIsMergeOpen(false)}>Cancel</CrmButton>}
      >
        <CrmInput
          type="search"
          value={mergeQuery}
          onChange={(e) => searchMergeCandidates(e.target.value)}
          placeholder="Search by name or number"
          aria-label="Search for the duplicate"
        />
        <ul className="mt-3 space-y-2">
          {mergeCandidates.map((candidate) => (
            <li key={candidate.id} className="crm-row flex items-center gap-3 rounded-[18px] p-2.5">
              <CrmAvatar name={candidate.name} size="md" />
              <span className="min-w-0 flex-1 text-[13px] text-ovs-crm-text-primary">
                <span className="block truncate font-semibold">{candidate.name}</span>
                <span className="block truncate text-[12px] text-ovs-crm-text-secondary">
                  {[candidate.phone, candidate.organization].filter(Boolean).join(' · ')}
                </span>
              </span>
              <CrmButton
                size="sm"
                tone="primary"
                onClick={() => {
                  if (!window.confirm(`Merge ${candidate.name} into ${contact.name}? This cannot be undone.`)) return;
                  router.post(`/company/marketing/contacts/${contact.id}/merge`, { merge_contact_id: candidate.id }, {
                    onSuccess: () => setIsMergeOpen(false),
                  });
                }}
              >
                Merge
              </CrmButton>
            </li>
          ))}
          {mergeQuery.trim() !== '' && mergeCandidates.length === 0 && (
            <li className="text-[13px] text-ovs-crm-text-muted">No other contact matches.</li>
          )}
        </ul>
      </CrmModal>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <CrmCard step={0} className="lg:col-span-7">
          <div className="crm-row mb-3 flex flex-wrap items-center justify-between gap-3 rounded-[20px] p-3.5">
            <div className="flex min-w-0 items-center gap-3">
              <CrmAvatar name={contact.name} size="lg" />
              <div className="min-w-0">
                <h2 className="truncate text-[17px] font-semibold tracking-[-0.015em] text-ovs-crm-text-primary">
                  {contact.name}
                </h2>
                {contact.organization && contact.organization !== contact.name && (
                  <p className="truncate text-[11.5px] text-ovs-crm-text-muted">{contact.organization}</p>
                )}
              </div>
            </div>
            <div className="flex flex-wrap items-center gap-1.5">
              {contact.interest_status && contact.interest_status !== 'new' && (
                <CrmStatusPill
                  tone={contact.interest_status === 'not_interested' ? 'bad' : contact.interest_status === 'contacted' ? 'neutral' : 'good'}
                  className="!bg-white"
                >
                  {INTEREST_STAGES.find((s) => s.key === contact.interest_status)?.label}
                </CrmStatusPill>
              )}
              <CrmStatusPill tone={reachable ? 'good' : 'bad'} className="!bg-white">
                {reachable
                  ? 'Reachable'
                  : contact.marketing_status === 'opted_out'
                    ? 'Opted out'
                    : 'Suppressed'}
              </CrmStatusPill>
            </div>
          </div>

          {contact.notes && (
            <div className="mb-3 rounded-[16px] border border-ovs-crm-border bg-white/60 px-3.5 py-3 text-[12.5px] leading-[19px] text-ovs-crm-text-secondary">
              <span className="mb-1 block text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">Notes</span>
              {contact.notes}
            </div>
          )}

          {/*
            * Why they cannot be messaged, when that is the case. A status pill
            * on its own tells you the what and leaves the reader to go hunting
            * for the why in another screen.
            */}
          {!reachable && (
            <CrmNotice tone="bad" icon={ShieldAlert} className="mb-3" title="No campaign or automation will reach this contact">
              {contact.suppression_reason
                ? suppressionReason(contact.suppression_reason)
                : contact.marketing_status === 'opted_out'
                  ? 'They asked not to be contacted.'
                  : 'No reason was recorded.'}
            </CrmNotice>
          )}

          {/* Two to a row; on a phone the icon would sit on top of a long label such as "Organisation". */}
          <CrmFacts
            className="!grid-cols-2 max-sm:[&_dt+span]:hidden"
            items={facts.map((fact) => ({
              wide: 'wide' in fact && fact.wide,
              label: fact.label,
              value: fact.value ? <span className="break-words">{fact.value}</span> : <span className="font-normal text-ovs-crm-text-muted">—</span>,
              icon: fact.icon,
            }))}
          />

          {/* Three headline numbers, each in its own colour, so the page opens on what happened rather than on form fields. */}
          <CrmFacts
            className="mt-2.5 !grid-cols-3"
            items={[
              { label: 'Campaigns received', value: stats.campaigns, hue: '#2F6BE4' },
              { label: 'Replied', value: stats.replies, hue: '#2FA96B' },
              {
                label: 'Reply rate',
                value: stats.campaigns > 0 ? Math.round((stats.replies / stats.campaigns) * 100) : '—',
                hint: stats.campaigns > 0 ? 'per cent' : undefined,
                hue: '#E0932E',
              },
            ]}
          />

          {contact.tags.length > 0 && (
            <div className="mt-4">
              <p className="mb-2 text-[11px] font-bold uppercase tracking-[0.08em] text-ovs-crm-text-muted">
                Tags
              </p>
              <div className="flex flex-wrap gap-1.5">
                {contact.tags.map((tag) => (
                  <CrmChip key={tag.id} dot>
                    {tag.name}
                  </CrmChip>
                ))}
              </div>
            </div>
          )}
        </CrmCard>

        <div className="grid grid-cols-1 gap-4 lg:col-span-5">
          {contact.crm_lead_id ? (
            <section className="crm-hero crm-rise rounded-[26px] p-5">
              <span className="inline-block rounded-full bg-black/20 px-3 py-1.5 text-[11.5px] font-semibold backdrop-blur">In the CRM</span>
              <h2 className="mt-4 text-[30px] font-light leading-[1.1] tracking-[-0.04em] [text-shadow:0_1px_10px_rgba(25,12,60,.35)]">Already a lead</h2>
              <p className="mt-2 text-[13px] leading-[19px] [text-shadow:0_1px_8px_rgba(25,12,60,.35)]">
                Marketing has handed this person over — a rep owns them now.
              </p>
            </section>
          ) : (
            <CrmCard step={1} plain className="!p-3">
              <CrmEmpty
                compact
                icon={ExternalLink}
                title="Not yet a lead"
                description="A lead is created automatically when this contact replies with interest, or by hand from their conversation."
                action={
                  <div className="flex flex-wrap items-center justify-center gap-2">
                  <CrmButton
                    tone="primary"
                    icon={MessageSquare}
                    href={conversationId ? `/company/marketing/conversations?conversation_id=${conversationId}` : '/company/marketing/conversations'}
                  >
                    {conversationId ? 'Open their chat' : 'Open conversations'}
                  </CrmButton>
                  {conversationId && (
                    <CrmButton
                      icon={ExternalLink}
                      onClick={() =>
                        router.post(`/company/marketing/conversations/${conversationId}/create-lead`, {
                          company_name: contact.organization || contact.name,
                          contact_name: contact.name,
                          email: contact.email || '',
                        })
                      }
                    >
                      Make a lead now
                    </CrmButton>
                  )}
                  </div>
                }
              />
            </CrmCard>
          )}

          <CrmSection
            step={2}
            title="History"
            icon={Route}
            hue="#2F6BE4"
            description="Campaigns sent, replies and opt-out changes"
            actions={
              <Link
                href={`/company/marketing/analytics/journey/${contact.id}`}
                className="text-[12px] font-semibold text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary"
              >
                Full journey
              </Link>
            }
          >
            {activities.length === 0 ? (
              <CrmEmpty compact icon={MessageSquare} title="Nothing logged yet" description="Campaigns, replies and opt-out changes appear here." />
            ) : (
              <ol className="space-y-2">
                {activities.map((activity) => (
                  <CrmItem
                    key={activity.id}
                    as="li"
                    compact
                    icon={MessageSquare}
                    hue={EVENT_HUE[activity.type] ?? '#8C9BB5'}
                    kicker={[activity.user, formatDateTime(activity.timestamp)].filter(Boolean).join(' · ')}
                    title={activity.title}
                    meta={activity.description || undefined}
                  />
                ))}
              </ol>
            )}
          </CrmSection>
        </div>
      </div>
    </MarketingShell>
  );
}
