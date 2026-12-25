import { FilterSelect } from '@/pages/ClinicPortal/Patients/components/patient360/v2/ui';
import { useDentalLook } from '@/clinic/ui/dental';
import { router } from '@inertiajs/react';
import { History, IndianRupee, KeyRound, LayoutGrid, Settings2, UserRound, Users, type LucideIcon } from 'lucide-react';
import { clean, Pager, when, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { CARD_COLOURS, ChoiceCard } from '@/clinic/ui/colourful';
import { DatePicker } from '@/clinic/ui/DatePicker';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { cn } from '@/lib/utils';

interface Entry {
  id: number;
  what: string;
  area: string | null;
  who: string;
  branch: string | null;
  record: string | null;
  reason: string | null;
  at: string;
}

/** `ActivityLogController::index`: the server is the contract. */
interface Props {
  entries: PagedList<Entry>;
  areas: { key: string; label: string }[];
  people: { id: number; name: string }[];
  /** Only while the Sign-ins card is chosen. */
  signins: { id: number; name: string; last_at: string | null; device: string | null; times: number }[] | null;
  filters: { area: string | null; person: number | null; date: string | null };
}


const LOOK: Record<string, { icon: LucideIcon; note: string; tone: string; wash: string }> = {
  money: { icon: IndianRupee, note: 'Bills, payments, expenses', tone: 'bg-[#D1FAE5] text-[#065F46]', wash: 'from-[#ECFDF5]' },
  patients: { icon: UserRound, note: 'Records and treatment', tone: 'bg-[#E0EEFF] text-[#1D4ED8]', wash: 'from-[#EFF6FF]' },
  team: { icon: Users, note: 'Staff and what they may do', tone: 'bg-[#EDE9FE] text-[#5B21B6]', wash: 'from-[#F5F3FF]' },
  signins: { icon: KeyRound, note: 'Who signed in', tone: 'bg-[#FEF3C7] text-[#92400E]', wash: 'from-[#FFFBEB]' },
  setup: { icon: Settings2, note: 'Settings, prices, stock', tone: 'bg-[#E6F6F5] text-[#0F766E]', wash: 'from-[#F0FDFA]' },
};

export default function ActivityLogIndex(props: Props) {
  return (
    <ClinicPortalShell title="Activity log">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ entries, areas, people, signins, filters }: Props) {
  const go = (next: Record<string, string | number | null>) => router.get(window.location.pathname, clean({ ...filters, ...next }), { preserveState: true, preserveScroll: true });
  const filtered = Boolean(filters.area || filters.person || filters.date);
  const person = filters.person ? String(filters.person) : '';
  const pickPerson = (value: string) => go({ person: value ? Number(value) : null });
  const dental = useDentalLook();
  const everyone = people.map((item) => ({ value: String(item.id), label: item.name }));

  return (
    <div className="w-full space-y-5 pb-12">
      <PageHeader className="mb-0" icon={History} title="Activity log" description="Who did what, and when. Nothing here can be changed or removed." />

      <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
        {[{ key: 'all', label: 'Everything' }, ...areas].map((area, index) => (
          <ChoiceCard
            key={area.key}
            active={(filters.area ?? 'all') === area.key}
            onClick={() => (filters.area ?? 'all') !== area.key && go({ area: area.key === 'all' ? null : area.key })}
            icon={LOOK[area.key]?.icon ?? LayoutGrid}
            title={area.label}
            note={LOOK[area.key]?.note ?? 'All that happened'}
            colour={CARD_COLOURS[index % CARD_COLOURS.length]}
          />
        ))}
      </div>

      <div className="flex flex-wrap items-center gap-3">
        {people.length > 1 && <FilterSelect label="Person" value={person} options={[{ value: '', label: 'Everyone' }, ...everyone]} onChange={pickPerson} />}
        <label className="flex items-center gap-2 text-[13px] font-semibold text-cx-text-2">
          One day
          <span className="w-44">
            <DatePicker aria-label="One day" value={filters.date ?? ''} onChange={(value) => go({ date: value || null })} />
          </span>
        </label>
        {filtered && (
          <Button tone="ghost" size="sm" onClick={() => go({ area: null, person: null, date: null })}>
            Show everything
          </Button>
        )}
      </div>

      {signins && signins.length > 0 && (
        <section aria-label="Last sign-in of each person">
          <h2 className="mb-2 text-[14px] font-bold text-cx-nav-ink">Last sign-in of each person</h2>
          <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,240px),1fr))] gap-3">
            {signins.map((person) => (
              <li key={person.id} className={cn('min-w-0 rounded-2xl bg-gradient-to-br p-4 text-white shadow-cx-card', person.last_at ? 'from-amber-600 to-orange-700' : 'from-slate-500 to-slate-700')}>
                <p className="truncate text-[14px] font-bold">{person.name}</p>
                <p className="mt-1 text-[13px] font-semibold tabular-nums">{person.last_at ? when(person.last_at) : 'Never signed in'}</p>
                {person.last_at && (
                  <p className="mt-1 text-[12px]">
                    {[person.device, `${person.times} ${person.times === 1 ? 'time' : 'times'} in 30 days`].filter(Boolean).join(' · ')}
                  </p>
                )}
              </li>
            ))}
          </ul>
        </section>
      )}

      {entries.data.length === 0 ? (
        <EmptyState title="Nothing found" description={filtered ? 'Try another card, person or day.' : 'What people do in the portal appears here.'} />
      ) : (
        <ul className={cn('grid grid-cols-[repeat(auto-fill,minmax(min(100%,300px),1fr))] gap-4', dental && 'max-sm:gap-2')}>
          {entries.data.map((entry) => {
            const look = LOOK[entry.area ?? 'setup'] ?? LOOK.setup;
            const Icon = look.icon;

            return (
              <li key={entry.id} className={cn('flex min-w-0 flex-col rounded-[24px] bg-gradient-to-b to-white to-60% p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)]', look.wash, dental && 'max-sm:rounded-[18px] max-sm:p-3')}>
                <div className="flex items-start gap-3">
                  <span className={cn('grid h-11 w-11 shrink-0 place-items-center rounded-2xl', look.tone, dental && 'max-sm:h-8 max-sm:w-8 max-sm:rounded-[11px]')}>
                    <Icon className="h-5 w-5" aria-hidden="true" />
                  </span>
                  <div className="min-w-0">
                    <h3 className="break-words text-[15px] font-bold leading-5 text-cx-nav-ink">{entry.what}</h3>
                    <p className="mt-0.5 break-words text-[13px] font-semibold text-cx-text-2">{entry.who}
                      {dental && <span className="font-medium sm:hidden"> · {when(entry.at)}</span>}
                    </p>
                  </div>
                </div>
                {(entry.record || entry.branch) && <p className="mt-2 break-words text-[12.5px] text-cx-text-3">{[entry.record, entry.branch].filter(Boolean).join(' · ')}</p>}
                {entry.reason && <p className="mt-2 break-words rounded-xl bg-[#F1F5F9] px-3 py-2 text-[12.5px] text-cx-nav-ink">Reason: {entry.reason}</p>}
                <p className={cn('mt-auto pt-1 text-[12.5px] font-semibold tabular-nums text-cx-text-2 sm:pt-2', dental && 'max-sm:hidden')}>{when(entry.at)}</p>
              </li>
            );
          })}
        </ul>
      )}
      <Pager page={entries} query={filters} />
    </div>
  );
}
