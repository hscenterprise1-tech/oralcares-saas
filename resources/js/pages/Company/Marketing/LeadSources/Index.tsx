import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { SettingsTabs } from '../Settings/SettingsTabs';
import {
  CrmPageHead,
  CrmSection,
  CrmButton,
  CrmInput,
  CrmSelect,
  CrmFormField,
  CrmModal,
  CrmTable,
  CrmStatusPill,
  useCrmConfirm,
  type CrmColumn,
} from '@/pages/Company/design';
import { Check, Copy, Link2, Megaphone, Pencil, Plus, RefreshCw, Trash2, Webhook } from 'lucide-react';

interface LeadSource {
  id: number;
  name: string;
  channel: string;
  code: string;
  whatsapp_account_id: number | null;
  prefilled_message: string | null;
  is_active: boolean;
  link: string | null;
  conversations: number;
  leads: number;
  won: number;
}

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
      onClick={(e) => {
        e.stopPropagation();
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

const EMPTY = { name: '', channel: 'instagram', whatsapp_account_id: '', prefilled_message: '' };

export default function LeadSourcesIndex({ sources, accounts, channels, capture }: IndexProps) {
  const [editing, setEditing] = useState<LeadSource | null>(null);
  const [open, setOpen] = useState(false);
  const form = useForm(EMPTY);
  const { confirm, dialog } = useCrmConfirm();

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

  const columns: CrmColumn<LeadSource>[] = [
    {
      key: 'name',
      header: 'Source',
      primary: true,
      cell: (s) => (
        <div className="min-w-0">
          <p className="truncate text-[13px] font-semibold text-ovs-crm-text-primary">{s.name}</p>
          <p className="text-[11.5px] text-ovs-crm-text-muted">{channels[s.channel] ?? s.channel}</p>
        </div>
      ),
    },
    {
      key: 'code',
      header: 'Code',
      width: '96px',
      hideOnMobile: true,
      cell: (s) => <code className="rounded-md bg-ovs-crm-surface-inset px-2 py-1 text-[12px] font-semibold tracking-wider text-ovs-crm-text-primary">#{s.code}</code>,
    },
    {
      key: 'chats',
      header: 'Chats',
      align: 'right',
      width: '80px',
      cell: (s) => <span className="text-[13px] tabular-nums text-ovs-crm-text-primary">{s.conversations}</span>,
    },
    {
      key: 'leads',
      header: 'Leads',
      align: 'right',
      width: '92px',
      cell: (s) => (
        <div className="text-right">
          <p className="text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">{s.leads}</p>
          {s.won > 0 && <p className="text-[11px] font-medium text-ovs-crm-success">{s.won} won</p>}
        </div>
      ),
    },
    {
      key: 'status',
      header: 'Status',
      width: '92px',
      hideOnMobile: true,
      cell: (s) => <CrmStatusPill tone={s.is_active ? 'good' : 'neutral'}>{s.is_active ? 'Tracking' : 'Off'}</CrmStatusPill>,
    },
    {
      key: 'link',
      header: 'Link',
      width: '110px',
      cell: (s) => (s.link ? <CopyButton text={s.link} label="Copy link" /> : <span className="text-[12px] text-ovs-crm-text-muted">No number</span>),
    },
  ];

  return (
    <MarketingShell title="Lead sources">
      <CrmPageHead
        eyebrow="Marketing · Settings"
        title="Lead sources"
        description="Know which poster, bio link or ad each lead came from."
        actions={
          <CrmButton tone="primary" icon={Plus} onClick={startAdd}>
            Add a source
          </CrmButton>
        }
      />

      <SettingsTabs active="leadsources" />

      <CrmSection
        step={0}
        title="Tracked WhatsApp links"
        description="Each source gets a link that opens WhatsApp with a short code already in the message. When someone writes in, the code says where they came from — and the lead keeps it."
        className="mb-4"
      >
        <CrmTable
          variant="ruled"
          columns={columns}
          rows={sources}
          rowKey={(s) => s.id}
          onRowClick={startEdit}
          empty={{
            icon: Link2,
            title: 'No sources yet',
            description: 'Add one for each place you advertise — your Instagram bio, the clinic poster, a Google ad — and put its link there.',
            action: (
              <CrmButton tone="primary" icon={Plus} onClick={startAdd}>
                Add the first source
              </CrmButton>
            ),
          }}
          rowActions={(s) => (
            <div className="flex items-center gap-1">
              <button
                type="button"
                aria-label={`Edit ${s.name}`}
                onClick={(e) => {
                  e.stopPropagation();
                  startEdit(s);
                }}
                className="flex h-9 w-9 items-center justify-center rounded-full text-ovs-crm-text-muted transition-colors hover:bg-white hover:text-ovs-crm-text-primary"
              >
                <Pencil className="h-4 w-4" aria-hidden="true" />
              </button>
              <button
                type="button"
                aria-label={`Remove ${s.name}`}
                onClick={(e) => {
                  e.stopPropagation();
                  remove(s);
                }}
                className="flex h-9 w-9 items-center justify-center rounded-full text-ovs-crm-text-muted transition-colors hover:bg-white hover:text-ovs-crm-danger-text"
              >
                <Trash2 className="h-4 w-4" aria-hidden="true" />
              </button>
            </div>
          )}
        />
      </CrmSection>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <CrmSection
          step={1}
          title="Ads that open WhatsApp"
          description="Nothing to set up."
          className="lg:col-span-4"
        >
          <div className="flex items-start gap-3">
            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#FFF1E5] text-[#E0894A]">
              <Megaphone className="h-5 w-5" aria-hidden="true" />
            </span>
            <p className="text-[13px] leading-relaxed text-ovs-crm-text-secondary">
              When someone taps a Meta <span className="font-semibold text-ovs-crm-text-primary">click-to-WhatsApp</span> ad, Meta tells us which ad it was.
              We keep its headline on the chat, and a lead made from it is marked <span className="font-semibold text-ovs-crm-text-primary">WhatsApp ad</span> with
              the headline in its notes.
            </p>
          </div>
        </CrmSection>

        <CrmSection
          step={2}
          title="Send leads from a form or lead ad"
          description="A web address that takes a lead from anything that can send a request — your website form, a Facebook or Instagram lead ad through Zapier or Make."
          className="lg:col-span-8"
          actions={
            <CrmButton size="sm" icon={RefreshCw} onClick={regenerate}>
              {capture.url ? 'New address' : 'Create address'}
            </CrmButton>
          }
        >
          {capture.url ? (
            <>
              <div className="flex flex-wrap items-center gap-2 rounded-[16px] bg-ovs-crm-surface-inset p-3">
                <Webhook className="h-4 w-4 shrink-0 text-ovs-crm-text-muted" aria-hidden="true" />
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
              <p className="mt-3 text-[11.5px] leading-relaxed text-ovs-crm-text-muted">
                Send a phone number or an email. <code>source</code> can be one of: {capture.sources.join(', ')} — anything else is filed as a website enquiry.
                The person is added to your contacts, and the lead is checked for duplicates and assigned like any other. Keep the address private: anyone who has it can post leads.
              </p>
            </>
          ) : (
            <p className="py-6 text-center text-[13px] text-ovs-crm-text-muted">
              No address yet. Create one and paste it into your form or Zapier step.
            </p>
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
            <CrmButton tone="primary" loading={form.processing} disabled={!form.data.name.trim()} onClick={save}>
              {editing ? 'Save changes' : 'Add source'}
            </CrmButton>
          </>
        }
      >
        <div className="space-y-4">
          <CrmFormField label="Name" hint="For you: “Instagram bio”, “Clinic poster”, “Google ad — braces”." error={form.errors.name}>
            <CrmInput value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} maxLength={80} />
          </CrmFormField>

          <CrmFormField label="Channel" hint="Leads from this source are filed under it." error={form.errors.channel}>
            <CrmSelect value={form.data.channel} onChange={(e) => form.setData('channel', e.target.value)}>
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

          <CrmFormField label="First message" hint="What the visitor sees ready to send. The code is added after it." error={form.errors.prefilled_message}>
            <CrmInput
              value={form.data.prefilled_message}
              onChange={(e) => form.setData('prefilled_message', e.target.value)}
              placeholder="Hi, I would like to know more"
              maxLength={200}
            />
          </CrmFormField>
        </div>
      </CrmModal>
      {dialog}
    </MarketingShell>
  );
}
