import { useState, type FormEvent, type ReactNode } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Boxes, Hourglass, PackagePlus, PackageX, Plus, SlidersHorizontal, Minus, TrendingDown, Wallet, type LucideIcon } from 'lucide-react';
import { clean, day, FilterBar, Pager, requestKey, when, type PagedList } from '@/clinic/billing/BillingFrame';
import { ClinicPortalShell } from '@/clinic/shell/ClinicPortalShell';
import { Button } from '@/clinic/ui/Button';
import { Field, Input, Select, Textarea } from '@/clinic/ui/controls';
import { Modal } from '@/clinic/ui/Modal';
import { PageHeader } from '@/clinic/ui/PageHeader';
import { Poster, POSTER_GRID, type PosterTone } from '@/clinic/ui/Poster';
import { PillTabs } from '@/clinic/ui/Tabs';
import { EmptyState } from '@/clinic/ui/states';
import { formatMoney, formatNumber, humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';

type Status = 'ok' | 'low' | 'out' | 'inactive';
type TabKey = 'stock' | 'history' | 'report';

interface Item {
  id: number;
  sku: string;
  name: string;
  category: string;
  unit: string;
  brand: string | null;
  minimum_stock: number;
  is_active: boolean;
  on_hand: number;
  expired_quantity: number;
  expiring_soon: number;
  next_expiry: string | null;
  status: Status;
  value: number;
}

interface Batch {
  id: number;
  item_id: number;
  batch_number: string;
  expiry_date: string | null;
  quantity: number;
  expired: boolean;
}

interface Movement {
  id: number;
  when: string | null;
  type: string;
  item: string | null;
  unit: string | null;
  quantity: number;
  batch: string | null;
  expiry: string | null;
  by: string | null;
  vendor: string | null;
  unit_cost: number | null;
  invoice: string | null;
  reason: string | null;
  notes: string | null;
}

interface Option {
  value: string;
  label: string;
}

interface Filters {
  q: string | null;
  status: string | null;
  category: string | null;
  type: string | null;
  item_id: number | null;
}

/** `InventoryController::index`: the server is the contract. */
interface Props {
  branch: { id: number; name: string };
  tab: TabKey;
  items: Item[];
  batches: Batch[];
  report: { items: number; stock_value: number; out: number; low: number; expiring_soon: number; expired: number; used_30_days: { item: string; unit: string; quantity: number }[] };
  history: PagedList<Movement> | null;
  vendors: { id: number; name: string }[];
  categories: Option[];
  reasons: Option[];
  types: Option[];
  filters: Filters;
  can: { use: boolean; manage: boolean };
  links: { index: string; items: string; item: string; receive: string; use: string; adjust: string };
}

type Dialog = { kind: 'item'; item: Item | null } | { kind: 'receive' | 'use' | 'adjust'; item: Item } | null;

const SURFACE = 'rounded-2xl border border-cx-line/80 bg-white shadow-cx-card';
const STATUS: Record<Status, { label: string; chip: string }> = {
  ok: { label: 'In stock', chip: 'bg-cx-green-bg text-cx-green-ink' },
  low: { label: 'Running low', chip: 'bg-cx-amber-bg text-cx-amber-ink' },
  out: { label: 'Out of stock', chip: 'bg-cx-rose-bg text-cx-rose-ink' },
  inactive: { label: 'Not in use', chip: 'bg-cx-slate-bg text-cx-text-3' },
};

const qty = (value: number): string => formatNumber(Math.round(value * 100) / 100);

export default function InventoryIndex(props: Props) {
  return (
    <ClinicPortalShell title="Inventory">
      <InventoryPage {...props} />
    </ClinicPortalShell>
  );
}

function InventoryPage(props: Props) {
  const { branch, tab, items, report, history, filters, can, links } = props;
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [dialog, setDialog] = useState<Dialog>(null);
  const [draft, setDraft] = useState({ q: filters.q ?? '', status: filters.status ?? '', category: filters.category ?? '', type: filters.type ?? '' });

  const go = (query: Record<string, string | number | null | undefined>) => router.get(links.index, clean(query), { preserveScroll: true, preserveState: true });
  const apply = () => go({ tab, ...draft });
  const filtered = Boolean(filters.q || filters.status || filters.category || filters.type);
  const clear = () => {
    setDraft({ q: '', status: '', category: '', type: '' });
    go({ tab });
  };
  const close = () => setDialog(null);

  return (
    <div className="w-full pb-12">
      <PageHeader
        icon={Boxes}
        title="Inventory"
        description={`Stock held at ${branch.name}. Other branches keep their own.`}
        actions={
          can.manage && (
            <Button tone="primary" icon={Plus} onClick={() => setDialog({ kind: 'item', item: null })}>
              Add item
            </Button>
          )
        }
      />

      {errors.inventory && !dialog && (
        <p role="alert" className="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-[13px] font-medium text-rose-700">
          {errors.inventory}
        </p>
      )}

      <PillTabs<TabKey>
        label="Inventory sections"
        value={tab}
        onChange={(next) => go({ tab: next })}
        options={[
          { key: 'stock', label: 'Stock', count: items.length },
          { key: 'history', label: 'History' },
          { key: 'report', label: 'Report' },
        ]}
        className="mb-4"
      />

      {tab === 'stock' && (
        <>
          <Tiles report={report} active={filters.status} onPick={(status) => go({ tab, status })} />
          <FilterBar onApply={apply} onClear={clear} dirty={filtered}>
            <Field label="Search" htmlFor="stock-q" className="min-w-[200px] flex-1">
              <Input id="stock-q" value={draft.q} onChange={(event) => setDraft({ ...draft, q: event.target.value })} placeholder="Name, code or brand" />
            </Field>
            <Field label="Show" htmlFor="stock-status">
              <Select
                id="stock-status"
                value={draft.status}
                onChange={(event) => setDraft({ ...draft, status: event.target.value })}
                options={[
                  { value: 'attention', label: 'Needs attention' },
                  { value: 'low', label: 'Running low' },
                  { value: 'out', label: 'Out of stock' },
                  { value: 'ok', label: 'In stock' },
                  { value: 'inactive', label: 'Not in use' },
                ]}
                placeholder="Everything"
              />
            </Field>
            <Field label="Kind" htmlFor="stock-category">
              <Select id="stock-category" value={draft.category} onChange={(event) => setDraft({ ...draft, category: event.target.value })} options={props.categories} placeholder="All kinds" />
            </Field>
          </FilterBar>
          <StockList items={items} filtered={filtered} can={can} onOpen={setDialog} />
        </>
      )}

      {tab === 'history' && <History history={history} types={props.types} filters={filters} draftType={draft.type} setDraftType={(type) => setDraft({ ...draft, type })} go={go} />}
      {tab === 'report' && <Report report={report} />}

      {dialog?.kind === 'item' && <ItemModal item={dialog.item} categories={props.categories} url={dialog.item ? links.item.replace('__ID__', String(dialog.item.id)) : links.items} onClose={close} />}
      {dialog?.kind === 'receive' && <ReceiveModal item={dialog.item} vendors={props.vendors} url={links.receive.replace('__ID__', String(dialog.item.id))} onClose={close} />}
      {dialog?.kind === 'use' && <UseModal item={dialog.item} url={links.use.replace('__ID__', String(dialog.item.id))} onClose={close} />}
      {dialog?.kind === 'adjust' && <AdjustModal item={dialog.item} batches={props.batches.filter((b) => b.item_id === dialog.item.id)} reasons={props.reasons} url={links.adjust} onClose={close} />}
    </div>
  );
}

function Tiles({ report, active, onPick }: { report: Props['report']; active: string | null; onPick: (status: string | null) => void }) {
  const tiles: { key: string; label: string; value: string; tone: PosterTone; icon: LucideIcon; note: string; status: string | null }[] = [
    { key: 'out', label: 'Out of stock', value: String(report.out), tone: report.out ? 'rose' : 'slate', icon: PackageX, note: report.out ? 'Order these first' : 'Nothing has run out', status: 'out' },
    { key: 'low', label: 'Running low', value: String(report.low), tone: report.low ? 'amber' : 'slate', icon: TrendingDown, note: report.low ? 'At or below the alert level' : 'Everything is above its alert', status: 'low' },
    { key: 'soon', label: 'Expiring in 60 days', value: String(report.expiring_soon), tone: report.expiring_soon ? 'violet' : 'slate', icon: Hourglass, note: report.expiring_soon ? 'Use these first' : 'No batch is close to expiry', status: 'attention' },
    { key: 'value', label: 'Stock worth', value: formatMoney(report.stock_value, 'INR'), tone: 'blue', icon: Wallet, note: 'At the price received', status: null },
  ];

  return (
    <div className={cn(POSTER_GRID, 'mb-5')}>
      {tiles.map((tile) => (
        <Poster
          key={tile.key}
          tone={tile.tone}
          label={tile.label}
          value={tile.value}
          note={tile.note}
          icon={tile.icon}
          disabled={tile.status === null}
          pressed={tile.status !== null ? active === tile.status : undefined}
          onClick={tile.status === null ? undefined : () => onPick(active === tile.status ? null : tile.status)}
        />
      ))}
    </div>
  );
}

function StockList({ items, filtered, can, onOpen }: { items: Item[]; filtered: boolean; can: Props['can']; onOpen: (dialog: Dialog) => void }) {
  if (items.length === 0) {
    return filtered ? (
      <EmptyState title="Nothing matches" description="Try a different search or clear the filters." />
    ) : (
      <EmptyState
        title="No items yet"
        description={can.manage ? 'Add the materials and supplies you keep, then receive your first delivery.' : 'The clinic has not added any stock items yet.'}
        action={can.manage ? <Button tone="primary" onClick={() => onOpen({ kind: 'item', item: null })}>Add item</Button> : undefined}
      />
    );
  }

  return (
    <ul className={cn(SURFACE, 'divide-y divide-cx-line/60')}>
      {items.map((item) => {
        const status = STATUS[item.status];

        return (
          <li key={item.id} className="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-3.5 sm:px-5">
            <div className="min-w-0 flex-1 basis-56">
              <p className="truncate text-[14px] font-semibold text-cx-nav-ink">{item.name}</p>
              <p className="truncate text-[12px] text-cx-text-3">
                {item.sku} · {humanize(item.category)}
                {item.brand ? ` · ${item.brand}` : ''}
              </p>
            </div>
            <div className="w-32 shrink-0">
              <p className="text-[15px] font-bold text-cx-nav-ink">
                {qty(item.on_hand)} <span className="text-[12px] font-medium text-cx-text-3">{item.unit}</span>
              </p>
              {item.minimum_stock > 0 && <p className="text-[11.5px] text-cx-text-3">Alert at {qty(item.minimum_stock)}</p>}
            </div>
            <div className="min-w-0 basis-44 text-[12px] text-cx-text-2">
              <span className={cn('inline-flex rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold', status.chip)}>{status.label}</span>
              {item.expired_quantity > 0 && <p className="mt-1 font-medium text-cx-rose-ink">{qty(item.expired_quantity)} expired, not usable</p>}
              {item.expiring_soon > 0 && <p className="mt-1 text-cx-amber-ink">{qty(item.expiring_soon)} expires by {day(item.next_expiry)}</p>}
              {item.expiring_soon === 0 && item.next_expiry && <p className="mt-1 text-cx-text-3">Next expiry {day(item.next_expiry)}</p>}
            </div>
            <div className="flex flex-wrap gap-2">
              {can.use && item.is_active && (
                <Button size="sm" icon={Minus} onClick={() => onOpen({ kind: 'use', item })} disabled={item.on_hand <= 0}>
                  Use
                </Button>
              )}
              {can.manage && item.is_active && (
                <Button size="sm" tone="primary" icon={PackagePlus} onClick={() => onOpen({ kind: 'receive', item })}>
                  Receive
                </Button>
              )}
              {can.manage && (
                <Button size="sm" tone="ghost" icon={SlidersHorizontal} onClick={() => onOpen({ kind: 'adjust', item })} aria-label={`Correct stock of ${item.name}`}>
                  Correct
                </Button>
              )}
              {can.manage && (
                <Button size="sm" tone="ghost" onClick={() => onOpen({ kind: 'item', item })}>
                  Edit
                </Button>
              )}
            </div>
          </li>
        );
      })}
    </ul>
  );
}

function History({ history, types, filters, draftType, setDraftType, go }: { history: PagedList<Movement> | null; types: Option[]; filters: Filters; draftType: string; setDraftType: (type: string) => void; go: (query: Record<string, string | number | null | undefined>) => void }) {
  return (
    <>
      <FilterBar onApply={() => go({ tab: 'history', type: draftType })} onClear={() => { setDraftType(''); go({ tab: 'history' }); }} dirty={Boolean(filters.type)}>
        <Field label="Kind of movement" htmlFor="stock-type">
          <Select id="stock-type" value={draftType} onChange={(event) => setDraftType(event.target.value)} options={types} placeholder="All movements" />
        </Field>
      </FilterBar>
      {!history || history.data.length === 0 ? (
        <EmptyState title="No movements yet" description="Deliveries, stock used and corrections at this branch appear here, with who made them." />
      ) : (
        <>
          <ul className={cn(SURFACE, 'divide-y divide-cx-line/60')}>
            {history.data.map((move) => (
              <li key={move.id} className="flex flex-wrap items-start gap-x-4 gap-y-1 px-4 py-3 sm:px-5">
                <div className="min-w-0 flex-1 basis-56">
                  <p className="truncate text-[14px] font-semibold text-cx-nav-ink">{move.item ?? 'Removed item'}</p>
                  <p className="truncate text-[12px] text-cx-text-3">
                    {humanize(move.type)}
                    {move.reason ? ` · ${humanize(move.reason)}` : ''}
                    {move.batch ? ` · batch ${move.batch}` : ''}
                    {move.vendor ? ` · from ${move.vendor}` : ''}
                    {move.invoice ? ` · invoice ${move.invoice}` : ''}
                  </p>
                  {move.notes && <p className="mt-0.5 text-[12px] text-cx-text-2">{move.notes}</p>}
                </div>
                <p className={cn('w-28 shrink-0 text-[14px] font-bold', move.quantity < 0 ? 'text-cx-rose-ink' : 'text-cx-green-ink')}>
                  {move.quantity > 0 ? '+' : ''}
                  {qty(move.quantity)} <span className="text-[12px] font-medium text-cx-text-3">{move.unit}</span>
                </p>
                <p className="w-44 shrink-0 text-[12px] text-cx-text-3">
                  {when(move.when)}
                  {move.by ? ` · ${move.by}` : ''}
                </p>
              </li>
            ))}
          </ul>
          <Pager page={history} query={{ tab: 'history', type: filters.type }} />
        </>
      )}
    </>
  );
}

function Report({ report }: { report: Props['report'] }) {
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <section className={cn(SURFACE, 'p-5')} aria-label="Stock summary">
        <h2 className="text-[15px] font-bold text-cx-nav-ink">Stock summary</h2>
        <dl className="mt-3 grid grid-cols-2 gap-3 text-[13px]">
          {[
            ['Items kept', String(report.items)],
            ['Stock worth', formatMoney(report.stock_value, 'INR')],
            ['Out of stock', String(report.out)],
            ['Running low', String(report.low)],
            ['Expiring in 60 days', String(report.expiring_soon)],
            ['With expired stock', String(report.expired)],
          ].map(([label, value]) => (
            <div key={label}>
              <dt className="text-cx-text-3">{label}</dt>
              <dd className="text-[16px] font-bold text-cx-nav-ink">{value}</dd>
            </div>
          ))}
        </dl>
        <p className="mt-3 text-[12px] text-cx-text-3">Worth is each batch's quantity at the price it was received for; expired stock is not counted.</p>
      </section>
      <section className={cn(SURFACE, 'p-5')} aria-label="Used in the last 30 days">
        <h2 className="text-[15px] font-bold text-cx-nav-ink">Used in the last 30 days</h2>
        {report.used_30_days.length === 0 ? (
          <p className="mt-3 text-[13px] text-cx-text-3">Nothing has been recorded as used.</p>
        ) : (
          <ol className="mt-3 divide-y divide-cx-line/60">
            {report.used_30_days.map((row) => (
              <li key={row.item} className="flex items-center justify-between gap-3 py-2 text-[13px]">
                <span className="truncate text-cx-nav-ink">{row.item}</span>
                <span className="shrink-0 font-semibold text-cx-nav-ink">
                  {qty(row.quantity)} {row.unit}
                </span>
              </li>
            ))}
          </ol>
        )}
      </section>
    </div>
  );
}

