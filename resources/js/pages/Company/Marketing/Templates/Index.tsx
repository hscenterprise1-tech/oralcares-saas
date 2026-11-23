import React, { useState } from 'react';
import { Head, useForm, router, Link } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { SettingsWorkspaceHead } from '../Settings/SettingsWorkspace';
import {
  CrmPageStat,
  CrmCard,
  CrmSection,
  CrmStatusPill,
  CrmButton,
  CrmSelect,
  useCrmConfirm,
  type CrmStatusTone,
} from '@/pages/Company/design';
import {
  CheckCircle2,
  FileText,
  Info,
  Plus,
  RefreshCw,
  Settings,
} from 'lucide-react';
import { EMPTY_TEMPLATE, TemplateFormModal } from './TemplateFormModal';

interface WhatsAppAccount {
  id: number;
  display_phone_number: string;
  verified_name: string;
}

interface TemplateItem {
  id: number;
  name: string;
  language: string;
  category: string;
  status: 'draft' | 'pending' | 'approved' | 'rejected' | 'paused';
  body: string;
  header_type: string | null;
  footer: string | null;
  variables: string[] | null;
  updated_at: string;
  whatsapp_account?: WhatsAppAccount;
}

interface PaginatedData<T> {
  data: T[];
  current_page: number;
  total: number;
}

interface CrmRequirement {
  key: string;
  label: string;
  purpose: string;
  /** `missing` is ours; every other value is what Meta says. */
  status: string;
}

interface IndexProps {
  templates: PaginatedData<TemplateItem>;
  accounts: WhatsAppAccount[];
  selectedAccountId: number | null;
  crmRequirements?: CrmRequirement[];
  categories?: string[];
  can?: { manage: boolean };
}

/** What Meta says about a template → the pill tone that means the same. */
const TEMPLATE_TONE: Record<string, CrmStatusTone> = {
  draft: 'neutral',
  pending: 'warn',
  approved: 'good',
  rejected: 'bad',
  paused: 'warn',
  missing: 'bad',
};

const TEMPLATE_LABEL: Record<string, string> = {
  draft: 'Draft',
  pending: 'With Meta',
  approved: 'Approved',
  rejected: 'Rejected by Meta',
  paused: 'Paused by Meta',
  missing: 'Not created',
};

const humanize = (value: string) => value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

