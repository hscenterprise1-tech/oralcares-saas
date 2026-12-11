import { useState } from 'react';
import { ArrowRightLeft, Boxes, Check, Hourglass, Minus, Pencil, Plus, Search, ShoppingCart, SlidersHorizontal, type LucideIcon } from 'lucide-react';
import { day } from '@/clinic/billing/BillingFrame';
import { Button } from '@/clinic/ui/Button';
import { EmptyState } from '@/clinic/ui/states';
import { formatMoney } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { qty, SURFACE, type Item, type Option, type Status } from './types';

export type View = 'all' | 'buy' | 'expiry';
export type ItemAction = 'receive' | 'use' | 'adjust' | 'send' | 'edit';

const needsBuying = (item: Item) => item.status === 'out' || item.status === 'low';
const needsUsing = (item: Item) => item.is_active && (item.expiring_soon > 0 || item.expired_quantity > 0);

const LOOK: Record<Status, { label: string; badge: string; wash: string; bar: string; number: string }> = {
  ok: { label: 'Enough', badge: 'bg-[#D1FAE5] text-[#065F46]', wash: 'from-[#ECFDF5]', bar: 'bg-[#10B981]', number: 'text-[#065F46]' },
  low: { label: 'Buy soon', badge: 'bg-[#FEF3C7] text-[#92400E]', wash: 'from-[#FFFBEB]', bar: 'bg-[#F59E0B]', number: 'text-[#92400E]' },
  out: { label: 'Finished', badge: 'bg-[#FFE4E6] text-[#9F1239]', wash: 'from-[#FFF1F2]', bar: 'bg-[#F43F5E]', number: 'text-[#9F1239]' },
  inactive: { label: 'Stopped', badge: 'bg-[#E2E8F0] text-[#475569]', wash: 'from-[#F1F5F9]', bar: 'bg-[#94A3B8]', number: 'text-[#475569]' },
};

interface Props {
  items: Item[];
  categories: Option[];
  initialView: View;
  can: { use: boolean; manage: boolean };
  hasOtherBranches: boolean;
  onAct: (action: ItemAction, item: Item) => void;
  onAdd: () => void;
  onOrder: (() => void) | null;
}

