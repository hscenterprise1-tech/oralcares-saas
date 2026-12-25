import React from 'react';
import { cn } from '@/lib/utils';
import { focusRing } from './styles';

export interface TabItem {
  id: string;
  label: string;
  count?: number;
  disabled?: boolean;
}

/**
 * Tabs that switch content on the same page (use links for different pages).
 * Left and Right arrows move between tabs, Home and End jump to the ends; the
 * tab list scrolls sideways on a narrow screen instead of wrapping.
 */
export function Tabs({
  tabs,
  value,
  onChange,
  label,
  className,
}: {
  tabs: TabItem[];
  value: string;
  onChange: (id: string) => void;
  label: string;
  className?: string;
}) {
  const base = React.useId();
  const refs = React.useRef<Record<string, HTMLButtonElement | null>>({});

  const move = (event: React.KeyboardEvent, index: number) => {
    const enabled = tabs.filter((tab) => !tab.disabled);
    const current = enabled.findIndex((tab) => tab.id === tabs[index].id);
    let target = -1;

    if (event.key === 'ArrowRight') target = (current + 1) % enabled.length;
    else if (event.key === 'ArrowLeft') target = (current - 1 + enabled.length) % enabled.length;
    else if (event.key === 'Home') target = 0;
    else if (event.key === 'End') target = enabled.length - 1;

    if (target >= 0) {
      event.preventDefault();
      onChange(enabled[target].id);
      refs.current[enabled[target].id]?.focus();
    }
  };

  return (
    <div role="tablist" aria-label={label} className={cn('flex gap-1 overflow-x-auto border-b border-co-line', className)}>
      {tabs.map((tab, index) => {
        const selected = tab.id === value;

        return (
          <button
            key={tab.id}
            ref={(element) => {
              refs.current[tab.id] = element;
            }}
            id={`${base}-${tab.id}`}
            role="tab"
            type="button"
            aria-selected={selected}
            aria-controls={`${base}-${tab.id}-panel`}
            tabIndex={selected ? 0 : -1}
            disabled={tab.disabled}
            onClick={() => onChange(tab.id)}
            onKeyDown={(event) => move(event, index)}
            className={cn(
              '-mb-px inline-flex min-h-co-touch shrink-0 items-center gap-2 border-b-2 px-4 py-2.5 text-co-base font-semibold transition-colors duration-co-fast sm:min-h-0',
              selected ? 'border-co-accent-mark text-co-ink' : 'border-transparent text-co-text-muted hover:text-co-ink',
              focusRing,
              'disabled:cursor-not-allowed disabled:opacity-50'
            )}
          >
            {tab.label}
            {tab.count !== undefined && <span className={cn('rounded-co-full px-2 py-0.5 text-co-xs', selected ? 'bg-co-teal-100 text-co-teal-700' : 'bg-co-slate-100 text-co-slate-600')}>{tab.count}</span>}
          </button>
        );
      })}
    </div>
  );
}

/** A panel for a tab; pair the same `id` and the `Tabs` base id is not needed for sighted use. */
export function TabPanel({ active, children, className }: { active: boolean; children: React.ReactNode; className?: string }) {
  return (
    <div role="tabpanel" hidden={!active} className={className}>
      {active ? children : null}
    </div>
  );
}

/** A compact choice between two to four views of the same data (day, week, month). */
export function SegmentedControl<T extends string>({
  options,
  value,
  onChange,
  label,
  className,
}: {
  options: Array<{ value: T; label: string }>;
  value: T;
  onChange: (value: T) => void;
  label: string;
  className?: string;
}) {
  return (
    <div role="radiogroup" aria-label={label} className={cn('inline-flex rounded-co-md bg-co-slate-100 p-1', className)}>
      {options.map((option) => {
        const selected = option.value === value;

        return (
          <button
            key={option.value}
            type="button"
            role="radio"
            aria-checked={selected}
            onClick={() => onChange(option.value)}
            className={cn(
              'min-h-co-touch rounded-co-sm px-3 py-1.5 text-co-sm font-semibold transition-colors duration-co-fast sm:min-h-0',
              selected ? 'bg-co-surface text-co-ink shadow-co-xs' : 'text-co-text-muted hover:text-co-ink',
              focusRing
            )}
          >
            {option.label}
          </button>
        );
      })}
    </div>
  );
}
