import { Link, router } from '@inertiajs/react';
import { ChevronRight, FlaskConical } from 'lucide-react';
import { Chip, EmptyBlock, FOCUS, Hero, SectionCard } from '@/clinic/patients/kit';
import { Segments } from '@/clinic/patients/records';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Select } from '@/clinic/ui/controls';
import { humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { shortDate } from '../Patients/components/format';

/*
 * The investigations worklist (`InvestigationController@index`), for this
 * branch: awaiting a sample or result, awaiting review, and done in the last
 * two weeks. Each row opens its order.
 */

type Props = {
  branch: { id: number; name: string } | null;
  tab: string;
  category: string | null;
  counts: Record<string, number>;
  categories: Record<string, string>;
  items: {
    id: number;
    name: string;
    category: string;
    status: string;
    body_site: string | null;
    is_abnormal: boolean;
    ordered_at: string | null;
    order: { number: string | null; priority: string; doctor: string | null; url: string };
    patient: { name: string; uhid: string | null } | null;
  }[];
  links: { index: string };
};

const TABS: [string, string][] = [
  ['pending', 'Awaiting sample or result'],
  ['review', 'Awaiting review'],
  ['done', 'Done (14 days)'],
];

export default function OrdersIndex({ branch, tab, category, counts, categories, items, links }: Props) {
  const go = (next: Record<string, string | null>) => router.get(links.index, { tab, category, ...next }, { preserveState: true, preserveScroll: true });

  return (
    <ClinicPortalShell title="Investigations">
      <div className="space-y-4 pb-10">
        <Hero eyebrow={branch?.name} title="Investigations" description="Tests ordered in consultations, from sample to result to review." />
        <div className="flex flex-wrap items-center justify-between gap-3">
          <Segments label="Worklist" value={tab} onChange={(key) => go({ tab: key })} options={TABS.map(([key, label]) => ({ key, label, count: counts[key] }))} />
          <div className="w-full sm:w-56">
            <Select aria-label="Type" value={category ?? ''} onChange={(event) => go({ category: event.target.value || null })} options={[{ value: '', label: 'All types' }, ...Object.entries(categories).map(([value, label]) => ({ value, label }))]} />
          </div>
        </div>
        <SectionCard title={TABS.find(([key]) => key === tab)?.[1] ?? 'Investigations'} icon={FlaskConical} tone="violet" count={items.length || null} flush>
          {items.length === 0 ? (
            <EmptyBlock icon={FlaskConical} tone="violet" title="Nothing here">
              Investigations ordered in consultations move from sample to result to review.
            </EmptyBlock>
          ) : (
            <ul className="divide-y divide-[#EEF4F3] border-t border-[#EEF4F3]">
              {items.map((item) => (
                <li key={item.id}>
                  <Link href={item.order.url} className={cn('flex flex-wrap items-center justify-between gap-2 px-4 py-3.5 hover:bg-[#FAFDFC] sm:px-5', FOCUS)}>
                    <span className="min-w-0 flex-1">
                      <span className="flex flex-wrap items-center gap-2 text-[14.5px] font-bold [overflow-wrap:anywhere]">
                        {item.name}
                        {item.is_abnormal && <Chip tone="rose">Abnormal</Chip>}
                      </span>
                      <span className="block text-[12.5px] text-[#6E6E73]">
                        {[item.patient ? `${item.patient.name}${item.patient.uhid ? ` (${item.patient.uhid})` : ''}` : null, categories[item.category] ?? item.category, item.body_site, item.order.number, item.order.doctor, shortDate(item.ordered_at)]
                          .filter(Boolean)
                          .join(' · ')}
                      </span>
                    </span>
                    <span className="flex items-center gap-1.5">
                      {item.order.priority !== 'routine' && <Chip tone="amber">{humanize(item.order.priority)}</Chip>}
                      <Chip>{humanize(item.status)}</Chip>
                      <ChevronRight className="h-4 w-4 text-[#94A3B8]" aria-hidden="true" />
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </SectionCard>
      </div>
    </ClinicPortalShell>
  );
}
