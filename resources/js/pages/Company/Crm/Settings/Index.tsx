import React from 'react';
import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { CrmDataState, CrmPageHead, CrmSection, CrmShell } from '@/pages/Company/design';
import { useNavAuthorization } from '@/hooks/useNavAuthorization';
import { CrmSettingsForm, type CrmSettingsPayload } from './CrmSettingsForm';

const RELATED = [
  {
    label: 'Sales Teams',
    description: 'Who is on each team, and how new leads are shared out — in turn or by state.',
    href: '/company/crm/teams',
    permission: 'manage-sales-teams',
  },
  {
    label: 'Sales Targets',
    description: 'Monthly revenue and deal targets for each salesperson.',
    href: '/company/crm/targets',
    permission: 'view-crm',
  },
  {
    label: 'Plans & Packages',
    description: 'What may be sold or trialled, and at what price.',
    href: '/company/admin/packages',
    permission: 'view-plans',
  },
];

export default function CrmSettingsIndex({ settings = null }: { settings?: CrmSettingsPayload | null }) {
  const isAuthorized = useNavAuthorization();
  const links = RELATED.filter((link) => isAuthorized(link.permission));

  return (
    <CrmShell title="CRM Settings">
      <CrmPageHead eyebrow="CRM" title="CRM settings" description="How deals, quotations, trials and the automatic follow-ups behave." />

      {/* Not clipped: the form's Save bar floats at the foot of the screen, which a clipping card would stop. */}
      <CrmSection title="How the CRM works" className="!overflow-visible">
        {settings ? (
          <CrmSettingsForm settings={settings} />
        ) : (
          <CrmDataState kind="empty" compact title="Only a settings manager can change these" description="Ask someone with settings access." />
        )}
      </CrmSection>

      {links.length > 0 && (
        <div className="mt-4">
          <CrmSection title="Set up elsewhere">
            <div className="space-y-2">
              {links.map((link) => (
                <Link
                  key={link.href}
                  href={link.href}
                  className="group flex items-center justify-between gap-3 rounded-[18px] crm-row px-4 py-3 transition-colors hover:bg-ovs-crm-surface-inset"
                >
                  <div className="min-w-0">
                    <p className="text-[13px] font-semibold text-ovs-crm-text-primary">{link.label}</p>
                    <p className="mt-0.5 text-[11.5px] leading-relaxed text-ovs-crm-text-muted">{link.description}</p>
                  </div>
                  <ArrowUpRight className="h-4 w-4 shrink-0 text-ovs-crm-text-secondary" aria-hidden="true" />
                </Link>
              ))}
            </div>
          </CrmSection>
        </div>
      )}
    </CrmShell>
  );
}
