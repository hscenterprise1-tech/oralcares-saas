import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import {
  Activity,
  BarChart3,
  Boxes,
  CalendarCheck,
  CalendarClock,
  CircleDollarSign,
  Download,
  FileSpreadsheet,
  Hash,
  MessageCircle,
  Stethoscope,
  Users,
  Wallet,
  type LucideIcon,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { CARD_COLOURS, ChoiceCard, FigureCard, SearchPill } from '@/clinic/ui/colourful';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { EmptyState } from '@/clinic/ui/states';
import { BTN_SM, FilterSelect, Pill, day, money } from '../Patients/components/patient360/v2/ui';
import { ContactMobile } from '../Patients/components/patientVisuals';

type Format = 'money' | 'number' | 'date';
type ReportItem = { key: string; group: string; label: string; description: string; filters: string[] };
type Filters = { from: string; to: string; branch_id: number | null; specialty: string | null; practitioner_id: number | null; money?: boolean } & { [facet: string]: string | number | boolean | null | undefined };
type Facet = { key: string; label: string; all: string; options: { value: string; label: string }[] };
type Figure = { label: string; value: number | string; format?: Format };
type Column = { key: string; label: string; format?: Format };
type Row = Record<string, string | number | null>;
type Result = {
  summary: Figure[];
  columns: Column[];
  rows: Row[];
  truncated: boolean;
};

/** `ReportController::index`: the server is the contract. */
type Props = {
  reports: ReportItem[];
  /** 'mine': a practitioner's own work, always limited to them on the server. */
  scope: 'clinic' | 'mine';
  /** The current report's own filters (new/repeat, treatment, payment…), with this clinic's choices. */
  facets: Facet[];
  report: string | null;
  filters: Filters;
  result?: Result | null;
  options: { branches: { id: number; name: string }[]; practitioners: { id: number; name: string }[]; specialties: { key: string; label: string }[] };
  exports: { id: number; report: string; status: string; rows: number | null; at: string | null; url: string | null }[];
};

/** Each topic: its picture, and in plain words what it answers. */
const TOPICS: Record<string, { icon: LucideIcon; note: string }> = {
  Money: { icon: Wallet, note: 'Earned, spent and still to collect' },
  Patients: { icon: Users, note: 'Who came, new or repeat' },
  'Visits & appointments': { icon: CalendarCheck, note: 'Visits, bookings and no-shows' },
  'Doctors & treatment': { icon: Stethoscope, note: 'Each doctor’s work' },
  Packages: { icon: Activity, note: 'Sessions sold and used' },
  'Follow-ups': { icon: CalendarClock, note: 'Due, done and missed' },
  Stock: { icon: Boxes, note: 'In hand, used and bought' },
  WhatsApp: { icon: MessageCircle, note: 'Messages sent and failed' },
};

const NUMERIC: (Format | undefined)[] = ['money', 'number'];
/** Cards are added this many at a time, so a long report stays quick. */
const PAGE = 24;
/** Up to this many choices are shown as chips; more than that go in a list. */

function formatValue(value: string | number | null | undefined, format?: Format): string {
  if (value === null || value === undefined || value === '') {
    return '—';
  }
  if (format === 'money') {
    return money(Number(value));
  }
  if (format === 'number') {
    return Number(value).toLocaleString('en-IN', { maximumFractionDigits: 1 });
  }
  if (format === 'date') {
    return day(String(value)) ?? String(value);
  }

  return String(value);
}

/* ---------------------------------------------------------------- dates */

function iso(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function presets(today: Date): { key: string; label: string; from: string; to: string }[] {
  const y = today.getFullYear();
  const m = today.getMonth();
  const daysAgo = (n: number) => new Date(y, m, today.getDate() - n);

  return [
    { key: 'today', label: 'Today', from: iso(today), to: iso(today) },
    { key: '7d', label: 'Last 7 days', from: iso(daysAgo(6)), to: iso(today) },
    { key: '30d', label: 'Last 30 days', from: iso(daysAgo(29)), to: iso(today) },
    { key: 'month', label: 'This month', from: iso(new Date(y, m, 1)), to: iso(today) },
    { key: 'last', label: 'Last month', from: iso(new Date(y, m - 1, 1)), to: iso(new Date(y, m, 0)) },
  ];
}

function shortRange(from: string, to: string): string {
  const a = day(from) ?? from;
  const b = day(to) ?? to;

  return from === to ? a : `${a} – ${b}`;
}

/* ----------------------------------------------------------------- page */

export default function ReportsIndex(props: Props) {
  return (
    <ClinicPortalShell title="Reports">
      <ReportsPage {...props} />
    </ClinicPortalShell>
  );
}

/**
 * Reports, laid out like Stock: a big coloured card for each topic, chips for
 * the report inside it and for the days, the headline figures in colour, and
 * one card per line of the report. The Excel and PDF files carry the table.
 * Everything is built and filtered on the server (`ClinicReports`).
 */
function ReportsPage({ reports, scope, facets, report, filters, result, options, exports }: Props) {
  const current = reports.find((item) => item.key === report) ?? null;
  const topics = Array.from(new Set(reports.map((item) => item.group)));
  const views = current ? reports.filter((item) => item.group === current.group) : [];
  const [custom, setCustom] = useState(false);
  const [dates, setDates] = useState({ from: filters.from, to: filters.to });
  useEffect(() => setDates({ from: filters.from, to: filters.to }), [filters.from, filters.to]);

  const today = useMemo(() => new Date(), []);
  const ranges = useMemo(() => presets(today), [today]);
  const activePreset = ranges.find((range) => range.from === filters.from && range.to === filters.to)?.key ?? null;
  const uses = (filter: string) => current?.filters.includes(filter) ?? false;

  const load = (next: Partial<Filters> & { report?: string }) => {
    // Another report starts from its own facets: the period, branch and specialty carry over, the facets do not.
    const kept = next.report && next.report !== report ? Object.fromEntries(['from', 'to', 'branch_id', 'specialty', 'practitioner_id'].map((key) => [key, filters[key]])) : filters;
    const merged: Record<string, unknown> = { ...kept, ...next, report: next.report ?? report, money: undefined };
    router.get(
      window.location.pathname,
      Object.fromEntries(Object.entries(merged).filter(([, value]) => value !== null && value !== '' && value !== undefined)) as Record<string, string>,
      { preserveScroll: true, preserveState: true, only: ['report', 'filters', 'facets', 'result'] },
    );
  };
  const exportNow = () => router.post(route('clinic.reports.exports.store'), { report, ...filters }, { preserveScroll: true });
  const fileUrl = (format: 'excel' | 'pdf') => {
    const query = new URLSearchParams({ format, report: report ?? '' });
    Object.entries(filters).forEach(([key, value]) => {
      if (key !== 'money' && value !== null && value !== undefined && value !== '') {
        query.set(key, String(value));
      }
    });

    return `${route('clinic.reports.file')}?${query.toString()}`;
  };

  if (reports.length === 0) {
    return <EmptyState title="No reports for you here" description="Your role has no reports at this clinic." />;
  }

  /** One choice behind a filter button. "All" comes first; `allLast` puts it at the end. */
  const choice = (key: string, label: string, all: string, value: string, items: { value: string; label: string }[], pick: (value: string) => void, allLast = false) => {
    const withAll = allLast ? [...items, { value: '', label: all }] : [{ value: '', label: all }, ...items];

    return (
      <div key={key} className="flex items-center gap-2">
        <span className="text-[12.5px] font-bold text-cx-text-2">{label}</span>
        <FilterSelect label={label} value={value} options={withAll} onChange={pick} />
      </div>
    );
  };

  const hasChoices = facets.length > 0 || uses('period') || (uses('branch') && options.branches.length > 1) || (uses('specialty') && options.specialties.length > 1) || (uses('practitioner') && options.practitioners.length > 0);

  return (
    <div className="w-full space-y-5 pb-12">
      <PageHeader
        className="mb-0"
        icon={BarChart3}
        title="Reports"
        description="Choose what you want to know, then the days."
        actions={
          report && (
            <div className="flex flex-wrap gap-2">
              {/* A report too long to wait for is prepared in the background and appears under "Your files". */}
              {result?.truncated ? (
                <button type="button" className={cn(BTN_SM, 'h-10 px-4')} onClick={exportNow}>
                  <FileSpreadsheet className="h-4 w-4 text-[#0E9F87]" aria-hidden="true" /> Prepare Excel
                </button>
              ) : (
                <a href={fileUrl('excel')} className={cn(BTN_SM, 'h-10 px-4')}>
                  <FileSpreadsheet className="h-4 w-4 text-[#0E9F87]" aria-hidden="true" /> Excel
                </a>
              )}
              <a href={fileUrl('pdf')} className={cn(BTN_SM, 'h-10 px-4')}>
                <Download className="h-4 w-4 text-[#B4236A]" aria-hidden="true" /> PDF
              </a>
            </div>
          )
        }
      />

      {scope === 'mine' && <Pill tone="violet">Only your work</Pill>}

      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        {topics.map((topic, index) => (
          <ChoiceCard
            key={topic}
            active={topic === current?.group}
            onClick={() => topic !== current?.group && load({ report: reports.find((item) => item.group === topic)!.key })}
            icon={TOPICS[topic]?.icon ?? BarChart3}
            title={topic}
            note={TOPICS[topic]?.note ?? ''}
            colour={CARD_COLOURS[index % CARD_COLOURS.length]}
          />
        ))}
      </div>

      {current && (
        <section className="rounded-[24px] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)] sm:p-5">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="min-w-0">
              <h2 className="text-[18px] font-bold text-cx-nav-ink">{current.label}</h2>
              <p className="text-[13px] text-cx-text-2">{current.description}</p>
            </div>
            {views.length > 1 && <FilterSelect label={`${current.group} reports`} value={current.key} options={views.map((item) => ({ value: item.key, label: item.label }))} onChange={(key) => load({ report: key })} />}
          </div>

          {hasChoices && (
            <div className="mt-4 flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-[#E8EEF2] pt-4">
              {uses('period') && (
                <>
                  {choice(
                    'period',
                    'Days',
                    'Own dates',
                    custom ? '' : (activePreset ?? ''),
                    ranges.map((range) => ({ value: range.key, label: range.label })),
                    (key) => {
                      const range = ranges.find((item) => item.key === key);
                      setCustom(!range);
                      if (range) {
                        load({ from: range.from, to: range.to });
                      }
                    },
                    true,
                  )}
                  {custom || activePreset === null ? (
                    <form
                      className="flex w-full flex-wrap items-center gap-2"
                      onSubmit={(event) => {
                        event.preventDefault();
                        load(dates);
                      }}
                    >
                      <input type="date" aria-label="From" value={dates.from} max={dates.to} onChange={(e) => setDates({ ...dates, from: e.target.value })} className="h-10 rounded-full border border-[#D6E7EC] px-4 text-[13px] text-cx-nav-ink" />
                      <span className="text-[13px] text-cx-text-2">to</span>
                      <input type="date" aria-label="To" value={dates.to} min={dates.from} onChange={(e) => setDates({ ...dates, to: e.target.value })} className="h-10 rounded-full border border-[#D6E7EC] px-4 text-[13px] text-cx-nav-ink" />
                      <Button type="submit" tone="primary">
                        Show
                      </Button>
                    </form>
                  ) : null}
                  <p className="text-[12.5px] font-semibold text-[#0F766E]">Showing {shortRange(filters.from, filters.to)}</p>
                </>
              )}
              {uses('branch') &&
                options.branches.length > 1 &&
                choice('branch', 'Branch', 'All branches', filters.branch_id ? String(filters.branch_id) : '', options.branches.map((branch) => ({ value: String(branch.id), label: branch.name })), (value) => load({ branch_id: value ? Number(value) : null }))}
              {uses('specialty') &&
                options.specialties.length > 1 &&
                choice('specialty', 'Specialty', 'All', filters.specialty ?? '', options.specialties.map((specialty) => ({ value: specialty.key, label: specialty.label })), (value) => load({ specialty: value || null }))}
              {uses('practitioner') &&
                options.practitioners.length > 0 &&
                choice('practitioner', 'Doctor', 'Everyone', filters.practitioner_id ? String(filters.practitioner_id) : '', options.practitioners.map((person) => ({ value: String(person.id), label: person.name })), (value) =>
                  load({ practitioner_id: value ? Number(value) : null }),
                )}
              {facets.map((facet) => choice(facet.key, facet.label, facet.all, typeof filters[facet.key] === 'string' ? (filters[facet.key] as string) : '', facet.options, (value) => load({ [facet.key]: value || null })))}
            </div>
          )}
        </section>
      )}

      <ReportResult key={report ?? ''} result={result ?? null} />

      {exports.length > 0 && (
        <section aria-label="Your files" className="flex flex-wrap items-center gap-2 rounded-[24px] bg-white px-5 py-3 shadow-[0_1px_2px_rgba(16,24,40,0.05)]">
          <span className="inline-flex items-center gap-1.5 text-[13px] font-bold text-cx-nav-ink">
            <FileSpreadsheet className="h-4 w-4 text-[#0E9F87]" aria-hidden="true" /> Your files
          </span>
          {exports.map((item) =>
            item.url ? (
              <a key={item.id} href={item.url} className={cn(BTN_SM, 'h-8')}>
                <Download className="h-3.5 w-3.5" aria-hidden="true" /> {item.report}
                {item.rows !== null && <span className="text-cx-text-3">· {item.rows.toLocaleString('en-IN')}</span>}
              </a>
            ) : (
              <Pill key={item.id} tone={item.status === 'failed' ? 'rose' : 'amber'}>
                {item.report} · {item.status === 'failed' ? 'failed' : 'preparing…'}
              </Pill>
            ),
          )}
        </section>
      )}
    </div>
  );
}

/* --------------------------------------------------------------- result */

/** The colour of a line, taken from the words in its state. */
function mood(state: string): { badge: string; wash: string } {
  const words = state.toLowerCase();
  if (/run out|fail|expired|cancel|overdue|missed|no.?show|rejected|unpaid/.test(words)) {
    return { badge: 'bg-[#FFE4E6] text-[#9F1239]', wash: 'from-[#FFF1F2]' };
  }
  if (/low|pending|partial|due|soon|wait|not /.test(words)) {
    return { badge: 'bg-[#FEF3C7] text-[#92400E]', wash: 'from-[#FFFBEB]' };
  }

  return { badge: 'bg-[#D1FAE5] text-[#065F46]', wash: 'from-[#ECFDF5]' };
}

function ReportResult({ result }: { result: Result | null }) {
  const [query, setQuery] = useState('');
  const [sort, setSort] = useState('');
  const [shown, setShown] = useState(PAGE);
  useEffect(() => setShown(PAGE), [result, query, sort]);

  const rows = useMemo(() => {
    if (!result) {
      return [];
    }
    const needle = query.trim().toLowerCase();
    const found = needle ? result.rows.filter((row) => Object.values(row).some((value) => String(value ?? '').toLowerCase().includes(needle))) : result.rows;

    // Biggest first for the chosen figure.
    return sort ? [...found].sort((a, b) => Number(b[sort] ?? 0) - Number(a[sort] ?? 0)) : found;
  }, [result, query, sort]);

  if (!result) {
    return null;
  }

  const numbers = result.columns.filter((column) => NUMERIC.includes(column.format));
  const [first, ...rest] = result.columns;
  const stateColumn = rest.find((column) => ['state', 'status'].includes(column.key));
  // What leads the card: stock in hand, or money still owed, or else the first money figure or count.
  const lead =
    rest.find((column) => ['on_hand', 'outstanding', 'balance'].includes(column.key) && NUMERIC.includes(column.format)) ??
    rest.find((column) => column.format === 'money') ??
    rest.find((column) => column.format === 'number');
  const details = rest.filter((column) => column !== stateColumn && column !== lead);

  return (
    <div className="space-y-4">
      {result.summary.length > 0 && (
        <section aria-label="Figures" className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] gap-4">
          {result.summary.map((figure, index) => (
            <FigureCard key={figure.label} icon={figure.format === 'money' ? CircleDollarSign : Hash} title={figure.label} value={formatValue(figure.value, figure.format)} colour={CARD_COLOURS[index % CARD_COLOURS.length]} />
          ))}
        </section>
      )}

      {result.rows.length === 0 ? (
        <EmptyState title="Nothing to show" description="There is nothing in these days. Try more days or remove a choice." />
      ) : (
        <>
          <div className="flex flex-wrap items-center gap-3">
            <SearchPill className="min-w-0" label="Search in this report" placeholder="Search in this report…" value={query} onChange={setQuery} />
            {numbers.length > 0 && rows.length > 1 && (
              <FilterSelect className="h-11 shrink-0" label="Biggest first" value={sort} options={[{ value: '', label: 'Normal order' }, ...numbers.slice(0, 3).map((column) => ({ value: column.key, label: `Most ${column.label.toLowerCase()}` }))]} onChange={setSort} />
            )}
          </div>
          <p className="text-[13px] font-semibold text-cx-text-2">
            {rows.length.toLocaleString('en-IN')} {rows.length === 1 ? 'line' : 'lines'}
            {result.truncated && ' · only the first ones are here, take the Excel file for all'}
          </p>

          {rows.length === 0 ? (
            <EmptyState title="Nothing found" description="Try another word." />
          ) : (
            <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,300px),1fr))] gap-4">
              {rows.slice(0, shown).map((row, index) => (
                <RowCard key={index} row={row} first={first} lead={lead} state={stateColumn} details={details} />
              ))}
            </ul>
          )}
          {rows.length > shown && (
            <div className="flex justify-center">
              <Button onClick={() => setShown(shown + PAGE)}>Show more ({(rows.length - shown).toLocaleString('en-IN')} left)</Button>
            </div>
          )}
        </>
      )}
    </div>
  );
}