export function Stock({ items, categories, initialView, can, hasOtherBranches, onAct, onAdd, onOrder }: Props) {
  const [view, setView] = useState<View>(initialView);
  const [search, setSearch] = useState('');
  const [category, setCategory] = useState('');

  if (items.length === 0) {
    return (
      <EmptyState
        title="No items yet"
        description={can.manage ? 'Add the things you keep, like gloves, filling material or medicines. Then add how many you have.' : 'The clinic has not added any stock items yet.'}
        action={can.manage ? <Button tone="primary" onClick={onAdd}>Add item</Button> : undefined}
      />
    );
  }

  const buy = items.filter(needsBuying);
  const expiring = items.filter(needsUsing);
  const worth = items.reduce((sum, item) => sum + item.value, 0);
  const used = categories.filter((option) => items.some((item) => item.category === option.value));
  const words = search.trim().toLowerCase();
  const shown = (view === 'buy' ? buy : view === 'expiry' ? expiring : items).filter(
    (item) => (!category || item.category === category) && (!words || `${item.name} ${item.brand ?? ''} ${item.sku}`.toLowerCase().includes(words)),
  );

  return (
    <>
      <div className="mb-5 grid gap-4 sm:grid-cols-3">
        <ViewCard active={view === 'all'} onClick={() => setView('all')} icon={Boxes} title="All items" value={items.length} note={`Worth ${formatMoney(worth, 'INR')}`} colour="from-[#0F766E] to-[#0891B2]" />
        <ViewCard active={view === 'buy'} onClick={() => setView('buy')} icon={ShoppingCart} title="Need to buy" value={buy.length} note={buy.length ? 'Finished or almost finished' : 'Nothing to buy right now'} colour="from-[#E11D48] to-[#F97316]" />
        <ViewCard active={view === 'expiry'} onClick={() => setView('expiry')} icon={Hourglass} title="Expiry date near" value={expiring.length} note={expiring.length ? 'Use these first' : 'Nothing expires in 60 days'} colour="from-[#7C3AED] to-[#4F46E5]" />
      </div>

      <div className="mb-4 flex flex-wrap items-center gap-3">
        <label className="relative min-w-[220px] flex-1 sm:max-w-sm">
          <span className="sr-only">Search items</span>
          <Search className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-[#0F766E]" aria-hidden="true" />
          <input
            type="search"
            value={search}
            onChange={(event) => setSearch(event.target.value)}
            placeholder="Search an item…"
            className="h-11 w-full rounded-full border border-[#D6E7EC] bg-white pl-11 pr-4 text-[14px] text-cx-nav-ink outline-none focus:border-[#0F766E] focus:ring-2 focus:ring-[#0F766E]/20"
          />
        </label>
        {used.length > 1 && (
          <div role="group" aria-label="Kind of item" className="flex flex-wrap gap-2">
            {[{ value: '', label: 'Every kind' }, ...used].map((option) => (
              <button
                key={option.value}
                type="button"
                aria-pressed={category === option.value}
                onClick={() => setCategory(option.value)}
                className={cn('h-9 rounded-full border px-4 text-[13px] font-semibold transition', category === option.value ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7EC] bg-white text-cx-nav-ink hover:bg-[#F0FDFA]')}
              >
                {option.label}
              </button>
            ))}
          </div>
        )}
        {view === 'buy' && buy.length > 0 && onOrder && (
          <Button tone="primary" icon={ShoppingCart} onClick={onOrder} className="ml-auto">
            Order these from supplier
          </Button>
        )}
      </div>

      {shown.length === 0 ? (
        <EmptyState
          title={words || category ? 'No item found' : view === 'buy' ? 'Nothing to buy' : 'Nothing is expiring'}
          description={words || category ? 'Try another word or choose "Every kind".' : view === 'buy' ? 'Every item has enough stock.' : 'No item expires in the next 60 days.'}
        />
      ) : (
        <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,280px),1fr))] gap-4">
          {shown.map((item) => (
            <ItemCard key={item.id} item={item} kind={categories.find((option) => option.value === item.category)?.label ?? 'Item'} can={can} canSend={hasOtherBranches} onAct={onAct} />
          ))}
        </ul>
      )}
    </>
  );
}

/** One of the three big buttons that choose what the list shows. */
function ViewCard({ active, onClick, icon: Icon, title, value, note, colour }: { active: boolean; onClick: () => void; icon: LucideIcon; title: string; value: number; note: string; colour: string }) {
  return (
    <button
      type="button"
      aria-pressed={active}
      onClick={onClick}
      className={cn(
        // One line on a phone and on a wide screen; number above the words where three share a narrow row.
        'relative flex items-center gap-4 rounded-[24px] bg-gradient-to-br p-5 text-left text-white transition hover:-translate-y-0.5 sm:flex-col sm:items-start sm:gap-3 sm:p-4 xl:flex-row xl:items-center xl:gap-4 xl:p-5',
        colour,
        active ? 'shadow-[0_18px_30px_-16px_rgba(15,60,90,0.75)] ring-4 ring-[#0F172A]/15' : 'opacity-85 hover:opacity-100',
      )}
    >
      <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/20">
        <Icon className="h-6 w-6" aria-hidden="true" />
      </span>
      <span className="min-w-0 flex-1">
        <span className="block text-[15px] font-bold">{title}</span>
        <span className="block text-[12.5px] text-white/90">{note}</span>
      </span>
      <span className="text-[34px] font-extrabold leading-none sm:absolute sm:right-12 sm:top-6 xl:static">{value}</span>
      <span className={cn('flex h-6 w-6 shrink-0 items-center justify-center rounded-full sm:absolute sm:right-3 sm:top-7 xl:static', active ? 'bg-white text-[#0F766E]' : 'border-2 border-white/60')}>{active && <Check className="h-4 w-4" aria-hidden="true" />}</span>
    </button>
  );
}

