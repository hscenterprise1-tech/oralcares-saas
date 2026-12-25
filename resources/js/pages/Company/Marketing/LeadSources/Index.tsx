import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { SettingsWorkspaceHead } from '../Settings/SettingsWorkspace';
import {
  CrmStatDeck,
  CrmPageStat,
  CrmCard,
  CrmSection,
  CrmEmpty,
  washStyle,
  CrmButton,
  CrmInput,
  CrmTextarea,
  CrmSelect,
  CrmFormField,
  CrmModal,
  useCrmConfirm,
} from '@/pages/Company/design';
import { Check, Copy, Link2, Megaphone, MessageSquare, Plus, RefreshCw, Trophy, UserPlus, Webhook } from 'lucide-react';
import { QrModal } from './QrModal';
import { SourceCard, type LeadSource } from './SourceCard';

interface IndexProps {
  sources: LeadSource[];
  accounts: { id: number; verified_name: string | null; display_phone_number: string }[];
  channels: Record<string, string>;
  capture: { url: string | null; sources: string[] };
}

/** A button that copies text and says so — the only feedback a copy needs. */
function CopyButton({ text, label = 'Copy' }: { text: string; label?: string }) {
  const [done, setDone] = useState(false);

  return (
    <CrmButton
      size="sm"
      icon={done ? Check : Copy}
      onClick={() => {
        void navigator.clipboard?.writeText(text).then(() => {
          setDone(true);
          window.setTimeout(() => setDone(false), 1600);
        });
      }}
    >
      {done ? 'Copied' : label}
    </CrmButton>
  );
}

/** A starting sentence for each channel, to be made more exact: which expo, which brochure. */
const SUGGESTED: Record<string, string> = {
  instagram: 'Hi, I found OralCares on Instagram and would like to know more.',
  facebook: 'Hi, I found OralCares on Facebook and would like to know more.',
  google_ads: 'Hi, I saw your ad on Google and would like to know more.',
  poster: 'Hi, I saw OralCares at the dental expo and would like to know more.',
  website: 'Hi, I was on your website and would like to know more.',
  referral: 'Hi, a colleague told me about OralCares and I would like to know more.',
  other: '',
};

const EMPTY = { name: '', channel: 'instagram', whatsapp_account_id: '', prefilled_message: SUGGESTED.instagram };

