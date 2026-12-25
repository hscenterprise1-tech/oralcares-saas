import { LinkTabs } from '@/clinic/ui/Tabs';

/** The addresses of the owner's settings pages (`LinksSettingsPages`). Physio is there only for a clinic that practises physiotherapy. */
export interface SettingsLinks {
  profile: string;
  general: string;
  patient_form: string;
  automation: string;
  consents: string;
  departments: string;
  whatsapp: string;
  fees: string;
  branch_payments: string;
  branch_prices: string;
  physio: string | null;
  /** Only the owner gets it. */
  data: string | null;
  dashboard?: string | null;
}

export type SettingsTab = 'profile' | 'general' | 'patient-form' | 'automation' | 'consents' | 'departments' | 'whatsapp' | 'fees' | 'branch-payments' | 'branch-prices' | 'physio' | 'data' | 'dashboard';

/** The owner's settings pages, as tabs above each one. The hrefs come from the server (admin routes are not in the client route list). */
export function SettingsTabs({ active, links }: { active: SettingsTab; links: SettingsLinks }) {
  const tabs: { key: SettingsTab; label: string; href: string | null }[] = [
    { key: 'general', label: 'General', href: links.general },
    { key: 'profile', label: 'Clinic profile', href: links.profile },
    { key: 'patient-form', label: 'Patient form', href: links.patient_form },
    { key: 'automation', label: 'Automation & messages', href: links.automation },
    { key: 'consents', label: 'Consents', href: links.consents },
    { key: 'departments', label: 'Departments', href: links.departments },
    { key: 'whatsapp', label: 'WhatsApp', href: links.whatsapp },
    { key: 'fees', label: 'Fees', href: links.fees },
    { key: 'branch-payments', label: 'Where patients pay', href: links.branch_payments },
    { key: 'branch-prices', label: 'Branch prices', href: links.branch_prices },
    { key: 'physio', label: 'Physio problems & prices', href: links.physio },
    { key: 'data', label: 'Data & backup', href: links.data },
    { key: 'dashboard', label: 'Default dashboards', href: links.dashboard ?? null },
  ];

  return (
    <LinkTabs
      label="Settings"
      className="mb-5"
      tabs={tabs.filter((tab) => tab.href).map((tab) => ({ key: tab.key, label: tab.label, href: tab.href as string, active: tab.key === active }))}
    />
  );
}
