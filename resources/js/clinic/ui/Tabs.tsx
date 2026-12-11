import { useEffect, useRef, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import * as TabsPrimitive from '@radix-ui/react-tabs';
import { cn } from '@/lib/utils';

const LIST = 'flex max-w-full gap-1 overflow-x-auto rounded-full border border-white bg-white p-1 shadow-[0_1px_2px_rgba(16,24,40,0.05),0_14px_28px_-22px_rgba(15,60,90,0.45)] [scrollbar-width:none]';
const TAB = cn(
  'inline-flex min-h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-4 text-[13px] font-semibold text-cx-text-2',
  'hover:bg-[#E6F6F5] hover:text-[#0F766E] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0891B2]',
  '[@media(pointer:coarse)]:min-h-11',
);
/* The sidebar's current-page pill: the same teal-to-cyan, so "you are here" looks one way everywhere. */
const ACTIVE = 'bg-gradient-to-r from-[#0F766E] to-[#0E7C93] text-white shadow-[0_10px_18px_-10px_#0891B2] hover:from-[#0F766E] hover:to-[#0E7C93] hover:text-white [&>span]:bg-white/25 [&>span]:text-white';

function Count({ value }: { value?: number | null }) {
  if (value === undefined || value === null) {
    return null;
  }

  return <span className="rounded-full bg-[#E6F6F5] px-1.5 text-[11.5px] font-semibold tabular-nums text-[#0F766E]">{value}</span>;
}

/**
 * In-page tabs over content already on the page (Radix: arrow keys move
 * between tabs, the panel is labelled by its tab).
 */
export function Tabs({
  value,
  onValueChange,
  tabs,
  label,
  className,
}: {
  value: string;
  onValueChange: (value: string) => void;
  tabs: { value: string; label: string; count?: number | null; content: ReactNode }[];
  label: string;
  className?: string;
}) {
  return (
    <TabsPrimitive.Root value={value} onValueChange={onValueChange} className={className}>
      <TabsPrimitive.List aria-label={label} className={LIST}>
        {tabs.map((tab) => (
          <TabsPrimitive.Trigger key={tab.value} value={tab.value} className={cn(TAB, 'data-[state=active]:bg-gradient-to-r data-[state=active]:from-[#0F766E] data-[state=active]:to-[#0E7C93] data-[state=active]:text-white data-[state=active]:shadow-[0_10px_18px_-10px_#0891B2] data-[state=active]:[&>span]:bg-white/25 data-[state=active]:[&>span]:text-white')}>
            {tab.label}
            <Count value={tab.count} />
          </TabsPrimitive.Trigger>
        ))}
      </TabsPrimitive.List>
      {tabs.map((tab) => (
        <TabsPrimitive.Content key={tab.value} value={tab.value} className="mt-4 focus-visible:outline-none">
          {tab.content}
        </TabsPrimitive.Content>
      ))}
    </TabsPrimitive.Root>
  );
}

/**
 * Tabs that are views of a server list (`?view=mine`): each is a link the
 * server answers, so the URL, the back button and a shared link all agree.
 * The `href`s come from the server or `route()`, never a hand-built path.
 */
export function LinkTabs({ tabs, label, className }: { tabs: { key: string; label: string; href: string; active: boolean; count?: number | null }[]; label: string; className?: string }) {
  const list = useRef<HTMLElement>(null);
  const activeKey = tabs.find((tab) => tab.active)?.key;

  // On a phone the row scrolls sideways: bring the current tab into view, without moving the page itself.
  useEffect(() => {
    const row = list.current;
    const current = row?.querySelector('[aria-current="page"]');
    if (row && current) {
      const outer = row.getBoundingClientRect();
      const inner = current.getBoundingClientRect();
      row.scrollLeft += inner.left - outer.left - (outer.width - inner.width) / 2;
    }
  }, [activeKey]);

  return (
    <nav ref={list} aria-label={label} className={cn(LIST, 'w-fit', className)}>
      {tabs.map((tab) => (
        <Link key={tab.key} href={tab.href} preserveScroll aria-current={tab.active ? 'page' : undefined} className={cn(TAB, tab.active && ACTIVE)}>
          {tab.label}
          <Count value={tab.count} />
        </Link>
      ))}
    </nav>
  );
}

/**
 * The same pill tabs for choices made on the page rather than by URL (a list's filter, a view switch):
 * buttons that report the choice, with the chosen one marked for screen readers.
 */
export function PillTabs<T extends string>({ options, value, onChange, label, className }: { options: { key: T; label: string; count?: number | null }[]; value: T; onChange: (key: T) => void; label: string; className?: string }) {
  return (
    <div role="group" aria-label={label} className={cn(LIST, 'w-fit', className)}>
      {options.map((option) => (
        <button key={option.key} type="button" aria-pressed={value === option.key} onClick={() => onChange(option.key)} className={cn(TAB, value === option.key && ACTIVE)}>
          {option.label}
          <Count value={option.count} />
        </button>
      ))}
    </div>
  );
}
