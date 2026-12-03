import React, { useEffect, useRef, useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import {
  Select,
  SelectTrigger,
  SelectContent,
  SelectItem,
  SelectValue,
} from '@/pages/Company/design/CrmSelectPrimitives';
import { MarketingShell } from '../components/MarketingShell';
import {
  CrmPageHead,
  CrmSection,
  CrmEmpty,
  CrmNotice,
  CrmFacts,
  CrmPanel,
  CrmSuggestion,
  CrmTile,
  washStyle,
  CrmButton,
  CrmInput,
  CrmTextarea,
  CrmFormField,
  CrmAvatar,
  CrmStatusPill,
  type CrmStatusTone,
} from '@/pages/Company/design';
import { CrmConfirm } from '@/pages/Company/design/CrmOverlay';
import { cn } from '@/lib/utils';
import {
  Target,
  Smartphone,
  FileText,
  CheckCircle2,
  ChevronRight,
  ChevronLeft,
  AlertTriangle,
  Save,
  Send,
  Wifi,
  WifiOff,
  Clock,
  IndianRupee,
  Megaphone,
  Eye,
} from 'lucide-react';

/**
 * The Campaign builder — four steps, each answering one question: who is
 * this, who gets it, what does it say, is it ready. Nothing here duplicates
 * Segments' own targeting UI (Step 2 only ever asks "which Segment", never
 * "which rules") and nothing here invents a send capability the backend
 * doesn't have — the Content step's fields exist because
 * MarketingWhatsAppTemplate already carries them, not because a campaign
 * builder is expected to have them.
 */

interface SegmentPreviewContact {
  id: number;
  name: string;
  organization: string | null;
  city: string | null;
}

interface SegmentRules {
  state?: string;
  city?: string;
  area?: string;
  organization?: string;
  tags?: string[];
  import_batch?: string;
  imported_from?: string;
  imported_to?: string;
  status?: string;
  interest?: string;
}

interface Segment {
  id: number;
  name: string;
  description: string | null;
  rules: SegmentRules;
  eligible_contacts_count: number;
  preview_contact: SegmentPreviewContact | null;
}

interface WhatsAppSender {
  id: number;
  display_phone_number: string;
  verified_name: string;
  status: string;
  connection_status: string | null;
  last_webhook_at: string | null;
  sent_today: number;
  hourly_dispatch_rate: number | null;
  max_daily_messages: number | null;
}

interface TemplateButton {
  type: string;
  text: string;
}

interface Template {
  id: number;
  whatsapp_account_id: number;
  name: string;
  language: string;
  category: string;
  status: string;
  body: string;
  header_type: string | null;
  header_content: string | null;
  footer: string | null;
  buttons: TemplateButton[] | null;
  variables: string[] | null;
}

interface BuilderProps {
  audiences: Segment[];
  accounts: WhatsAppSender[];
  templates: Template[];
  messageRates?: Record<string, number>;
  quiet_hours_active?: boolean;
}

const VARIABLE_FIELD_OPTIONS = [
  { value: 'name', label: 'Contact name' },
  { value: 'organization', label: 'Organization' },
  { value: 'city', label: 'City' },
  { value: 'phone', label: 'Phone number' },
];

/** The same fallback logic CampaignPreparationService uses server-side — kept in lockstep so this preview is never a guess. */
function resolveVariableValue(field: string, contact: SegmentPreviewContact | null): string | null {
  if (!contact) return null;
  switch (field) {
    case 'name':
      return contact.name;
    case 'organization':
      return contact.organization ?? 'Clinic';
    case 'city':
      return contact.city ?? '';
    case 'phone':
      return null; // the sample doesn't carry a phone number
    default:
      return null;
  }
}

function renderBody(template: Template | undefined, mapping: Record<string, string>, contact: SegmentPreviewContact | null): string {
  if (!template) return '';
  let text = template.body;
  (template.variables ?? []).forEach((v) => {
    const field = mapping[v] || 'name';
    const value = resolveVariableValue(field, contact);
    const token = value && value.length > 0 ? value : `[${VARIABLE_FIELD_OPTIONS.find((o) => o.value === field)?.label ?? field}]`;
    text = text.replace(new RegExp(`\\{\\{${v}\\}\\}`, 'g'), token);
  });
  return text;
}

const relativeTime = (iso: string | null): string => {
  if (!iso) return 'Never';
  const diffMs = Date.now() - new Date(iso).getTime();
  const mins = Math.round(diffMs / 60000);
  if (mins < 1) return 'Just now';
  if (mins < 60) return `${mins}m ago`;
  const hours = Math.round(mins / 60);
  if (hours < 24) return `${hours}h ago`;
  return `${Math.round(hours / 24)}d ago`;
};

/** A WhatsApp-shaped preview of the actual outgoing message — header, body, footer, buttons — never a fake mockup disconnected from the real template. */
function MessagePreview({
  template,
  mapping,
  contact,
}: {
  template: Template | undefined;
  mapping: Record<string, string>;
  contact: SegmentPreviewContact | null;
}) {
  if (!template) {
    return (
      <div className="rounded-[16px] bg-ovs-crm-surface-inset p-6 text-center text-[12.5px] text-ovs-crm-text-muted">
        Select a template to see what recipients will receive.
      </div>
    );
  }

  return (
    <div className="rounded-[18px] bg-[#E5DDD3] p-4">
      <div className="max-w-[280px] rounded-[12px] bg-white p-3 shadow-sm">
        {template.header_type === 'text' && template.header_content && (
          <p className="mb-1.5 text-[12.5px] font-bold text-ovs-crm-text-primary">{template.header_content}</p>
        )}
        {template.header_type && template.header_type !== 'text' && (
          <div className="mb-1.5 flex h-24 items-center justify-center rounded-[8px] bg-ovs-crm-surface-inset text-[11px] text-ovs-crm-text-muted">
            {template.header_type.charAt(0).toUpperCase() + template.header_type.slice(1)} header
          </div>
        )}
        <p className="whitespace-pre-wrap text-[12.5px] leading-relaxed text-ovs-crm-text-primary">
          {renderBody(template, mapping, contact)}
        </p>
        {template.footer && <p className="mt-1.5 text-[11px] text-ovs-crm-text-muted">{template.footer}</p>}
        {contact ? (
          <p className="mt-2 text-[11px] italic text-ovs-crm-text-muted">Sample: {contact.name}</p>
        ) : (
          <p className="mt-2 text-[11px] italic text-ovs-crm-text-muted">No matching contact to sample yet</p>
        )}
      </div>
      {template.buttons && template.buttons.length > 0 && (
        <div className="mt-2 max-w-[280px] space-y-1.5">
          {template.buttons.map((btn, i) => (
            <div
              key={i}
              className="rounded-[10px] bg-white py-2 text-center text-[12px] font-medium text-ovs-crm-accent-blue shadow-sm"
            >
              {btn.text}
            </div>
          ))}
        </div>
      )}
    </div>
  );
}

/*
 * What a sender's health reads as.
 *
 * Only connected numbers are offered here, so every one is "Connected" unless
 * Meta has flagged it. `connection_status` is stored as "active"/"inactive",
 * not "connected"/"disconnected" — the old map expected the second vocabulary,
 * so every number fell through to a green pill that printed the raw word
 * "inactive", and the warning below fired for a perfectly healthy "active" one.
 */
function senderHealth(connectionStatus: string | null): { label: string; tone: CrmStatusTone; flagged: boolean } {
  if (connectionStatus === 'degraded') return { label: 'Degraded', tone: 'warn', flagged: true };
  if (connectionStatus === 'error') return { label: 'Error', tone: 'bad', flagged: true };

  return { label: 'Connected', tone: 'good', flagged: false };
}

/*
 * Three questions, in the order a person asks them: who is it for, what does it
 * say, and when does it go. The name is no longer a step of its own — it was a
 * whole screen for one box — and the sender is chosen for you when there is
 * only one.
 */
const STEPS = [
  { key: 1, label: 'Who gets it' },
  { key: 2, label: 'What it says' },
  { key: 3, label: 'Send it' },
] as const;

const DRAFT_KEY = 'campaign-builder-draft';

interface DraftShape {
  step: number;
  name: string;
  description: string;
  whatsapp_account_id: string;
  audience_id: string;
  template_id: string;
  variable_mapping: Record<string, string>;
}

/**
 * There is no backend draft to persist into while a campaign is still being
 * built — the campaign row itself doesn't exist until the final submit — so
 * this in-progress form state has nowhere else to live. sessionStorage
 * (not localStorage) matches that: it survives a refresh but clears itself
 * with the tab, which is the right lifetime for a form nobody has saved yet.
 * Nothing sensitive is stored — a name, a Segment/sender/template choice.
 */
function loadDraft(segments: Segment[], accounts: WhatsAppSender[], templates: Template[]): DraftShape | null {
  try {
    const raw = sessionStorage.getItem(DRAFT_KEY);
    if (!raw) return null;
    const draft = JSON.parse(raw) as DraftShape;

    // A Segment, sender, or template referenced by a stale draft may no
    // longer exist (or no longer be approved/connected) — never restore a
    // dangling reference the current props can't back up.
    if (draft.audience_id && !segments.some((s) => String(s.id) === draft.audience_id)) draft.audience_id = '';
    if (draft.whatsapp_account_id && !accounts.some((a) => String(a.id) === draft.whatsapp_account_id)) draft.whatsapp_account_id = '';
    if (draft.template_id && !templates.some((t) => String(t.id) === draft.template_id)) draft.template_id = '';

    return draft;
  } catch {
    return null;
  }
}

export default function CampaignBuilder({ audiences: segments, accounts, templates, messageRates = {}, quiet_hours_active }: BuilderProps) {
  const restored = useRef(loadDraft(segments, accounts, templates)).current;

  /* A saved draft keeps its choices but always reopens on the first step — the steps were renumbered. */
  const [currentStep, setCurrentStep] = useState(1);
  const [isConfirmModalOpen, setIsConfirmModalOpen] = useState(false);

  const form = useForm({
    name: restored?.name || `Campaign ${new Date().toLocaleDateString('en-IN', { day: 'numeric', month: 'short' })}`,
    description: restored?.description ?? '',
    /* One connected number is the only choice there is, so it is simply chosen. */
    whatsapp_account_id: restored?.whatsapp_account_id || (accounts.length === 1 ? String(accounts[0].id) : ''),
    audience_id: restored?.audience_id ?? '',
    template_id: restored?.template_id ?? '',
    variable_mapping: restored?.variable_mapping ?? ({} as Record<string, string>),
    action: 'save_draft' as 'save_draft' | 'launch' | 'schedule',
    scheduled_at: '',
  });

  /* Send now is the default; scheduling is a deliberate choice made on the last step. */
  const [sendLater, setSendLater] = useState(false);

  useEffect(() => {
    const draft: DraftShape = {
      step: currentStep,
      name: form.data.name,
      description: form.data.description,
      whatsapp_account_id: form.data.whatsapp_account_id,
      audience_id: form.data.audience_id,
      template_id: form.data.template_id,
      variable_mapping: form.data.variable_mapping,
    };
    sessionStorage.setItem(DRAFT_KEY, JSON.stringify(draft));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [
    currentStep,
    form.data.name,
    form.data.description,
    form.data.whatsapp_account_id,
    form.data.audience_id,
    form.data.template_id,
    form.data.variable_mapping,
  ]);

  const clearDraft = () => sessionStorage.removeItem(DRAFT_KEY);

  const selectedSegment = segments.find((s) => s.id === Number(form.data.audience_id));
  const selectedSender = accounts.find((a) => a.id === Number(form.data.whatsapp_account_id));
  const availableTemplates = templates.filter(
    (t) => t.whatsapp_account_id === Number(form.data.whatsapp_account_id) && t.status === 'approved'
  );
  const selectedTemplate = availableTemplates.find((t) => t.id === Number(form.data.template_id));

  const handleTemplateSelect = (tmpl: Template) => {
    const mapping: Record<string, string> = {};
    // First gap is almost always "Hello {name}"; the next ones are usually the clinic.
    (tmpl.variables ?? []).forEach((v, index) => {
      mapping[v] = index === 0 ? 'name' : 'organization';
    });
    form.setData({ ...form.data, template_id: tmpl.id.toString(), variable_mapping: mapping });
  };

  // One approved message for this number: nothing to choose, so choose it.
  useEffect(() => {
    if (!form.data.template_id && availableTemplates.length === 1) {
      handleTemplateSelect(availableTemplates[0]);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [availableTemplates.length, form.data.whatsapp_account_id]);

  const handleFinalSubmit = (actionType: 'save_draft' | 'launch' | 'schedule') => {
    form.setData('action', actionType);
    form.post('/company/marketing/campaigns', {
      onSuccess: () => {
        clearDraft();
        setIsConfirmModalOpen(false);
      },
    });
  };

  const goTo = (step: number) => setCurrentStep(step);

  const warnings: string[] = [];
  if (selectedSegment && selectedSegment.eligible_contacts_count === 0) {
    warnings.push(`"${selectedSegment.name}" currently matches zero eligible contacts — launching now would reach nobody.`);
  }
  if (selectedSender && senderHealth(selectedSender.connection_status).flagged) {
    warnings.push(`${selectedSender.verified_name} is showing as ${senderHealth(selectedSender.connection_status).label.toLowerCase()} — messages may not send until it recovers.`);
  }
  if (quiet_hours_active) {
    warnings.push('Organization quiet hours are active — messages will queue and go out once quiet hours end.');
  }

  return (
    <MarketingShell title="New campaign">
      <CrmPageHead eyebrow="Marketing" title="New campaign" back={{ href: '/company/marketing/campaigns', label: 'Campaigns' }} />

      {/* Matches the Automations builder's width, so the two read as one pattern. */}
      <div className="mx-auto max-w-5xl space-y-4 pb-16">
        {/* ── Stepper ─────────────────────────────────────────────────── */}
        <div className="rail-scroll -mx-1 max-w-full overflow-x-auto px-1">
          <div className="inline-flex w-full items-center gap-1 rounded-full bg-white p-1 shadow-ovs-crmPanel">
            {STEPS.map((step) => {
              const active = step.key === currentStep;
              const done = step.key < currentStep;
              const reachable = step.key <= currentStep;

              return (
                <button
                  key={step.key}
                  type="button"
                  disabled={!reachable}
                  onClick={() => reachable && goTo(step.key)}
                  className={cn(
                    'flex flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded-full px-3 py-2 text-[12px] font-medium transition-colors',
                    active && 'bg-ovs-crm-ink text-white',
                    !active && done && 'text-ovs-crm-accent-teal hover:bg-ovs-crm-surface-inset',
                    !active && !done && 'text-ovs-crm-text-muted',
                    !reachable && 'cursor-not-allowed opacity-50'
                  )}
                >
                  {done && !active ? <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" /> : <span className="tabular-nums">{step.key}</span>}
                  {step.label}
                </button>
              );
            })}
          </div>
        </div>

        {/* ── Step 1: who gets it ─────────────────────────────────────── */}
        {currentStep === 1 && (
          <div className="space-y-4">
            <CrmSection step={0} title="Name this campaign" description="Only your team sees this — pick something you will recognise later" icon={Megaphone} hue="#8B5CF6">
              <CrmFormField label="Campaign name" required error={form.errors.name}>
                <CrmInput
                  value={form.data.name}
                  onChange={(e) => form.setData('name', e.target.value)}
                  placeholder="e.g. January demo offer — Gujarat dentists"
                />
              </CrmFormField>
            </CrmSection>

            <CrmSection
              step={1}
              title="Who should get it?"
              description="Choose a saved list of contacts. A saved list is called a Segment — you make one from your contacts, for example “all dentists in Gujarat”."
              icon={Target}
              hue="#2F6BE4"
            >

              {segments.length === 0 && (
                <p className="mb-3 text-[12.5px] text-ovs-crm-text-muted">
                  You have no saved list yet.{' '}
                  <Link href="/company/marketing/audiences/create" className="font-semibold text-ovs-crm-text-primary underline underline-offset-2">
                    Make one first
                  </Link>{' '}
                  — it takes a minute — then come back here.
                </p>
              )}

              <Select value={form.data.audience_id} onValueChange={(v) => form.setData('audience_id', v)}>
                <SelectTrigger aria-label="Who should get it" className="h-11 bg-white">
                  <SelectValue placeholder="Choose a list of contacts" />
                </SelectTrigger>
                <SelectContent>
                  {segments.map((seg) => (
                    <SelectItem key={seg.id} value={seg.id.toString()}>
                      {seg.name} — {seg.eligible_contacts_count.toLocaleString('en-IN')} people
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>

              {selectedSegment && (
                <div className="mt-4 rounded-[22px] p-4" style={washStyle('#2F6BE4', 12)}>
                  <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex min-w-0 flex-1 basis-[200px] items-start gap-3">
                      <CrmTile icon={Target} hue="#2F6BE4" />
                      <div className="min-w-0">
                        <p className="break-words text-[14.5px] font-semibold text-ovs-crm-text-primary">{selectedSegment.name}</p>
                        {selectedSegment.description && (
                          <p className="mt-0.5 break-words text-[12.5px] text-ovs-crm-text-secondary">{selectedSegment.description}</p>
                        )}
                      </div>
                    </div>
                    <p className="text-[44px] font-light leading-none tracking-[-0.05em] tabular-nums text-ovs-crm-text-primary">
                      {selectedSegment.eligible_contacts_count.toLocaleString('en-IN')}
                      <span className="ml-2 text-[15px] tracking-[-0.01em] text-ovs-crm-text-muted">will get it</span>
                    </p>
                  </div>

                  {segmentRuleSummary(selectedSegment.rules).length > 0 && (
                    <div className="mt-3 flex flex-wrap gap-1.5">
                      {segmentRuleSummary(selectedSegment.rules).map((chip) => (
                        <span
                          key={chip}
                          className="rounded-full bg-white px-2.5 py-1 text-[11.5px] font-semibold text-ovs-crm-text-primary shadow-ovs-crmCard"
                        >
                          {chip}
                        </span>
                      ))}
                    </div>
                  )}

                  {selectedSegment.preview_contact && (
                    <div className="mt-3 flex items-center gap-2 rounded-[16px] bg-white p-2.5">
                      <CrmAvatar name={selectedSegment.preview_contact.name} size="sm" />
                      <p className="min-w-0 truncate text-[12px] text-ovs-crm-text-secondary">
                        e.g. <span className="font-semibold text-ovs-crm-text-primary">{selectedSegment.preview_contact.name}</span>
                      </p>
                    </div>
                  )}

                  {selectedSegment.eligible_contacts_count === 0 && (
                    <p className="mt-3 flex items-center gap-1.5 text-[11.5px] font-medium text-ovs-semantic-danger">
                      <AlertTriangle className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                      Nobody can be messaged from this list right now — people who opted out are left out.
                    </p>
                  )}
                </div>
              )}
            </CrmSection>

            <CrmSection step={2} title="Which WhatsApp number sends it?" description={accounts.length === 1 ? 'Your only connected number — chosen for you' : 'The number the messages come from'} icon={Smartphone} hue="#1F9D66">
              {accounts.length === 0 ? (
                <CrmEmpty
                  compact
                  icon={Smartphone}
                  hue="#1F9D66"
                  title="No connected WhatsApp number yet"
                  description={
                    <>
                      <Link href="/company/marketing/whatsapp" className="font-semibold text-ovs-crm-text-primary underline underline-offset-2">
                        Connect one in WhatsApp settings
                      </Link>{' '}
                      first.
                    </>
                  }
                />
              ) : (
                <div className="space-y-2">
                  {accounts.map((account) => {
                    const on = form.data.whatsapp_account_id === account.id.toString();
                    const capacityKnown = account.max_daily_messages != null;
                    const capacityPct = capacityKnown
                      ? Math.min(100, Math.round((account.sent_today / (account.max_daily_messages as number)) * 100))
                      : null;

                    return (
                      <button
                        key={account.id}
                        type="button"
                        aria-pressed={on}
                        onClick={() => form.setData('whatsapp_account_id', account.id.toString())}
                        className={cn('crm-lift flex w-full items-center gap-3 rounded-[20px] p-3.5 text-left hover:shadow-ovs-crmCard', on && 'ring-2 ring-ovs-crm-ink')}
                        style={washStyle(senderHealth(account.connection_status).tone === 'bad' ? '#E5484D' : '#1F9D66', on ? 20 : 11)}
                      >
                        <CrmTile
                          icon={senderHealth(account.connection_status).tone === 'bad' ? WifiOff : Wifi}
                          hue={senderHealth(account.connection_status).tone === 'bad' ? '#E5484D' : '#1F9D66'}
                        />

                        <div className="min-w-0 flex-1">
                          <div className="flex items-center gap-2">
                            <p className="truncate text-[13px] font-medium text-ovs-crm-text-primary">{account.verified_name}</p>
                            <CrmStatusPill tone={senderHealth(account.connection_status).tone}>
                              {senderHealth(account.connection_status).label}
                            </CrmStatusPill>
                          </div>
                          <p className="mt-0.5 text-[11.5px] text-ovs-crm-text-muted">
                            {account.display_phone_number} ·{' '}
                            {account.last_webhook_at ? `Last heard from ${relativeTime(account.last_webhook_at)}` : 'No messages received yet'}
                          </p>
                          {capacityKnown && (
                            <div className="mt-2 max-w-[220px]">
                              <div className="mb-1 flex items-center justify-between text-[11px] text-ovs-crm-text-muted">
                                <span>Today</span>
                                <span className="tabular-nums">
                                  {account.sent_today.toLocaleString('en-IN')} / {(account.max_daily_messages as number).toLocaleString('en-IN')}
                                </span>
                              </div>
                              <div className="h-2 overflow-hidden rounded-full bg-white">
                                <div
                                  className="h-full rounded-full bg-gradient-to-r from-[#7BD3AE] to-[#1F9D66]"
                                  style={{ width: `${capacityPct}%` }}
                                />
                              </div>
                            </div>
                          )}
                        </div>
                      </button>
                    );
                  })}
                </div>
              )}
            </CrmSection>

            <div className="flex justify-end">
              <CrmButton
                tone="primary"
                icon={ChevronRight}
                disabled={!form.data.name.trim() || !form.data.audience_id || !form.data.whatsapp_account_id}
                onClick={() => goTo(2)}
              >
                Next: write the message
              </CrmButton>
            </div>
          </div>
        )}

        {/* ── Step 2: what it says ────────────────────────────────────── */}
        {currentStep === 2 && (
          <div className="space-y-4">
            <CrmSection step={0} title="Pick the message" description="WhatsApp only lets a business start a chat with a message it has already approved" icon={FileText} hue="#7C6FE0">
              {availableTemplates.length === 0 ? (
                <CrmEmpty
                  compact
                  icon={FileText}
                  hue="#7C6FE0"
                  title="No approved message for this number yet"
                  description={
                    <>
                      <Link href="/company/marketing/templates" className="font-semibold text-ovs-crm-text-primary underline underline-offset-2">
                        Write one or sync from WhatsApp in Message Templates
                      </Link>{' '}
                      — WhatsApp usually approves it within a day.
                    </>
                  }
                />
              ) : (
                <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                  {availableTemplates.map((tmpl) => {
                    const on = form.data.template_id === tmpl.id.toString();
                    return (
                      <button
                        key={tmpl.id}
                        type="button"
                        aria-pressed={on}
                        onClick={() => handleTemplateSelect(tmpl)}
                        className={cn('crm-lift rounded-[20px] p-3.5 text-left hover:shadow-ovs-crmCard', on && 'ring-2 ring-ovs-crm-ink')}
                        style={washStyle('#7C6FE0', on ? 20 : 11)}
                      >
                        <div className="flex items-center justify-between gap-2">
                          <span className="truncate font-mono text-[12px] font-semibold text-ovs-crm-text-primary">{tmpl.name}</span>
                          <CrmStatusPill tone="good">Approved</CrmStatusPill>
                        </div>
                        <p className="mt-2 line-clamp-3 rounded-[14px] bg-white px-3 py-2 text-[12px] leading-[17px] text-ovs-crm-text-secondary">{tmpl.body}</p>
                      </button>
                    );
                  })}
                </div>
              )}

              {selectedTemplate && selectedTemplate.variables && selectedTemplate.variables.length > 0 && (
                <CrmPanel hue="#7C6FE0" className="mt-4" title="Fill in the blanks" description="The message has gaps that change for each person. Choose what goes in each gap — for example their name.">
                  <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    {selectedTemplate.variables.map((v) => (
                      <CrmFormField key={v} label={`Gap ${v} is filled with`}>
                        <Select
                          value={form.data.variable_mapping[v] || 'name'}
                          onValueChange={(val) => form.setData('variable_mapping', { ...form.data.variable_mapping, [v]: val })}
                        >
                          <SelectTrigger className="h-9 bg-white text-[12.5px]">
                            <SelectValue />
                          </SelectTrigger>
                          <SelectContent>
                            {VARIABLE_FIELD_OPTIONS.map((opt) => (
                              <SelectItem key={opt.value} value={opt.value}>
                                {opt.label}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                      </CrmFormField>
                    ))}
                  </div>
                </CrmPanel>
              )}
            </CrmSection>

            <CrmSection step={1} title="How it will look on their phone" description="This is the real message, with a sample person's details filled in" icon={Eye} hue="#1F9D66">
              <MessagePreview
                template={selectedTemplate}
                mapping={form.data.variable_mapping}
                contact={selectedSegment?.preview_contact ?? null}
              />
            </CrmSection>

            <div className="flex justify-between">
              <CrmButton icon={ChevronLeft} onClick={() => goTo(1)}>
                Back
              </CrmButton>
              <CrmButton tone="primary" icon={ChevronRight} disabled={!form.data.template_id} onClick={() => goTo(3)}>
                Next: choose when
              </CrmButton>
            </div>
          </div>
        )}

        {/* ── Step 3: when, and send ──────────────────────────────────── */}
        {currentStep === 3 && (
          <div className="space-y-4">
            <CrmSection step={0} title="Check before it goes" description="Read this once — messages cannot be taken back after WhatsApp has them" icon={CheckCircle2} hue="#1F9D66">
              <p className="rounded-[18px] bg-ovs-crm-surface-inset px-4 py-3.5 text-[14px] leading-[22px] text-ovs-crm-text-primary">
                Send{' '}
                <strong className="font-semibold">{selectedTemplate ? `“${selectedTemplate.name}”` : 'the message'}</strong> to{' '}
                <strong className="font-semibold">
                  {selectedSegment ? selectedSegment.eligible_contacts_count.toLocaleString('en-IN') : 0} people
                </strong>{' '}
                in <strong className="font-semibold">{selectedSegment?.name ?? 'the list'}</strong>, from{' '}
                <strong className="font-semibold">{selectedSender?.display_phone_number ?? 'your WhatsApp number'}</strong>.
              </p>
              <CrmFacts
                className="mt-3 !grid-cols-1 sm:!grid-cols-2"
                items={[
                  { label: 'Campaign name', value: form.data.name || '—' },
                ]}
              />

              {/*
                * What this will cost before it is sent. Meta bills each delivered
                * template message by category, and an organisation that finds the
                * bill after the fact stops trusting the send button. It is the
                * worst case — everyone eligible receives it — and says it is an
                * estimate; the rate is the one in Marketing Settings.
                */}
              {selectedSegment && selectedTemplate && (() => {
                const rate = messageRates[selectedTemplate.category?.toUpperCase()] ?? messageRates.MARKETING ?? 0;
                const upTo = selectedSegment.eligible_contacts_count * rate;

                return (
                  <CrmNotice
                    className="mt-3"
                    hue="#2F6BE4"
                    icon={IndianRupee}
                    title="Estimated WhatsApp charge"
                    actions={
                      <p className="text-[30px] font-light leading-none tracking-[-0.04em] tabular-nums text-ovs-crm-text-primary">
                        ₹{upTo.toLocaleString('en-IN', { maximumFractionDigits: 2 })}
                      </p>
                    }
                  >
                    Up to {selectedSegment.eligible_contacts_count.toLocaleString('en-IN')} × ₹{rate.toFixed(4)} per delivered{' '}
                    {selectedTemplate.category?.toLowerCase()} message. Billed by Meta, not by us.
                  </CrmNotice>
                );
              })()}

              {warnings.length > 0 && (
                <div className="mt-4 space-y-2">
                  {warnings.map((w) => (
                    <CrmNotice key={w} tone="warn" title={w} className="!p-3.5" />
                  ))}
                </div>
              )}
            </CrmSection>

            <CrmSection step={1} title="When should it go out?" description="Now, or on a day you choose — for example the start of next month" icon={Clock} hue="#E8912D">
              <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2" role="group" aria-label="When to send">
                {[
                  { later: false, label: 'Send now', hint: 'Starts the moment you confirm', icon: Send, hue: '#1F9D66' },
                  { later: true, label: 'Schedule for later', hint: 'Pick a day and a time', icon: Clock, hue: '#E8912D' },
                ].map((option) => (
                  <CrmSuggestion
                    key={option.label}
                    icon={option.icon}
                    hue={option.hue}
                    label={option.label}
                    hint={option.hint}
                    selected={sendLater === option.later}
                    onClick={() => {
                      setSendLater(option.later);
                      if (! option.later) form.setData('scheduled_at', '');
                    }}
                  />
                ))}
              </div>
              {sendLater && (
                <div className="mt-4 max-w-sm">
                  <CrmFormField
                    label="Send at"
                    hint="Pick the date and time (at least 10 minutes from now). People who opt out before then are skipped, and quiet hours still apply."
                    error={form.errors.scheduled_at}
                  >
                    <CrmInput
                      type="datetime-local"
                      min={new Date(Date.now() + 10 * 60 * 1000 - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16)}
                      value={form.data.scheduled_at}
                      onChange={(e) => form.setData('scheduled_at', e.target.value)}
                    />
                  </CrmFormField>
                </div>
              )}
            </CrmSection>

            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between [&>button]:justify-center">
              <CrmButton icon={ChevronLeft} onClick={() => goTo(2)}>
                Back
              </CrmButton>

              <div className="flex items-center gap-2 [&>button]:flex-1 [&>button]:justify-center sm:[&>button]:flex-none">
                <CrmButton icon={Save} disabled={form.processing} onClick={() => handleFinalSubmit('save_draft')}>
                  Save draft
                </CrmButton>
                <CrmButton
                  tone="primary"
                  icon={Send}
                  disabled={form.processing || (sendLater && ! form.data.scheduled_at)}
                  onClick={() => setIsConfirmModalOpen(true)}
                >
                  {sendLater ? 'Schedule it' : 'Send now'}
                </CrmButton>
              </div>
            </div>
          </div>
        )}
      </div>

      {/*
       * Launching sends real messages that cannot be recalled, so the
       * confirmation says exactly that rather than asking "are you sure".
       * The lifecycle from here is Draft → Preparing → Sending, unchanged
       * from Phase 1 — this dialog only ever calls the same store endpoint.
       */}
      <CrmConfirm
        open={isConfirmModalOpen}
        onClose={() => setIsConfirmModalOpen(false)}
        onConfirm={() => handleFinalSubmit(sendLater ? 'schedule' : 'launch')}
        tone="primary"
        title={`${sendLater ? 'Schedule' : 'Send'} this campaign for ${(selectedSegment?.eligible_contacts_count ?? 0).toLocaleString('en-IN')} contact${selectedSegment?.eligible_contacts_count === 1 ? '' : 's'}?`}
        description={
          sendLater
            ? `Messages start going out at ${form.data.scheduled_at.replace('T', ' ')}. Until then you can cancel it from the campaign page. Opted-out and suppressed contacts are skipped automatically.`
            : 'Messages start going out immediately and cannot be recalled once WhatsApp has them. Opted-out and suppressed contacts are skipped automatically.'
        }
        confirmLabel={sendLater ? 'Schedule it' : 'Send it'}
      />
    </MarketingShell>
  );
}

/** A short plain-language read of a Segment's rules — the same vocabulary Segments' own detail page uses, kept minimal here since this is a summary, not the full picture. */
function segmentRuleSummary(rules: SegmentRules): string[] {
  const chips: string[] = [];
  if (rules.state) chips.push(`State: ${rules.state}`);
  if (rules.city) chips.push(`City: ${rules.city}`);
  if (rules.area) chips.push(`Area: ${rules.area}`);
  if (rules.organization) chips.push(`Org: ${rules.organization}`);
  if (rules.status) chips.push(`Status: ${rules.status}`);
  if (rules.interest) chips.push(`Interest: ${rules.interest.replace('_', ' ')}`);
  if (rules.import_batch) chips.push('From an import batch');
  if (rules.imported_from || rules.imported_to) chips.push('Added in a date range');
  for (const tag of rules.tags ?? []) {
    if (tag) chips.push(`Tag: ${tag}`);
  }
  return chips;
}