/** One line of the report as a card. */
function RowCard({ row, first, lead, state, details }: { row: Row; first: Column; lead: Column | undefined; state: Column | undefined; details: Column[] }) {
  const status = state ? String(row[state.key] ?? '') : '';
  const look = status ? mood(status) : { badge: '', wash: 'from-[#F0FDFA]' };

  return (
    <li className={cn('flex min-w-0 flex-col rounded-[24px] bg-gradient-to-b to-white to-45% p-5 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)]', look.wash)}>
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="text-[11.5px] font-semibold text-cx-text-3">{first.label}</p>
          <h3 className="break-words text-[16px] font-bold text-cx-nav-ink">{formatValue(row[first.key], first.format)}</h3>
        </div>
        {status && <span className={cn('shrink-0 rounded-full px-3 py-1 text-[12px] font-bold', look.badge)}>{status}</span>}
      </div>

      {lead && (
        <p className="mt-3 flex flex-wrap items-baseline gap-x-2">
          <span className="text-[28px] font-extrabold leading-8 tabular-nums text-[#065F46]">{formatValue(row[lead.key], lead.format)}</span>
          <span className="text-[13px] font-semibold text-cx-text-2">{lead.label}</span>
        </p>
      )}

      {details.length > 0 && (
        <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 border-t border-[#E8EEF2] pt-3">
          {details.map((column) => (
            // A mobile number with its two buttons needs the whole width.
            <div key={column.key} className={cn('min-w-0', column.key === 'phone' && 'col-span-2')}>
              <dt className="text-[11.5px] text-cx-text-3">{column.label}</dt>
              <dd className="break-words text-[13.5px] font-semibold tabular-nums text-cx-nav-ink">
                {column.key === 'phone' && row[column.key] ? (
                  // Masked on screen like every patient number; the export keeps it in full.
                  <ContactMobile name={String(row.patient ?? 'patient')} phone={String(row[column.key])} />
                ) : (
                  formatValue(row[column.key], column.format)
                )}
              </dd>
            </div>
          ))}
        </dl>
      )}
    </li>
  );
}
