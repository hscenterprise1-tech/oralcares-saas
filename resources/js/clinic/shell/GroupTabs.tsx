import type { NavDestination } from '../types';
import { LinkTabs } from '../ui/Tabs';

const pathOf = (value: string): string => {
  try {
    return new URL(value, 'http://x').pathname.replace(/\/+$/, '');
  } catch {
    return value.split('?')[0].replace(/\/+$/, '');
  }
};

/**
 * Pages that belong together are tabs of one destination: Queue, Visits and Follow-ups sit beside the Patient
 * directory, Leave, Payroll and Roles beside Staff. The server decides which pages the member may open
 * (`ClinicNavigation`); the strip shows on the group's own list pages only, never on a patient's record or a form,
 * and only when there is more than one page to move between.
 */
export function GroupTabs({ navigation, currentUrl }: { navigation: NavDestination[]; currentUrl: string }) {
  const here = pathOf(currentUrl);
  const current = navigation.find((item) => item.group && item.available && item.href !== null && pathOf(item.href) === here);

  if (!current?.group) {
    return null;
  }

  const members = navigation.filter((item) => item.group === current.group && item.available && item.href !== null);

  if (members.length < 2) {
    return null;
  }

  return (
    <LinkTabs
      label={current.group === 'team' ? 'Team' : 'Patients'}
      className="mb-4"
      tabs={members.map((item) => ({ key: item.key, label: item.tab, href: item.href as string, active: item.key === current.key }))}
    />
  );
}