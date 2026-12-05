import React, { useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowRight, Check, ChevronLeft, ChevronRight, Download, Users, UserRoundCheck, X } from 'lucide-react';
import {
  CrmAvatar,
  CrmButton,
  CrmCard,
  CrmEmpty,
  CrmFilterBar,
  CrmPageHead,
  CrmSelect,
  CrmTabs,
  csToneHex,
} from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { CustomerSuccessShell } from '../components/CustomerSuccessShell';
import { StandingBox, accountHref, monthly, whenText, type Standing } from '../components/care';

/*
 * The customers: who they are, where they stand, what they pay, when it ends,
 * how much they use and who looks after them. One card each, every line the
 * same height, so any number of them reads the same way, a page at a time.
 */

export interface AccountRecord {
  id: number;
  name: string;
  standing: Standing;
  contact_person?: string;
  city?: string;
  assigned_user?: { id: number; name: string } | null;
  stage: string;
  has_subscription: boolean;
  plan_name: string;
  mrr_raw?: number | null;
  renewal_date: string;
  days_to_expiry?: number | null;
  purchased_seats: number;
  used_seats: number;
  purchased_branches: number;
  active_branches: number;
}

interface Props {
  accounts: AccountRecord[];
  paginator?: { from?: number | null; to?: number | null; prev_url?: string | null; next_url?: string | null; current_page?: number };
  metrics?: Record<string, number>;
  filters: { search?: string; view?: string; stage?: string; owner_id?: string; sort?: string; direction?: 'asc' | 'desc' };
  can?: { manageAccount?: boolean; export?: boolean };
  assignableOwners?: Array<{ id: number; name: string }>;
}

/**
 * The lists, in the order somebody works them. A list that should be empty,
 * such as records with a gap, shows its tab only while it holds something.
 */
const VIEWS: Array<{ key: string; label: string; count: string; onlyWhenHeld?: boolean }> = [
  { key: 'customers', label: 'Customers', count: 'customers_count' },
  { key: 'overdue', label: 'Contract ended', count: 'overdue_count' },
  { key: 'renewing_30', label: 'Ends in 30 days', count: 'renewing_30_count' },
  { key: 'lane_rescue', label: 'May leave', count: 'may_leave_count' },
  { key: 'over_capacity', label: 'Needs a bigger plan', count: 'over_capacity_count' },
  { key: 'onboarding', label: 'Setting up', count: 'onboarding_count' },
  { key: 'trials', label: 'On trial', count: 'trials_count', onlyWhenHeld: true },
  { key: 'unowned', label: 'No owner', count: 'unowned_count', onlyWhenHeld: true },
  { key: 'no_value', label: 'No price', count: 'no_value_count', onlyWhenHeld: true },
  { key: 'no_contract', label: 'Nothing sold', count: 'no_contract_count', onlyWhenHeld: true },
  { key: 'all', label: 'Every record', count: 'total_accounts' },
];

/* The lists Today links into, shown as a tab only while one is open. */
const LANE_VIEWS: Record<string, string> = {
  lane_renew: 'To renew',
  lane_grow: 'To sell more to',
  lane_setup: 'To finish setting up',
};

const SORTS = [
  { value: 'name', label: 'Name', direction: 'asc' },
  { value: 'days_to_expiry', label: 'Renewal date, soonest', direction: 'asc' },
  { value: 'mrr', label: 'Value, largest', direction: 'desc' },
  { value: 'last_activity_at', label: 'Longest without contact', direction: 'asc' },
];

