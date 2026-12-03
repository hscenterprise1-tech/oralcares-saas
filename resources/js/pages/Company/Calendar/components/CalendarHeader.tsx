import React, { useState } from 'react';
import { CalendarOff, CheckSquare, ChevronLeft, ChevronRight, Plus, Search, SlidersHorizontal, X } from 'lucide-react';
import { CrmInput, CrmTabs } from '@/pages/Company/design';
import { cn } from '@/lib/utils';
import { formatDay, type View } from '../calendar';

const ROUND =
  'relative grid h-[42px] w-[42px] shrink-0 place-items-center rounded-full bg-white text-ovs-crm-text-primary shadow-[0_1px_2px_rgba(16,24,40,.05),0_10px_24px_-12px_rgba(16,24,40,.2)] transition hover:-translate-y-px focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30';

function AddButton({ onAddTask, onAddHoliday }: { onAddTask?: () => void; onAddHoliday?: () => void }) {
  const [open, setOpen] = useState(false);

  const choices = [
    onAddTask ? { label: 'Task', icon: CheckSquare, run: onAddTask } : null,
    onAddHoliday ? { label: 'Holiday', icon: CalendarOff, run: onAddHoliday } : null,
  ].filter((choice) => choice !== null);

  if (choices.length === 0) return null;

  return (
    <div className="relative ml-auto sm:ml-0" onKeyDown={(e) => e.key === 'Escape' && setOpen(false)}>
      <button
        type="button"
        onClick={() => (choices.length === 1 ? choices[0].run() : setOpen((current) => !current))}
        aria-haspopup={choices.length > 1 ? 'menu' : undefined}
        aria-expanded={choices.length > 1 ? open : undefined}
        className="flex h-[42px] items-center gap-2 whitespace-nowrap rounded-full bg-ovs-crm-ink pl-3.5 pr-5 text-[13px] font-medium text-white shadow-[0_10px_24px_-8px_rgba(14,17,22,.5)] transition hover:-translate-y-px focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ovs-crm-ink/30 focus-visible:ring-offset-2"
      >
        <Plus className="h-[18px] w-[18px]" aria-hidden="true" />
        {choices.length === 1 ? `Add ${choices[0].label.toLowerCase()}` : 'Add'}
      </button>

      {open && (
        <>
          <button type="button" tabIndex={-1} aria-hidden="true" className="fixed inset-0 z-30 cursor-default" onClick={() => setOpen(false)} />
          <div role="menu" className="absolute right-0 top-[50px] z-40 w-44 rounded-[18px] bg-white p-1.5 shadow-[0_20px_44px_-16px_rgba(16,24,40,.35)]">
            {choices.map((choice) => (
              <button
                key={choice.label}
                type="button"
                role="menuitem"
                onClick={() => {
                  setOpen(false);
                  choice.run();
                }}
                className="flex w-full items-center gap-2.5 rounded-[13px] px-3 py-2.5 text-left text-[13px] font-medium text-ovs-crm-text-primary hover:bg-ovs-crm-surface-inset focus-visible:bg-ovs-crm-surface-inset focus-visible:outline-none"
              >
                <choice.icon className="h-4 w-4" aria-hidden="true" />
                {choice.label}
              </button>
            ))}
          </div>
        </>
      )}
    </div>
  );
}

export function CalendarHeader({
  date,
  view,
  summary,
  search,
  filterOpen,
  filtered,
  onSearch,
  onToggleFilter,
  onView,
  onStep,
  onAddTask,
  onAddHoliday,
}: {
  date: string;
  view: View;
  summary: string;
  search: string;
  filterOpen: boolean;
  filtered: boolean;
  onSearch: (value: string) => void;
  onToggleFilter: () => void;
  onView: (view: View) => void;
  onStep: (direction: 1 | -1) => void;
  onAddTask?: () => void;
  onAddHoliday?: () => void;
}) {
  const [searching, setSearching] = useState(false);
  const searchOpen = searching || search !== '';

  return (
    <header className="mb-4 flex flex-col gap-3.5 sm:mb-5 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between sm:gap-x-6 sm:gap-y-4">
      <div className="min-w-0">
        <div className="flex items-center justify-between gap-3 sm:justify-start sm:gap-4">
          <h1 className="min-w-0 text-[38px] font-light leading-none tracking-[-0.045em] text-ovs-crm-text-primary sm:text-[60px]">
            {formatDay(date, { month: 'long' })}
            <span className="ml-1.5 text-[18px] tracking-[-0.02em] text-ovs-crm-text-muted sm:ml-2 sm:text-[26px]">{date.slice(0, 4)}</span>
          </h1>
          <div className="flex shrink-0 gap-1.5">
            <button type="button" className={cn(ROUND, 'h-9 w-9')} aria-label={`Previous ${view}`} onClick={() => onStep(-1)}>
              <ChevronLeft className="h-4 w-4" aria-hidden="true" />
            </button>
            <button type="button" className={cn(ROUND, 'h-9 w-9')} aria-label={`Next ${view}`} onClick={() => onStep(1)}>
              <ChevronRight className="h-4 w-4" aria-hidden="true" />
            </button>
          </div>
        </div>
        <p className="mt-2 text-[13px] leading-[18px] text-ovs-crm-text-secondary sm:text-[13.5px]">{summary}</p>
      </div>

      {/* On a phone the three views take a whole row and the buttons the next. */}
      <div className="flex flex-wrap items-center gap-2">
        <CrmTabs<View>
          className="mx-0 w-full px-0 sm:-mx-1 sm:w-auto sm:px-1 [&>div]:flex sm:[&>div]:inline-flex [&_button]:flex-1 [&_button]:justify-center [&_button]:py-2 sm:[&_button]:flex-none"
          tabs={[
            { key: 'day', label: 'Today' },
            { key: 'week', label: 'Week' },
            { key: 'month', label: 'Month' },
          ]}
          value={view}
          onChange={onView}
        />

        {searchOpen ? (
          <div className="relative min-w-0 flex-1 sm:w-[240px] sm:flex-none">
            <Search className="pointer-events-none absolute left-3.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-ovs-crm-text-muted" aria-hidden="true" />
            <CrmInput
              autoFocus
              type="text"
              value={search}
              onChange={(e) => onSearch(e.target.value)}
              placeholder="Clinic or person"
              aria-label="Search the calendar"
              className="w-full pl-9 pr-9"
            />
            <button
              type="button"
              aria-label="Close search"
              onClick={() => {
                onSearch('');
                setSearching(false);
              }}
              className="absolute right-2 top-1/2 grid h-6 w-6 -translate-y-1/2 place-items-center rounded-full hover:bg-ovs-crm-surface-inset"
            >
              <X className="h-3.5 w-3.5" aria-hidden="true" />
            </button>
          </div>
        ) : (
          <button type="button" className={ROUND} aria-label="Search" onClick={() => setSearching(true)}>
            <Search className="h-[18px] w-[18px]" aria-hidden="true" />
          </button>
        )}

        <button
          type="button"
          className={cn(ROUND, filterOpen && 'bg-ovs-crm-ink text-white')}
          aria-label={filtered ? 'Filter, some entries are hidden' : 'Filter'}
          aria-expanded={filterOpen}
          onClick={onToggleFilter}
        >
          <SlidersHorizontal className="h-[18px] w-[18px]" aria-hidden="true" />
          {filtered && <span className="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-[#E5484D] ring-2 ring-white" />}
        </button>

        <AddButton onAddTask={onAddTask} onAddHoliday={onAddHoliday} />
      </div>
    </header>
  );
}
