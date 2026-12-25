import { LinkTabs } from '@/clinic/ui/Tabs';

export interface TeamLinks {
  overview: string;
  staff: string;
  doctors: string;
  logins: string;
  invitations: string;
  access: string;
  activity: string;
}

/** The places the team is looked after, as tabs above each. The hrefs come from the server. */
export function TeamTabs({ active, links }: { active: keyof TeamLinks; links: TeamLinks }) {
  return (
    <LinkTabs
      label="Team"
      className="mb-4"
      tabs={[
        { key: 'overview', label: 'Overview', href: links.overview, active: active === 'overview' },
        { key: 'staff', label: 'Staff', href: links.staff, active: active === 'staff' },
        { key: 'doctors', label: 'Doctors', href: links.doctors, active: active === 'doctors' },
        { key: 'logins', label: 'Sign-in access', href: links.logins, active: active === 'logins' },
        { key: 'invitations', label: 'Invitations', href: links.invitations, active: active === 'invitations' },
        { key: 'access', label: 'Access by branch', href: links.access, active: active === 'access' },
        { key: 'activity', label: 'Security activity', href: links.activity, active: active === 'activity' },
      ]}
    />
  );
}