export default function Customers({ accounts = [], paginator, metrics = {}, filters, can = {}, assignableOwners = [] }: Props) {
  const view = filters.view ?? 'all';
  const [search, setSearch] = useState(filters.search ?? '');
  const [selecting, setSelecting] = useState(false);
  const [selected, setSelected] = useState<number[]>([]);
  const [owner, setOwner] = useState('');
  const [applying, setApplying] = useState(false);
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  const query = (changes: Record<string, string | undefined>) => {
    const next: Record<string, string> = {};
    const merged = { view, search: search || undefined, owner_id: filters.owner_id || undefined, stage: filters.stage || undefined, sort: filters.sort, direction: filters.direction, ...changes };

    Object.entries(merged).forEach(([key, value]) => {
      if (value !== undefined && value !== '' && !(key === 'sort' && value === 'name') && !(key === 'direction' && value === 'asc')) next[key] = value;
    });

    return next;
  };

  const apply = (changes: Record<string, string | undefined>) => {
    setSelected([]);
    router.get('/company/customer-success/customers', query(changes), { preserveState: true, preserveScroll: true, replace: true });
  };

  const onSearch = (value: string) => {
    setSearch(value);
    if (timer.current) clearTimeout(timer.current);
    timer.current = setTimeout(() => apply({ search: value || undefined }), 300);
  };

  const exportHref = `/company/customer-success/accounts/export?${new URLSearchParams(query({})).toString()}`;

  const assign = () => {
    if (! owner || selected.length === 0) return;

    setApplying(true);
    router.post(
      '/company/customer-success/accounts/bulk',
      { ids: selected, assigned_user_id: Number(owner) },
      {
        preserveScroll: true,
        onSuccess: () => {
          setSelected([]);
          setSelecting(false);
          setOwner('');
        },
        onFinish: () => setApplying(false),
      },
    );
  };

  const toggle = (id: number) => setSelected((held) => (held.includes(id) ? held.filter((other) => other !== id) : [...held, id]));

  const tabs = [
    ...(LANE_VIEWS[view] ? [{ key: view, label: LANE_VIEWS[view] }] : []),
    ...VIEWS.filter((item) => ! item.onlyWhenHeld || item.key === view || (metrics[item.count] ?? 0) > 0).map((item) => ({ key: item.key, label: item.label, count: metrics[item.count] ?? 0 })),
  ];

  /* The tab's own count is the total of its list, until a search or an owner narrows it. */
  const counted = VIEWS.find((item) => item.key === view);
  const total = counted && ! filters.search && ! filters.owner_id && ! filters.stage ? (metrics[counted.count] ?? null) : null;
  const turn = (url?: string | null) => url && router.get(url, {}, { preserveState: true });

  return (
    <CustomerSuccessShell title="Customers">
      <CrmPageHead
        eyebrow="Customers"
        title="Customers"
        description="Everybody who has bought: where they stand, what they pay and when it ends."
        actions={
          <div className="flex flex-wrap items-center gap-2">
            {can.manageAccount && assignableOwners.length > 0 && (
              <CrmButton
                icon={selecting ? X : UserRoundCheck}
                onClick={() => {
                  setSelecting(! selecting);
                  setSelected([]);
                }}
              >
                {selecting ? 'Stop choosing' : 'Give an owner'}
              </CrmButton>
            )}
            {can.export !== false && (
              <a href={exportHref} className="inline-flex h-10 items-center gap-2 rounded-full bg-white px-4 text-[13px] font-semibold text-ovs-crm-text-primary shadow-ovs-crmPanel">
                <Download className="h-4 w-4" aria-hidden="true" />
                Export
              </a>
            )}
          </div>
        }
      />

      <div className="space-y-3.5 pb-16">
        <CrmTabs tabs={tabs} value={view} onChange={(key) => apply({ view: key, stage: undefined })} />

        <CrmFilterBar
          searchValue={search}
          onSearchChange={onSearch}
          searchPlaceholder="Name, contact, email or city"
          filters={[
            ...(assignableOwners.length > 0
              ? [{ key: 'owner_id', label: 'Owner', value: filters.owner_id ?? '', emptyValue: '', options: [{ value: '', label: 'Any owner' }, ...assignableOwners.map((person) => ({ value: String(person.id), label: person.name }))] }]
              : []),
            { key: 'sort', label: 'Sort', value: filters.sort && filters.sort !== 'name' ? filters.sort : '', emptyValue: '', options: SORTS.map((sort) => ({ value: sort.value === 'name' ? '' : sort.value, label: sort.label })) },
          ]}
          onFilterChange={(key, value) => {
            if (key === 'sort') {
              const chosen = SORTS.find((sort) => sort.value === value);

              return apply({ sort: value || undefined, direction: chosen?.direction });
            }

            return apply({ [key]: value || undefined });
          }}
          onClearAll={() => {
            setSearch('');
            router.get('/company/customer-success/customers', { view }, { preserveState: true, preserveScroll: true, replace: true });
          }}
        />

        {selecting && (
          <div className="sticky top-20 z-20 flex flex-wrap items-center gap-3 rounded-[24px] bg-white p-3 shadow-ovs-crmCard">
            <span className="text-[13px] font-semibold text-ovs-crm-text-primary">{selected.length === 0 ? 'Choose customers below' : `${selected.length} chosen`}</span>
            <button type="button" onClick={() => setSelected(selected.length === accounts.length ? [] : accounts.map((account) => account.id))} className="text-[12.5px] font-semibold text-ovs-crm-text-secondary underline-offset-2 hover:underline">
              {selected.length === accounts.length ? 'Clear' : 'Choose all on this page'}
            </button>
            <div className="ml-auto flex min-w-0 flex-wrap items-center gap-2">
              <CrmSelect value={owner} onValueChange={setOwner} placeholder="Choose an owner" className="min-w-[190px]">
                {assignableOwners.map((person) => (
                  <option key={person.id} value={String(person.id)}>
                    {person.name}
                  </option>
                ))}
              </CrmSelect>
              <CrmButton tone="primary" onClick={assign} loading={applying} disabled={! owner || selected.length === 0}>
                Assign
              </CrmButton>
            </div>
          </div>
        )}

        {accounts.length === 0 ? (
          <CrmCard plain className="!p-3">
            <CrmEmpty icon={Users} hue={csToneHex('info')} title="Nobody in this list" description={filters.search ? 'No name, contact, email or city matches the search.' : 'No customer matches this list right now.'} />
          </CrmCard>
        ) : (
          [accounts.filter((a) => a.standing.key !== 'no_contract'), accounts.filter((a) => a.standing.key === 'no_contract')].map((group, unsold) =>
            group.length === 0 ? null : (
              <section key={unsold} className="space-y-2">
                {unsold === 1 && <h2 className="text-[13px] font-semibold text-ovs-crm-text-secondary">Nothing sold yet ({group.length})</h2>}
                <ul className={cn('grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4', unsold === 0 && 'auto-rows-fr')}>
                  {group.map((account) => (
                    <li key={account.id} className="min-w-0">
                      <Customer account={account} selecting={selecting} selected={selected.includes(account.id)} onToggle={() => toggle(account.id)} />
                    </li>
                  ))}
                </ul>
              </section>
            )
          )
        )}

        {accounts.length > 0 && paginator && (
          <nav aria-label="Pages" className="flex flex-wrap items-center justify-between gap-3 rounded-[24px] bg-white p-3 shadow-ovs-crmPanel">
            <span className="text-[13px] font-semibold tabular-nums text-ovs-crm-text-primary">
              Showing {paginator.from}–{paginator.to}
              {total !== null ? ` of ${total}` : ''}
              <span className="ml-2 font-normal text-ovs-crm-text-secondary">Page {paginator.current_page ?? 1}</span>
            </span>
            <div className="flex gap-2">
              <CrmButton icon={ChevronLeft} disabled={! paginator.prev_url} onClick={() => turn(paginator.prev_url)}>
                Previous
              </CrmButton>
              <CrmButton tone="primary" icon={ChevronRight} disabled={! paginator.next_url} onClick={() => turn(paginator.next_url)}>
                Next
              </CrmButton>
            </div>
          </nav>
        )}
      </div>
    </CustomerSuccessShell>
  );
}