/** One form dialog: posts, shows the server's refusal inside the dialog, and closes on success. */
function FormModal({ title, description, url, method = 'post', data, onClose, submitLabel, children, size = 'md' }: { title: string; description?: string; url: string; method?: 'post' | 'put'; data: Record<string, unknown>; onClose: () => void; submitLabel: string; children: ReactNode; size?: 'sm' | 'md' | 'lg' }) {
  const { errors } = usePage<{ errors: Record<string, string> }>().props;
  const [busy, setBusy] = useState(false);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    router[method](url, data as Record<string, string>, {
      preserveScroll: true,
      onStart: () => setBusy(true),
      onFinish: () => setBusy(false),
      onSuccess: (page) => {
        if (!(page.props.errors as Record<string, string> | undefined)?.inventory) {
          onClose();
        }
      },
    });
  };

  return (
    <Modal
      open
      onOpenChange={(next) => !next && onClose()}
      title={title}
      description={description}
      size={size}
      footer={
        <div className="flex w-full flex-wrap items-center justify-end gap-2">
          {errors.inventory && <p role="alert" className="mr-auto text-[13px] font-medium text-rose-700">{errors.inventory}</p>}
          <Button onClick={onClose}>Cancel</Button>
          <Button tone="primary" type="submit" form="stock-form" disabled={busy}>
            {busy ? 'Saving…' : submitLabel}
          </Button>
        </div>
      }
    >
      <form id="stock-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
        {children}
      </form>
    </Modal>
  );
}

