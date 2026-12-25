import React from 'react';
import { useNavAuthorization } from '@/hooks/useNavAuthorization';
import { router } from '@inertiajs/react';
import { Search, CornerDownLeft, ArrowUp, ArrowDown, Briefcase, Building2, Users, ChevronRight, X } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';
import { COMPANY_MODULES, COMPANY_WORKSPACES, moduleCreate } from '@/ovs/layouts/sidebar-configs';

/**
 * Company command palette.
 *
 * Navigation and search by typing rather than by pointing. Keyboard is the
 * primary input: arrows move, Enter opens, Escape closes, and the highlighted row
 * is always scrolled into view so the selection never disappears off the list.
 *
 * Two kinds of result. Pages are every destination in COMPANY_MODULES — all seven
 * modules, filtered by what the reader may open — matched locally. Records are
 * deals, customers and contacts, asked of `/company/search`, which applies the
 * same permission and ownership scope as each module's own list.
 *
 * Layout: with nothing typed, the create actions are chips and the pages are a
 * short list. Once a term is typed, filter chips with counts (All / Deals /
 * Customers / Contacts / Pages) let the reader narrow a long answer instead of
 * scrolling through it.
 */

type Kind = 'Deal' | 'Customer' | 'Contact' | 'Page' | 'Create';

interface Destination {
  id: string;
  label: string;
  hint: string;
  href: string;
  icon: LucideIcon;
  group: string;
  kind: Kind;
  /** A record's colour. */
  hue?: string;
  /** The row is a group's "see all" link. */
  seeAll?: boolean;
  /** Extra words that should match this entry. */
  keywords?: string;
  /** The canonical CRM permission the route behind this entry requires. */
  permission?: string;
}

/*
 * The palette is COMPANY_MODULES, projected — not a list beside it. A destination
 * added to the registry is searchable with no second edit, and one the reader may
 * not open is filtered by the same guard the menus use.
 */
const DESTINATIONS: Destination[] = [
  ...COMPANY_MODULES.flatMap((pillar) =>
    pillar.items.map((item) => ({
      id: item.id,
      label: item.paletteLabel ?? item.label,
      hint: item.hint ?? '',
      href: item.href,
      icon: item.icon as LucideIcon,
      group: pillar.label,
      kind: 'Page' as Kind,
      hue: item.hue,
      keywords: `${pillar.label} ${item.keywords ?? ''}`,
      permission: item.permission,
    }))
  ),
  ...COMPANY_WORKSPACES.flatMap((workspace) =>
    moduleCreate(workspace.id).map((action) => ({
      id: `create-${workspace.id}-${action.label}`,
      label: `New ${action.label}`,
      hint: 'Create',
      href: action.href,
      icon: action.icon as LucideIcon,
      group: 'Create',
      kind: 'Create' as Kind,
      keywords: 'new add create',
      permission: action.permission,
    }))
  ),
];

const RECORD_META: Record<string, { icon: LucideIcon; hue: string; kind: Kind; plural: string }> = {
  Deals: { icon: Briefcase, hue: '#2F6BE4', kind: 'Deal', plural: 'Deals' },
  Customers: { icon: Building2, hue: '#1F8A55', kind: 'Customer', plural: 'Customers' },
  Contacts: { icon: Users, hue: '#7B5CE0', kind: 'Contact', plural: 'Contacts' },
};

const SCOPES = ['All', 'Deals', 'Customers', 'Contacts', 'Pages'] as const;
type Scope = (typeof SCOPES)[number];

const SCOPE_KIND: Record<Exclude<Scope, 'All'>, Kind[]> = {
  Deals: ['Deal'],
  Customers: ['Customer'],
  Contacts: ['Contact'],
  Pages: ['Page', 'Create'],
};

interface RecordGroup {
  group: string;
  /** The full list this group's matches come from, filtered to the same term. */
  all?: string;
  items: Array<{ id: string; label: string; hint: string; href: string }>;
}

/** The term, picked out in a label so it is clear why a row matched. */
function Marked({ text, term }: { text: string; term: string }) {
  const at = term ? text.toLowerCase().indexOf(term.toLowerCase()) : -1;

  if (at < 0) return <>{text}</>;

  return (
    <>
      {text.slice(0, at)}
      <mark className="rounded bg-amber-200/60 px-px text-inherit">{text.slice(at, at + term.length)}</mark>
      {text.slice(at + term.length)}
    </>
  );
}