export default function TemplatesDirectory({ templates, accounts, selectedAccountId, crmRequirements = [], categories = ['MARKETING', 'UTILITY'], can }: IndexProps) {
  const [selectedAccount, setSelectedAccount] = useState<number | null>(selectedAccountId);
  const [creating, setCreating] = useState(false);
  const { confirm, dialog } = useCrmConfirm();

  const createRequirement = (key: string) => {
    if (!selectedAccount) return;
    router.post(route('company.marketing.templates.requirements.store', key), { whatsapp_account_id: selectedAccount }, { preserveScroll: true });
  };

  const removeTemplate = (template: TemplateItem) =>
    confirm({
      title: `Remove ${template.name}?`,
      description: 'It is deleted at Meta too, in every language. Campaigns and automations that use it will stop working.',
      confirmLabel: 'Remove template',
      destructive: true,
      onConfirm: () => router.delete(route('company.marketing.templates.destroy', template.id), { preserveScroll: true }),
    });

  const syncForm = useForm({
    whatsapp_account_id: selectedAccount || '',
  });

  const handleAccountChange = (accId: number) => {
    setSelectedAccount(accId);
    router.get('/company/marketing/templates', { account_id: accId }, { preserveState: true });
  };

  const handleSync = () => {
    if (!selectedAccount) return;
    syncForm.setData('whatsapp_account_id', selectedAccount);
    syncForm.post('/company/marketing/templates/sync', { preserveScroll: true });
  };

  /*
   * Templates are not authored here — Meta owns them, and only an approved one
   * can start a conversation. So the page's job is to show which of them are
   * actually usable, and to say plainly that approval is not ours to grant.
   */
  const approved = templates.data.filter((t) => t.status === 'approved').length;
  const waiting = templates.data.filter((t) => t.status === 'pending').length;

  return (
    <MarketingShell title="Settings">
      <SettingsWorkspaceHead
        title="Message Templates"
        active="templates"
        actions={
          <>
            {/* The way back to the rest of Settings, as on every other sub-page. */}
            <CrmButton href="/company/marketing/settings">Marketing settings</CrmButton>
            <CrmSelect
              aria-label="WhatsApp account"
              value={selectedAccount ? String(selectedAccount) : ''}
              onChange={(e) => handleAccountChange(Number(e.target.value))}
              className="w-auto"
            >
              {accounts.length === 0 && <option value="">No account connected</option>}
              {accounts.map((account) => (
                <option key={account.id} value={String(account.id)}>
                  {account.verified_name ?? account.display_phone_number}
                </option>
              ))}
            </CrmSelect>
            <CrmButton
              icon={RefreshCw}
              onClick={handleSync}
              loading={syncForm.processing}
              disabled={!selectedAccount}
            >
              Sync from Meta
            </CrmButton>
            {can?.manage && (
              <CrmButton tone="primary" icon={Plus} onClick={() => setCreating(true)} disabled={!selectedAccount}>
                New template
              </CrmButton>
            )}
          </>
        }
      />

      {/*
        * The two figures that used to sit in the title block.
        *
        * They belong to this section rather than to the workspace, so they
        * live in its body — putting them in the head made this one section's
        * header taller than the other five and pushed the tab strip down.
        */}
      <div className="mb-4 flex flex-wrap items-center gap-x-8 gap-y-3">
        <CrmPageStat
          icon={CheckCircle2}
          value={approved}
          chip={waiting > 0 ? `${waiting} with Meta` : undefined}
          chipHue="#E0B21E"
          caption="Approved and ready to send"
        />
        <CrmPageStat icon={FileText} value={templates.total} caption="Templates in total" />
      </div>

      {/*
        * Worth saying once, at the top: a template's status is Meta's answer,
        * not a setting in this app. People otherwise hunt for the button that
        * approves it.
        */}
      <CrmCard step={0} className="mb-4" tone="sunken">
        <div className="flex flex-wrap items-start gap-3">
          <Info className="mt-0.5 h-4 w-4 shrink-0 text-ovs-crm-text-muted" aria-hidden="true" />
          <p className="min-w-0 flex-1 text-[13px] leading-relaxed text-ovs-crm-text-secondary">
            Write a template here and it goes to Meta for review; its status below is Meta&rsquo;s
            answer, not a setting in this app. Only an approved template can open a conversation;
            free text is allowed only within 24 hours of someone messaging you first.
          </p>
        </div>
      </CrmCard>

      {/*
        * The templates the CRM sends by exact name. A missing one fails quietly —
        * the demo reminder is logged and never sent — so it is shown here, with
        * the button that creates it from the recommended wording.
        */}
      {selectedAccount && crmRequirements.length > 0 && (
        <CrmSection
          step={1}
          title="Needed by the CRM"
          description="Demo reminders, the daily agenda, feedback requests and quotations send these by name."
          className="mb-4"
        >
          <ul className="divide-y divide-ovs-crm-border">
            {crmRequirements.map((requirement) => (
              <li key={requirement.key} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                <div className="min-w-[200px] flex-1">
                  <p className="text-[13px] font-medium text-ovs-crm-text-primary">{requirement.label}</p>
                  <p className="text-[11.5px] text-ovs-crm-text-muted">
                    <code>{requirement.key}</code> — {requirement.purpose}
                  </p>
                </div>
                <CrmStatusPill tone={TEMPLATE_TONE[requirement.status] ?? 'neutral'}>
                  {TEMPLATE_LABEL[requirement.status] ?? requirement.status}
                </CrmStatusPill>
                {requirement.status === 'missing' && can?.manage && (
                  <CrmButton size="sm" tone="secondary" onClick={() => createRequirement(requirement.key)}>
                    Create
                  </CrmButton>
                )}
              </li>
            ))}
          </ul>
        </CrmSection>
      )}

      <CrmSection
        step={2}
        title="All templates"
        description={`${templates.total} template${templates.total === 1 ? '' : 's'}`}
      >
        {templates.data.length === 0 ? (
          <div className="py-16 text-center">
            <p className="text-[13px] text-ovs-crm-text-muted">
              {accounts.length === 0
                ? 'Connect a WhatsApp account first, then sync the templates Meta has approved for it.'
                : 'Nothing synced yet. Pull in whatever Meta has approved for this number.'}
            </p>
            <CrmButton
              tone="primary"
              icon={accounts.length === 0 ? Settings : RefreshCw}
              className="mt-4"
              href={accounts.length === 0 ? '/company/marketing/whatsapp' : undefined}
              onClick={accounts.length === 0 ? undefined : handleSync}
            >
              {accounts.length === 0 ? 'Connect WhatsApp' : 'Sync from Meta'}
            </CrmButton>
          </div>
        ) : (
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            {templates.data.map((template) => (
              <div key={template.id} className="flex flex-col gap-3 rounded-[24px] bg-ovs-crm-surface-inset p-4">
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0">
                    <p className="truncate text-[13px] font-medium text-ovs-crm-text-primary">
                      {template.name}
                    </p>
                    <p className="truncate text-[11.5px] text-ovs-crm-text-muted">
                      {[template.language?.toUpperCase(), humanize(template.category)]
                        .filter(Boolean)
                        .join(' · ')}
                    </p>
                  </div>
                  <CrmStatusPill tone={TEMPLATE_TONE[template.status] ?? 'neutral'}>
                    {TEMPLATE_LABEL[template.status] ?? template.status}
                  </CrmStatusPill>
                </div>

                {can?.manage && (
                  <div className="-mt-1 flex justify-end">
                    <button
                      type="button"
                      onClick={() => removeTemplate(template)}
                      className="text-[11.5px] text-ovs-crm-text-muted hover:text-ovs-crm-danger"
                    >
                      Remove
                    </button>
                  </div>
                )}

                <p className="line-clamp-4 whitespace-pre-wrap rounded-[14px] bg-white p-3 text-[13px] leading-relaxed text-ovs-crm-text-secondary">
                  {template.body}
                </p>

                {template.variables && template.variables.length > 0 && (
                  <p className="text-[11.5px] text-ovs-crm-text-muted">
                    Fills in {template.variables.length} value
                    {template.variables.length === 1 ? '' : 's'} per recipient — that is what lets a
                    message greet someone by name.
                  </p>
                )}
              </div>
            ))}
          </div>
        )}
      </CrmSection>

      <TemplateFormModal
        open={creating}
        accountId={selectedAccount}
        categories={categories}
        draft={EMPTY_TEMPLATE}
        onClose={() => setCreating(false)}
      />
      {dialog}
    </MarketingShell>
  );
}