export default function LeadSourcesIndex({ sources, accounts, channels, capture }: IndexProps) {
  const [editing, setEditing] = useState<LeadSource | null>(null);
  const [open, setOpen] = useState(false);
  const form = useForm(EMPTY);
  const { confirm, dialog } = useCrmConfirm();
  const [qrFor, setQrFor] = useState<LeadSource | null>(null);

  const startAdd = () => {
    setEditing(null);
    form.setData(EMPTY);
    form.clearErrors();
    setOpen(true);
  };

  const startEdit = (source: LeadSource) => {
    setEditing(source);
    form.setData({
      name: source.name,
      channel: source.channel,
      whatsapp_account_id: source.whatsapp_account_id ? String(source.whatsapp_account_id) : '',
      prefilled_message: source.prefilled_message ?? '',
    });
    form.clearErrors();
    setOpen(true);
  };

  /* The suggestion follows the channel, until somebody writes a message of their own. */
  const chooseChannel = (channel: string) => {
    const untouched = form.data.prefilled_message === '' || Object.values(SUGGESTED).includes(form.data.prefilled_message);

    form.setData((data) => ({
      ...data,
      channel,
      prefilled_message: untouched ? SUGGESTED[channel] ?? '' : data.prefilled_message,
    }));
  };

  const save = () => {
    const options = { preserveScroll: true, onSuccess: () => setOpen(false) };

    if (editing) {
      form.put(`/company/marketing/lead-sources/${editing.id}`, options);
    } else {
      form.post('/company/marketing/lead-sources', options);
    }
  };

  const remove = (source: LeadSource) =>
    confirm({
      title: `Remove "${source.name}"?`,
      description: 'Its link stops tagging new chats. Leads it already brought keep their channel.',
      confirmLabel: 'Remove source',
      destructive: true,
      onConfirm: () => router.delete(`/company/marketing/lead-sources/${source.id}`, { preserveScroll: true }),
    });

  const regenerate = () =>
    confirm({
      title: capture.url ? 'Create a new capture address?' : 'Create the capture address?',
      description: capture.url
        ? 'The current address stops working at once. Update anything that posts to it — forms, Zapier, Make.'
        : 'Anything that can send a web request can then post a lead to it.',
      confirmLabel: capture.url ? 'Replace it' : 'Create it',
      destructive: Boolean(capture.url),
      onConfirm: () => router.post('/company/marketing/lead-sources/capture-token', {}, { preserveScroll: true }),
    });

  const total = (key: 'conversations' | 'leads' | 'won') => sources.reduce((sum, source) => sum + source[key], 0);

  return (
    <MarketingShell title="Settings">
      <SettingsWorkspaceHead
        title="Settings"
        active="leadsources"
        actions={
          <CrmButton tone="primary" icon={Plus} onClick={startAdd}>
            Add a source
          </CrmButton>
        }
      />

      {/* Four zeroes say nothing before the first source exists. */}
      {sources.length > 0 && (
      <CrmStatDeck className="!mt-0 mb-3.5">
        <CrmPageStat icon={Link2} hue="#235496" value={sources.filter((s) => s.is_active).length} caption="Sources tracking" />
        <CrmPageStat icon={MessageSquare} hue="#235496" value={total('conversations')} caption="Chats they brought" />
        <CrmPageStat icon={UserPlus} hue="#E0932E" value={total('leads')} caption="Leads" />
        <CrmPageStat icon={Trophy} hue="#2FA96B" value={total('won')} caption="Won" />
      </CrmStatDeck>
      )}

      {sources.length === 0 ? (
        <CrmCard plain className="mb-4 !p-3">
          <CrmEmpty
            icon={Link2}
            title="No sources yet"
            description="Add one for each place you advertise — your Instagram bio, an expo stall, a doctor brochure — and put its link or QR code there."
            action={
              <CrmButton tone="primary" icon={Plus} onClick={startAdd}>
                Add the first source
              </CrmButton>
            }
          />
        </CrmCard>
      ) : (
        <div className="mb-4 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
          {sources.map((source, index) => (
            <SourceCard
              key={source.id}
              source={source}
              channelLabel={channels[source.channel] ?? source.channel}
              step={index}
              copy={source.link ? <CopyButton text={source.link} label="Copy link" /> : null}
              onQr={() => setQrFor(source)}
              onEdit={() => startEdit(source)}
              onRemove={() => remove(source)}
            />
          ))}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <CrmSection step={1} className="lg:col-span-4" icon={Megaphone} hue="#E0932E" title="Ads that open WhatsApp" description="Nothing to set up.">
          <p className="rounded-[20px] p-4 text-[13px] leading-relaxed text-ovs-crm-text-secondary" style={washStyle('#E0932E', 12)}>
            When someone taps a Meta <span className="font-semibold text-ovs-crm-text-primary">click-to-WhatsApp</span> ad, Meta tells us which ad it was.
            We keep its headline on the chat, and a lead made from it is marked <span className="font-semibold text-ovs-crm-text-primary">WhatsApp ad</span> with
            the headline in its notes.
          </p>
        </CrmSection>

        <CrmSection
          step={2}
          className="lg:col-span-8"
          icon={Webhook}
          hue="#0E8793"
          title="Send leads from a form or lead ad"
          description="A web address that takes a lead from anything that can send a request — your website form, a Facebook or Instagram lead ad through Zapier or Make."
          actions={
            <CrmButton size="sm" icon={RefreshCw} onClick={regenerate}>
              {capture.url ? 'New address' : 'Create address'}
            </CrmButton>
          }
        >
          {capture.url ? (
            <>
              <div className="flex flex-wrap items-center gap-2 rounded-[18px] p-3" style={washStyle('#0E8793', 12)}>
                <code className="min-w-0 flex-1 break-all text-[12px] text-ovs-crm-text-primary">{capture.url}</code>
                <CopyButton text={capture.url} />
              </div>

              <p className="mb-1.5 mt-4 text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">Post JSON like this</p>
              <pre className="overflow-x-auto rounded-[16px] bg-[#0F172A] p-4 text-[11.5px] leading-relaxed text-[#E2E8F0]">
{`POST ${capture.url}
Content-Type: application/json

{
  "name": "Dr. Priya Nair",
  "company": "Smile Studio",
  "phone": "+91 98111 22233",
  "email": "priya@smile.test",
  "city": "Pune",
  "message": "Interested in a demo",
  "source": "facebook"
}`}
              </pre>
              <p className="mb-1.5 mt-4 text-[11px] font-bold uppercase tracking-[0.12em] text-ovs-crm-text-muted">
                Addresses for marketplaces and ads — they post in their own format
              </p>
              <div className="space-y-2">
                {[
                  ['IndiaMART', 'indiamart', 'Paste in IndiaMART Lead Manager → Push API'],
                  ['JustDial', 'justdial', 'Give JustDial as your lead-push URL'],
                  ['Facebook / Instagram lead ads', 'meta', 'Zapier or Make step "Webhooks → POST"'],
                  ['Enquiry emails', 'email', 'A mail-to-webhook step (Zapier, Make, Mailgun routes)'],
                ].map(([label, channel, hint]) => (
                  <div key={channel} className="flex flex-wrap items-center gap-2 rounded-[14px] bg-ovs-crm-ink/[0.04] px-3 py-2">
                    <div className="min-w-0 flex-1">
                      <p className="text-[12.5px] font-semibold text-ovs-crm-text-primary">{label}</p>
                      <code className="block break-all text-[11.5px] text-ovs-crm-text-muted">{`${capture.url}/${channel}`}</code>
                      <p className="text-[11px] text-ovs-crm-text-muted">{hint}</p>
                    </div>
                    <CopyButton text={`${capture.url}/${channel}`} />
                  </div>
                ))}
              </div>
              <p className="mt-3 text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
                Send a phone number or an email. <code>source</code> can be one of: {capture.sources.join(', ')} — anything else is filed as a website enquiry.
                The person is added to your contacts, and the lead is checked for duplicates and assigned like any other. Keep the address private: anyone who has it can post leads.
              </p>
            </>
          ) : (
            <CrmEmpty compact icon={Webhook} hue="#0E8793" title="No address yet" description="Create one and paste it into your form or Zapier step." />
          )}
        </CrmSection>
      </div>

      <CrmModal
        open={open}
        onClose={() => setOpen(false)}
        size="md"
        title={editing ? 'Edit this source' : 'Add a source'}
        description="Where you advertise. Its link is built for you."
        footer={
          <>
            <CrmButton onClick={() => setOpen(false)}>Cancel</CrmButton>
            <CrmButton tone="primary" loading={form.processing} disabled={!form.data.name.trim() || !form.data.prefilled_message.trim()} onClick={save}>
              {editing ? 'Save changes' : 'Add source'}
            </CrmButton>
          </>
        }
      >
        <div className="space-y-4">
          <CrmFormField label="Name" hint="For you: “Dental Expo stall”, “Doctor brochure”, “Google ad — clinic software”." error={form.errors.name}>
            <CrmInput value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} maxLength={80} />
          </CrmFormField>

          <CrmFormField label="Channel" hint="Leads from this source are filed under it." error={form.errors.channel}>
            <CrmSelect value={form.data.channel} onChange={(e) => chooseChannel(e.target.value)}>
              {Object.entries(channels).map(([key, label]) => (
                <option key={key} value={key}>
                  {label}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>

          <CrmFormField label="WhatsApp number" hint="The link opens a chat with this number. Blank uses your first connected one." error={form.errors.whatsapp_account_id}>
            <CrmSelect value={form.data.whatsapp_account_id} onChange={(e) => form.setData('whatsapp_account_id', e.target.value)}>
              <option value="">First connected number</option>
              {accounts.map((account) => (
                <option key={account.id} value={account.id}>
                  {account.verified_name ?? account.display_phone_number} · {account.display_phone_number}
                </option>
              ))}
            </CrmSelect>
          </CrmFormField>

          <CrmFormField
            label="Message they send"
            hint="Ready in their WhatsApp when they tap or scan. Say where they saw you — each source needs its own sentence. If they rewrite it, the chat arrives without a source."
            error={form.errors.prefilled_message}
            required
          >
            <CrmTextarea
              rows={2}
              value={form.data.prefilled_message}
              onChange={(e) => form.setData('prefilled_message', e.target.value)}
              placeholder="Hi, I saw your brochure and would like to know more."
              maxLength={200}
            />
          </CrmFormField>
        </div>
      </CrmModal>
      <QrModal
        source={qrFor?.link ? { ...qrFor, link: qrFor.link, message: qrFor.prefilled_message ?? '' } : null}
        onClose={() => setQrFor(null)}
      />
      {dialog}
    </MarketingShell>
  );
}