function useErrors(): Record<string, string> {
  return usePage<{ errors: Record<string, string> }>().props.errors ?? {};
}

function ItemModal({ item, categories, url, onClose }: { item: Item | null; categories: Option[]; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [form, setForm] = useState({ name: item?.name ?? '', category: item?.category ?? '', unit: item?.unit ?? '', sku: item?.sku ?? '', brand: item?.brand ?? '', minimum_stock: item ? String(item.minimum_stock) : '' });
  const [active, setActive] = useState(item?.is_active ?? true);
  const set = (field: keyof typeof form) => (value: string) => setForm({ ...form, [field]: value });
  const data = item ? { name: form.name, category: form.category, unit: form.unit, brand: form.brand, minimum_stock: form.minimum_stock || '0', is_active: active } : form;

  return (
    <FormModal title={item ? 'Edit item' : 'Add item'} description={item ? undefined : 'You can receive stock for it next.'} url={url} method={item ? 'put' : 'post'} data={data} onClose={onClose} submitLabel={item ? 'Save' : 'Add item'}>
      <Field label="Name" htmlFor="item-name" required error={errors.name} className="sm:col-span-2">
        <Input id="item-name" value={form.name} onChange={(event) => set('name')(event.target.value)} maxLength={120} required autoFocus />
      </Field>
      <Field label="Kind" htmlFor="item-category" required error={errors.category}>
        <Select id="item-category" value={form.category} onChange={(event) => set('category')(event.target.value)} options={categories} placeholder="Choose" required />
      </Field>
      <Field label="Counted in" htmlFor="item-unit" required error={errors.unit} hint="Box, piece, ml…">
        <Input id="item-unit" value={form.unit} onChange={(event) => set('unit')(event.target.value)} maxLength={20} required />
      </Field>
      <Field label="Brand" htmlFor="item-brand" error={errors.brand}>
        <Input id="item-brand" value={form.brand} onChange={(event) => set('brand')(event.target.value)} maxLength={80} />
      </Field>
      <Field label="Alert when stock falls to" htmlFor="item-min" error={errors.minimum_stock} hint="Leave empty for no alert">
        <Input id="item-min" type="number" min="0" step="0.01" inputMode="decimal" value={form.minimum_stock} onChange={(event) => set('minimum_stock')(event.target.value)} />
      </Field>
      {!item && (
        <Field label="Code" htmlFor="item-sku" error={errors.sku} hint="Made for you if left empty" className="sm:col-span-2">
          <Input id="item-sku" value={form.sku} onChange={(event) => set('sku')(event.target.value)} maxLength={60} />
        </Field>
      )}
      {item && (
        <label className="flex items-center gap-2 text-[13px] text-cx-nav-ink sm:col-span-2">
          <input type="checkbox" checked={active} onChange={(event) => setActive(event.target.checked)} className="h-4 w-4 rounded border-cx-line" />
          In use (switch off to stop receiving and using it; its history stays)
        </label>
      )}
    </FormModal>
  );
}

function ReceiveModal({ item, vendors, url, onClose }: { item: Item; vendors: { id: number; name: string }[]; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [key] = useState(() => requestKey('stockin'));
  const [form, setForm] = useState({ quantity: '', batch_number: '', expiry_date: '', unit_cost: '', vendor_id: '', vendor_name: '', invoice_reference: '', notes: '' });
  const set = (field: keyof typeof form) => (value: string) => setForm({ ...form, [field]: value });

  return (
    <FormModal title={`Receive ${item.name}`} description={`${qty(item.on_hand)} ${item.unit} on hand now.`} url={url} data={{ ...form, vendor_id: form.vendor_id || null, idempotency_key: key }} onClose={onClose} submitLabel="Receive stock" size="lg">
      <Field label={`How many ${item.unit} arrived`} htmlFor="in-qty" required error={errors.quantity}>
        <Input id="in-qty" type="number" min="0" step="0.01" inputMode="decimal" value={form.quantity} onChange={(event) => set('quantity')(event.target.value)} required autoFocus />
      </Field>
      <Field label="Cost per unit (₹)" htmlFor="in-cost" error={errors.unit_cost}>
        <Input id="in-cost" type="number" min="0" step="0.01" inputMode="decimal" value={form.unit_cost} onChange={(event) => set('unit_cost')(event.target.value)} />
      </Field>
      <Field label="Batch number" htmlFor="in-batch" error={errors.batch_number} hint="From the pack. Left empty, today's date is used.">
        <Input id="in-batch" value={form.batch_number} onChange={(event) => set('batch_number')(event.target.value)} maxLength={60} />
      </Field>
      <Field label="Expiry date" htmlFor="in-expiry" error={errors.expiry_date}>
        <Input id="in-expiry" type="date" value={form.expiry_date} onChange={(event) => set('expiry_date')(event.target.value)} />
      </Field>
      <Field label="Supplier" htmlFor="in-vendor" error={errors.vendor_id}>
        <Select id="in-vendor" value={form.vendor_id} onChange={(event) => setForm({ ...form, vendor_id: event.target.value, vendor_name: '' })} options={vendors.map((v) => ({ value: String(v.id), label: v.name }))} placeholder="None, or a new one below" />
      </Field>
      <Field label="Or a new supplier" htmlFor="in-vendor-name" error={errors.vendor_name}>
        <Input id="in-vendor-name" value={form.vendor_name} onChange={(event) => setForm({ ...form, vendor_name: event.target.value, vendor_id: '' })} maxLength={120} />
      </Field>
      <Field label="Invoice number" htmlFor="in-invoice" error={errors.invoice_reference}>
        <Input id="in-invoice" value={form.invoice_reference} onChange={(event) => set('invoice_reference')(event.target.value)} maxLength={80} />
      </Field>
      <Field label="Note" htmlFor="in-notes" error={errors.notes}>
        <Textarea id="in-notes" value={form.notes} onChange={(event) => set('notes')(event.target.value)} maxLength={500} />
      </Field>
    </FormModal>
  );
}

function UseModal({ item, url, onClose }: { item: Item; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [key] = useState(() => requestKey('stockuse'));
  const [quantity, setQuantity] = useState('');
  const [notes, setNotes] = useState('');

  return (
    <FormModal title={`Use ${item.name}`} description={`${qty(item.on_hand)} ${item.unit} in date. The batch expiring first is used first.`} url={url} data={{ quantity, notes, idempotency_key: key }} onClose={onClose} submitLabel="Record use" size="sm">
      <Field label={`How many ${item.unit} were used`} htmlFor="use-qty" required error={errors.quantity} className="sm:col-span-2">
        <Input id="use-qty" type="number" min="0" step="0.01" inputMode="decimal" value={quantity} onChange={(event) => setQuantity(event.target.value)} required autoFocus />
      </Field>
      <Field label="Note" htmlFor="use-notes" error={errors.notes} hint="Optional: patient, procedure" className="sm:col-span-2">
        <Textarea id="use-notes" value={notes} onChange={(event) => setNotes(event.target.value)} maxLength={500} />
      </Field>
    </FormModal>
  );
}

function AdjustModal({ item, batches, reasons, url, onClose }: { item: Item; batches: Batch[]; reasons: Option[]; url: string; onClose: () => void }) {
  const errors = useErrors();
  const [key] = useState(() => requestKey('stockfix'));
  const [batchId, setBatchId] = useState(batches[0] ? String(batches[0].id) : '');
  const [reason, setReason] = useState('count');
  const [quantity, setQuantity] = useState('');
  const [notes, setNotes] = useState('');
  const batch = batches.find((b) => String(b.id) === batchId);
  const recount = reason === 'count';

  if (batches.length === 0) {
    return (
      <Modal open onOpenChange={(next) => !next && onClose()} title={`Correct ${item.name}`} size="sm" footer={<Button onClick={onClose}>Close</Button>}>
        <p className="text-[14px] text-cx-text-2">No stock is held for this item at this branch, so there is nothing to correct. Receive a delivery first.</p>
      </Modal>
    );
  }

  return (
    <FormModal title={`Correct ${item.name}`} description="Every correction is kept in the history with your name and the reason." url={url.replace('__ID__', batchId)} data={{ reason, quantity, notes, idempotency_key: key }} onClose={onClose} submitLabel="Save correction">
      <Field label="Batch" htmlFor="fix-batch" required className="sm:col-span-2">
        <Select id="fix-batch" value={batchId} onChange={(event) => setBatchId(event.target.value)} options={batches.map((b) => ({ value: String(b.id), label: `${b.batch_number} · ${qty(b.quantity)} ${item.unit}${b.expiry_date ? ` · expires ${day(b.expiry_date)}` : ''}${b.expired ? ' (expired)' : ''}` }))} required />
      </Field>
      <Field label="Reason" htmlFor="fix-reason" required error={errors.reason}>
        <Select id="fix-reason" value={reason} onChange={(event) => setReason(event.target.value)} options={reasons} required />
      </Field>
      <Field label={recount ? `Counted now (${item.unit})` : `How many ${item.unit} to write off`} htmlFor="fix-qty" required error={errors.quantity} hint={recount && batch ? `The system holds ${qty(batch.quantity)}` : undefined}>
        <Input id="fix-qty" type="number" min="0" step="0.01" inputMode="decimal" value={quantity} onChange={(event) => setQuantity(event.target.value)} required autoFocus />
      </Field>
      <Field label="Note" htmlFor="fix-notes" error={errors.notes} hint={reason === 'other' ? 'Required for this reason' : undefined} className="sm:col-span-2">
        <Textarea id="fix-notes" value={notes} onChange={(event) => setNotes(event.target.value)} maxLength={500} />
      </Field>
    </FormModal>
  );
}
