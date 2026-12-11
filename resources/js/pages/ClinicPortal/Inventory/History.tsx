import { router } from '@inertiajs/react';
import { ArrowRightLeft, Minus, Plus, SlidersHorizontal, Trash2, type LucideIcon } from 'lucide-react';
import { clean, Pager, when, type PagedList } from '@/clinic/billing/BillingFrame';
import { EmptyState } from '@/clinic/ui/states';
import { humanize } from '@/clinic/ui/visuals';
import { cn } from '@/lib/utils';
import { qty, SURFACE, type Movement } from './types';

const CHOICES = [
  { value: '', label: 'Everything' },
  { value: 'purchase', label: 'Came in' },
  { value: 'consumption', label: 'Used' },
  { value: 'adjustment', label: 'Count fixed' },
  { value: 'transfer', label: 'Between branches' },
];

const GREEN = 'bg-[#D1FAE5] text-[#065F46]';
const BLUE = 'bg-[#DBEAFE] text-[#1E40AF]';
const AMBER = 'bg-[#FEF3C7] text-[#92400E]';
const VIOLET = 'bg-[#EDE9FE] text-[#5B21B6]';
const ROSE = 'bg-[#FFE4E6] text-[#9F1239]';

/** What happened, in plain words. */
function describe(move: Movement): { title: string; icon: LucideIcon; colour: string } {
  switch (move.type) {
    case 'purchase':
      return { title: 'Came in', icon: Plus, colour: GREEN };
    case 'opening_stock':
      return { title: 'Starting stock', icon: Plus, colour: GREEN };
    case 'consumption':
      return { title: 'Used', icon: Minus, colour: BLUE };
    case 'transfer':
      return { title: move.quantity < 0 ? 'Sent to another branch' : 'Came from another branch', icon: ArrowRightLeft, colour: VIOLET };
    case 'expiry':
      return { title: 'Thrown away, expired', icon: Trash2, colour: ROSE };
    case 'damage':
      return { title: 'Thrown away, damaged', icon: Trash2, colour: ROSE };
    case 'adjustment':
      return { title: 'Count fixed', icon: SlidersHorizontal, colour: AMBER };
    default:
      return { title: humanize(move.type), icon: SlidersHorizontal, colour: AMBER };
  }
}

interface Props {
  history: PagedList<Movement> | null;
  type: string | null;
  indexUrl: string;
  mostUsed: { item: string; unit: string; quantity: number }[];
}

export function History({ history, type, indexUrl, mostUsed }: Props) {
  const choose = (value: string) => router.get(indexUrl, clean({ tab: 'history', type: value }), { preserveScroll: true, preserveState: true });
  const highest = Math.max(1, ...mostUsed.map((row) => row.quantity));

  return (
    <div className={cn('grid items-start gap-5', mostUsed.length > 0 && 'xl:grid-cols-[minmax(0,1fr)_320px]')}>
      <div className="min-w-0">
        <div role="group" aria-label="Show" className="mb-4 flex flex-wrap gap-2">
          {CHOICES.map((choice) => (
            <button
              key={choice.value}
              type="button"
              aria-pressed={(type ?? '') === choice.value}
              onClick={() => choose(choice.value)}
              className={cn('h-9 rounded-full border px-4 text-[13px] font-semibold transition', (type ?? '') === choice.value ? 'border-transparent bg-[#0F766E] text-white' : 'border-[#D6E7EC] bg-white text-cx-nav-ink hover:bg-[#F0FDFA]')}
            >
              {choice.label}
            </button>
          ))}
        </div>

        {!history || history.data.length === 0 ? (
          <EmptyState title="Nothing here yet" description="Every time stock comes in, is used or is corrected, it is written here with the person's name." />
        ) : (
          <>
            <ul className={cn(SURFACE, 'divide-y divide-[#E8EEF2]')}>
              {history.data.map((move) => {
                const { title, icon: Icon, colour } = describe(move);
                const details = [move.vendor && `from ${move.vendor}`, move.invoice && `bill ${move.invoice}`, move.notes].filter(Boolean).join(' · ');

                return (
                  <li key={move.id} className="flex items-start gap-3 px-4 py-3.5 sm:px-5">
                    <span className={cn('flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl', colour)}>
                      <Icon className="h-5 w-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0 flex-1">
                      <p className="break-words text-[14px] font-bold text-cx-nav-ink">{move.item ?? 'Removed item'}</p>
                      <p className="text-[12.5px] font-semibold text-cx-text-2">{title}</p>
                      {details && <p className="break-words text-[12px] text-cx-text-3">{details}</p>}
                      <p className="text-[12px] text-cx-text-3">
                        {when(move.when)}
                        {move.by ? ` · by ${move.by}` : ''}
                      </p>
                    </div>
                    <p className={cn('shrink-0 rounded-full px-3 py-1 text-[13px] font-bold', move.quantity < 0 ? ROSE : GREEN)}>
                      {move.quantity > 0 ? '+' : ''}
                      {qty(move.quantity)} {move.unit}
                    </p>
                  </li>
                );
              })}
            </ul>
            <Pager page={history} query={{ tab: 'history', type }} />
          </>
        )}
      </div>

      {mostUsed.length > 0 && (
        <section className={cn(SURFACE, 'p-5')} aria-label="Used most in the last 30 days">
          <h2 className="text-[15px] font-bold text-cx-nav-ink">Used most in the last 30 days</h2>
          <ol className="mt-4 flex flex-col gap-4">
            {mostUsed.map((row) => (
              <li key={row.item}>
                <div className="flex items-baseline justify-between gap-3 text-[13px]">
                  <span className="break-words text-cx-nav-ink">{row.item}</span>
                  <span className="shrink-0 font-bold text-cx-nav-ink">
                    {qty(row.quantity)} {row.unit}
                  </span>
                </div>
                <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-[#E8EEF2]" aria-hidden="true">
                  <div className="h-full rounded-full bg-gradient-to-r from-[#0F766E] to-[#0891B2]" style={{ width: `${Math.round((row.quantity / highest) * 100)}%` }} />
                </div>
              </li>
            ))}
          </ol>
        </section>
      )}
    </div>
  );
}
