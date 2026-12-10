import { Link } from '@inertiajs/react';
import { LayoutGrid } from 'lucide-react';
import { cn } from '@/lib/utils';
import { isCurrent } from '../context';
import type { NavDestination } from '../types';
import { iconFor } from '../ui/visuals';

/**
 * The phone's dock: the member's first four destinations within reach of a thumb, and "More" for the rest (the same
 * drawer the menu button opens). The list is the server's. A page's own fixed action bar sits above it.
 */
export function TabDock({ navigation, currentUrl, onMore }: { navigation: NavDestination[]; currentUrl: string; onMore: () => void }) {
  const items = navigation.filter((item) => item.section === 'main' && item.available && item.href !== null).slice(0, 4);
  const cell = 'flex min-h-[52px] min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-lg px-1 text-[11px] font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cx-nav-blue';

  return (
    <div role="navigation" aria-label="Quick" className="fixed inset-x-0 bottom-0 z-20 border-t border-[#E6EDF3] bg-white pb-[env(safe-area-inset-bottom)] md:hidden">
      <div className="flex gap-1 px-2 py-1.5">
        {items.map((item) => {
          const Icon = iconFor(item.icon);
          const current = isCurrent(item.href as string, currentUrl);

          return (
            <Link key={item.key} href={item.href as string} aria-current={current ? 'page' : undefined} className={cn(cell, current ? 'bg-gradient-to-r from-[#0F766E] to-[#0891B2] text-white' : 'text-cx-nav-muted')}>
              <Icon className="h-5 w-5" strokeWidth={2} aria-hidden="true" />
              <span className="max-w-full truncate">{item.label}</span>
            </Link>
          );
        })}
        <button type="button" onClick={onMore} className={cn(cell, 'text-cx-nav-muted')}>
          <LayoutGrid className="h-5 w-5" strokeWidth={2} aria-hidden="true" />
          More
        </button>
      </div>
    </div>
  );
}
