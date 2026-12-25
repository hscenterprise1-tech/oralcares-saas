import React, { useState } from 'react';
import { useForm, router } from '@inertiajs/react';
import { MarketingShell } from '../components/MarketingShell';
import { SettingsWorkspaceHead } from '../Settings/SettingsWorkspace';
import {
  CrmPageStat,
  CrmSection,
  CrmStatusPill,
  CrmButton,
  CrmInput,
  CrmSelect,
  CrmTabs,
  CrmPagination,
  CrmStatDeck,
  CrmNotice,
  CrmEmpty,
  CrmItem,
  CrmTile,
  washStyle,
  useCrmConfirm,
  type CrmStatusTone,
} from '@/pages/Company/design';
import { CheckCircle2, FileText, Image as ImageIcon, Plus, RefreshCw, Search, Send, Settings, Trash2 } from 'lucide-react';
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
  campaigns_count: number;
  button_labels: string[];
  whatsapp_account?: WhatsAppAccount;
}

interface PaginatedData<T> {
  data: T[];
  current_page: number;
  total: number;
  from: number | null;
  to: number | null;
  links: Array<{ url: string | null; label: string; active: boolean }>;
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
  statusCounts: Record<string, number>;
  filters: { status: string; q: string };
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

const CATEGORY_HUE: Record<string, string> = {
  MARKETING: '#E0894A',
  UTILITY: '#235496',
  AUTHENTICATION: '#235496',
};

type StatusTab = 'all' | 'approved' | 'pending' | 'rejected' | 'draft';

const humanize = (value: string) => value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

/** Body text with each {{n}} variable picked out, the way it will be filled per recipient. */
function BodyWithVariables({ text }: { text: string }) {
  return (
    <>
      {text.split(/(\{\{\d+\}\})/g).map((part, index) =>
        /^\{\{\d+\}\}$/.test(part) ? (
          <span key={index} className="rounded bg-[#F1F5FA] px-1 font-medium text-[#235496]">
            {part}
          </span>
        ) : (
          <React.Fragment key={index}>{part}</React.Fragment>
        )
      )}
    </>
  );
}

/**
 * The template as a recipient sees it: a WhatsApp bubble on the chat ground, with
 * its header, body, footer and buttons in the places WhatsApp puts them. A plain
 * grey box of text made every template look the same and hid the buttons, which
 * are what the reply automations key off.
 */
function TemplatePreview({ template }: { template: TemplateItem }) {
  return (
    <div className="rounded-[18px] bg-[#EAE3D9] p-3">
      <div className="max-w-[92%] rounded-[12px] rounded-tl-[3px] bg-white p-2.5 shadow-[0_1px_1px_rgba(15,23,42,0.12)]">
        {template.header_type && template.header_type !== 'TEXT' && (
          <div className="mb-2 flex h-20 items-center justify-center gap-1.5 rounded-[8px] bg-[#EEF1F5] text-[11.5px] font-medium text-ovs-crm-text-muted">
            <ImageIcon className="h-4 w-4" aria-hidden="true" />
            {humanize(template.header_type.toLowerCase())} header
          </div>
        )}
        <p className="whitespace-pre-wrap text-[13px] leading-[1.45] text-[#111B21]">
          <BodyWithVariables text={template.body} />
        </p>
        {template.footer && <p className="mt-1.5 text-[11.5px] text-[#667781]">{template.footer}</p>}
        <p className="mt-1 text-right text-[10.5px] text-[#667781]">10:42</p>
      </div>

      {template.button_labels.length > 0 && (
        <div className="mt-1 flex max-w-[92%] flex-col gap-1">
          {template.button_labels.map((label) => (
            <span
              key={label}
              className="rounded-[10px] bg-white py-2 text-center text-[12.5px] font-medium text-[#0B6B76] shadow-[0_1px_1px_rgba(15,23,42,0.12)]"
            >
              {label}
            </span>
          ))}
        </div>
      )}
    </div>
  );
}

export default function TemplatesDirectory({
  templates,
  statusCounts,
  filters,
  accounts,
  selectedAccountId,
  crmRequirements = [],
  categories = ['MARKETING', 'UTILITY'],
  can,
}: IndexProps) {
  const [selectedAccount, setSelectedAccount] = useState<number | null>(selectedAccountId);
  const [search, setSearch] = useState(filters.q || '');
  const [creating, setCreating] = useState(false);
  const { confirm, dialog } = useCrmConfirm();
  const status = (filters.status || 'all') as StatusTab;

  const visit = (next: { status?: StatusTab; q?: string; account?: number | null }) =>
    router.get(
      '/company/marketing/templates',
      {
        account_id: next.account ?? selectedAccount ?? undefined,
        status: (next.status ?? status) === 'all' ? undefined : next.status ?? status,
        q: (next.q !== undefined ? next.q : search) || undefined,
      },
      { preserveState: true, preserveScroll: true, replace: true }
    );

  const createRequirement = (key: string) => {
    if (!selectedAccount) return;
    router.post(route('company.marketing.templates.requirements.store', key), { whatsapp_account_id: selectedAccount }, { preserveScroll: true });
  };

  const removeTemplate = (template: TemplateItem) =>
    confirm({
      title: `Remove ${template.name}?`,
      description:
        template.campaigns_count > 0
          ? `It is used in ${template.campaigns_count} campaign${template.campaigns_count === 1 ? '' : 's'}, and is deleted at Meta too, in every language. Those campaigns and any automation using it will stop working.`
          : 'It is deleted at Meta too, in every language. Automations that use it will stop working.',
      confirmLabel: 'Remove template',
      destructive: true,
      onConfirm: () => router.delete(route('company.marketing.templates.destroy', template.id), { preserveScroll: true }),
    });

  const syncForm = useForm({
    whatsapp_account_id: selectedAccount || '',
  });

  const handleAccountChange = (accId: number) => {
    setSelectedAccount(accId);
    visit({ account: accId });
  };

  const handleSync = () => {
    if (!selectedAccount) return;
    syncForm.setData('whatsapp_account_id', selectedAccount);
    syncForm.post('/company/marketing/templates/sync', { preserveScroll: true });
  };

  const total = Object.values(statusCounts).reduce((sum, n) => sum + Number(n), 0);
  const count = (key: string) => Number(statusCounts[key] ?? 0);
  const approved = count('approved');
  const waiting = count('pending');
  const missingRequirements = crmRequirements.filter((r) => r.status === 'missing');

  return (
    <MarketingShell title="Settings">
      <SettingsWorkspaceHead
        title="Settings"
        active="templates"
        actions={
          <>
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
            {can?.manage && (
              <>
                <CrmButton icon={RefreshCw} onClick={handleSync} loading={syncForm.processing} disabled={!selectedAccount}>
                  Sync from Meta
                </CrmButton>
                <CrmButton tone="primary" icon={Plus} onClick={() => setCreating(true)} disabled={!selectedAccount}>
                  New template
                </CrmButton>
              </>
            )}
          </>
        }
      />

      <CrmStatDeck className="!mt-0 mb-3.5">
        <CrmPageStat
          icon={CheckCircle2}
          value={approved}
          chip={waiting > 0 ? `${waiting} with Meta` : undefined}
          chipHue="#E0B21E"
          caption="Approved and ready to send"
        />
        <CrmPageStat icon={FileText} value={total} caption="Templates in total" />
      </CrmStatDeck>

      {/*
        * A missing CRM template fails quietly — the demo reminder is logged and
        * never sent — so when any are missing it is said here, above the fold,
        * with the way to fix it, instead of only in a section further down.
        */}
      {missingRequirements.length > 0 && can?.manage && (
        <CrmNotice
          tone="warn"
          className="mb-3.5"
          title={`${missingRequirements.length} template${missingRequirements.length === 1 ? '' : 's'} the CRM sends ${missingRequirements.length === 1 ? 'is' : 'are'} not created yet.`}
          actions={
            <CrmButton
              tone="primary"
              onClick={() => document.getElementById('crm-templates')?.scrollIntoView({ behavior: 'smooth', block: 'start' })}
            >
              See which
            </CrmButton>
          }
        >
          Demo reminders, the daily agenda and quotation messages stay unsent until they exist.
        </CrmNotice>
      )}

      <CrmTabs
        className="mb-4"
        value={status}
        onChange={(key) => visit({ status: key })}
        tabs={[
          { key: 'all', label: 'All', count: total },
          { key: 'approved', label: 'Approved', count: approved },
          { key: 'pending', label: 'With Meta', count: waiting },
          { key: 'rejected', label: 'Rejected', count: count('rejected') },
          { key: 'draft', label: 'Draft', count: count('draft') },
        ]}
      />

      <CrmSection
        step={0}
        icon={FileText}
        hue="#1F9D66"
        title="Template library"
        description="A template's status is Meta's answer, not a setting here. Only an approved one can start a conversation; free text works only within 24 hours of someone messaging you."
        actions={
          <div className="relative">
            <Search className="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ovs-crm-text-muted" aria-hidden="true" />
            <CrmInput
              type="search"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                visit({ q: e.target.value });
              }}
              placeholder="Search templates"
              aria-label="Search templates"
              className="w-full pl-9 sm:w-64"
            />
          </div>
        }
      >
        {templates.data.length === 0 ? (
          <CrmEmpty
            icon={FileText}
            hue="#1F9D66"
            title={search || status !== 'all' ? 'No match' : 'No templates yet'}
            description={
              search || status !== 'all'
                ? 'No template matches this filter.'
                : accounts.length === 0
                  ? 'Connect a WhatsApp account first, then sync the templates Meta has approved for it.'
                  : 'Nothing synced yet. Pull in whatever Meta has approved for this number.'
            }
            action={
              !search && status === 'all' ? (
                <CrmButton
                  tone="primary"
                  icon={accounts.length === 0 ? Settings : RefreshCw}
                  href={accounts.length === 0 ? '/company/marketing/whatsapp' : undefined}
                  onClick={accounts.length === 0 ? undefined : handleSync}
                >
                  {accounts.length === 0 ? 'Connect WhatsApp' : 'Sync from Meta'}
                </CrmButton>
              ) : undefined
            }
          />
        ) : (
          <div className="grid grid-cols-1 gap-3.5 md:grid-cols-2 xl:grid-cols-3">
            {templates.data.map((template) => (
              <article
                key={template.id}
                className="flex min-w-0 flex-col gap-3 rounded-[24px] p-4 shadow-ovs-crmCard"
                style={washStyle(CATEGORY_HUE[template.category] ?? '#1F9D66', 12)}
              >
                <div className="flex items-start gap-3">
                  <CrmTile icon={FileText} hue={CATEGORY_HUE[template.category] ?? '#1F9D66'} />
                  <div className="min-w-0 flex-1">
                    <p className="truncate font-mono text-[12.5px] font-semibold text-ovs-crm-text-primary" title={template.name}>{template.name}</p>
                    <p className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11.5px] text-ovs-crm-text-muted">
                      <span
                        className="rounded-full px-2 py-0.5 text-[10.5px] font-semibold"
                        style={{
                          color: CATEGORY_HUE[template.category] ?? '#565F73',
                          backgroundColor: `${CATEGORY_HUE[template.category] ?? '#565F73'}1A`,
                        }}
                      >
                        {humanize(template.category.toLowerCase())}
                      </span>
                      <span>{template.language?.toUpperCase()}</span>
                    </p>
                  </div>
                  <CrmStatusPill tone={TEMPLATE_TONE[template.status] ?? 'neutral'} className="!bg-white">
                    {TEMPLATE_LABEL[template.status] ?? template.status}
                  </CrmStatusPill>
                </div>

                <TemplatePreview template={template} />

                <div className="mt-auto flex items-center justify-between gap-2 text-[11.5px] text-ovs-crm-text-secondary">
                  <span>
                    {template.campaigns_count > 0
                      ? `Used in ${template.campaigns_count} campaign${template.campaigns_count === 1 ? '' : 's'}`
                      : 'Not used yet'}
                    {template.variables && template.variables.length > 0 && ` · ${template.variables.length} variable${template.variables.length === 1 ? '' : 's'}`}
                  </span>
                  {can?.manage && (
                    <button
                      type="button"
                      onClick={() => removeTemplate(template)}
                      aria-label={`Remove ${template.name}`}
                      title="Remove template"
                      className="flex h-8 w-8 items-center justify-center rounded-full text-ovs-crm-text-muted transition-colors hover:bg-white hover:text-ovs-crm-danger-text"
                    >
                      <Trash2 className="h-4 w-4" aria-hidden="true" />
                    </button>
                  )}
                </div>
              </article>
            ))}
          </div>
        )}

        <CrmPagination
          links={templates.links}
          from={templates.from}
          to={templates.to}
          total={templates.total}
          className="mt-4"
        />
      </CrmSection>

      {/*
        * The templates the CRM sends by exact name, with the button that creates
        * each from the recommended wording.
        */}
      {selectedAccount && crmRequirements.length > 0 && (
        <div id="crm-templates" className="mt-4 scroll-mt-24">
          <CrmSection
            step={1}
            title="Needed by the CRM"
            description="Demo reminders, the daily agenda, feedback requests and quotations send these by name."
            icon={Send}
            hue="#235496"
          >
            <ul className="grid grid-cols-1 gap-2.5 lg:grid-cols-2">
              {crmRequirements.map((requirement) => {
                const hue = requirement.status === 'missing' ? '#E8912D' : requirement.status === 'rejected' ? '#E5484D' : requirement.status === 'approved' ? '#1F9D66' : '#2F6BE4';

                return (
                  <CrmItem
                    key={requirement.key}
                    as="li"
                    hue={hue}
                    icon={requirement.status === 'approved' ? CheckCircle2 : FileText}
                    title={requirement.label}
                    meta={
                      <>
                        <code className="break-all">{requirement.key}</code> — {requirement.purpose}
                      </>
                    }
                    badges={
                      <>
                        <CrmStatusPill tone={TEMPLATE_TONE[requirement.status] ?? 'neutral'} className="!bg-white">
                          {TEMPLATE_LABEL[requirement.status] ?? requirement.status}
                        </CrmStatusPill>
                        {requirement.status === 'missing' && can?.manage && (
                          <CrmButton size="sm" tone="primary" className="ml-auto" onClick={() => createRequirement(requirement.key)}>
                            Create
                          </CrmButton>
                        )}
                      </>
                    }
                  />
                );
              })}
            </ul>
          </CrmSection>
        </div>
      )}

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
