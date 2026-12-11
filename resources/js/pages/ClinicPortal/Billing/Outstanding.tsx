import { useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { Clock, Hourglass, IndianRupee, MessageCircle, Phone, Search, TriangleAlert } from 'lucide-react';
import { BillingTabs, clean, Pager, type BillingTab, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { SearchPill } from '@/clinic/ui/colourful';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { PersonAvatar } from '@/clinic/ui/PersonAvatar';
import { EmptyState } from '@/clinic/ui/states';
import { formatMoney } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { KpiCard } from '../CommandCenter/sections';

type Band = 'd0' | 'd31' | 'd61' | 'd90';

interface Row {
  id: number;
  name: string;
  uhid: string | null;
  phone: string | null;
  url: string;
  due: number;
  bills: number;
  oldest_days: number;
}

/** `OutstandingController::index`: the server is the contract. */
interface Props {
  patients: PagedList<Row>;
  bands: Record<Band, { amount: number; bills: number }>;
  total: number;
  filters: { q: string; age: Band | null; branch: number | null };
  clinic_name: string;
  tabs: BillingTab[];
}

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const BANDS: { key: Band; label: string; tone: 'mint' | 'blue' | 'amber' | 'rose'; icon: typeof Clock }[] = [
  { key: 'd0', label: 'Up to 30 days', tone: 'mint', icon: Clock },
  { key: 'd31', label: '31 to 60 days', tone: 'blue', icon: Hourglass },
  { key: 'd61', label: '61 to 90 days', tone: 'amber', icon: Hourglass },
  { key: 'd90', label: 'Over 90 days', tone: 'rose', icon: TriangleAlert },
];

/** A WhatsApp chat with the reminder typed in; the person sending it reads it first. */
function reminderLink(row: Row, clinic: string): string | null {
  const digits = (row.phone ?? '').replace(/\D/g, '');
  if (digits.length < 10) {
    return null;
  }
  const number = digits.length === 10 ? `91${digits}` : digits;
  const text = `Hello ${row.name}, a gentle reminder from ${clinic}: ${formatMoney(row.due)} is pending. You can pay at the clinic. Thank you.`;

  return `https://wa.me/${number}?text=${encodeURIComponent(text)}`;
}

export default function Outstanding(props: Props) {
  return (
    <ClinicPortalShell title="Money due">
      <Page {...props} />
    </ClinicPortalShell>
  );
}

function Page({ patients, bands, total, filters, clinic_name, tabs }: Props) {
  const [q, setQ] = useState(filters.q);
  const query = { q: filters.q, age: filters.age, branch: filters.branch };
  const go = (next: Record<string, string | number | null>) => router.get(window.location.pathname, clean({ ...query, ...next }), { preserveState: true, preserveScroll: true });
  const find = (event: FormEvent) => {
    event.preventDefault();
    go({ q: q.trim() });
  };
  const chosen = BANDS.find((band) => band.key === filters.age);

  return (
    <div className="w-full space-y-4 pb-10">
      <PageHeader className="mb-0" icon={IndianRupee} title="Money due" description={`${formatMoney(total)} is still to be collected from patients.`} />
      <BillingTabs tabs={tabs} current="outstanding" />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {BANDS.map((band) => (
          <KpiCard
            key={band.key}
            tone={band.tone}
            icon={band.icon}
            label={band.label}
            period="Age of the bill"
            description={`Due on bills ${band.label.toLowerCase()} old`}
            value={formatMoney(bands[band.key].amount)}
            note={`${bands[band.key].bills} ${bands[band.key].bills === 1 ? 'bill' : 'bills'}`}
            href={null}
            onSelect={() => go({ age: filters.age === band.key ? null : band.key })}
            active={filters.age === band.key}
          />
        ))}
      </div>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-[15px] font-bold text-cx-nav-ink">
          {chosen ? `Bills ${chosen.label.toLowerCase()} old` : 'Everyone who owes money'} <span className="font-semibold text-cx-text-2">· {patients.total}</span>
        </h2>
        <form role="search" onSubmit={find} className="flex w-full gap-2 sm:w-auto">
          <SearchPill label="Find a patient or bill" placeholder="Patient, mobile or bill number" value={q} onChange={setQ} className="min-w-0 sm:w-80" />
          <Button type="submit" tone="primary" icon={Search} className="!h-11 shrink-0">
            Find
          </Button>
        </form>
      </div>

      {patients.data.length === 0 ? (
        <section className={cn(SURFACE, 'p-6')}>
          <EmptyState title={filters.q || filters.age ? 'Nothing matches' : 'Nobody owes money'} description={filters.q || filters.age ? 'Try another name or age.' : 'Every bill is paid.'} />
        </section>
      ) : (
        <ul className={cn(SURFACE, 'divide-y divide-cx-line/70')}>
          {patients.data.map((row) => {
            const remind = reminderLink(row, clinic_name);

            return (
              <li key={row.id} className="flex flex-col gap-3 p-4 md:flex-row md:items-center">
                <div className="flex min-w-0 flex-1 items-start gap-3">
                  <PersonAvatar name={row.name} />
                  <div className="min-w-0">
                    <Link href={row.url} className="break-words text-[14.5px] font-bold text-cx-nav-ink hover:underline">
                      {row.name}
                    </Link>
                    <p className="text-[12.5px] text-cx-text-2">{[row.phone, row.uhid].filter(Boolean).join(' · ')}</p>
                  </div>
                </div>
                <div className="md:text-right">
                  <p className="text-[18px] font-bold tabular-nums text-cx-nav-ink">{formatMoney(row.due)}</p>
                  <p className={cn('text-[12px] font-semibold', row.oldest_days > 90 ? 'text-cx-rose-ink' : 'text-cx-text-2')}>
                    {row.bills} {row.bills === 1 ? 'bill' : 'bills'} · oldest {row.oldest_days === 0 ? 'today' : `${row.oldest_days} ${row.oldest_days === 1 ? 'day' : 'days'}`}
                  </p>
                </div>
                <div className="flex gap-2 md:w-56 md:justify-end">
                  {remind && (
                    <a href={remind} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-9 flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded-full bg-[#15803D] px-3.5 text-[13px] font-semibold text-white hover:bg-[#166534] md:flex-none">
                      <MessageCircle className="h-4 w-4" aria-hidden="true" /> Remind
                    </a>
                  )}
                  {row.phone && (
                    <a href={`tel:${row.phone}`} aria-label={`Call ${row.name}`} className="inline-flex min-h-9 min-w-9 items-center justify-center rounded-full border border-[#D6E7EC] bg-white text-cx-nav-ink hover:bg-[#E6F6F5]">
                      <Phone className="h-4 w-4" aria-hidden="true" />
                    </a>
                  )}
                  <Link href={row.url} className="inline-flex min-h-9 flex-1 items-center justify-center whitespace-nowrap rounded-full border border-[#D6E7EC] bg-white px-3.5 text-[13px] font-semibold text-cx-nav-ink hover:bg-[#E6F6F5] md:flex-none">
                    Open
                  </Link>
                </div>
              </li>
            );
          })}
        </ul>
      )}
      <Pager page={patients} query={query} />
    </div>
  );
}