export function CrmCommandPalette({ open, onClose }: { open: boolean; onClose: () => void }) {
  const [query, setQuery] = React.useState('');
  const [active, setActive] = React.useState(0);
  const [scope, setScope] = React.useState<Scope>('All');
  const inputRef = React.useRef<HTMLInputElement>(null);
  const listRef = React.useRef<HTMLDivElement>(null);

  /* The shared guard, so the palette and the menus cannot disagree about what a reader may reach. */
  const mayOpen = useNavAuthorization();

  const [records, setRecords] = React.useState<Destination[]>([]);
  const [searching, setSearching] = React.useState(false);

  const term = query.trim();

  const pages = React.useMemo(() => {
    /* A create action with no permission would be offered to everybody and then refused. */
    const allowed = DESTINATIONS.filter((item) => mayOpen(item.permission));
    if (! term) return allowed;
    const needle = term.toLowerCase();

    return allowed.filter((item) => `${item.label} ${item.hint} ${item.keywords ?? ''}`.toLowerCase().includes(needle));
  }, [term, mayOpen]);

  /* Records: asked of the server once the reader pauses; a stale answer is dropped. */
  React.useEffect(() => {
    if (term.length < 2) {
      setRecords([]);
      setSearching(false);
      return;
    }

    setSearching(true);
    const controller = new AbortController();
    const timer = window.setTimeout(() => {
      fetch(`/company/search?q=${encodeURIComponent(term)}`, {
        credentials: 'same-origin',
        signal: controller.signal,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      })
        .then((response) => (response.ok ? response.json() : { results: [] }))
        .then((data: { results?: RecordGroup[] }) => {
          setRecords(
            (data.results ?? []).flatMap((group) => {
              const meta = RECORD_META[group.group];
              if (! meta) return [];

              return [
                ...group.items.map((item) => ({
                  id: item.id,
                  label: item.label,
                  hint: item.hint,
                  href: item.href,
                  icon: meta.icon,
                  hue: meta.hue,
                  kind: meta.kind,
                  group: meta.plural,
                })),
                ...(group.all
                  ? [{
                      id: `all-${group.group}`,
                      label: `See all ${group.group.toLowerCase()} for “${term}”`,
                      hint: '',
                      href: group.all,
                      icon: Search,
                      hue: meta.hue,
                      kind: meta.kind,
                      group: meta.plural,
                      seeAll: true,
                    }]
                  : []),
              ];
            })
          );
          setSearching(false);
        })
        .catch((error: unknown) => {
          if ((error as { name?: string })?.name !== 'AbortError') {
            setRecords([]);
            setSearching(false);
          }
        });
    }, 250);

    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [term]);

  /* How many answers each filter chip holds — a "see all" row is not an answer. */
  const counts = React.useMemo(() => {
    const tally: Record<Scope, number> = { All: 0, Deals: 0, Customers: 0, Contacts: 0, Pages: 0 };

    for (const item of records) {
      if (item.seeAll) continue;
      tally[item.kind === 'Deal' ? 'Deals' : item.kind === 'Customer' ? 'Customers' : 'Contacts'] += 1;
    }
    tally.Pages = pages.length;
    tally.All = tally.Deals + tally.Customers + tally.Contacts + tally.Pages;

    return tally;
  }, [records, pages]);

  /*
   * What is listed. Typed: records first (a typed name is likelier a person than
   * a page), pages after — capped at four under "All" so they do not bury the
   * records. Not typed: the create actions, then the pages.
   */
  const results = React.useMemo(() => {
    if (! term) return pages;

    if (scope !== 'All') {
      return [...records, ...pages].filter((item) => SCOPE_KIND[scope].includes(item.kind));
    }

    return [...records, ...pages.slice(0, 4)];
  }, [records, pages, scope, term]);

  // Reset each time it opens so it never reopens mid-search.
  React.useEffect(() => {
    if (open) {
      setQuery('');
      setScope('All');
      setActive(0);
      requestAnimationFrame(() => inputRef.current?.focus());
    }
  }, [open]);

  React.useEffect(() => {
    setActive(0);
  }, [term, scope]);

  // Keep the highlighted row visible while arrowing through a long list.
  React.useEffect(() => {
    listRef.current?.querySelector<HTMLElement>('[data-active="true"]')?.scrollIntoView({ block: 'nearest' });
  }, [active]);

  if (! open) return null;

  const go = (item: Destination) => {
    onClose();
    router.visit(item.href);
  };

  const onKeyDown = (event: React.KeyboardEvent) => {
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setActive((i) => (i + 1) % Math.max(1, results.length));
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      setActive((i) => (i - 1 + results.length) % Math.max(1, results.length));
    } else if (event.key === 'Enter' && results[active]) {
      event.preventDefault();
      go(results[active]);
    } else if (event.key === 'Escape') {
      event.preventDefault();
      onClose();
    }
  };

  const showChips = ! term && results.some((item) => item.kind === 'Create');
  let renderedGroup = '';

  const renderRow = (item: Destination, index: number) => {
    const isActive = index === active;
    const tint = item.hue ?? '#565F73';

    return (
      <button
        key={item.id}
        type="button"
        role="option"
        aria-selected={isActive}
        data-active={isActive}
        onMouseEnter={() => setActive(index)}
        onClick={() => go(item)}
        className={cn(
          'group flex w-full items-center gap-3 rounded-2xl px-3 py-2.5 text-left transition-colors',
          isActive ? 'bg-ovs-crm-surface-inset' : 'hover:bg-ovs-crm-surface-inset/70'
        )}
      >
        <span
          className="grid h-10 w-10 shrink-0 place-items-center rounded-xl"
          style={{ backgroundColor: `${tint}1A`, color: tint }}
        >
          <item.icon className="h-[18px] w-[18px]" aria-hidden="true" />
        </span>

        <span className="min-w-0 flex-1">
          <span
            className={cn('block truncate text-[14px] text-ovs-crm-text-primary', item.seeAll ? 'font-medium' : 'font-semibold')}
            style={item.seeAll ? { color: tint } : undefined}
          >
            <Marked text={item.label} term={item.seeAll ? '' : term} />
          </span>
          {item.hint && (
            <span className="mt-0.5 block truncate text-[12.5px] text-ovs-crm-text-secondary">
              <Marked text={item.hint} term={term} />
            </span>
          )}
        </span>

        {! item.seeAll && (item.kind === 'Deal' || item.kind === 'Customer' || item.kind === 'Contact') && (
          <span
            className="hidden shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold sm:inline"
            style={{ backgroundColor: `${tint}1A`, color: tint }}
          >
            {item.kind}
          </span>
        )}

        <ChevronRight
          className={cn('h-4 w-4 shrink-0 text-ovs-crm-text-muted transition-opacity', isActive ? 'opacity-100' : 'opacity-0')}
          aria-hidden="true"
        />
      </button>
    );
  };

  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center px-3 pt-[8vh] sm:px-4 sm:pt-[12vh]" role="dialog" aria-modal="true" aria-label="Search OralCares">
      <div className="absolute inset-0 bg-ovs-crm-ink/40 backdrop-blur-sm" onClick={onClose} aria-hidden="true" />

      <div className="relative flex max-h-[80vh] w-full max-w-[680px] flex-col overflow-hidden rounded-[28px] bg-ovs-crm-surface shadow-2xl shadow-ovs-crmPanel">
        {/* The field: a soft pill, with the focus ring on the pill rather than a hard box inside the sheet. */}
        <div className="p-3 pb-2 sm:p-4 sm:pb-2">
          <div className="flex h-14 items-center gap-3 rounded-full bg-ovs-crm-surface-inset px-5 ring-2 ring-transparent transition-shadow focus-within:bg-white focus-within:ring-ovs-crm-accent-blue/40">
            <Search className="h-[18px] w-[18px] shrink-0 text-ovs-crm-text-muted" aria-hidden="true" />
            <input
              ref={inputRef}
              value={query}
              onChange={(event) => setQuery(event.target.value)}
              onKeyDown={onKeyDown}
              placeholder="Search deals, customers, contacts or pages"
              aria-label="Search OralCares"
              aria-controls="crm-command-results"
              className="h-full min-w-0 flex-1 border-0 bg-transparent p-0 text-[15px] text-ovs-crm-text-primary outline-none placeholder:text-ovs-crm-text-muted focus:outline-none focus:ring-0"
            />
            {query ? (
              <button
                type="button"
                onClick={() => { setQuery(''); inputRef.current?.focus(); }}
                aria-label="Clear search"
                className="grid h-7 w-7 shrink-0 place-items-center rounded-full text-ovs-crm-text-muted hover:bg-white hover:text-ovs-crm-text-primary"
              >
                <X className="h-4 w-4" aria-hidden="true" />
              </button>
            ) : (
              <kbd className="hidden shrink-0 rounded-lg bg-white px-2 py-1 font-sans text-[11px] font-semibold text-ovs-crm-text-muted sm:inline">Esc</kbd>
            )}
          </div>

          {term && (
            <div className="-mx-1 mt-3 flex gap-1.5 overflow-x-auto px-1 pb-1 [scrollbar-width:none]" role="tablist" aria-label="Narrow results">
              {SCOPES.map((name) => (
                <button
                  key={name}
                  type="button"
                  role="tab"
                  aria-selected={scope === name}
                  onClick={() => { setScope(name); inputRef.current?.focus(); }}
                  className={cn(
                    'inline-flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-[12.5px] font-semibold transition-colors',
                    scope === name ? 'bg-ovs-crm-ink text-white' : 'bg-ovs-crm-surface-inset text-ovs-crm-text-secondary hover:text-ovs-crm-text-primary'
                  )}
                >
                  {name}
                  <span className={cn('tabular-nums', scope === name ? 'text-white/70' : 'text-ovs-crm-text-muted')}>{counts[name]}</span>
                </button>
              ))}
            </div>
          )}
        </div>

        <div
          id="crm-command-results"
          ref={listRef}
          role="listbox"
          className="min-h-0 flex-1 overflow-y-auto px-2 pb-2 pt-1 [scrollbar-color:rgba(0,0,0,0.15)_transparent] [scrollbar-width:thin]"
        >
          {results.length === 0 && (
            <div className="px-4 py-12 text-center">
              <span className="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-full bg-ovs-crm-surface-inset text-ovs-crm-text-muted">
                <Search className="h-5 w-5" aria-hidden="true" />
              </span>
              <p className="text-[14px] font-semibold text-ovs-crm-text-primary">
                {searching ? 'Searching…' : `Nothing matches “${term}”`}
              </p>
              {! searching && <p className="mt-1 text-[12.5px] text-ovs-crm-text-secondary">Try a clinic name, a doctor, a phone number or a page name.</p>}
            </div>
          )}

          {showChips && (
            <div className="px-2 pb-2 pt-1">
              <p className="pb-2 text-[12px] font-semibold text-ovs-crm-text-muted">Create</p>
              <div className="flex flex-wrap gap-2">
                {results.map((item, index) =>
                  item.kind === 'Create' ? (
                    <button
                      key={item.id}
                      type="button"
                      role="option"
                      aria-selected={index === active}
                      data-active={index === active}
                      onMouseEnter={() => setActive(index)}
                      onClick={() => go(item)}
                      className={cn(
                        'inline-flex items-center gap-2 rounded-full border px-3.5 py-2 text-[13px] font-semibold text-ovs-crm-text-primary transition-colors',
                        index === active ? 'border-ovs-crm-ink bg-ovs-crm-surface-inset' : 'border-ovs-crm-border-soft bg-white hover:bg-ovs-crm-surface-inset'
                      )}
                    >
                      <item.icon className="h-4 w-4 text-ovs-crm-text-secondary" aria-hidden="true" />
                      {item.label}
                    </button>
                  ) : null
                )}
              </div>
            </div>
          )}

          {results.map((item, index) => {
            if (showChips && item.kind === 'Create') return null;

            const heading = item.group !== renderedGroup;
            renderedGroup = item.group;

            return (
              <React.Fragment key={item.id}>
                {heading && (
                  <p className="px-3 pb-1.5 pt-3 text-[12px] font-semibold text-ovs-crm-text-muted">
                    {item.kind === 'Page' && term ? 'Pages' : item.group}
                  </p>
                )}
                {renderRow(item, index)}
              </React.Fragment>
            );
          })}
        </div>

        <div className="flex items-center gap-4 border-t border-ovs-crm-border-soft px-5 py-3 text-[12px] font-medium text-ovs-crm-text-muted">
          <span className="inline-flex items-center gap-1.5">
            <span className="grid h-5 w-5 place-items-center rounded-md bg-ovs-crm-surface-inset"><ArrowUp className="h-3 w-3" aria-hidden="true" /></span>
            <span className="grid h-5 w-5 place-items-center rounded-md bg-ovs-crm-surface-inset"><ArrowDown className="h-3 w-3" aria-hidden="true" /></span>
            Move
          </span>
          <span className="inline-flex items-center gap-1.5">
            <span className="grid h-5 w-5 place-items-center rounded-md bg-ovs-crm-surface-inset"><CornerDownLeft className="h-3 w-3" aria-hidden="true" /></span>
            Open
          </span>
          {term && <span className="ml-auto tabular-nums">{counts.All} result{counts.All === 1 ? '' : 's'}</span>}
        </div>
      </div>
    </div>
  );
}