function Customer({ account, selecting, selected, onToggle }: { account: AccountRecord; selecting: boolean; selected: boolean; onToggle: () => void }) {
  const standing = account.standing;
  const isCustomer = standing.key !== 'no_contract';

  return (
    <article className={cn('flex h-full min-w-0 rounded-[26px] bg-white shadow-ovs-crmPanel', isCustomer ? 'flex-col p-4' : 'items-center gap-2 rounded-[20px] p-3', selected && 'ring-2 ring-ovs-crm-ink')}>
      <header className="flex min-w-0 flex-1 items-center gap-3">
        {selecting ? (
          <button
            type="button"
            role="checkbox"
            aria-checked={selected}
            aria-label={`Choose ${account.name}`}
            onClick={onToggle}
            className={cn('grid h-10 w-10 shrink-0 place-items-center rounded-full border-2', selected ? 'border-ovs-crm-ink bg-ovs-crm-ink text-white' : 'border-ovs-crm-border bg-white text-transparent')}
          >
            <Check className="h-4 w-4" aria-hidden="true" />
          </button>
        ) : (
          <CrmAvatar name={account.name} />
        )}
        <div className="min-w-0 flex-1">
          <Link href={accountHref(account.id)} title={account.name} className="block truncate text-[15px] font-semibold leading-[19px] tracking-[-0.01em] text-ovs-crm-text-primary hover:underline">
            {account.name}
          </Link>
          <span className="mt-0.5 block truncate text-[12px] text-ovs-crm-text-secondary">
            {[account.contact_person !== '—' ? account.contact_person : null, account.city, isCustomer ? null : (account.assigned_user?.name ?? 'No owner')].filter(Boolean).join(' · ') || 'No contact on record'}
          </span>
        </div>
      </header>

      {isCustomer && (
        <>
          <div className="mt-3">
            <StandingBox standing={standing} />
          </div>

          <dl className="mt-3 grid grid-cols-2 gap-x-3 gap-y-2.5">
            <Fact label={account.plan_name} value={monthly(account.mrr_raw)} />
            <Fact label="Contract" value={whenText(account.days_to_expiry ?? null, account.renewal_date === '—' ? null : account.renewal_date)} />
            <Fact label="Users" value={`${account.used_seats} of ${account.purchased_seats || '—'}`} over={account.purchased_seats > 0 && account.used_seats > account.purchased_seats} />
            <Fact label="Branches" value={`${account.active_branches} of ${account.purchased_branches || '—'}`} over={account.purchased_branches > 0 && account.active_branches > account.purchased_branches} />
          </dl>
        </>
      )}

      <footer className={cn('flex shrink-0 items-center justify-between gap-2', isCustomer && 'mt-auto pt-4')}>
        {isCustomer && (
          <span className="min-w-0 truncate text-[12px] text-ovs-crm-text-secondary" title="Who looks after them">
            {account.assigned_user?.name ?? 'No owner'}
          </span>
        )}
        <Link href={accountHref(account.id, standing.tab)} className="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-full bg-ovs-crm-surface-inset px-3.5 text-[12.5px] font-semibold text-ovs-crm-text-primary transition-colors hover:bg-ovs-crm-ink hover:text-white">
          {standing.action ?? 'Open'}
          <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
        </Link>
      </footer>
    </article>
  );
}

function Fact({ label, value, over = false }: { label: string; value: string; over?: boolean }) {
  return (
    <div className="min-w-0">
      <dt className="truncate text-[11px] font-semibold uppercase tracking-[0.06em] text-ovs-crm-text-muted">{label}</dt>
      <dd className={cn('truncate text-[13px] font-semibold tabular-nums', over ? 'text-ovs-crm-danger-text' : 'text-ovs-crm-text-primary')}>{value}</dd>
    </div>
  );
}