function ItemCard({ item, kind, can, canSend, onAct }: { item: Item; kind: string; can: Props['can']; canSend: boolean; onAct: Props['onAct'] }) {
  const look = LOOK[item.status];
  const level = item.minimum_stock > 0 ? Math.min(100, Math.round((item.on_hand / (item.minimum_stock * 2)) * 100)) : null;

  return (
    <li className={cn(SURFACE, 'flex flex-col bg-gradient-to-b to-white to-45% p-5', look.wash)}>
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <h3 className="break-words text-[16px] font-bold text-cx-nav-ink">{item.name}</h3>
          <p className="text-[12.5px] text-cx-text-3">{[kind, item.brand].filter(Boolean).join(' · ')}</p>
        </div>
        <span className={cn('shrink-0 rounded-full px-3 py-1 text-[12px] font-bold', look.badge)}>{look.label}</span>
      </div>

      <p className="mt-4 flex items-baseline gap-2">
        <span className={cn('text-[36px] font-extrabold leading-none', look.number)}>{qty(item.on_hand)}</span>
        <span className="text-[14px] font-semibold text-cx-text-2">{item.unit} left</span>
      </p>
      {level !== null && (
        <>
          <div className="mt-3 h-2.5 overflow-hidden rounded-full bg-[#E8EEF2]" aria-hidden="true">
            <div className={cn('h-full rounded-full', look.bar)} style={{ width: `${Math.max(level, item.on_hand > 0 ? 6 : 0)}%` }} />
          </div>
          <p className="mt-1.5 text-[12.5px] text-cx-text-3">
            Reminder to buy at {qty(item.minimum_stock)} {item.unit}
          </p>
        </>
      )}
      {item.expired_quantity > 0 && (
        <p className="mt-2 rounded-xl bg-[#FFE4E6] px-3 py-2 text-[12.5px] font-semibold text-[#9F1239]">
          {qty(item.expired_quantity)} {item.unit} expired. Do not use.
        </p>
      )}
      {item.expiring_soon > 0 && (
        <p className="mt-2 rounded-xl bg-[#EDE9FE] px-3 py-2 text-[12.5px] font-semibold text-[#5B21B6]">
          {qty(item.expiring_soon)} {item.unit} will expire by {day(item.next_expiry)}
        </p>
      )}

      <div className="mt-auto pt-4">
        {item.is_active && (can.manage || can.use) && (
          <div className="flex flex-wrap gap-2">
            {can.manage && (
              <Button tone="primary" icon={Plus} onClick={() => onAct('receive', item)} className="flex-1 justify-center whitespace-nowrap">
                Add stock
              </Button>
            )}
            {can.use && (
              <Button icon={Minus} disabled={item.on_hand <= 0} onClick={() => onAct('use', item)} className="flex-1 justify-center whitespace-nowrap">
                I used some
              </Button>
            )}
          </div>
        )}
        {can.manage && (
          <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-[#E8EEF2] pt-3">
            <SmallAction icon={SlidersHorizontal} label="Fix count" onClick={() => onAct('adjust', item)} />
            {canSend && item.is_active && item.on_hand > 0 && <SmallAction icon={ArrowRightLeft} label="Send to branch" onClick={() => onAct('send', item)} />}
            <SmallAction icon={Pencil} label="Edit" onClick={() => onAct('edit', item)} />
          </div>
        )}
      </div>
    </li>
  );
}

function SmallAction({ icon: Icon, label, onClick }: { icon: LucideIcon; label: string; onClick: () => void }) {
  return (
    <button type="button" onClick={onClick} className="inline-flex items-center gap-1.5 py-1 text-[12.5px] font-semibold text-[#0F766E] hover:underline">
      <Icon className="h-3.5 w-3.5" aria-hidden="true" />
      {label}
    </button>
  );
}
