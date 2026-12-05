import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { AdministrationShell, CrmPageHead, CrmSection, CrmDataState, CrmTabs } from '@/pages/Company/design';
import { useNavAuthorization } from '@/hooks/useNavAuthorization';
import { SETTINGS_SECTIONS, type SettingsLink, type SettingsTabKey } from './settingsSections';
import { CompanyProfileForm, type CompanyProfile } from './CompanyProfileForm';

interface SettingsIndexProps {
  tab?: string;
  canEditCompany?: boolean;
  company?: CompanyProfile | null;
  timezones?: { value: string; label: string }[];
}

const TAB_IDS = SETTINGS_SECTIONS.map((section) => section.id);

function isSettingsTab(value: string | undefined): value is SettingsTabKey {
  return !!value && (TAB_IDS as string[]).includes(value);
}

/** One row: a real destination to follow, or — with no `href` — not built yet. */
function SettingsLinkRow({ link }: { link: SettingsLink }) {
  if (!link.href) {
    return (
      <div className="flex items-center justify-between gap-3 rounded-[18px] bg-ovs-crm-surface-inset px-4 py-3">
        <div className="min-w-0">
          <p className="text-[13px] font-medium text-ovs-crm-text-primary">{link.label}</p>
          <p className="mt-0.5 text-[11.5px] leading-relaxed text-ovs-crm-text-muted">{link.description}</p>
        </div>
        <span className="shrink-0 rounded-full bg-white px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide text-ovs-crm-text-muted">
          Not available
        </span>
      </div>
    );
  }

  return (
    <Link
      href={link.href}
      className="group flex items-center justify-between gap-3 rounded-[18px] crm-row px-4 py-3 transition-colors hover:bg-ovs-crm-surface-inset"
    >
      <div className="min-w-0">
        <p className="text-[13px] font-semibold text-ovs-crm-text-primary">{link.label}</p>
        <p className="mt-0.5 text-[11.5px] leading-relaxed text-ovs-crm-text-muted">{link.description}</p>
      </div>
      <ArrowUpRight
        className="h-4 w-4 shrink-0 text-ovs-crm-text-secondary transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5"
        aria-hidden="true"
      />
    </Link>
  );
}

export default function AdministrationSettingsIndex({ tab, canEditCompany = false, company = null, timezones = [] }: SettingsIndexProps) {
  const [activeTab, setActiveTab] = useState<SettingsTabKey>(isSettingsTab(tab) ? tab : 'general');
  const isAuthorized = useNavAuthorization();

  const section = SETTINGS_SECTIONS.find((candidate) => candidate.id === activeTab) ?? SETTINGS_SECTIONS[0];
  const visibleLinks = section.links.filter((link) => isAuthorized(link.permission));
  const hiddenByPermission = section.links.length > 0 && visibleLinks.length === 0;

  return (
    <AdministrationShell title="Settings">
      <CrmPageHead
        eyebrow="Admin"
        title="Settings"
        description="Company-wide settings. CRM and Marketing keep their own settings inside their module."
      />

      <div className="mb-4">
        <CrmTabs
          value={activeTab}
          onChange={setActiveTab}
          tabs={SETTINGS_SECTIONS.map((candidate) => ({ key: candidate.id, label: candidate.label }))}
        />
      </div>

      {/* Not clipped: the company form's Save bar floats at the foot of the screen, which a clipping card would stop. */}
      <CrmSection title={section.label} description={section.description} className="!overflow-visible">
        {section.id === 'general' && canEditCompany && company ? (
          <CompanyProfileForm company={company} timezones={timezones} />
        ) : visibleLinks.length > 0 ? (
          <div className="space-y-2">
            {visibleLinks.map((link) => (
              <SettingsLinkRow key={link.id} link={link} />
            ))}
          </div>
        ) : hiddenByPermission ? (
          <CrmDataState
            kind="empty"
            compact
            title="Nothing here for your role"
            description="You don't hold the permission any of this section's settings require."
          />
        ) : (
          <CrmDataState
            kind="empty"
            compact
            title={section.id === 'general' ? 'Company profile is managed by an administrator' : 'Not yet configurable'}
            description={section.id === 'general' ? 'Ask someone with settings access to change the company name, GSTIN or bank details.' : 'No settings exist for this area yet.'}
          />
        )}
      </CrmSection>
    </AdministrationShell>
  );
}
