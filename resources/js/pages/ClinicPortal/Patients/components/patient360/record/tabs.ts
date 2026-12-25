import { Activity, BellRing, CalendarDays, FileText, FolderHeart, HeartPulse, LayoutDashboard, Pill, Smile, UsersRound, Wallet, type LucideIcon } from 'lucide-react';
import type { Patient360Props } from '../types';

/*
 * The record's tabs, each drawn from the sections the server opened to this
 * member (`Patient360SectionPolicy`). A tab with none of its sections is not
 * shown; nothing is decided here.
 */

export type TabKey = 'overview' | 'clinical' | 'chart' | 'treatment' | 'prescriptions' | 'appointments' | 'billing' | 'documents' | 'family' | 'followups' | 'activity';

export type Tab = { key: TabKey; label: string; icon: LucideIcon; sections: string[] };

const TABS: Tab[] = [
  { key: 'overview', label: 'Overview', icon: LayoutDashboard, sections: ['overview'] },
  { key: 'clinical', label: 'Clinical Records', icon: HeartPulse, sections: ['clinical', 'physio'] },
  { key: 'chart', label: 'Dental Chart', icon: Smile, sections: ['dental'] },
  { key: 'treatment', label: 'Treatment', icon: FolderHeart, sections: ['treatment', 'cases'] },
  { key: 'prescriptions', label: 'Prescriptions', icon: Pill, sections: ['prescriptions'] },
  { key: 'appointments', label: 'Appointments', icon: CalendarDays, sections: ['appointments', 'visits'] },
  { key: 'billing', label: 'Billing', icon: Wallet, sections: ['billing'] },
  { key: 'documents', label: 'Documents', icon: FileText, sections: ['documents', 'investigations', 'consents'] },
  { key: 'family', label: 'Family', icon: UsersRound, sections: ['overview'] },
  { key: 'followups', label: 'Follow-ups', icon: BellRing, sections: ['follow-ups'] },
  { key: 'activity', label: 'Activity', icon: Activity, sections: ['timeline', 'communication', 'requests', 'audit'] },
];

/** Links made for earlier layouts still open where that content now is. */
const MOVED: Record<string, TabKey> = {
  records: 'clinical',
  medical: 'clinical',
  'dental-history': 'chart',
  plans: 'treatment',
  cases: 'treatment',
  lab: 'treatment',
  visits: 'appointments',
  'follow-ups': 'followups',
  files: 'documents',
  papers: 'documents',
  docs: 'documents',
  xrays: 'documents',
  timeline: 'activity',
};

export function tabsFor(props: Patient360Props): Tab[] {
  const open = new Set(props.sections.filter((section) => section.built).map((section) => section.key));

  return TABS.filter((tab) => (tab.key === 'family' ? props.overview === undefined || props.overview.family.members.length > 0 || props.overview.family.add_url !== null : tab.sections.some((key) => open.has(key))))
    .map((tab) => ({ ...tab, sections: tab.sections.filter((key) => open.has(key)) }));
}

export type Place = { tab: TabKey; part: string | null; case: number | null };

export function initialPlace(tabs: Tab[]): Place {
  const query = new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search);
  const asked = query.get('tab') ?? query.get('zone') ?? '';
  const section = query.get('section');
  const found =
    tabs.find((tab) => tab.key === asked) ?? tabs.find((tab) => tab.key === MOVED[asked]) ?? (section ? tabs.find((tab) => tab.sections.includes(section)) : undefined);

  return { tab: found?.key ?? 'overview', part: query.get('view') ?? (asked === 'lab' ? 'lab' : null), case: Number(query.get('case')) || null };
}

export function writePlace(place: Place): void {
  const url = new URL(window.location.href);
  ['zone', 'section', 'view', 'case'].forEach((name) => url.searchParams.delete(name));
  url.searchParams.set('tab', place.tab);
  if (place.part) {
    url.searchParams.set('view', place.part);
  }
  if (place.case) {
    url.searchParams.set('case', String(place.case));
  }
  window.history.replaceState(window.history.state, '', url);
}
